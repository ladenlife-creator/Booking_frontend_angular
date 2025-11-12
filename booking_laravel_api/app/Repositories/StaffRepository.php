<?php

namespace App\Repositories;

use App\Repositories\Interfaces\StaffRepositoryInterface;
use App\Models\V1\Staff\Staff;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class StaffRepository implements StaffRepositoryInterface
{
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Staff::query();

        // Apply relations
        if (!empty($relations)) {
            $query->with($relations);
        }

        // Apply filters
        if (isset($filters['search'])) {
            $query->whereHas('user', function($q) use ($filters) {
                $q->where('name', 'like', "%{$filters['search']}%")
                  ->orWhere('email', 'like', "%{$filters['search']}%");
            })->orWhere('title', 'like', "%{$filters['search']}%");
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        if (isset($filters['location_id'])) {
            $query->byLocation($filters['location_id']);
        }

        if (isset($filters['service_id'])) {
            $query->byService($filters['service_id']);
        }

        if (isset($filters['accepts_walk_ins'])) {
            $query->where('accepts_walk_ins', $filters['accepts_walk_ins']);
        }

        if (isset($filters['specialty'])) {
            $query->whereJsonContains('specialties', $filters['specialty']);
        }

        if (isset($filters['min_experience'])) {
            $query->where('hire_date', '<=', now()->subYears($filters['min_experience']));
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function find(int $id): ?Staff
    {
        return Staff::find($id);
    }

    public function findWithRelations(int $id, array $relations = []): ?Staff
    {
        return Staff::with($relations)->find($id);
    }

    public function create(array $data): Staff
    {
        return Staff::create($data);
    }

    public function update(int $id, array $data): Staff
    {
        $staff = Staff::findOrFail($id);
        $staff->update($data);
        return $staff->fresh();
    }

    public function delete(int $id): bool
    {
        return Staff::destroy($id) > 0;
    }

    public function getActive(array $relations = []): Collection
    {
        return Staff::with($relations)->active()->orderBy('created_at')->get();
    }

    public function getByLocation(int $locationId, array $relations = []): Collection
    {
        return Staff::with($relations)->byLocation($locationId)->active()->get();
    }

    public function getByService(int $serviceId, array $relations = []): Collection
    {
        return Staff::with($relations)->byService($serviceId)->active()->get();
    }

    public function getAcceptingWalkIns(array $relations = []): Collection
    {
        return Staff::with($relations)->acceptsWalkIns()->active()->get();
    }

    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        return Staff::with($relations)
            ->whereHas('user', function($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('email', 'like', "%{$term}%");
            })
            ->orWhere('title', 'like', "%{$term}%")
            ->orWhereJsonContains('specialties', $term)
            ->active()
            ->paginate($perPage);
    }

    public function getWithPerformanceMetrics(string $startDate = null, string $endDate = null): Collection
    {
        $startDate = $startDate ? Carbon::parse($startDate) : now()->startOfMonth();
        $endDate = $endDate ? Carbon::parse($endDate) : now()->endOfMonth();

        return Staff::with(['user'])
            ->withCount([
                'bookings as total_bookings' => function($q) use ($startDate, $endDate) {
                    $q->whereBetween('start_time', [$startDate, $endDate]);
                },
                'bookings as completed_bookings' => function($q) use ($startDate, $endDate) {
                    $q->whereBetween('start_time', [$startDate, $endDate])
                      ->whereHas('status', function($subQ) {
                          $subQ->where('slug', 'completed');
                      });
                }
            ])
            ->active()
            ->get()
            ->map(function($staff) use ($startDate, $endDate) {
                $revenue = $staff->bookings()
                    ->whereBetween('start_time', [$startDate, $endDate])
                    ->whereHas('status', function($q) {
                        $q->where('slug', 'completed');
                    })
                    ->sum('price');

                $staff->total_revenue = $revenue;
                $staff->completion_rate = $staff->total_bookings > 0
                    ? ($staff->completed_bookings / $staff->total_bookings) * 100
                    : 0;

                return $staff;
            });
    }

    public function getTopPerformers(int $limit = 10, string $metric = 'bookings', string $startDate = null, string $endDate = null): Collection
    {
        $startDate = $startDate ? Carbon::parse($startDate) : now()->startOfMonth();
        $endDate = $endDate ? Carbon::parse($endDate) : now()->endOfMonth();

        $query = Staff::with(['user']);

        switch ($metric) {
            case 'revenue':
                $query->select('staff.*')
                    ->selectSub(function($subQuery) use ($startDate, $endDate) {
                        $subQuery->select(DB::raw('COALESCE(SUM(bookings.price), 0)'))
                            ->from('bookings')
                            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
                            ->whereColumn('bookings.staff_id', 'staff.id')
                            ->whereBetween('bookings.start_time', [$startDate, $endDate])
                            ->where('booking_statuses.slug', 'completed');
                    }, 'metric_value')
                    ->orderBy('metric_value', 'desc');
                break;

            case 'bookings':
            default:
                $query->withCount(['bookings as metric_value' => function($q) use ($startDate, $endDate) {
                    $q->whereBetween('start_time', [$startDate, $endDate])
                      ->whereHas('status', function($subQ) {
                          $subQ->where('slug', 'completed');
                      });
                }])
                ->orderBy('metric_value', 'desc');
                break;
        }

        return $query->active()->limit($limit)->get();
    }

    public function getAvailabilityForDate(string $date, int $serviceId = null): Collection
    {
        $carbonDate = Carbon::parse($date);
        $dayOfWeek = $carbonDate->dayOfWeek;

        $query = Staff::with(['user', 'schedules', 'bookings' => function($q) use ($date) {
            $q->whereDate('start_time', $date)
              ->whereHas('status', function($subQ) {
                  $subQ->where('is_final', false);
              });
        }]);

        if ($serviceId) {
            $query->availableForService($serviceId);
        }

        return $query->whereHas('schedules', function($q) use ($dayOfWeek) {
            $q->where('type', 'regular')
              ->where('day_of_week', $dayOfWeek)
              ->where('is_available', true);
        })
        ->active()
        ->get()
        ->map(function($staff) use ($carbonDate) {
            $schedule = $staff->getScheduleForDate($carbonDate);
            $staff->working_hours = $schedule ? [
                'start_time' => $schedule->start_time,
                'end_time' => $schedule->end_time
            ] : null;

            $staff->current_bookings = $staff->bookings->count();
            $staff->is_available = $schedule && $schedule->is_available;

            return $staff;
        });
    }

    public function getUtilizationData(int $staffId, string $startDate, string $endDate): array
    {
        $staff = Staff::findOrFail($staffId);
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        // Calculate working hours for the period
        $workingDays = $this->getWorkingDaysBetween($start, $end);
        $dailyWorkingHours = 8; // Average working hours per day
        $totalWorkingHours = $workingDays * $dailyWorkingHours;

        // Get actual booking hours
        $bookingMinutes = $staff->bookings()
            ->whereBetween('start_time', [$start, $end])
            ->whereHas('status', function($q) {
                $q->whereIn('slug', ['confirmed', 'completed']);
            })
            ->sum('duration');

        $bookingHours = $bookingMinutes / 60;
        $utilizationRate = $totalWorkingHours > 0 ? ($bookingHours / $totalWorkingHours) * 100 : 0;

        return [
            'staff_name' => $staff->getDisplayName(),
            'period_days' => $workingDays,
            'total_working_hours' => $totalWorkingHours,
            'booking_hours' => round($bookingHours, 2),
            'utilization_rate' => round($utilizationRate, 1),
            'idle_hours' => max(0, $totalWorkingHours - $bookingHours),
            'average_daily_bookings' => $workingDays > 0 ? $staff->bookings()
                ->whereBetween('start_time', [$start, $end])
                ->count() / $workingDays : 0
        ];
    }

    public function getRevenueData(int $staffId, string $startDate, string $endDate): array
    {
        $staff = Staff::findOrFail($staffId);
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        $revenueData = DB::table('bookings')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('bookings.staff_id', $staffId)
            ->where('booking_statuses.slug', 'completed')
            ->whereBetween('bookings.start_time', [$start, $end])
            ->select(
                DB::raw('DATE(start_time) as date'),
                DB::raw('SUM(price) as daily_revenue'),
                DB::raw('COUNT(*) as booking_count')
            )
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $totalRevenue = $revenueData->sum('daily_revenue');
        $totalBookings = $revenueData->sum('booking_count');
        $commissionRate = $staff->commission_rate / 100;
        $totalCommission = $totalRevenue * $commissionRate;

        return [
            'staff_name' => $staff->getDisplayName(),
            'daily_revenue' => $revenueData,
            'total_revenue' => $totalRevenue,
            'total_bookings' => $totalBookings,
            'commission_rate' => $staff->commission_rate,
            'total_commission' => $totalCommission,
            'average_booking_value' => $totalBookings > 0 ? $totalRevenue / $totalBookings : 0,
            'average_daily_revenue' => $revenueData->count() > 0 ? $totalRevenue / $revenueData->count() : 0
        ];
    }

    public function getWithBookingStats(string $startDate = null, string $endDate = null): Collection
    {
        $startDate = $startDate ? Carbon::parse($startDate) : now()->startOfMonth();
        $endDate = $endDate ? Carbon::parse($endDate) : now()->endOfMonth();

        return Staff::with(['user'])
            ->withCount([
                'bookings as total_bookings' => function($q) use ($startDate, $endDate) {
                    $q->whereBetween('start_time', [$startDate, $endDate]);
                },
                'bookings as completed_bookings' => function($q) use ($startDate, $endDate) {
                    $q->whereBetween('start_time', [$startDate, $endDate])
                      ->whereHas('status', function($subQ) {
                          $subQ->where('slug', 'completed');
                      });
                },
                'bookings as cancelled_bookings' => function($q) use ($startDate, $endDate) {
                    $q->whereBetween('start_time', [$startDate, $endDate])
                      ->whereHas('status', function($subQ) {
                          $subQ->where('slug', 'cancelled');
                      });
                }
            ])
            ->active()
            ->get();
    }

    public function getBySpecialty(string $specialty, array $relations = []): Collection
    {
        return Staff::with($relations)
            ->whereJsonContains('specialties', $specialty)
            ->active()
            ->get();
    }

    public function getWithUpcomingBookings(int $hours = 24): Collection
    {
        $until = now()->addHours($hours);

        return Staff::with(['user', 'bookings' => function($q) use ($until) {
            $q->whereBetween('start_time', [now(), $until])
              ->whereHas('status', function($subQ) {
                  $subQ->where('is_final', false);
              })
              ->orderBy('start_time');
        }])
        ->whereHas('bookings', function($q) use ($until) {
            $q->whereBetween('start_time', [now(), $until])
              ->whereHas('status', function($subQ) {
                  $subQ->where('is_final', false);
              });
        })
        ->active()
        ->get();
    }

    public function getWorkingToday(): Collection
    {
        $today = now();
        $dayOfWeek = $today->dayOfWeek;
        $currentTime = $today->format('H:i:s');

        return Staff::with(['user'])
            ->whereHas('schedules', function($q) use ($dayOfWeek, $currentTime) {
                $q->where('type', 'regular')
                  ->where('day_of_week', $dayOfWeek)
                  ->where('is_available', true)
                  ->where('start_time', '<=', $currentTime)
                  ->where('end_time', '>=', $currentTime);
            })
            ->active()
            ->get();
    }

    public function getSchedulesForDateRange(string $startDate, string $endDate): Collection
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        return Staff::with(['user', 'schedules' => function($q) use ($start, $end) {
            $q->where(function($query) use ($start, $end) {
                // Regular schedules
                $query->where('type', 'regular')
                      ->where('is_available', true);
            })
            ->orWhere(function($query) use ($start, $end) {
                // Exception schedules within date range
                $query->where('type', 'exception')
                      ->whereBetween('specific_date', [$start->format('Y-m-d'), $end->format('Y-m-d')]);
            });
        }])
        ->active()
        ->get();
    }

    public function getCapacityAnalysis(int $staffId, string $startDate, string $endDate): array
    {
        $utilizationData = $this->getUtilizationData($staffId, $startDate, $endDate);
        $revenueData = $this->getRevenueData($staffId, $startDate, $endDate);

        $staff = Staff::with(['services'])->findOrFail($staffId);
        $averageServiceDuration = $staff->services->avg('duration') ?? 60;
        $maxDailyBookings = $staff->max_bookings_per_day ?? floor((8 * 60) / $averageServiceDuration);

        return [
            'staff_info' => [
                'name' => $staff->getDisplayName(),
                'title' => $staff->title,
                'max_bookings_per_day' => $maxDailyBookings
            ],
            'utilization' => $utilizationData,
            'revenue' => $revenueData,
            'capacity_score' => $this->calculateCapacityScore($utilizationData, $revenueData),
            'recommendations' => $this->generateCapacityRecommendations($utilizationData, $revenueData)
        ];
    }

    public function getCustomerSatisfactionData(int $staffId, string $startDate = null, string $endDate = null): array
    {
        $staff = Staff::findOrFail($staffId);

        // This would integrate with a rating/review system
        // For now, return placeholder data
        return [
            'staff_name' => $staff->getDisplayName(),
            'average_rating' => 4.5,
            'total_reviews' => 45,
            'satisfaction_score' => 85,
            'repeat_customer_rate' => 65,
            'recommendation_rate' => 78
        ];
    }

    public function bulkUpdateStatus(array $staffIds, bool $isActive): int
    {
        return Staff::whereIn('id', $staffIds)->update(['is_active' => $isActive]);
    }

    public function getWithCertifications(): Collection
    {
        return Staff::with(['user'])
            ->where('certifications', '!=', '[]')
            ->where('certifications', '!=', null)
            ->active()
            ->get()
            ->map(function($staff) {
                $staff->certification_count = count($staff->certifications ?? []);
                return $staff;
            });
    }

    public function getCommissionData(int $staffId, string $startDate, string $endDate): array
    {
        $revenueData = $this->getRevenueData($staffId, $startDate, $endDate);
        $staff = Staff::findOrFail($staffId);

        $commissionBreakdown = DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('bookings.staff_id', $staffId)
            ->where('booking_statuses.slug', 'completed')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->select(
                'services.name as service_name',
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('SUM(bookings.price) as service_revenue'),
                DB::raw('SUM(bookings.price * ' . ($staff->commission_rate / 100) . ') as service_commission')
            )
            ->groupBy('services.id', 'services.name')
            ->orderBy('service_revenue', 'desc')
            ->get();

        return [
            'staff_name' => $staff->getDisplayName(),
            'commission_rate' => $staff->commission_rate,
            'total_revenue' => $revenueData['total_revenue'],
            'total_commission' => $revenueData['total_commission'],
            'service_breakdown' => $commissionBreakdown,
            'hourly_rate' => $staff->hourly_rate,
            'estimated_hourly_earnings' => $this->calculateHourlyEarnings($staff, $revenueData)
        ];
    }

    public function existsAndActive(int $id): bool
    {
        return Staff::where('id', $id)->active()->exists();
    }

    public function getWorkloadDistribution(string $startDate, string $endDate): Collection
    {
        return Staff::with(['user'])
            ->withCount(['bookings as workload' => function($q) use ($startDate, $endDate) {
                $q->whereBetween('start_time', [$startDate, $endDate])
                  ->whereHas('status', function($subQ) {
                      $subQ->whereIn('slug', ['confirmed', 'completed']);
                  });
            }])
            ->active()
            ->orderBy('workload', 'desc')
            ->get()
            ->map(function($staff) {
                $staff->workload_percentage = $this->calculateWorkloadPercentage($staff->workload);
                return $staff;
            });
    }

    public function getWithCustomPricing(): Collection
    {
        return Staff::with(['user', 'services' => function($q) {
            $q->whereNotNull('staff_service.custom_price')
              ->orWhereNotNull('staff_service.custom_duration');
        }])
        ->whereHas('services', function($q) {
            $q->whereNotNull('staff_service.custom_price')
              ->orWhereNotNull('staff_service.custom_duration');
        })
        ->active()
        ->get();
    }

    public function getEfficiencyMetrics(int $staffId, string $period = 'month'): array
    {
        $startDate = match($period) {
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            'quarter' => now()->startOfQuarter(),
            'year' => now()->startOfYear(),
            default => now()->startOfMonth()
        };

        $endDate = match($period) {
            'week' => now()->endOfWeek(),
            'month' => now()->endOfMonth(),
            'quarter' => now()->endOfQuarter(),
            'year' => now()->endOfYear(),
            default => now()->endOfMonth()
        };

        $utilizationData = $this->getUtilizationData($staffId, $startDate->format('Y-m-d'), $endDate->format('Y-m-d'));
        $revenueData = $this->getRevenueData($staffId, $startDate->format('Y-m-d'), $endDate->format('Y-m-d'));

        $staff = Staff::findOrFail($staffId);
        $bookingStats = $staff->bookings()
            ->whereBetween('start_time', [$startDate, $endDate])
            ->selectRaw('
                COUNT(*) as total_bookings,
                COUNT(CASE WHEN booking_status_id = (SELECT id FROM booking_statuses WHERE slug = "completed") THEN 1 END) as completed_bookings,
                COUNT(CASE WHEN booking_status_id = (SELECT id FROM booking_statuses WHERE slug = "cancelled") THEN 1 END) as cancelled_bookings,
                AVG(duration) as average_service_time
            ')
            ->first();

        return [
            'period' => $period,
            'staff_name' => $staff->getDisplayName(),
            'utilization_rate' => $utilizationData['utilization_rate'],
            'completion_rate' => $bookingStats->total_bookings > 0
                ? ($bookingStats->completed_bookings / $bookingStats->total_bookings) * 100
                : 0,
            'cancellation_rate' => $bookingStats->total_bookings > 0
                ? ($bookingStats->cancelled_bookings / $bookingStats->total_bookings) * 100
                : 0,
            'revenue_per_hour' => $utilizationData['booking_hours'] > 0
                ? $revenueData['total_revenue'] / $utilizationData['booking_hours']
                : 0,
            'bookings_per_day' => $utilizationData['period_days'] > 0
                ? $bookingStats->total_bookings / $utilizationData['period_days']
                : 0,
            'average_service_time' => $bookingStats->average_service_time ?? 0,
            'efficiency_score' => $this->calculateEfficiencyScore($utilizationData, $revenueData, $bookingStats)
        ];
    }

    private function getWorkingDaysBetween(Carbon $startDate, Carbon $endDate): int
    {
        $days = 0;
        $current = $startDate->copy();

        while ($current <= $endDate) {
            if ($current->dayOfWeek >= 1 && $current->dayOfWeek <= 6) {
                $days++;
            }
            $current->addDay();
        }

        return $days;
    }

    private function calculateCapacityScore(array $utilizationData, array $revenueData): float
    {
        $utilizationScore = min($utilizationData['utilization_rate'], 100);
        $revenueScore = min(($revenueData['total_revenue'] / 3000) * 100, 100); // $3000 target
        $bookingScore = min(($revenueData['total_bookings'] / 30) * 100, 100); // 30 bookings target

        return ($utilizationScore * 0.4 + $revenueScore * 0.4 + $bookingScore * 0.2);
    }

    private function generateCapacityRecommendations(array $utilizationData, array $revenueData): array
    {
        $recommendations = [];

        if ($utilizationData['utilization_rate'] < 60) {
            $recommendations[] = 'Consider increasing booking availability or marketing efforts';
        }

        if ($utilizationData['utilization_rate'] > 90) {
            $recommendations[] = 'High utilization - consider hiring additional staff or extending hours';
        }

        if ($revenueData['average_booking_value'] < 50) {
            $recommendations[] = 'Focus on upselling or higher-value services';
        }

        return $recommendations;
    }

    private function calculateHourlyEarnings(Staff $staff, array $revenueData): float
    {
        $baseHourlyRate = $staff->hourly_rate ?? 0;
        $commissionPerHour = $revenueData['total_revenue'] > 0 && $revenueData['total_bookings'] > 0
            ? ($revenueData['total_commission'] / ($revenueData['total_bookings'] * 1.5)) // Assuming 1.5 hours per booking average
            : 0;

        return $baseHourlyRate + $commissionPerHour;
    }

    private function calculateWorkloadPercentage(int $workload): float
    {
        $maxWorkload = 40; // Maximum expected bookings per period
        return min(($workload / $maxWorkload) * 100, 100);
    }

    private function calculateEfficiencyScore(array $utilizationData, array $revenueData, $bookingStats): float
    {
        $utilizationScore = min($utilizationData['utilization_rate'] / 100, 1);
        $completionScore = $bookingStats->total_bookings > 0
            ? $bookingStats->completed_bookings / $bookingStats->total_bookings
            : 0;
        $revenueScore = min($revenueData['total_revenue'] / 5000, 1); // $5000 target

        return ($utilizationScore * 0.4 + $completionScore * 0.3 + $revenueScore * 0.3) * 100;
    }
}
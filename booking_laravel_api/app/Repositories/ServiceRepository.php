<?php

namespace App\Repositories;

use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Models\V1\Service\Service;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ServiceRepository implements ServiceRepositoryInterface
{
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Service::query();

        // Apply relations
        if (!empty($relations)) {
            $query->with($relations);
        }

        // Apply filters
        if (isset($filters['search'])) {
            $query->search($filters['search']);
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        if (isset($filters['category_id'])) {
            $query->byCategory($filters['category_id']);
        }

        if (isset($filters['requires_consultation'])) {
            $query->where('requires_consultation', $filters['requires_consultation']);
        }

        if (isset($filters['min_price'])) {
            $query->byPriceRange($filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->byPriceRange(null, $filters['max_price']);
        }

        if (isset($filters['min_duration'])) {
            $query->byDuration($filters['min_duration']);
        }

        if (isset($filters['max_duration'])) {
            $query->byDuration(null, $filters['max_duration']);
        }

        if (isset($filters['staff_id'])) {
            $query->whereHas('staff', function($q) use ($filters) {
                $q->where('staff_id', $filters['staff_id']);
            });
        }

        if (isset($filters['location_id'])) {
            $query->whereHas('staff.locations', function($q) use ($filters) {
                $q->where('location_id', $filters['location_id']);
            });
        }

        return $query->orderBySortOrder()->paginate($perPage);
    }

    public function find(int $id): ?Service
    {
        return Service::find($id);
    }

    public function findWithRelations(int $id, array $relations = []): ?Service
    {
        return Service::with($relations)->find($id);
    }

    public function create(array $data): Service
    {
        return Service::create($data);
    }

    public function update(int $id, array $data): Service
    {
        $service = Service::findOrFail($id);
        $service->update($data);
        return $service->fresh();
    }

    public function delete(int $id): bool
    {
        return Service::destroy($id) > 0;
    }

    public function getActive(array $relations = []): Collection
    {
        return Service::with($relations)->active()->orderBySortOrder()->get();
    }

    public function getByCategory(int $categoryId, array $relations = []): Collection
    {
        return Service::with($relations)->byCategory($categoryId)->active()->orderBySortOrder()->get();
    }

    public function getByPriceRange(float $minPrice = null, float $maxPrice = null, array $relations = []): Collection
    {
        return Service::with($relations)
            ->byPriceRange($minPrice, $maxPrice)
            ->active()
            ->orderBy('price')
            ->get();
    }

    public function getByDurationRange(int $minDuration = null, int $maxDuration = null, array $relations = []): Collection
    {
        return Service::with($relations)
            ->byDuration($minDuration, $maxDuration)
            ->active()
            ->orderBy('duration')
            ->get();
    }

    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        return Service::with($relations)
            ->search($term)
            ->active()
            ->orderBySortOrder()
            ->paginate($perPage);
    }

    public function getRequiringConsultation(array $relations = []): Collection
    {
        return Service::with($relations)
            ->requiresConsultation()
            ->active()
            ->orderBySortOrder()
            ->get();
    }

    public function getByStaff(int $staffId, array $relations = []): Collection
    {
        return Service::with($relations)
            ->whereHas('staff', function($q) use ($staffId) {
                $q->where('staff_id', $staffId);
            })
            ->active()
            ->orderBySortOrder()
            ->get();
    }

    public function getByLocation(int $locationId, array $relations = []): Collection
    {
        return Service::with($relations)
            ->whereHas('staff.locations', function($q) use ($locationId) {
                $q->where('location_id', $locationId);
            })
            ->active()
            ->orderBySortOrder()
            ->get();
    }


    public function getPopularServices(int $limit = 10, string $startDate = null, string $endDate = null): Collection
    {
        $query = Service::withCount(['bookings' => function($q) use ($startDate, $endDate) {
            if ($startDate && $endDate) {
                $q->whereBetween('start_time', [$startDate, $endDate]);
            }
            $q->whereHas('status', function($subQ) {
                $subQ->where('slug', 'completed');
            });
        }])
        ->active()
        ->orderBy('bookings_count', 'desc')
        ->limit($limit);

        return $query->get();
    }

    public function getOrderedByPopularity(array $relations = []): Collection
    {
        return Service::with($relations)
            ->orderByPopularity()
            ->active()
            ->get();
    }

    public function getWithBookingStats(string $startDate = null, string $endDate = null): Collection
    {
        $startDate = $startDate ? Carbon::parse($startDate) : now()->startOfMonth();
        $endDate = $endDate ? Carbon::parse($endDate) : now()->endOfMonth();

        return Service::with(['serviceCategory'])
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
            ->map(function($service) use ($startDate, $endDate) {
                $revenue = $service->bookings()
                    ->whereBetween('start_time', [$startDate, $endDate])
                    ->whereHas('status', function($q) {
                        $q->where('slug', 'completed');
                    })
                    ->sum('price');

                $service->total_revenue = $revenue;
                $service->average_price = $service->completed_bookings > 0
                    ? $revenue / $service->completed_bookings
                    : 0;

                return $service;
            });
    }

    public function getRevenueData(int $serviceId, string $startDate, string $endDate): array
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        $revenueData = DB::table('bookings')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('bookings.service_id', $serviceId)
            ->where('booking_statuses.slug', 'completed')
            ->whereBetween('bookings.start_time', [$start, $end])
            ->select(
                DB::raw('DATE(start_time) as date'),
                DB::raw('SUM(price) as daily_revenue'),
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('AVG(price) as average_price')
            )
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $totalRevenue = $revenueData->sum('daily_revenue');
        $totalBookings = $revenueData->sum('booking_count');

        return [
            'daily_revenue' => $revenueData,
            'total_revenue' => $totalRevenue,
            'total_bookings' => $totalBookings,
            'average_daily_revenue' => $revenueData->count() > 0 ? $totalRevenue / $revenueData->count() : 0,
            'average_booking_price' => $totalBookings > 0 ? $totalRevenue / $totalBookings : 0
        ];
    }

    public function getWithStaffCount(): Collection
    {
        return Service::withCount(['staff' => function($q) {
            $q->where('is_active', true);
        }])
        ->active()
        ->orderBySortOrder()
        ->get();
    }

    public function getWithPrerequisites(): Collection
    {
        return Service::where('prerequisites', '!=', '[]')
            ->where('prerequisites', '!=', null)
            ->active()
            ->with(['serviceCategory'])
            ->get()
            ->map(function($service) {
                $prerequisiteServices = Service::whereIn('id', $service->prerequisites ?? [])
                    ->pluck('name', 'id');
                $service->prerequisite_names = $prerequisiteServices;
                return $service;
            });
    }

    public function getCompatibleServices(int $serviceId): Collection
    {
        $service = Service::find($serviceId);
        if (!$service) {
            return collect();
        }

        // Get services in the same category
        return Service::where('id', '!=', $serviceId)
            ->where('service_category_id', $service->service_category_id)
            ->where('duration', '<=', 120) // Services that can be combined (max 2 hours)
            ->active()
            ->orderBySortOrder()
            ->get();
    }

    public function getPerformanceMetrics(int $serviceId, string $period = 'month'): array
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

        $service = Service::findOrFail($serviceId);

        $stats = [
            'total_bookings' => $service->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->count(),

            'completed_bookings' => $service->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'completed');
                })
                ->count(),

            'cancelled_bookings' => $service->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'cancelled');
                })
                ->count(),

            'total_revenue' => $service->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'completed');
                })
                ->sum('price'),

            'unique_customers' => $service->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->distinct('customer_id')
                ->count(),

            'staff_providing_count' => $service->staff()->active()->count(),

            'average_rating' => $service->getAverageRating(),
        ];

        $stats['completion_rate'] = $stats['total_bookings'] > 0
            ? ($stats['completed_bookings'] / $stats['total_bookings']) * 100
            : 0;

        $stats['cancellation_rate'] = $stats['total_bookings'] > 0
            ? ($stats['cancelled_bookings'] / $stats['total_bookings']) * 100
            : 0;

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'metrics' => $stats,
            'performance_score' => $this->calculatePerformanceScore($stats)
        ];
    }

    public function getByBusinessType(string $businessType): Collection
    {
        // This would be based on business logic or configuration
        // For now, return all active services
        return $this->getActive(['serviceCategory']);
    }

    public function getWithCustomPricing(int $staffId): Collection
    {
        return Service::whereHas('staff', function($q) use ($staffId) {
            $q->where('staff_id', $staffId)
              ->whereNotNull('staff_service.custom_price');
        })
        ->with(['staff' => function($q) use ($staffId) {
            $q->where('staff_id', $staffId);
        }])
        ->active()
        ->get()
        ->map(function($service) use ($staffId) {
            $staffService = $service->staff->first();
            $service->custom_price = $staffService?->pivot->custom_price;
            $service->custom_duration = $staffService?->pivot->custom_duration;
            return $service;
        });
    }

    public function bulkUpdateStatus(array $serviceIds, bool $isActive): int
    {
        return Service::whereIn('id', $serviceIds)->update(['is_active' => $isActive]);
    }

    public function getUtilizationData(int $serviceId, string $startDate, string $endDate): array
    {
        $service = Service::findOrFail($serviceId);
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        $staffCount = $service->staff()->active()->count();
        $serviceDuration = $service->duration;

        // Calculate theoretical capacity (8 hours per day per staff member)
        $workingDays = $this->getWorkingDaysBetween($start, $end);
        $dailyHours = 8;
        $slotsPerDay = floor(($dailyHours * 60) / $serviceDuration);
        $theoreticalCapacity = $staffCount * $slotsPerDay * $workingDays;

        $actualBookings = $service->bookings()
            ->whereBetween('start_time', [$start, $end])
            ->whereHas('status', function($q) {
                $q->whereIn('slug', ['confirmed', 'completed']);
            })
            ->count();

        $utilizationRate = $theoreticalCapacity > 0 ? ($actualBookings / $theoreticalCapacity) * 100 : 0;

        return [
            'theoretical_capacity' => $theoreticalCapacity,
            'actual_bookings' => $actualBookings,
            'utilization_rate' => round($utilizationRate, 1),
            'available_capacity' => $theoreticalCapacity - $actualBookings,
            'staff_count' => $staffCount,
            'working_days' => $workingDays,
            'slots_per_day_per_staff' => $slotsPerDay
        ];
    }

    public function getRecommendedForCustomer(int $customerId, int $limit = 5): Collection
    {
        // Get services the customer has booked before
        $previousServices = DB::table('bookings')
            ->where('customer_id', $customerId)
            ->whereHas('status', function($q) {
                $q->where('slug', 'completed');
            })
            ->pluck('service_id')
            ->unique();

        if ($previousServices->isEmpty()) {
            // New customer - return popular services
            return $this->getPopularServices($limit);
        }

        // Get services in the same categories as previously booked
        $categoryIds = Service::whereIn('id', $previousServices)
            ->pluck('service_category_id')
            ->unique();

        return Service::whereIn('service_category_id', $categoryIds)
            ->whereNotIn('id', $previousServices)
            ->active()
            ->orderByPopularity()
            ->limit($limit)
            ->get();
    }

    public function getAvailabilitySummary(int $serviceId, string $date): array
    {
        $service = Service::with(['staff.schedules'])->findOrFail($serviceId);
        $carbonDate = Carbon::parse($date);

        $availableStaff = $service->staff()
            ->active()
            ->whereHas('schedules', function($q) use ($carbonDate) {
                $q->where('type', 'regular')
                  ->where('day_of_week', $carbonDate->dayOfWeek)
                  ->where('is_available', true);
            })
            ->count();

        $totalSlots = 0;
        $bookedSlots = 0;

        foreach ($service->staff as $staff) {
            $schedule = $staff->getScheduleForDate($carbonDate);
            if ($schedule && $schedule->is_available) {
                $workingMinutes = Carbon::parse($schedule->end_time)->diffInMinutes(Carbon::parse($schedule->start_time));
                $staffSlots = floor($workingMinutes / $service->duration);
                $totalSlots += $staffSlots;

                $staffBookings = $staff->bookings()
                    ->where('service_id', $serviceId)
                    ->whereDate('start_time', $date)
                    ->whereHas('status', function($q) {
                        $q->where('is_final', false);
                    })
                    ->count();

                $bookedSlots += $staffBookings;
            }
        }

        return [
            'service_name' => $service->name,
            'date' => $date,
            'available_staff' => $availableStaff,
            'total_staff' => $service->staff()->active()->count(),
            'total_slots' => $totalSlots,
            'booked_slots' => $bookedSlots,
            'available_slots' => max(0, $totalSlots - $bookedSlots),
            'utilization_rate' => $totalSlots > 0 ? round(($bookedSlots / $totalSlots) * 100, 1) : 0
        ];
    }

    public function existsAndActive(int $id): bool
    {
        return Service::where('id', $id)->active()->exists();
    }

    public function getTrendsData(string $startDate, string $endDate, string $groupBy = 'day'): Collection
    {
        $dateFormat = match ($groupBy) {
            'hour' => '%Y-%m-%d %H:00:00',
            'day' => '%Y-%m-%d',
            'week' => '%Y-%u',
            'month' => '%Y-%m',
            'year' => '%Y',
            default => '%Y-%m-%d'
        };

        return DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('services.is_active', true)
            ->select(
                'services.name as service_name',
                'services.id as service_id',
                DB::raw("DATE_FORMAT(bookings.start_time, '{$dateFormat}') as period"),
                DB::raw('COUNT(*) as total_bookings'),
                DB::raw('COUNT(CASE WHEN booking_statuses.slug = "completed" THEN 1 END) as completed_bookings'),
                DB::raw('SUM(CASE WHEN booking_statuses.slug = "completed" THEN bookings.price ELSE 0 END) as revenue')
            )
            ->groupBy('services.id', 'services.name', 'period')
            ->orderBy('period')
            ->orderBy('total_bookings', 'desc')
            ->get();
    }

    private function calculatePerformanceScore(array $stats): float
    {
        $bookingScore = min(($stats['total_bookings'] / 50) * 100, 100); // Max 100 for 50+ bookings
        $revenueScore = min(($stats['total_revenue'] / 5000) * 100, 100); // Max 100 for $5,000+ revenue
        $completionRate = $stats['completion_rate'];
        $customerScore = min(($stats['unique_customers'] / 25) * 100, 100); // Max 100 for 25+ customers

        return ($bookingScore * 0.3 + $revenueScore * 0.3 + $completionRate * 0.2 + $customerScore * 0.2);
    }

    private function getWorkingDaysBetween(Carbon $startDate, Carbon $endDate): int
    {
        $days = 0;
        $current = $startDate->copy();

        while ($current <= $endDate) {
            // Assuming Monday-Saturday are working days
            if ($current->dayOfWeek >= 1 && $current->dayOfWeek <= 6) {
                $days++;
            }
            $current->addDay();
        }

        return $days;
    }
}
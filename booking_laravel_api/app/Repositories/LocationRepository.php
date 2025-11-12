<?php

namespace App\Repositories;

use App\Repositories\Interfaces\LocationRepositoryInterface;
use App\Models\V1\Location\Location;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class LocationRepository implements LocationRepositoryInterface
{
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Location::query();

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

        if (isset($filters['city'])) {
            $query->byCity($filters['city']);
        }

        if (isset($filters['state'])) {
            $query->byState($filters['state']);
        }

        if (isset($filters['has_coordinates'])) {
            if ($filters['has_coordinates']) {
                $query->whereNotNull(['latitude', 'longitude']);
            } else {
                $query->where(function($q) {
                    $q->whereNull('latitude')->orWhereNull('longitude');
                });
            }
        }

        if (isset($filters['amenity'])) {
            $query->whereJsonContains('amenities', $filters['amenity']);
        }

        if (isset($filters['min_capacity'])) {
            $query->where('max_capacity', '>=', $filters['min_capacity']);
        }

        if (isset($filters['near_coordinates']) && is_array($filters['near_coordinates'])) {
            $lat = $filters['near_coordinates']['latitude'];
            $lng = $filters['near_coordinates']['longitude'];
            $radius = $filters['near_coordinates']['radius'] ?? 50;
            $query->nearCoordinates($lat, $lng, $radius);
        }

        return $query->orderBy('name')->paginate($perPage);
    }

    public function find(int $id): ?Location
    {
        return Location::find($id);
    }

    public function findWithRelations(int $id, array $relations = []): ?Location
    {
        return Location::with($relations)->find($id);
    }

    public function create(array $data): Location
    {
        return Location::create($data);
    }

    public function update(int $id, array $data): Location
    {
        $location = Location::findOrFail($id);
        $location->update($data);
        return $location->fresh();
    }

    public function delete(int $id): bool
    {
        return Location::destroy($id) > 0;
    }

    public function getActive(array $relations = []): Collection
    {
        return Location::with($relations)->active()->orderBy('name')->get();
    }

    public function getByCity(string $city, array $relations = []): Collection
    {
        return Location::with($relations)->byCity($city)->active()->orderBy('name')->get();
    }

    public function getByState(string $state, array $relations = []): Collection
    {
        return Location::with($relations)->byState($state)->active()->orderBy('name')->get();
    }

    public function findNearCoordinates(float $latitude, float $longitude, int $radiusKm = 50, array $relations = []): Collection
    {
        return Location::with($relations)
            ->nearCoordinates($latitude, $longitude, $radiusKm)
            ->active()
            ->get()
            ->map(function($location) use ($latitude, $longitude) {
                $location->distance = $location->getDistanceFrom($latitude, $longitude);
                return $location;
            })
            ->sortBy('distance');
    }

    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        return Location::with($relations)
            ->search($term)
            ->active()
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function getWithAvailableStaffForService(int $serviceId, array $relations = []): Collection
    {
        return Location::with($relations)
            ->whereHas('staff.services', function($q) use ($serviceId) {
                $q->where('service_id', $serviceId);
            })
            ->whereHas('staff', function($q) {
                $q->where('is_active', true);
            })
            ->active()
            ->orderBy('name')
            ->get();
    }

    public function getLocationStats(int $locationId, string $startDate = null, string $endDate = null): array
    {
        $startDate = $startDate ? Carbon::parse($startDate) : now()->startOfMonth();
        $endDate = $endDate ? Carbon::parse($endDate) : now()->endOfMonth();

        $location = Location::findOrFail($locationId);

        $stats = [
            'total_bookings' => $location->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->count(),

            'confirmed_bookings' => $location->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'confirmed');
                })
                ->count(),

            'completed_bookings' => $location->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'completed');
                })
                ->count(),

            'cancelled_bookings' => $location->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'cancelled');
                })
                ->count(),

            'total_revenue' => $location->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'completed');
                })
                ->sum('price'),

            'average_booking_value' => $location->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->whereHas('status', function($q) {
                    $q->where('slug', 'completed');
                })
                ->avg('price') ?? 0,

            'unique_customers' => $location->bookings()
                ->whereBetween('start_time', [$startDate, $endDate])
                ->distinct('customer_id')
                ->count(),

            'staff_count' => $location->staff()->active()->count(),

            'capacity_utilization' => $this->calculateCapacityUtilization($location, $startDate, $endDate)
        ];

        return $stats;
    }

    public function getWithCapacityInfo(array $relations = []): Collection
    {
        return Location::with($relations)
            ->select(['*'])
            ->selectRaw('(SELECT COUNT(*) FROM bookings WHERE location_id = locations.id AND DATE(start_time) = CURDATE() AND booking_status_id NOT IN (SELECT id FROM booking_statuses WHERE is_final = true)) as current_bookings')
            ->active()
            ->get()
            ->map(function($location) {
                $location->available_capacity = $location->max_capacity ? max(0, $location->max_capacity - $location->current_bookings) : null;
                $location->utilization_percentage = $location->max_capacity && $location->max_capacity > 0
                    ? round(($location->current_bookings / $location->max_capacity) * 100, 1)
                    : 0;
                return $location;
            });
    }

    public function getUtilizationData(int $locationId, string $startDate, string $endDate): array
    {
        $location = Location::findOrFail($locationId);
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        $dailyUtilization = DB::table('bookings')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('bookings.location_id', $locationId)
            ->whereBetween('bookings.start_time', [$start, $end])
            ->whereIn('booking_statuses.slug', ['confirmed', 'completed'])
            ->select(
                DB::raw('DATE(start_time) as date'),
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('SUM(duration) as total_minutes')
            )
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $maxDailyCapacity = $location->max_capacity ?? ($location->staff()->active()->count() * 8); // 8 slots per staff per day

        return [
            'daily_utilization' => $dailyUtilization->map(function($day) use ($maxDailyCapacity) {
                return [
                    'date' => $day->date,
                    'booking_count' => $day->booking_count,
                    'total_minutes' => $day->total_minutes,
                    'utilization_percentage' => $maxDailyCapacity > 0 ? round(($day->booking_count / $maxDailyCapacity) * 100, 1) : 0
                ];
            }),
            'average_utilization' => $dailyUtilization->avg(function($day) use ($maxDailyCapacity) {
                return $maxDailyCapacity > 0 ? ($day->booking_count / $maxDailyCapacity) * 100 : 0;
            }),
            'peak_utilization' => $dailyUtilization->max(function($day) use ($maxDailyCapacity) {
                return $maxDailyCapacity > 0 ? ($day->booking_count / $maxDailyCapacity) * 100 : 0;
            }),
            'max_daily_capacity' => $maxDailyCapacity
        ];
    }

    public function getPopularLocations(int $limit = 10, string $startDate = null, string $endDate = null): Collection
    {
        $query = Location::withCount(['bookings' => function($q) use ($startDate, $endDate) {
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

    public function getWithWorkingHours(int $dayOfWeek = null): Collection
    {
        $dayOfWeek = $dayOfWeek ?? now()->dayOfWeek;

        return Location::with(['schedules' => function($q) use ($dayOfWeek) {
            $q->where('type', 'regular')
              ->where('day_of_week', $dayOfWeek)
              ->where('is_available', true);
        }])
        ->active()
        ->get()
        ->map(function($location) {
            $schedule = $location->schedules->first();
            $location->working_hours = $schedule ? [
                'start_time' => $schedule->start_time,
                'end_time' => $schedule->end_time,
                'is_open' => true
            ] : [
                'start_time' => null,
                'end_time' => null,
                'is_open' => false
            ];
            unset($location->schedules);
            return $location;
        });
    }

    public function getCurrentlyOpen(): Collection
    {
        $now = now();
        $dayOfWeek = $now->dayOfWeek;
        $currentTime = $now->format('H:i:s');

        return Location::whereHas('schedules', function($q) use ($dayOfWeek, $currentTime) {
            $q->where('type', 'regular')
              ->where('day_of_week', $dayOfWeek)
              ->where('is_available', true)
              ->where('start_time', '<=', $currentTime)
              ->where('end_time', '>=', $currentTime);
        })
        ->active()
        ->orderBy('name')
        ->get();
    }

    public function getByBusinessTypeCompatibility(string $businessType): Collection
    {
        // This would be based on business logic or configuration
        // For now, return all active locations
        return $this->getActive();
    }

    public function existsAndActive(int $id): bool
    {
        return Location::where('id', $id)->active()->exists();
    }

    public function getRevenueData(int $locationId, string $startDate, string $endDate): array
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        $revenueData = DB::table('bookings')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('bookings.location_id', $locationId)
            ->where('booking_statuses.slug', 'completed')
            ->whereBetween('bookings.start_time', [$start, $end])
            ->select(
                DB::raw('DATE(start_time) as date'),
                DB::raw('SUM(price) as daily_revenue'),
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('AVG(price) as average_booking_value')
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
            'average_booking_value' => $totalBookings > 0 ? $totalRevenue / $totalBookings : 0
        ];
    }

    public function getWithStaffCount(): Collection
    {
        return Location::withCount(['staff' => function($q) {
            $q->where('is_active', true);
        }])
        ->active()
        ->orderBy('name')
        ->get();
    }

    public function getWithServiceCount(): Collection
    {
        return Location::withCount(['staff.services'])
            ->with(['staff.services' => function($q) {
                $q->where('is_active', true)->distinct();
            }])
            ->active()
            ->get()
            ->map(function($location) {
                $uniqueServices = collect();
                foreach($location->staff as $staff) {
                    foreach($staff->services as $service) {
                        if (!$uniqueServices->contains('id', $service->id)) {
                            $uniqueServices->push($service);
                        }
                    }
                }
                $location->unique_services_count = $uniqueServices->count();
                unset($location->staff);
                return $location;
            });
    }

    public function bulkUpdateStatus(array $locationIds, bool $isActive): int
    {
        return Location::whereIn('id', $locationIds)->update(['is_active' => $isActive]);
    }

    public function getByAmenity(string $amenity): Collection
    {
        return Location::whereJsonContains('amenities', $amenity)
            ->active()
            ->orderBy('name')
            ->get();
    }

    public function getPerformanceMetrics(int $locationId, string $period = 'month'): array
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

        $stats = $this->getLocationStats($locationId, $startDate->toDateString(), $endDate->toDateString());
        $utilization = $this->getUtilizationData($locationId, $startDate->toDateString(), $endDate->toDateString());
        $revenue = $this->getRevenueData($locationId, $startDate->toDateString(), $endDate->toDateString());

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'bookings' => $stats,
            'utilization' => $utilization,
            'revenue' => $revenue,
            'performance_score' => $this->calculatePerformanceScore($stats, $utilization)
        ];
    }

    private function calculateCapacityUtilization(Location $location, Carbon $startDate, Carbon $endDate): float
    {
        if (!$location->max_capacity) {
            return 0;
        }

        $totalDays = $startDate->diffInDays($endDate) + 1;
        $theoreticalCapacity = $location->max_capacity * $totalDays;

        $actualBookings = $location->bookings()
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->whereIn('slug', ['confirmed', 'completed']);
            })
            ->count();

        return $theoreticalCapacity > 0 ? ($actualBookings / $theoreticalCapacity) * 100 : 0;
    }

    private function calculatePerformanceScore(array $stats, array $utilization): float
    {
        $bookingScore = min(($stats['total_bookings'] / 100) * 100, 100); // Max 100 for 100+ bookings
        $revenueScore = min(($stats['total_revenue'] / 10000) * 100, 100); // Max 100 for $10,000+ revenue
        $utilizationScore = min($utilization['average_utilization'] ?? 0, 100);
        $completionRate = $stats['total_bookings'] > 0 ? ($stats['completed_bookings'] / $stats['total_bookings']) * 100 : 0;

        return ($bookingScore * 0.3 + $revenueScore * 0.3 + $utilizationScore * 0.2 + $completionRate * 0.2);
    }
}
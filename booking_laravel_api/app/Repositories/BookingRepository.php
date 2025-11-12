<?php

namespace App\Repositories;

use App\Repositories\Interfaces\BookingRepositoryInterface;
use App\Models\V1\Booking\Booking;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class BookingRepository implements BookingRepositoryInterface
{
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Booking::query();

        // Apply relations
        if (!empty($relations)) {
            $query->with($relations);
        }

        // Apply filters
        if (isset($filters['status'])) {
            $query->whereHas('status', function($q) use ($filters) {
                $q->where('slug', $filters['status']);
            });
        }

        if (isset($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        if (isset($filters['staff_id'])) {
            $query->where('staff_id', $filters['staff_id']);
        }

        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        if (isset($filters['service_id'])) {
            $query->where('service_id', $filters['service_id']);
        }

        if (isset($filters['start_date'])) {
            $query->whereDate('start_time', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('start_time', '<=', $filters['end_date']);
        }

        if (isset($filters['search'])) {
            $query->where(function($q) use ($filters) {
                $q->where('booking_number', 'like', "%{$filters['search']}%")
                  ->orWhereHas('customer', function($subQ) use ($filters) {
                      $subQ->where('name', 'like', "%{$filters['search']}%")
                           ->orWhere('email', 'like', "%{$filters['search']}%");
                  });
            });
        }

        return $query->orderBy('start_time', 'desc')->paginate($perPage);
    }

    public function find(int $id): ?Booking
    {
        return Booking::find($id);
    }

    public function findWithRelations(int $id, array $relations = []): ?Booking
    {
        return Booking::with($relations)->find($id);
    }

    public function create(array $data): Booking
    {
        return Booking::create($data);
    }

    public function update(int $id, array $data): Booking
    {
        $booking = Booking::findOrFail($id);
        $booking->update($data);
        return $booking->fresh();
    }

    public function delete(int $id): bool
    {
        return Booking::destroy($id) > 0;
    }

    public function getTodaysBookings(array $relations = []): Collection
    {
        return Booking::with($relations)
            ->whereDate('start_time', today())
            ->orderBy('start_time')
            ->get();
    }

    public function getUpcomingBookings(int $days = 7, array $relations = []): Collection
    {
        return Booking::with($relations)
            ->whereBetween('start_time', [now(), now()->addDays($days)])
            ->whereHas('status', function($q) {
                $q->where('is_final', false);
            })
            ->orderBy('start_time')
            ->get();
    }

    public function getCustomerBookings(int $customerId, string $status = null, array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Booking::with($relations)->where('customer_id', $customerId);

        if ($status === 'upcoming') {
            $query->where('start_time', '>', now())
                  ->whereHas('status', function($q) {
                      $q->where('is_final', false);
                  });
        } elseif ($status === 'past') {
            $query->where('start_time', '<', now());
        } elseif ($status === 'cancelled') {
            $query->whereHas('status', function($q) {
                $q->where('slug', 'cancelled');
            });
        }

        return $query->orderBy('start_time', 'desc')->paginate($perPage);
    }

    public function getStaffBookingsForDate(int $staffId, string $date, array $relations = []): Collection
    {
        return Booking::with($relations)
            ->where('staff_id', $staffId)
            ->whereDate('start_time', $date)
            ->whereHas('status', function($q) {
                $q->where('is_final', false);
            })
            ->orderBy('start_time')
            ->get();
    }

    public function getCalendarBookings(array $filters, array $relations = []): Collection
    {
        $query = Booking::with($relations)
            ->whereBetween('start_time', [$filters['start_date'], $filters['end_date']])
            ->whereHas('status', function($q) {
                $q->where('is_final', false);
            });

        if (isset($filters['staff_id'])) {
            $query->where('staff_id', $filters['staff_id']);
        }

        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        return $query->orderBy('start_time')->get();
    }

    public function getBookingsCountByDateRange(Carbon $startDate, Carbon $endDate): int
    {
        return Booking::whereBetween('start_time', [$startDate, $endDate])->count();
    }

    public function getConfirmedBookingsCount(Carbon $startDate, Carbon $endDate): int
    {
        return Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->where('slug', 'confirmed');
            })->count();
    }

    public function getCancelledBookingsCount(Carbon $startDate, Carbon $endDate): int
    {
        return Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->where('slug', 'cancelled');
            })->count();
    }

    public function getCompletedBookingsCount(Carbon $startDate, Carbon $endDate): int
    {
        return Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->where('slug', 'completed');
            })->count();
    }

    public function getTotalRevenue(Carbon $startDate, Carbon $endDate): float
    {
        return Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->where('slug', 'completed');
            })->sum('price');
    }

    public function getAverageBookingValue(Carbon $startDate, Carbon $endDate): float
    {
        return Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->where('slug', 'completed');
            })->avg('price') ?? 0;
    }

    public function getPopularServices(Carbon $startDate, Carbon $endDate, int $limit = 10): Collection
    {
        return DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('booking_statuses.slug', 'completed')
            ->select('services.name', 'services.id', DB::raw('COUNT(*) as booking_count'), DB::raw('SUM(bookings.price) as total_revenue'))
            ->groupBy('services.id', 'services.name')
            ->orderBy('booking_count', 'desc')
            ->limit($limit)
            ->get();
    }

    public function getTopStaffByBookings(Carbon $startDate, Carbon $endDate, int $limit = 10): Collection
    {
        return DB::table('bookings')
            ->join('staff', 'bookings.staff_id', '=', 'staff.id')
            ->join('users', 'staff.user_id', '=', 'users.id')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('booking_statuses.slug', 'completed')
            ->select('users.name', 'staff.id', DB::raw('COUNT(*) as booking_count'), DB::raw('SUM(bookings.price) as total_revenue'))
            ->groupBy('staff.id', 'users.name')
            ->orderBy('booking_count', 'desc')
            ->limit($limit)
            ->get();
    }

    public function hasConflicts(int $staffId, Carbon $startTime, Carbon $endTime, int $excludeBookingId = null): bool
    {
        $query = Booking::where('staff_id', $staffId)
            ->whereHas('status', function($q) {
                $q->where('is_final', false);
            })
            ->where(function($q) use ($startTime, $endTime) {
                $q->where('start_time', '<', $endTime)
                  ->where('end_time', '>', $startTime);
            });

        if ($excludeBookingId) {
            $query->where('id', '!=', $excludeBookingId);
        }

        return $query->exists();
    }

    public function getConflictingBookings(int $staffId, Carbon $startTime, Carbon $endTime, int $excludeBookingId = null): Collection
    {
        $query = Booking::where('staff_id', $staffId)
            ->whereHas('status', function($q) {
                $q->where('is_final', false);
            })
            ->where(function($q) use ($startTime, $endTime) {
                $q->where('start_time', '<', $endTime)
                  ->where('end_time', '>', $startTime);
            });

        if ($excludeBookingId) {
            $query->where('id', '!=', $excludeBookingId);
        }

        return $query->get();
    }

    public function getBookingsByStatus(string $statusSlug, array $relations = []): Collection
    {
        return Booking::with($relations)
            ->whereHas('status', function($q) use ($statusSlug) {
                $q->where('slug', $statusSlug);
            })
            ->get();
    }

    public function getOverdueBookings(array $relations = []): Collection
    {
        return Booking::with($relations)
            ->where('start_time', '<', now())
            ->whereHas('status', function($q) {
                $q->whereNotIn('slug', ['completed', 'cancelled', 'no_show']);
            })
            ->get();
    }

    public function getBookingsRequiringReminder(int $hoursBeforeStart = 24): Collection
    {
        $reminderTime = now()->addHours($hoursBeforeStart);

        return Booking::whereHas('status', function($q) {
                $q->where('slug', 'confirmed');
            })
            ->whereBetween('start_time', [now(), $reminderTime])
            ->where(function($q) {
                $q->whereNull('reminder_sent_at')
                  ->orWhere('reminder_sent_at', '<', now()->subDays(1));
            })
            ->get();
    }

    public function getNoShowBookings(Carbon $startDate, Carbon $endDate): Collection
    {
        return Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->where('slug', 'no_show');
            })
            ->get();
    }

    public function getBookingStats(Carbon $startDate, Carbon $endDate): array
    {
        $totalBookings = $this->getBookingsCountByDateRange($startDate, $endDate);
        $completedBookings = $this->getCompletedBookingsCount($startDate, $endDate);
        $totalRevenue = $this->getTotalRevenue($startDate, $endDate);

        return [
            'total_bookings' => $totalBookings,
            'completed_bookings' => $completedBookings,
            'confirmed_bookings' => $this->getConfirmedBookingsCount($startDate, $endDate),
            'cancelled_bookings' => $this->getCancelledBookingsCount($startDate, $endDate),
            'total_revenue' => $totalRevenue,
            'average_booking_value' => $this->getAverageBookingValue($startDate, $endDate),
            'completion_rate' => $totalBookings > 0 ? ($completedBookings / $totalBookings) * 100 : 0,
            'cancellation_rate' => $this->getCancellationRate($startDate, $endDate),
            'no_show_rate' => $this->getNoShowRate($startDate, $endDate),
        ];
    }

    public function getRevenueByService(Carbon $startDate, Carbon $endDate): Collection
    {
        return DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('booking_statuses.slug', 'completed')
            ->select(
                'services.name',
                'services.id',
                DB::raw('SUM(bookings.price) as total_revenue'),
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('AVG(bookings.price) as average_price')
            )
            ->groupBy('services.id', 'services.name')
            ->orderBy('total_revenue', 'desc')
            ->get();
    }

    public function getRevenueByStaff(Carbon $startDate, Carbon $endDate): Collection
    {
        return DB::table('bookings')
            ->join('staff', 'bookings.staff_id', '=', 'staff.id')
            ->join('users', 'staff.user_id', '=', 'users.id')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('booking_statuses.slug', 'completed')
            ->select(
                'users.name',
                'staff.id',
                DB::raw('SUM(bookings.price) as total_revenue'),
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('AVG(bookings.price) as average_price')
            )
            ->groupBy('staff.id', 'users.name')
            ->orderBy('total_revenue', 'desc')
            ->get();
    }

    public function getRevenueByLocation(Carbon $startDate, Carbon $endDate): Collection
    {
        return DB::table('bookings')
            ->join('locations', 'bookings.location_id', '=', 'locations.id')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('booking_statuses.slug', 'completed')
            ->select(
                'locations.name',
                'locations.id',
                DB::raw('SUM(bookings.price) as total_revenue'),
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('AVG(bookings.price) as average_price')
            )
            ->groupBy('locations.id', 'locations.name')
            ->orderBy('total_revenue', 'desc')
            ->get();
    }

    public function getBookingTrends(Carbon $startDate, Carbon $endDate, string $groupBy = 'day'): Collection
    {
        $dateFormat = match ($groupBy) {
            'hour' => '%Y-%m-%d %H:00:00',
            'day' => '%Y-%m-%d',
            'week' => '%Y-%u',
            'month' => '%Y-%m',
            'year' => '%Y',
            default => '%Y-%m-%d'
        };

        return Booking::select(
                DB::raw("DATE_FORMAT(start_time, '{$dateFormat}') as period"),
                DB::raw('COUNT(*) as total_bookings'),
                DB::raw('COUNT(CASE WHEN booking_statuses.slug = "completed" THEN 1 END) as completed_bookings'),
                DB::raw('COUNT(CASE WHEN booking_statuses.slug = "cancelled" THEN 1 END) as cancelled_bookings'),
                DB::raw('SUM(CASE WHEN booking_statuses.slug = "completed" THEN price ELSE 0 END) as revenue')
            )
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->groupBy('period')
            ->orderBy('period')
            ->get();
    }

    public function getCustomerRetentionData(Carbon $startDate, Carbon $endDate): array
    {
        // First-time customers
        $firstTimeCustomers = DB::table('bookings as b1')
            ->leftJoin('bookings as b2', function($join) {
                $join->on('b1.customer_id', '=', 'b2.customer_id')
                     ->whereRaw('b2.start_time < b1.start_time');
            })
            ->whereBetween('b1.start_time', [$startDate, $endDate])
            ->whereNull('b2.id')
            ->count();

        // Returning customers
        $returningCustomers = DB::table('bookings')
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereIn('customer_id', function($query) use ($endDate) {
                $query->select('customer_id')
                      ->from('bookings')
                      ->where('start_time', '<', $endDate->copy()->subDays(30))
                      ->groupBy('customer_id');
            })
            ->distinct('customer_id')
            ->count();

        $totalCustomers = $firstTimeCustomers + $returningCustomers;

        return [
            'first_time_customers' => $firstTimeCustomers,
            'returning_customers' => $returningCustomers,
            'total_customers' => $totalCustomers,
            'retention_rate' => $totalCustomers > 0 ? ($returningCustomers / $totalCustomers) * 100 : 0
        ];
    }

    public function getPeakHoursAnalysis(Carbon $startDate, Carbon $endDate): array
    {
        $hourlyData = DB::table('bookings')
            ->whereBetween('start_time', [$startDate, $endDate])
            ->select(
                DB::raw('HOUR(start_time) as hour'),
                DB::raw('COUNT(*) as booking_count')
            )
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();

        $peakHour = $hourlyData->sortByDesc('booking_count')->first();

        return [
            'hourly_distribution' => $hourlyData,
            'peak_hour' => $peakHour ? $peakHour->hour : null,
            'peak_hour_bookings' => $peakHour ? $peakHour->booking_count : 0
        ];
    }

    public function getCancellationRate(Carbon $startDate, Carbon $endDate): float
    {
        $totalBookings = $this->getBookingsCountByDateRange($startDate, $endDate);
        $cancelledBookings = $this->getCancelledBookingsCount($startDate, $endDate);

        return $totalBookings > 0 ? ($cancelledBookings / $totalBookings) * 100 : 0;
    }

    public function getNoShowRate(Carbon $startDate, Carbon $endDate): float
    {
        $totalBookings = $this->getBookingsCountByDateRange($startDate, $endDate);
        $noShowBookings = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->where('slug', 'no_show');
            })->count();

        return $totalBookings > 0 ? ($noShowBookings / $totalBookings) * 100 : 0;
    }

    public function getAverageBookingLeadTime(Carbon $startDate, Carbon $endDate): float
    {
        $avgLeadTime = DB::table('bookings')
            ->whereBetween('start_time', [$startDate, $endDate])
            ->select(DB::raw('AVG(TIMESTAMPDIFF(HOUR, created_at, start_time)) as avg_lead_time'))
            ->value('avg_lead_time');

        return $avgLeadTime ?? 0;
    }
}

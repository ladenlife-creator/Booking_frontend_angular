<?php

namespace App\Repositories\Interfaces;

use App\Models\V1\Booking\Booking;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface BookingRepositoryInterface
{
    /**
     * Get all bookings with optional filters
     */
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find booking by ID
     */
    public function find(int $id): ?Booking;

    /**
     * Find booking by ID with relations
     */
    public function findWithRelations(int $id, array $relations = []): ?Booking;

    /**
     * Create a new booking
     */
    public function create(array $data): Booking;

    /**
     * Update booking
     */
    public function update(int $id, array $data): Booking;

    /**
     * Delete booking
     */
    public function delete(int $id): bool;

    /**
     * Get bookings for today
     */
    public function getTodaysBookings(array $relations = []): Collection;

    /**
     * Get upcoming bookings
     */
    public function getUpcomingBookings(int $days = 7, array $relations = []): Collection;

    /**
     * Get bookings for a specific customer
     */
    public function getCustomerBookings(int $customerId, string $status = null, array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get bookings for a specific staff member on a date
     */
    public function getStaffBookingsForDate(int $staffId, string $date, array $relations = []): Collection;

    /**
     * Get calendar bookings for date range
     */
    public function getCalendarBookings(array $filters, array $relations = []): Collection;

    /**
     * Get bookings count by date range
     */
    public function getBookingsCountByDateRange(Carbon $startDate, Carbon $endDate): int;

    /**
     * Get confirmed bookings count
     */
    public function getConfirmedBookingsCount(Carbon $startDate, Carbon $endDate): int;

    /**
     * Get cancelled bookings count
     */
    public function getCancelledBookingsCount(Carbon $startDate, Carbon $endDate): int;

    /**
     * Get completed bookings count
     */
    public function getCompletedBookingsCount(Carbon $startDate, Carbon $endDate): int;

    /**
     * Get total revenue for date range
     */
    public function getTotalRevenue(Carbon $startDate, Carbon $endDate): float;

    /**
     * Get average booking value
     */
    public function getAverageBookingValue(Carbon $startDate, Carbon $endDate): float;

    /**
     * Get popular services
     */
    public function getPopularServices(Carbon $startDate, Carbon $endDate, int $limit = 10): Collection;

    /**
     * Get top staff by bookings
     */
    public function getTopStaffByBookings(Carbon $startDate, Carbon $endDate, int $limit = 10): Collection;

    /**
     * Check for booking conflicts
     */
    public function hasConflicts(int $staffId, Carbon $startTime, Carbon $endTime, int $excludeBookingId = null): bool;

    /**
     * Get conflicting bookings
     */
    public function getConflictingBookings(int $staffId, Carbon $startTime, Carbon $endTime, int $excludeBookingId = null): Collection;

    /**
     * Get bookings by status
     */
    public function getBookingsByStatus(string $statusSlug, array $relations = []): Collection;

    /**
     * Get overdue bookings (past start time but not completed/cancelled)
     */
    public function getOverdueBookings(array $relations = []): Collection;

    /**
     * Get bookings requiring reminder
     */
    public function getBookingsRequiringReminder(int $hoursBeforeStart = 24): Collection;

    /**
     * Get no-show bookings
     */
    public function getNoShowBookings(Carbon $startDate, Carbon $endDate): Collection;

    /**
     * Get booking statistics
     */
    public function getBookingStats(Carbon $startDate, Carbon $endDate): array;

    /**
     * Get revenue by service
     */
    public function getRevenueByService(Carbon $startDate, Carbon $endDate): Collection;

    /**
     * Get revenue by staff
     */
    public function getRevenueByStaff(Carbon $startDate, Carbon $endDate): Collection;

    /**
     * Get revenue by location
     */
    public function getRevenueByLocation(Carbon $startDate, Carbon $endDate): Collection;

    /**
     * Get booking trends (daily, weekly, monthly)
     */
    public function getBookingTrends(Carbon $startDate, Carbon $endDate, string $groupBy = 'day'): Collection;

    /**
     * Get customer retention data
     */
    public function getCustomerRetentionData(Carbon $startDate, Carbon $endDate): array;

    /**
     * Get peak hours analysis
     */
    public function getPeakHoursAnalysis(Carbon $startDate, Carbon $endDate): array;

    /**
     * Get cancellation rate
     */
    public function getCancellationRate(Carbon $startDate, Carbon $endDate): float;

    /**
     * Get no-show rate
     */
    public function getNoShowRate(Carbon $startDate, Carbon $endDate): float;

    /**
     * Get average booking lead time
     */
    public function getAverageBookingLeadTime(Carbon $startDate, Carbon $endDate): float;
}
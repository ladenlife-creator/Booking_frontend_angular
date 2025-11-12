<?php

namespace App\Repositories\Interfaces;

use App\Models\V1\Staff\Staff;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface StaffRepositoryInterface
{
    /**
     * Get all staff with optional filters
     */
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find staff by ID
     */
    public function find(int $id): ?Staff;

    /**
     * Find staff by ID with relations
     */
    public function findWithRelations(int $id, array $relations = []): ?Staff;

    /**
     * Create a new staff member
     */
    public function create(array $data): Staff;

    /**
     * Update staff
     */
    public function update(int $id, array $data): Staff;

    /**
     * Delete staff
     */
    public function delete(int $id): bool;

    /**
     * Get active staff
     */
    public function getActive(array $relations = []): Collection;

    /**
     * Get staff by location
     */
    public function getByLocation(int $locationId, array $relations = []): Collection;

    /**
     * Get staff who can provide specific service
     */
    public function getByService(int $serviceId, array $relations = []): Collection;

    /**
     * Get staff who accept walk-ins
     */
    public function getAcceptingWalkIns(array $relations = []): Collection;

    /**
     * Search staff by term
     */
    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get staff with performance metrics
     */
    public function getWithPerformanceMetrics(string $startDate = null, string $endDate = null): Collection;

    /**
     * Get top performing staff
     */
    public function getTopPerformers(int $limit = 10, string $metric = 'bookings', string $startDate = null, string $endDate = null): Collection;

    /**
     * Get staff availability for date
     */
    public function getAvailabilityForDate(string $date, int $serviceId = null): Collection;

    /**
     * Get staff utilization data
     */
    public function getUtilizationData(int $staffId, string $startDate, string $endDate): array;

    /**
     * Get staff revenue data
     */
    public function getRevenueData(int $staffId, string $startDate, string $endDate): array;

    /**
     * Get staff with booking statistics
     */
    public function getWithBookingStats(string $startDate = null, string $endDate = null): Collection;

    /**
     * Get staff by specialty
     */
    public function getBySpecialty(string $specialty, array $relations = []): Collection;

    /**
     * Get staff with upcoming bookings
     */
    public function getWithUpcomingBookings(int $hours = 24): Collection;

    /**
     * Get staff working today
     */
    public function getWorkingToday(): Collection;

    /**
     * Get staff schedules for date range
     */
    public function getSchedulesForDateRange(string $startDate, string $endDate): Collection;

    /**
     * Get staff capacity analysis
     */
    public function getCapacityAnalysis(int $staffId, string $startDate, string $endDate): array;

    /**
     * Get staff customer satisfaction data
     */
    public function getCustomerSatisfactionData(int $staffId, string $startDate = null, string $endDate = null): array;

    /**
     * Bulk update staff status
     */
    public function bulkUpdateStatus(array $staffIds, bool $isActive): int;

    /**
     * Get staff with certifications
     */
    public function getWithCertifications(): Collection;

    /**
     * Get staff commission data
     */
    public function getCommissionData(int $staffId, string $startDate, string $endDate): array;

    /**
     * Check if staff exists and is active
     */
    public function existsAndActive(int $id): bool;

    /**
     * Get staff workload distribution
     */
    public function getWorkloadDistribution(string $startDate, string $endDate): Collection;

    /**
     * Get staff with custom service pricing
     */
    public function getWithCustomPricing(): Collection;

    /**
     * Get staff efficiency metrics
     */
    public function getEfficiencyMetrics(int $staffId, string $period = 'month'): array;
}
<?php

namespace App\Repositories\Interfaces;

use App\Models\V1\Service\Service;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface ServiceRepositoryInterface
{
    /**
     * Get all services with optional filters
     */
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find service by ID
     */
    public function find(int $id): ?Service;

    /**
     * Find service by ID with relations
     */
    public function findWithRelations(int $id, array $relations = []): ?Service;

    /**
     * Create a new service
     */
    public function create(array $data): Service;

    /**
     * Update service
     */
    public function update(int $id, array $data): Service;

    /**
     * Delete service
     */
    public function delete(int $id): bool;

    /**
     * Get active services
     */
    public function getActive(array $relations = []): Collection;

    /**
     * Get services by category
     */
    public function getByCategory(int $categoryId, array $relations = []): Collection;

    /**
     * Get services by price range
     */
    public function getByPriceRange(float $minPrice = null, float $maxPrice = null, array $relations = []): Collection;

    /**
     * Get services by duration range
     */
    public function getByDurationRange(int $minDuration = null, int $maxDuration = null, array $relations = []): Collection;

    /**
     * Search services by term
     */
    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get services that require consultation
     */
    public function getRequiringConsultation(array $relations = []): Collection;

    /**
     * Get services provided by specific staff
     */
    public function getByStaff(int $staffId, array $relations = []): Collection;

    /**
     * Get services available at specific location
     */
    public function getByLocation(int $locationId, array $relations = []): Collection;

    /**
     * Get popular services by booking count
     */
    public function getPopularServices(int $limit = 10, string $startDate = null, string $endDate = null): Collection;

    /**
     * Get services ordered by popularity
     */
    public function getOrderedByPopularity(array $relations = []): Collection;

    /**
     * Get services with their booking statistics
     */
    public function getWithBookingStats(string $startDate = null, string $endDate = null): Collection;

    /**
     * Get service revenue data
     */
    public function getRevenueData(int $serviceId, string $startDate, string $endDate): array;

    /**
     * Get services with staff count
     */
    public function getWithStaffCount(): Collection;

    /**
     * Get services with prerequisites
     */
    public function getWithPrerequisites(): Collection;

    /**
     * Get services that can be booked together
     */
    public function getCompatibleServices(int $serviceId): Collection;

    /**
     * Get service performance metrics
     */
    public function getPerformanceMetrics(int $serviceId, string $period = 'month'): array;

    /**
     * Get services by business type compatibility
     */
    public function getByBusinessType(string $businessType): Collection;

    /**
     * Get services with custom pricing for staff
     */
    public function getWithCustomPricing(int $staffId): Collection;

    /**
     * Bulk update service status
     */
    public function bulkUpdateStatus(array $serviceIds, bool $isActive): int;

    /**
     * Get service utilization data
     */
    public function getUtilizationData(int $serviceId, string $startDate, string $endDate): array;

    /**
     * Get recommended services based on customer history
     */
    public function getRecommendedForCustomer(int $customerId, int $limit = 5): Collection;

    /**
     * Get service availability summary
     */
    public function getAvailabilitySummary(int $serviceId, string $date): array;

    /**
     * Check if service exists and is active
     */
    public function existsAndActive(int $id): bool;

    /**
     * Get service trends data
     */
    public function getTrendsData(string $startDate, string $endDate, string $groupBy = 'day'): Collection;
}
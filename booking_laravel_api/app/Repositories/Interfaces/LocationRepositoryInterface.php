<?php

namespace App\Repositories\Interfaces;

use App\Models\V1\Location\Location;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface LocationRepositoryInterface
{
    /**
     * Get all locations with optional filters
     */
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find location by ID
     */
    public function find(int $id): ?Location;

    /**
     * Find location by ID with relations
     */
    public function findWithRelations(int $id, array $relations = []): ?Location;

    /**
     * Create a new location
     */
    public function create(array $data): Location;

    /**
     * Update location
     */
    public function update(int $id, array $data): Location;

    /**
     * Delete location
     */
    public function delete(int $id): bool;

    /**
     * Get active locations
     */
    public function getActive(array $relations = []): Collection;

    /**
     * Get locations by city
     */
    public function getByCity(string $city, array $relations = []): Collection;

    /**
     * Get locations by state
     */
    public function getByState(string $state, array $relations = []): Collection;

    /**
     * Find locations near coordinates
     */
    public function findNearCoordinates(float $latitude, float $longitude, int $radiusKm = 50, array $relations = []): Collection;

    /**
     * Search locations by term
     */
    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get locations with available staff for a service
     */
    public function getWithAvailableStaffForService(int $serviceId, array $relations = []): Collection;

    /**
     * Get location statistics
     */
    public function getLocationStats(int $locationId, string $startDate = null, string $endDate = null): array;

    /**
     * Get locations with capacity information
     */
    public function getWithCapacityInfo(array $relations = []): Collection;

    /**
     * Get location utilization data
     */
    public function getUtilizationData(int $locationId, string $startDate, string $endDate): array;

    /**
     * Get popular locations by booking count
     */
    public function getPopularLocations(int $limit = 10, string $startDate = null, string $endDate = null): Collection;

    /**
     * Get locations with their working hours
     */
    public function getWithWorkingHours(int $dayOfWeek = null): Collection;

    /**
     * Get locations that are currently open
     */
    public function getCurrentlyOpen(): Collection;

    /**
     * Get locations by business type compatibility
     */
    public function getByBusinessTypeCompatibility(string $businessType): Collection;

    /**
     * Check if location exists and is active
     */
    public function existsAndActive(int $id): bool;

    /**
     * Get location revenue data
     */
    public function getRevenueData(int $locationId, string $startDate, string $endDate): array;

    /**
     * Get locations with staff count
     */
    public function getWithStaffCount(): Collection;

    /**
     * Get locations with service count
     */
    public function getWithServiceCount(): Collection;

    /**
     * Bulk update location status
     */
    public function bulkUpdateStatus(array $locationIds, bool $isActive): int;

    /**
     * Get locations by amenity
     */
    public function getByAmenity(string $amenity): Collection;

    /**
     * Get location performance metrics
     */
    public function getPerformanceMetrics(int $locationId, string $period = 'month'): array;
}
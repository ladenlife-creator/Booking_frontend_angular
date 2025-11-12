<?php

namespace App\Repositories\Interfaces;

use App\Models\V1\User\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    /**
     * Get all users with optional filters
     */
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find user by ID
     */
    public function find(int $id): ?User;

    /**
     * Find user by email
     */
    public function findByEmail(string $email): ?User;

    /**
     * Find user by ID with relations
     */
    public function findWithRelations(int $id, array $relations = []): ?User;

    /**
     * Create a new user
     */
    public function create(array $data): User;

    /**
     * Update user
     */
    public function update(int $id, array $data): User;

    /**
     * Delete user
     */
    public function delete(int $id): bool;

    /**
     * Get active users
     */
    public function getActive(array $relations = []): Collection;

    /**
     * Get users by tenant
     */
    public function getByTenant(int $tenantId, array $relations = []): Collection;

    /**
     * Get users by role in tenant
     */
    public function getByRoleInTenant(int $tenantId, string $roleSlug, array $relations = []): Collection;

    /**
     * Search users by term
     */
    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get customers (users with customer role)
     */
    public function getCustomers(int $tenantId = null, array $relations = []): Collection;

    /**
     * Get staff users
     */
    public function getStaffUsers(int $tenantId = null, array $relations = []): Collection;

    /**
     * Get admin users
     */
    public function getAdminUsers(int $tenantId = null, array $relations = []): Collection;

    /**
     * Get users with recent activity
     */
    public function getWithRecentActivity(int $days = 30): Collection;

    /**
     * Get users who haven't logged in recently
     */
    public function getInactiveUsers(int $days = 90): Collection;

    /**
     * Get users by registration date range
     */
    public function getByRegistrationDateRange(string $startDate, string $endDate): Collection;

    /**
     * Get user statistics
     */
    public function getUserStats(int $userId, int $tenantId = null): array;

    /**
     * Get users with booking history
     */
    public function getWithBookingHistory(int $tenantId = null): Collection;

    /**
     * Get top customers by booking count
     */
    public function getTopCustomers(int $limit = 10, int $tenantId = null, string $startDate = null, string $endDate = null): Collection;

    /**
     * Get users by email verification status
     */
    public function getByEmailVerificationStatus(bool $isVerified): Collection;

    /**
     * Get users with multiple tenant access
     */
    public function getMultiTenantUsers(): Collection;

    /**
     * Check if user exists and is active
     */
    public function existsAndActive(int $id): bool;

    /**
     * Check if email exists
     */
    public function emailExists(string $email, int $excludeId = null): bool;

    /**
     * Get user activity log
     */
    public function getActivityLog(int $userId, int $limit = 50): Collection;

    /**
     * Bulk update user status
     */
    public function bulkUpdateStatus(array $userIds, bool $isActive): int;

    /**
     * Get users requiring password reset
     */
    public function getUsersRequiringPasswordReset(int $days = 90): Collection;

    /**
     * Get user preferences
     */
    public function getUserPreferences(int $userId): array;

    /**
     * Update user preferences
     */
    public function updateUserPreferences(int $userId, array $preferences): bool;

    /**
     * Get users with specific preference
     */
    public function getByPreference(string $key, $value): Collection;
}
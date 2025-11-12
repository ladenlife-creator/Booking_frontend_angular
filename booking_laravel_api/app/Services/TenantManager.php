<?php

namespace App\Services;

use App\Models\V1\Tenant\Tenant;
use App\Models\V1\User\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class TenantManager
{
    protected ?Tenant $currentTenant = null;
    protected ?User $currentUser = null;

    /**
     * Set the current tenant by ID
     */
    public function setTenant($tenantId): self
    {
        if (!$tenantId) {
            $this->currentTenant = null;
            $this->unbindTenant();
            return $this;
        }

        $tenant = $this->findTenant($tenantId);

        if (!$tenant) {
            throw new ModelNotFoundException("Tenant with ID {$tenantId} not found");
        }

        if (!$tenant->is_active) {
            throw new \Exception("Tenant is not active");
        }

        $this->currentTenant = $tenant;
        $this->bindTenant($tenant);

        return $this;
    }

    /**
     * Set tenant by domain
     */
    public function setTenantByDomain(string $domain): self
    {
        $tenant = $this->findTenantByDomain($domain);

        if (!$tenant) {
            throw new ModelNotFoundException("Tenant with domain {$domain} not found");
        }

        return $this->setTenant($tenant->id);
    }

    /**
     * Set tenant for a specific user (uses their default or first tenant)
     */
    public function setTenantForUser(User $user): self
    {
        $this->currentUser = $user;

        $tenant = $user->getDefaultTenant();

        if (!$tenant) {
            throw new \Exception("User has no associated tenants");
        }

        return $this->setTenant($tenant->id);
    }

    /**
     * Switch to a different tenant for the current user
     */
    public function switchTenant($tenantId): self
    {
        if (!$this->currentUser) {
            throw new \Exception("No user context available for tenant switching");
        }

        if (!$this->currentUser->hasAccessToTenant($tenantId)) {
            throw new \Exception("User does not have access to this tenant");
        }

        return $this->setTenant($tenantId);
    }

    /**
     * Get the current tenant
     */
    public function getTenant(): ?Tenant
    {
        return $this->currentTenant;
    }

    /**
     * Get the current tenant ID
     */
    public function getTenantId(): ?int
    {
        return $this->currentTenant?->id;
    }

    /**
     * Check if a tenant is currently set
     */
    public function hasTenant(): bool
    {
        return $this->currentTenant !== null;
    }

    /**
     * Clear the current tenant
     */
    public function clearTenant(): self
    {
        $this->currentTenant = null;
        $this->unbindTenant();
        return $this;
    }

    /**
     * Get current user
     */
    public function getCurrentUser(): ?User
    {
        return $this->currentUser;
    }

    /**
     * Set current user
     */
    public function setCurrentUser(User $user): self
    {
        $this->currentUser = $user;
        return $this;
    }

    /**
     * Check if current user has access to current tenant
     */
    public function userHasAccessToCurrentTenant(): bool
    {
        if (!$this->currentUser || !$this->currentTenant) {
            return false;
        }

        return $this->currentUser->hasAccessToTenant($this->currentTenant->id);
    }

    /**
     * Get user's role in current tenant
     */
    public function getUserRoleInCurrentTenant(): ?string
    {
        if (!$this->currentUser || !$this->currentTenant) {
            return null;
        }

        $role = $this->currentUser->getRoleInTenant($this->currentTenant->id);
        return $role?->slug;
    }

    /**
     * Check if user has specific permission in current tenant
     */
    public function userHasPermission(string $permission): bool
    {
        if (!$this->currentUser || !$this->currentTenant) {
            return false;
        }

        return $this->currentUser->hasPermissionInTenant($this->currentTenant->id, $permission);
    }

    /**
     * Check if user is admin in current tenant
     */
    public function userIsAdmin(): bool
    {
        if (!$this->currentUser || !$this->currentTenant) {
            return false;
        }

        return $this->currentUser->isAdminInTenant($this->currentTenant->id);
    }

    /**
     * Check if user is staff in current tenant
     */
    public function userIsStaff(): bool
    {
        if (!$this->currentUser || !$this->currentTenant) {
            return false;
        }

        return $this->currentUser->isStaffInTenant($this->currentTenant->id);
    }

    /**
     * Get tenant settings
     */
    public function getTenantSetting(string $key, $default = null)
    {
        if (!$this->currentTenant) {
            return $default;
        }

        return $this->currentTenant->getSetting($key, $default);
    }

    /**
     * Set tenant setting
     */
    public function setTenantSetting(string $key, $value): bool
    {
        if (!$this->currentTenant) {
            return false;
        }

        $this->currentTenant->setSetting($key, $value);
        return $this->currentTenant->save();
    }

    /**
     * Get all tenants for current user
     */
    public function getUserTenants(): \Illuminate\Database\Eloquent\Collection
    {
        if (!$this->currentUser) {
            return collect();
        }

        return $this->currentUser->activeTenants()
            ->where('tenants.is_active', true)
            ->get();
    }

    /**
     * Create a new tenant
     */
    public function createTenant(array $data): Tenant
    {
        $tenant = Tenant::create($data);

        // Clear any cached tenant data
        $this->clearTenantCache($tenant->id);
        $this->clearTenantCache($tenant->domain);

        return $tenant;
    }

    /**
     * Update current tenant
     */
    public function updateTenant(array $data): bool
    {
        if (!$this->currentTenant) {
            return false;
        }

        $result = $this->currentTenant->update($data);

        if ($result) {
            $this->clearTenantCache($this->currentTenant->id);
            $this->clearTenantCache($this->currentTenant->domain);
        }

        return $result;
    }

    /**
     * Validate tenant context for operation
     */
    public function validateTenantContext(): void
    {
        if (!$this->hasTenant()) {
            throw new \Exception("No tenant context available");
        }

        if (!$this->currentTenant->is_active) {
            throw new \Exception("Current tenant is not active");
        }

        if (!$this->currentTenant->canAcceptBookings()) {
            throw new \Exception("Current tenant cannot accept bookings");
        }
    }

    /**
     * Get tenant statistics
     */
    public function getTenantStats(): array
    {
        if (!$this->currentTenant) {
            return [];
        }

        return Cache::remember(
            "tenant_stats_{$this->currentTenant->id}",
            now()->addMinutes(15),
            function () {
                return [
                    'total_bookings' => $this->currentTenant->bookings()->count(),
                    'total_customers' => $this->currentTenant->bookings()->distinct('customer_id')->count(),
                    'total_staff' => $this->currentTenant->staff()->active()->count(),
                    'total_services' => $this->currentTenant->services()->active()->count(),
                    'total_locations' => $this->currentTenant->locations()->active()->count(),
                    'bookings_this_month' => $this->currentTenant->bookings()->thisMonth()->count(),
                    'revenue_this_month' => $this->currentTenant->bookings()->thisMonth()->completed()->sum('price'),
                ];
            }
        );
    }

    /**
     * Get tenant statistics by ID
     */
    public function getTenantStatsById(int $id): array
    {
        $tenant = $this->getTenantById($id);

        return [
            'total_bookings' => $tenant->bookings()->count(),
            'active_bookings' => $tenant->bookings()
                ->where('start_time', '>', now())
                ->where('booking_status_id', '!=', 5)
                ->count(),
            'total_revenue' => $tenant->bookings()
                ->where('booking_status_id', 3) // Completed
                ->sum('price'),
            'total_users' => $tenant->users()->count(),
            'total_locations' => $tenant->locations()->count(),
            'total_services' => $tenant->services()->count(),
            'total_staff' => $tenant->staff()->count(),
            'average_rating' => $tenant->bookings()
                ->whereNotNull('rating')
                ->avg('rating') ?? 0,
        ];
    }

    /**
     * Find tenant by ID with caching
     */
    protected function findTenant($tenantId): ?Tenant
    {
        return Cache::remember(
            "tenant_{$tenantId}",
            now()->addHours(1),
            fn() => Tenant::find($tenantId)
        );
    }

    /**
     * Find tenant by domain with caching
     */
    protected function findTenantByDomain(string $domain): ?Tenant
    {
        return Cache::remember(
            "tenant_domain_{$domain}",
            now()->addHours(1),
            fn() => Tenant::where('domain', $domain)->first()
        );
    }

    /**
     * Bind tenant to application container
     */
    protected function bindTenant(Tenant $tenant): void
    {
        app()->instance('tenant', $tenant);
        app()->instance('tenant.id', $tenant->id);
    }

    /**
     * Unbind tenant from application container
     */
    protected function unbindTenant(): void
    {
        if (app()->bound('tenant')) {
            app()->forgetInstance('tenant');
        }

        if (app()->bound('tenant.id')) {
            app()->forgetInstance('tenant.id');
        }
    }

   /**
     * Get tenant by ID (without setting as current tenant)
     *
     * @param int $tenantId
     * @return Tenant|null
     */
    public function getTenantById(int $tenantId): ?Tenant
    {
        return $this->findTenant($tenantId);
    }


     /**
     * Get multiple tenants by IDs
     *
     * @param array $tenantIds
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getTenantsByIds(array $tenantIds): \Illuminate\Database\Eloquent\Collection
    {
        return Tenant::whereIn('id', $tenantIds)->get();
    }


     /**
     * Check if tenant exists by ID
     *
     * @param int $tenantId
     * @return bool
     */
    public function tenantExists(int $tenantId): bool
    {
        return $this->getTenantById($tenantId) !== null;
    }


    /**
     * Get tenant with detailed information
     *
     * @param int $tenantId
     * @return Tenant|null
     */
    public function getTenantWithDetails(int $tenantId): ?Tenant
    {
        return Cache::remember(
            "tenant_details_{$tenantId}",
            now()->addHours(1),
            fn() => Tenant::with([
                'locations',
                'services' => fn($q) => $q->active(),
                'staff' => fn($q) => $q->active(),
                'bookingStatuses'
            ])->find($tenantId)
        );
    }

    /**
     * Get tenant configuration/settings
     *
     * @param int $tenantId
     * @return array
     */
    public function getTenantConfiguration(int $tenantId): array
    {
        $tenant = $this->getTenantById($tenantId);

        if (!$tenant) {
            return [];
        }

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'domain' => $tenant->domain,
            'business_type' => $tenant->business_type,
            'settings' => $tenant->settings ?? [],
            'is_active' => $tenant->is_active,
            'timezone' => $tenant->getSetting('timezone', 'UTC'),
            'currency' => $tenant->getSetting('currency', 'USD'),
            'booking_settings' => $tenant->getSetting('booking', []),
            'notification_settings' => $tenant->getSetting('notifications', []),
        ];
    }

       /**
     * Get tenant business hours
     *
     * @param int $tenantId
     * @return array
     */
    public function getTenantBusinessHours(int $tenantId): array
    {
        $tenant = $this->getTenantById($tenantId);

        if (!$tenant) {
            return [];
        }

        return $tenant->getSetting('business_hours', [
            'monday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
            'tuesday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
            'wednesday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
            'thursday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
            'friday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
            'saturday' => ['start' => '09:00', 'end' => '17:00', 'closed' => false],
            'sunday' => ['closed' => true]
        ]);
    }

     /**
     * Check if tenant is open at specific time
     *
     * @param int $tenantId
     * @param \Carbon\Carbon $dateTime
     * @return bool
     */
    public function isTenantOpen(int $tenantId, \Carbon\Carbon $dateTime): bool
    {
        $businessHours = $this->getTenantBusinessHours($tenantId);
        $dayOfWeek = strtolower($dateTime->format('l'));

        if (!isset($businessHours[$dayOfWeek]) || $businessHours[$dayOfWeek]['closed']) {
            return false;
        }

        $startTime = \Carbon\Carbon::createFromFormat('H:i', $businessHours[$dayOfWeek]['start']);
        $endTime = \Carbon\Carbon::createFromFormat('H:i', $businessHours[$dayOfWeek]['end']);
        $currentTime = \Carbon\Carbon::createFromFormat('H:i:s', $dateTime->format('H:i:s'));

        return $currentTime->between($startTime, $endTime);
    }




    /**
     * Clear tenant cache
     */
    protected function clearTenantCache($identifier): void
    {
        Cache::forget("tenant_{$identifier}");
        Cache::forget("tenant_domain_{$identifier}");
        Cache::forget("tenant_stats_{$identifier}");
    }
}

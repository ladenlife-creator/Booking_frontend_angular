<?php

namespace App\Models\V1\User;

use App\Models\v1\Booking\Booking;
use App\Models\V1\Booking\BookingHistory;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Tenant\TenantUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasPermissions;
use Spatie\Permission\Traits\HasRoles;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles, HasPermissions;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'identifier',
        'identifier_type',
        'phone',
        'gender',
        'avatar_url',
        'preferences',
        'is_active',
        'last_login_at',
        'password',
        'role_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'identifier_verified_at' => 'datetime',
            'password' => 'hashed',
            'preferences' => 'array',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected $attributes = [
        'preferences' => '{}',
        'is_active' => true,
    ];

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [
            'name' => $this->name,
            'email' => $this->identifier,
            'default_tenant_id' => $this->getDefaultTenantId(),
        ];
    }

    /**
     * Send the password reset notification with custom URL
     */
    public function sendPasswordResetNotification($token, $resetUrl = null, $tenantDomain = null)
    {
        $resetUrl = $resetUrl ?: config('app.frontend_url') . '/auth/reset-password?token=' . $token . '&email=' . urlencode($this->identifier);

        $this->notify(new \App\Notifications\ResetPasswordNotification($token, $resetUrl, $tenantDomain));
    }

    /**
     * Send the email verification notification with custom URL
     */
    public function sendEmailVerificationNotification($tenantDomain = null)
    {
        $verificationUrl = $this->getEmailVerificationUrl($tenantDomain);

        $this->notify(new \App\Notifications\VerifyEmailNotification($verificationUrl, $tenantDomain));
    }

    /**
     * Get the email verification URL
     */
    public function getEmailVerificationUrl($tenantDomain = null)
    {
        $expires = Carbon::now()->addHour()->timestamp;
        $hash = sha1($this->identifier);

        $baseUrl = config('app.frontend_url') . '/auth/verify-email';
        $params = [
            'id' => $this->id,
            'hash' => $hash,
            'expires' => $expires,
        ];

        if ($tenantDomain) {
            $params['tenant'] = $tenantDomain;
        }

        $url = $baseUrl . '?' . http_build_query($params);
        $signature = hash_hmac('sha256', $url, config('app.key'));

        return $url . '&signature=' . $signature;
    }

    /**
     * Get the primary role of the user
     *
     * @return \Spatie\Permission\Models\Role|null
     */
    public function getRole()
    {
        return $this->roles()->first();
    }

    /**
     * Check if user is a superadmin
     *
     * @return bool
     */
    public function isSuperAdmin()
    {
        return $this->hasRole('superadmin');
    }

    /**
     * Get tenants owned by this user
     */
    public function ownedTenants()
    {
        return $this->hasMany(Tenant::class, 'owner_id');
    }

    /**
     * Tenants relationship through pivot table
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_users')
            ->using(TenantUser::class)
            ->withPivot(['role_id', 'is_active', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * Get tenants with role information eagerly loaded
     */
    public function tenantsWithRoles(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_users')
            ->using(TenantUser::class)
            ->withPivot(['role_id', 'is_active', 'joined_at'])
            ->withTimestamps()
            ->with('roles');
    }

    /**
     * Get tenants with complete role information
     */
    public function getTenantsWithRoleInfo()
    {
        return $this->tenants()->get()->map(function ($tenant) {
            $role = \App\Models\V1\Role\Role::find($tenant->pivot->role_id);
            $tenant->role_info = $role;
            return $tenant;
        });
    }

    /**
     * Get only active tenants
     */
    public function activeTenants(): BelongsToMany
    {
        return $this->tenants()->wherePivot('is_active', true);
    }

    /**
     * Staff relationship
     */
    public function staff(): HasOne
    {
        return $this->hasOne(Staff::class);
    }

    /**
     * Customer profile relationship
     */
    public function customerProfile(): HasOne
    {
        return $this->hasOne(\App\Models\V1\Customer\Customer::class);
    }

    /**
     * Bookings as customer
     */
    public function bookingsAsCustomer(): HasMany
    {
        return $this->hasMany(Booking::class, 'customer_id');
    }

    /**
     * Alias for bookingsAsCustomer
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'customer_id');
    }

    /**
     * Booking histories
     */
    public function bookingHistories(): HasMany
    {
        return $this->hasMany(BookingHistory::class, 'changed_by');
    }

    // Scope

    public function scopeActive($query)
    {
        return $query->where('users.is_active', 1);
    }

    public function scopeByEmail($query, $email)
    {
        return $query->where('identifier', $email);
    }

    public function scopeByPhone($query, $phone)
    {
        return $query->where('phone', $phone);
    }

    // Methods
    public function getDefaultTenantId(): ?int
    {
        return $this->activeTenants()->first()?->id;
    }

    public function getDefaultTenant(): ?Tenant
    {
        return $this->activeTenants()->first();
    }

    public function hasAccessToTenant($tenantId): bool
    {
        return $this->activeTenants()->where('tenants.id', $tenantId)->exists();
    }

    public function getRoleInTenant($tenantId): ?\App\Models\V1\Role\Role
    {
        $tenantUser = $this->tenants()->where('tenants.id', $tenantId)->first();
        return $tenantUser ? \App\Models\V1\Role\Role::find($tenantUser->pivot->role_id) : null;
    }

    public function hasRoleInTenant($tenantId, $roleSlug): bool
    {
        $role = $this->getRoleInTenant($tenantId);
        return $role && $role->slug === $roleSlug;
    }

    public function hasPermissionInTenant($tenantId, $permissionSlug): bool
    {
        $role = $this->getRoleInTenant($tenantId);
        if (!$role) {
            return false;
        }

        return $role->permissions()->where('slug', $permissionSlug)->exists();
    }

    public function isAdminInTenant($tenantId): bool
    {
        return $this->hasRoleInTenant($tenantId, 'admin') || $this->hasRoleInTenant($tenantId, 'owner');
    }

    public function isStaffInTenant($tenantId): bool
    {
        return $this->hasRoleInTenant($tenantId, 'staff');
    }

    public function isCustomerInTenant($tenantId): bool
    {
        return $this->hasRoleInTenant($tenantId, 'customer');
    }

    public function getPreference($key, $default = null)
    {
        return data_get($this->preferences, $key, $default);
    }

    public function setPreference($key, $value)
    {
        $preferences = $this->preferences ?? [];
        data_set($preferences, $key, $value);
        $this->preferences = $preferences;
        return $this;
    }

    public function getFullName(): string
    {
        return $this->name;
    }

    public function getInitials(): string
    {
        $names = explode(' ', $this->name);
        $initials = '';
        foreach ($names as $name) {
            $initials .= strtoupper(substr($name, 0, 1));
        }
        return substr($initials, 0, 2);
    }

    public function getAvatarUrl(): string
    {
        return $this->avatar_url ?: $this->getGravatarUrl();
    }

    public function getGravatarUrl($size = 80): string
    {
        $hash = md5(strtolower(trim($this->identifier)));
        return "https://www.gravatar.com/avatar/{$hash}?s={$size}&d=identicon";
    }

    public function updateLastLogin(): void
    {
        $this->update(['last_login_at' => now()]);
    }

    public function joinTenant($tenantId, $roleId): void
    {
        $this->tenants()->syncWithoutDetaching([
            $tenantId => [
                'role_id' => $roleId,
                'is_active' => true,
                'joined_at' => now(),
            ]
        ]);
    }

    public function leaveTenant($tenantId): void
    {
        $this->tenants()->updateExistingPivot($tenantId, [
            'is_active' => false,
        ]);
    }

    public function isStaff(): bool
    {
        return $this->staff()->exists();
    }

    public function getUpcomingBookings($tenantId = null): HasMany
    {
        $query = $this->bookingsAsCustomer()
            ->where('start_time', '>', now())
            ->orderBy('start_time');

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        return $query;
    }

    public function getPastBookings($tenantId = null): HasMany
    {
        $query = $this->bookingsAsCustomer()
            ->where('start_time', '<', now())
            ->orderBy('start_time', 'desc');

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        return $query;
    }
}

<?php

namespace App\Models\V1\Customer;

use App\Models\V1\Booking\Booking;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Tenant\TenantUser;
use App\Models\V1\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'phone',
        'secondary_phone',
        'email',
        'date_of_birth',
        'gender',
        'email_verified_at',
        'is_global'
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'email_verified_at' => 'datetime',
        'is_global' => 'boolean'
    ];

    protected $appends = [
        'full_name'
    ];

    // ============================================
    // RELATIONSHIPS
    // ============================================

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'customer_tenants')
            ->withPivot([
                'customer_number',
                'status',
                'notes',
                'joined_at'
            ])
            ->withTimestamps();
    }

    public function activeTenants(): BelongsToMany
    {
        return $this->tenants()->wherePivot('status', 'active');
    }

    public function customerTenants(): HasMany
    {
        return $this->hasMany(CustomerTenant::class);
    }

    public function tenantsUsers(): HasMany
    {
        return $this->hasMany(TenantUser::class);
    }

    public function address(): HasOne
    {
        return $this->hasOne(CustomerAddress::class)->where('is_default', true);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function globalAddresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->where('is_global', true);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // ============================================
    // ACCESSORS
    // ============================================

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getAgeAttribute(): ?int
    {
        return $this->date_of_birth ? $this->date_of_birth->age : null;
    }

    // ============================================
    // SCOPES
    // ============================================

    public function scopeGlobal($query)
    {
        return $query->where('is_global', true);
    }

    public function scopeByTenant($query, $tenantId)
    {
        return $query->whereHas('tenants', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId);
        });
    }

    public function scopeActiveInTenant($query, $tenantId)
    {
        return $query->whereHas('tenants', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId)->where('status', 'active');
        });
    }

    public function scopeByPhone($query, $phone)
    {
        $normalizedPhone = static::normalizePhoneNumber($phone);
        return $query->where('phone', $phone)
                     ->orWhere('secondary_phone', $phone)
                     ->orWhere('phone', $normalizedPhone)
                     ->orWhere('secondary_phone', $normalizedPhone);
    }

    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('first_name', 'like', "%{$search}%")
              ->orWhere('last_name', 'like', "%{$search}%")
              ->orWhere('email', 'like', "%{$search}%")
              ->orWhere('phone', 'like', "%{$search}%")
              ->orWhere('secondary_phone', 'like', "%{$search}%")
              ->orWhereHas('customerTenants', function ($ct) use ($search) {
                  $ct->where('customer_number', 'like', "%{$search}%");
              });
        });
    }

    // ============================================
    // TENANT METHODS
    // ============================================

    public function addToTenant($tenantId, array $attributes = []): CustomerTenant
    {
        if ($this->belongsToTenant($tenantId)) {
            throw new \Exception("Customer already belongs to this tenant");
        }

        return $this->customerTenants()->create(array_merge([
            'tenant_id' => $tenantId,
            'status' => 'active',
            'joined_at' => now()
        ], $attributes));
    }

    public function removeFromTenant($tenantId): bool
    {
        return $this->customerTenants()
            ->where('tenant_id', $tenantId)
            ->delete();
    }

    public function belongsToTenant($tenantId): bool
    {
        return $this->customerTenants()
            ->where('tenant_id', $tenantId)
            ->exists();
    }

    public function isActiveInTenant($tenantId): bool
    {
        return $this->customerTenants()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->exists();
    }

    public function getCustomerNumberForTenant($tenantId): ?string
    {
        $customerTenant = $this->customerTenants()
            ->where('tenant_id', $tenantId)
            ->first();

        return $customerTenant?->customer_number;
    }

    public function getStatusInTenant($tenantId): ?string
    {
        $customerTenant = $this->customerTenants()
            ->where('tenant_id', $tenantId)
            ->first();

        return $customerTenant?->status;
    }

    public function updateStatusInTenant($tenantId, $status): bool
    {
        return $this->customerTenants()
            ->where('tenant_id', $tenantId)
            ->update(['status' => $status]);
    }

    public function getTenantsCount(): int
    {
        return $this->tenants()->count();
    }

    public function getActiveTenantsCount(): int
    {
        return $this->activeTenants()->count();
    }

    /**
     * Get the customer tenant record for a specific tenant
     */
    public function getCustomerTenantRecord($tenantId): ?CustomerTenant
    {
        return $this->customerTenants()
            ->where('tenant_id', $tenantId)
            ->first();
    }

    // ============================================
    // PHONE METHODS
    // ============================================

    public function normalizePhoneNumber($phone): string
    {
        if (empty($phone)) return '';

        // Remove all non-numeric characters
        $cleaned = preg_replace('/[^0-9]/', '', $phone);

        // Handle US numbers
        if (strlen($cleaned) == 10) {
            return $cleaned; // Store as 10 digits
        } elseif (strlen($cleaned) == 11 && substr($cleaned, 0, 1) == '1') {
            return substr($cleaned, 1); // Remove leading 1
        }

        return $cleaned; // Return as-is for international numbers
    }

    public function getFormattedPhone(): string
    {
        return $this->formatPhoneNumber($this->phone);
    }

    public function getFormattedSecondaryPhone(): string
    {
        return $this->formatPhoneNumber($this->secondary_phone);
    }

    private function formatPhoneNumber($phone): string
    {
        if (empty($phone)) return '';

        $cleaned = preg_replace('/[^0-9]/', '', $phone);

        // Format US numbers as (xxx) xxx-xxxx
        if (strlen($cleaned) == 10) {
            return sprintf('(%s) %s-%s',
                substr($cleaned, 0, 3),
                substr($cleaned, 3, 3),
                substr($cleaned, 6)
            );
        }

        return $phone; // Return original for international numbers
    }

    public function hasPhone($phone): bool
    {
        $normalizedPhone = $this->normalizePhoneNumber($phone);
        return $this->normalizePhoneNumber($this->phone) === $normalizedPhone ||
               $this->normalizePhoneNumber($this->secondary_phone) === $normalizedPhone;
    }

    // ============================================
    // HELPER METHODS
    // ============================================

    public function getName(): string
    {
        return $this->full_name ?: $this->email ?: $this->getFormattedPhone() ?: 'Guest Customer';
    }

    public function getPrimaryPhone(): string
    {
        return $this->phone ?: $this->secondary_phone ?: '';
    }

    public function getUpcomingBookings()
    {
        return $this->bookings()
                   ->where('start_time', '>', now())
                   ->orderBy('start_time')
                   ->get();
    }

    public function getBookingCount(): int
    {
        return $this->bookings()->count();
    }

    public function getBookingCountForTenant($tenantId): int
    {
        return $this->bookings()
            ->whereHas('service', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })
            ->count();
    }

    public function makeGlobal(): self
    {
        $this->update(['is_global' => true]);
        return $this;
    }

    public function makeNonGlobal(): self
    {
        $this->update(['is_global' => false]);
        return $this;
    }

    public function isGlobal(): bool
    {
        return $this->is_global;
    }

    // ============================================
    // STATIC METHODS
    // ============================================

    public static function findByPhone($phone)
    {
        return static::byPhone($phone)->first();
    }

    public static function findByEmailOrPhone($identifier)
    {
        $query = static::query();

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $query->where('email', $identifier);
        } else {
            $query->byPhone($identifier);
        }

        return $query->first();
    }

    public static function findByTenantAndIdentifier($tenantId, $identifier)
    {
        $customer = static::findByEmailOrPhone($identifier);

        if ($customer && $customer->belongsToTenant($tenantId)) {
            return $customer;
        }

        return null;
    }
}

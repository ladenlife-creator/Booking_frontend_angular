<?php

namespace App\Models\V1\Customer;

use App\Models\V1\Tenant\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = [
        'tenant_id',
        'customer_id',
        'type',
        'street_address',
        'city',
        'state',
        'postal_code',
        'country',
        'is_default',
        'is_global'
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_global' => 'boolean'
    ];

    // ============================================
    // BOOT METHOD
    // ============================================

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($address) {
            // Se não tem tenant_id, marcar como global
            if (empty($address->tenant_id)) {
                $address->is_global = true;
            }
        });
    }

    // ============================================
    // RELATIONSHIPS
    // ============================================

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    // ============================================
    // SCOPES
    // ============================================

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeGlobal($query)
    {
        return $query->where('is_global', true);
    }

    public function scopeByTenant($query, $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeForCustomerAndTenant($query, $customerId, $tenantId = null)
    {
        $query->where('customer_id', $customerId);

        if ($tenantId) {
            $query->where(function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)
                  ->orWhere('is_global', true);
            });
        } else {
            $query->where('is_global', true);
        }

        return $query;
    }

    // ============================================
    // HELPER METHODS
    // ============================================

    public function getFullAddress(): string
    {
        $parts = array_filter([
            $this->street_address,
            $this->city,
            $this->state,
            $this->postal_code,
            $this->country
        ]);

        return implode(', ', $parts);
    }

    public function getShortAddress(): string
    {
        $parts = array_filter([
            $this->city,
            $this->state
        ]);

        return implode(', ', $parts);
    }

    public function setAsDefault($tenantId = null)
    {
        $query = $this->customer->addresses()->where('id', '!=', $this->id);

        if ($tenantId) {
            // Remove default apenas para endereços do mesmo tenant ou globais
            $query->where(function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)
                  ->orWhere('is_global', true);
            });
        } else {
            // Remove default apenas para endereços globais
            $query->where('is_global', true);
        }

        $query->update(['is_default' => false]);

        // Set this address as default
        $this->update(['is_default' => true]);

        return $this;
    }

    public function setAsGlobal()
    {
        $this->update([
            'is_global' => true,
            'tenant_id' => null
        ]);

        return $this;
    }

    public function assignToTenant($tenantId)
    {
        $this->update([
            'tenant_id' => $tenantId,
            'is_global' => false
        ]);

        return $this;
    }

    public function isDefault(): bool
    {
        return $this->is_default;
    }

    public function isGlobal(): bool
    {
        return $this->is_global;
    }

    public function belongsToTenant($tenantId): bool
    {
        return $this->tenant_id == $tenantId;
    }

    public function isAccessibleByTenant($tenantId): bool
    {
        return $this->is_global || $this->belongsToTenant($tenantId);
    }

    // ============================================
    // STATIC METHODS
    // ============================================

    public static function getAvailableForCustomerAndTenant($customerId, $tenantId = null)
    {
        $query = static::where('customer_id', $customerId);

        if ($tenantId) {
            $query->where(function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)
                  ->orWhere('is_global', true);
            });
        } else {
            $query->where('is_global', true);
        }

        return $query->orderBy('is_default', 'desc')
                    ->orderBy('is_global', 'desc')
                    ->orderBy('created_at', 'desc')
                    ->get();
    }

    // ============================================
    // CONSTANTS
    // ============================================

    const TYPE_HOME = 'home';
    const TYPE_WORK = 'work';
    const TYPE_BILLING = 'billing';
    const TYPE_SHIPPING = 'shipping';
    const TYPE_OTHER = 'other';

    public static function getTypes(): array
    {
        return [
            self::TYPE_HOME => 'Home',
            self::TYPE_WORK => 'Work',
            self::TYPE_BILLING => 'Billing',
            self::TYPE_SHIPPING => 'Shipping',
            self::TYPE_OTHER => 'Other'
        ];
    }
}
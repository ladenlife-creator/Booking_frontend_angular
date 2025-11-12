<?php

namespace App\Models\V1\Customer;

use App\Models\V1\Customer\Customer;
use App\Models\V1\Tenant\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CustomerTenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'tenant_id',
        'customer_number',
        'status',
        'notes',
        'joined_at'
    ];

    protected $casts = [
        'joined_at' => 'datetime'
    ];


    // ============================================
    // BOOT METHOD
    // ============================================

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($customerTenant) {
            // Gerar customer_number automático se não fornecido
            if (empty($customerTenant->customer_number)) {
                $customerTenant->customer_number = static::generateCustomerNumber($customerTenant->tenant_id);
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

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeByTenant($query, $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByCustomer($query, $customerId)
    {
        return $query->where('customer_id', $customerId);
    }

    // ============================================
    // HELPER METHODS
    // ============================================

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function activate()
    {
        $this->update(['status' => 'active']);
        return $this;
    }

    public function deactivate()
    {
        $this->update(['status' => 'inactive']);
        return $this;
    }

    public function suspend()
    {
        $this->update(['status' => 'suspended']);
        return $this;
    }

    /**
     * Gerar número único do cliente para o tenant
     */
    public static function generateCustomerNumber($tenantId): string
    {
        $prefix = 'CUST';
        $lastCustomer = static::where('tenant_id', $tenantId)
            ->where('customer_number', 'like', $prefix . '%')
            ->orderBy('customer_number', 'desc')
            ->first();

        if ($lastCustomer) {
            $lastNumber = (int) substr($lastCustomer->customer_number, strlen($prefix));
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Verificar se customer pode ser adicionado ao tenant
     */
    public static function canAddToTenant($customerId, $tenantId): bool
    {
        return !static::where('customer_id', $customerId)
            ->where('tenant_id', $tenantId)
            ->exists();
    }

    // ============================================
    // CONSTANTS
    // ============================================

    const STATUS_ACTIVE = 'active';
    const STATUS_INACTIVE = 'inactive';
    const STATUS_SUSPENDED = 'suspended';

    public static function getStatuses(): array
    {
        return [
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_SUSPENDED => 'Suspended'
        ];
    }
}


<?php

namespace App\Models\V1\Service;

use App\Models\V1\Traits\Tenantable;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Location\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceProvider extends Model
{
    use Tenantable;

    protected $fillable = [
        'tenant_id',
        'service_id',
        'staff_id',
        'location_id',
        'custom_price',
        'custom_duration',
        'is_active'
    ];

    protected $casts = [
        'custom_price' => 'decimal:2',
        'custom_duration' => 'integer',
        'is_active' => 'boolean'
    ];

    // Relationships
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    // Helper methods
    public function getEffectivePrice(): float
    {
        return $this->custom_price ?? $this->service->price;
    }

    public function getEffectiveDuration(): int
    {
        return $this->custom_duration ?? $this->service->duration;
    }

    public function isActive(): bool
    {
        return $this->is_active && $this->service->isActive();
    }
}

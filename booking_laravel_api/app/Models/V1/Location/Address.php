<?php
namespace App\Models\Location;

use App\Models\V1\Location\Location;
use App\Models\V1\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    use Tenantable;

    protected $fillable = [
        'tenant_id',
        'location_id',
        'street_address',
        'city',
        'state',
        'postal_code',
        'country',
        'latitude',
        'longitude'
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8'
    ];

    // Relationships
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    // Helper methods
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
}
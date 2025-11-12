<?php
namespace App\Models\V1\Service;

use App\Models\V1\Service\ServiceProvider;
use App\Models\V1\Service\ServiceCategory;
use App\Models\V1\Traits\Tenantable;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Location\Location;
use App\Models\V1\Booking\Booking;
use App\Models\V1\Tenant\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Service extends Model
{
    use Tenantable;

    protected $fillable = [
        'tenant_id',
        'service_category_id',
        'name',
        'description',
        'duration',
        'price',
        'deposit_amount',
        'buffer_time_before',
        'buffer_time_after',
        'prerequisites',
        'images',
        'requires_consultation',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'duration' => 'integer',
        'price' => 'decimal:2',
        'deposit_amount' => 'decimal:2',
        'buffer_time_before' => 'integer',
        'buffer_time_after' => 'integer',
        'requires_consultation' => 'boolean',
        'is_active' => 'boolean',
        'prerequisites' => 'array',
        'images' => 'array',
        'sort_order' => 'integer',
    ];

    // Relationships
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'staff_service')
                    ->withTimestamps();
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_service')
                    ->withTimestamps();
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function providers(): HasMany
    {
        return $this->hasMany(ServiceProvider::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function reviews()
    {
        return $this->hasManyThrough(
            \App\Models\V1\Review\Review::class,
            Staff::class,
            'id', // Foreign key on staff table
            'staff_id', // Foreign key on reviews table
            'id', // Local key on services table
            'id' // Local key on staff table
        );
    }

    // Helper methods
    public function getTotalDuration(): int
    {
        return $this->duration + $this->preparation_time + $this->cleanup_time;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isAvailableForAdvanceBooking($daysInAdvance): bool
    {
        if ($this->min_advance_booking && $daysInAdvance < $this->min_advance_booking) {
            return false;
        }

        if ($this->max_advance_booking && $daysInAdvance > $this->max_advance_booking) {
            return false;
        }

        return true;
    }

    public function getFormattedPrice(): string
    {
        return number_format($this->price, 2);
    }

    public function getFormattedDuration(): string
    {
        $hours = floor($this->duration / 60);
        $minutes = $this->duration % 60;

        if ($hours > 0) {
            return $hours . 'h ' . ($minutes > 0 ? $minutes . 'm' : '');
        }

        return $minutes . 'm';
    }
}

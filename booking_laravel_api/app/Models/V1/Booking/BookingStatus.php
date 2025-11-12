<?php
namespace App\Models\V1\Booking;

use App\Models\V1\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingStatus extends Model
{
    use Tenantable;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'description',
        'color',
        'is_active',
        'is_default',
        'sort_order'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer'
    ];

    // Relationships
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'status', 'slug');
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    // Helper methods
    public function isActive(): bool
    {
        return $this->is_active;
    }

    public function isDefault(): bool
    {
        return $this->is_default;
    }

    public static function getDefaultStatus()
    {
        return static::default()->first();
    }

    public function getBookingsCount(): int
    {
        return $this->bookings()->count();
    }
}
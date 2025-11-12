<?php
namespace App\Models\V1\Location;

use App\Models\V1\Abstracts\BookableEntity;
use App\Models\V1\Service\Service;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Booking\Booking;
use App\Models\V1\Traits\HasSchedule;
use App\Models\V1\Traits\Tenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\V1\Tenant\Tenant;

class Location extends Model
{
    use HasFactory, Tenantable, HasSchedule;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'address',
        'city',
        'state',
        'postal_code',
        'country',
        'latitude',
        'longitude',
        'phone',
        'email',
        'amenities',
        'images',
        'is_active',
        'max_capacity',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'amenities' => 'array',
        'images' => 'array',
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'amenities' => '[]',
        'images' => '[]',
        'is_active' => true,

    ];

    // Relationships
    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'staff_location')
            ->withPivot(['is_primary'])
            ->withTimestamps();
    }

    public function primaryStaff(): BelongsToMany
    {
        return $this->staff()->wherePivot('is_primary', true);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByCity($query, $city)
    {
        return $query->where('city', $city);
    }

    public function scopeByState($query, $state)
    {
        return $query->where('state', $state);
    }

    public function scopeNearCoordinates($query, $latitude, $longitude, $radiusKm = 50)
    {
        return $query->whereRaw(
            "(6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) <= ?",
            [$latitude, $longitude, $latitude, $radiusKm]
        );
    }

    public function scopeSearch($query, $term)
    {
        return $query->where(function($q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
              ->orWhere('address', 'like', "%{$term}%")
              ->orWhere('city', 'like', "%{$term}%")
              ->orWhere('description', 'like', "%{$term}%");
        });
    }

    // Methods
    public function getFullAddress(): string
    {
        $parts = array_filter([
            $this->address,
            $this->city,
            $this->state,
            $this->postal_code
        ]);

        return implode(', ', $parts);
    }

    public function getDisplayName(): string
    {
        return $this->name;
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude && $this->longitude;
    }

    public function getDistanceFrom($latitude, $longitude): float
    {
        if (!$this->hasCoordinates()) {
            return 0;
        }

        $earthRadius = 6371; // Earth's radius in kilometers

        $latDelta = deg2rad($latitude - $this->latitude);
        $lonDelta = deg2rad($longitude - $this->longitude);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
             cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) *
             sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    public function hasAmenity($amenity): bool
    {
        return in_array($amenity, $this->amenities ?? []);
    }

    public function addAmenity($amenity): self
    {
        $amenities = $this->amenities ?? [];
        if (!in_array($amenity, $amenities)) {
            $amenities[] = $amenity;
            $this->amenities = $amenities;
        }
        return $this;
    }

    public function removeAmenity($amenity): self
    {
        $amenities = $this->amenities ?? [];
        $this->amenities = array_values(array_filter($amenities, fn($a) => $a !== $amenity));
        return $this;
    }

    public function getAmenitiesList(): array
    {
        return $this->amenities ?? [];
    }

    public function hasImage($imageUrl): bool
    {
        return in_array($imageUrl, $this->images ?? []);
    }

    public function addImage($imageUrl): self
    {
        $images = $this->images ?? [];
        if (!in_array($imageUrl, $images)) {
            $images[] = $imageUrl;
            $this->images = $images;
        }
        return $this;
    }

    public function removeImage($imageUrl): self
    {
        $images = $this->images ?? [];
        $this->images = array_values(array_filter($images, fn($img) => $img !== $imageUrl));
        return $this;
    }

    public function getImagesList(): array
    {
        return $this->images ?? [];
    }

    public function getPrimaryImage(): ?string
    {
        $images = $this->images ?? [];
        return $images[0] ?? null;
    }

    public function getActiveStaffCount(): int
    {
        return $this->staff()->active()->count();
    }

    public function getAvailableServices(): \Illuminate\Database\Eloquent\Collection
    {
        return Service::whereHas('staff.locations', function($q) {
            $q->where('location_id', $this->id);
        })->with(['serviceCategory'])->get();
    }

    public function getTodaysBookingsCount(): int
    {
        return $this->bookings()
            ->whereDate('start_time', today())
            ->whereHas('status', function($q) {
                $q->where('is_final', false);
            })
            ->count();
    }

    public function getCurrentCapacityUtilization(): float
    {
        if (!$this->max_capacity) {
            return 0;
        }

        $currentBookings = $this->getTodaysBookingsCount();
        return min(($currentBookings / $this->max_capacity) * 100, 100);
    }

    public function canAcceptMoreBookings(): bool
    {
        if (!$this->max_capacity) {
            return true;
        }

        return $this->getTodaysBookingsCount() < $this->max_capacity;
    }

    public function getOperatingHours($dayOfWeek = null): array
    {
        $dayOfWeek = $dayOfWeek ?? now()->dayOfWeek;

        $schedule = $this->schedules()
            ->where('type', 'regular')
            ->where('day_of_week', $dayOfWeek)
            ->where('is_available', true)
            ->first();

        return $schedule ? [
            'start_time' => $schedule->start_time,
            'end_time' => $schedule->end_time,
            'is_open' => true
        ] : [
            'start_time' => null,
            'end_time' => null,
            'is_open' => false
        ];
    }

    public function isOpenNow(): bool
    {
        $hours = $this->getOperatingHours();
        if (!$hours['is_open']) {
            return false;
        }

        $now = now()->format('H:i:s');
        return $now >= $hours['start_time'] && $now <= $hours['end_time'];
    }

    public function getNextOpenTime(): ?\Carbon\Carbon
    {
        $today = now();

        for ($i = 0; $i < 7; $i++) {
            $checkDate = $today->copy()->addDays($i);
            $hours = $this->getOperatingHours($checkDate->dayOfWeek);

            if ($hours['is_open']) {
                $openTime = $checkDate->copy()->setTimeFromTimeString($hours['start_time']);

                if ($i === 0 && $openTime > now()) {
                    return $openTime; // Today but later
                } elseif ($i > 0) {
                    return $openTime; // Future day
                }
            }
        }

        return null; // No opening hours found in the next 7 days
    }

    public function getContactInfo(): array
    {
        return [
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->getFullAddress(),
            'coordinates' => $this->hasCoordinates() ? [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude
            ] : null
        ];
    }

    public function getMapUrl(): string
    {
        if ($this->hasCoordinates()) {
            return "https://maps.google.com/maps?q={$this->latitude},{$this->longitude}";
        }

        return "https://maps.google.com/maps?q=" . urlencode($this->getFullAddress());
    }
}

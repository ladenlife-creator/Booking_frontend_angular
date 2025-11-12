<?php

namespace App\Models\V1\Tenant;

use App\Models\V1\Booking\Booking;
use App\Models\V1\Customer\Customer;
use App\Models\V1\Customer\CustomerAddress;
use App\Models\V1\Location\Location;
use App\Models\V1\Role\Role;
use App\Models\V1\Schedule\Schedule;
use App\Models\V1\Service\Service;
use App\Models\V1\Service\ServiceCategory;
use App\Models\V1\Staff\Staff;
use App\Models\V1\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'domain',
        'business_type',
        'settings',
        'email',
        'phone',
        'website',
        'description',
        'logo_url',
        'is_active',
        'trial_ends_at',
        'subscription_ends_at',
        'owner_id',
    ];

    protected $casts = [
        'settings' => 'array',
        'is_active' => 'boolean',
        'trial_ends_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
    ];

    protected $attributes = [
        'settings' => '{}',
        'is_active' => true,
    ];


    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    // public function users()
    // {
    //     return $this->hasMany(User::class);
    // }


    // Relationships
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_users')
            ->withPivot(['role_id', 'is_active', 'joined_at'])
            ->withTimestamps();
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function serviceCategories(): HasMany
    {
        return $this->hasMany(ServiceCategory::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }


    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function customersAdresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }



    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByDomain($query, $domain)
    {
        return $query->where('domain', $domain);
    }

    public function scopeByBusinessType($query, $type)
    {
        return $query->where('business_type', $type);
    }

    // Methods
    public function getSetting($key, $default = null)
    {
        return data_get($this->settings, $key, $default);
    }

    public function setSetting($key, $value)
    {
        $settings = $this->settings ?? [];
        data_set($settings, $key, $value);
        $this->settings = $settings;
        return $this;
    }

    public function hasUser(User $user): bool
    {
        return $this->users()->where('user_id', $user->id)->exists();
    }

    public function getUserRole(User $user): ?Role
    {
        $tenantUser = $this->users()->where('user_id', $user->id)->first();
        return $tenantUser ? Role::find($tenantUser->pivot->role_id) : null;
    }

    public function isOnTrial(): bool
    {
        return $this->trial_ends_at && $this->trial_ends_at->isFuture();
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription_ends_at && $this->subscription_ends_at->isFuture();
    }

    public function canAcceptBookings(): bool
    {
        return $this->is_active && ($this->isOnTrial() || $this->hasActiveSubscription());
    }
}

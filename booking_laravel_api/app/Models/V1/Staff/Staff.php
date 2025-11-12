<?php

namespace App\Models\V1\Staff;

use App\Models\V1\Abstracts\BookableEntity;
use App\Models\V1\Location\Location;
use App\Models\V1\Schedule\Schedule;
use App\Models\V1\Service\Service;
use App\Models\V1\Booking\Booking;
use App\Models\V1\User\User;
use App\Models\V1\Review\Review;
use App\Models\V1\Staff\WorkingHours;
use App\Models\V1\Staff\StaffBreak;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Carbon\Carbon;

class Staff extends BookableEntity
{
    use HasFactory;

    protected $table = 'staff';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'title',
        'bio',
        'specialties',
        'certifications',
        'hourly_rate',
        'commission_rate',
        'hire_date',
        'employee_id',
        'availability_preferences',
        'accepts_walk_ins',
        'max_bookings_per_day',
        'color_hex',
        'is_active',
    ];

    protected $casts = [
        'specialties' => 'array',
        'certifications' => 'array',
        'hourly_rate' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'hire_date' => 'date',
        'availability_preferences' => 'array',
        'accepts_walk_ins' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'specialties' => '[]',
        'certifications' => '[]',
        'availability_preferences' => '{}',
        'accepts_walk_ins' => true,
        'is_active' => true,
        'color_hex' => '#0066CC',
        'commission_rate' => 0,
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'staff_service')
            ->withPivot(['custom_price', 'custom_duration'])
            ->withTimestamps();
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'staff_location')
            ->withPivot(['is_primary'])
            ->withTimestamps();
    }

    public function primaryLocation(): BelongsToMany
    {
        return $this->locations()->wherePivot('is_primary', true);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHours::class);
    }

    public function breaks(): MorphMany
    {
        return $this->morphMany(\App\Models\V1\Staff\StaffBreak::class, 'breakable');
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeAcceptsWalkIns($query)
    {
        return $query->where('accepts_walk_ins', true);
    }

    public function scopeByService($query, $serviceId)
    {
        return $query->whereHas('services', function ($q) use ($serviceId) {
            $q->where('service_id', $serviceId);
        });
    }

    public function scopeByLocation($query, $locationId)
    {
        return $query->whereHas('locations', function ($q) use ($locationId) {
            $q->where('location_id', $locationId);
        });
    }

    public function scopeAvailableForService($query, $serviceId)
    {
        return $query->active()
            ->whereHas('services', function ($q) use ($serviceId) {
                $q->where('service_id', $serviceId);
            });
    }

    public function isAvailableToday(): bool
    {
        $today = now();
        $dayOfWeek = $today->dayOfWeek;

        // Check if staff has any schedules for today
        $hasSchedule = $this->schedules()
            ->where(function ($query) use ($today, $dayOfWeek) {
                $query->where('day_of_week', $dayOfWeek)
                    ->orWhere('specific_date', $today->format('Y-m-d'));
            })
            ->where('is_available', true)
            ->exists();

        if (!$hasSchedule) {
            return false;
        }

        // Check if staff is on break
        if ($this->isOnBreak()) {
            return false;
        }

        // Check if staff has reached max bookings for today
        $todayBookings = $this->getTodaysBookings()->count();
        if ($this->max_bookings_per_day && $todayBookings >= $this->max_bookings_per_day) {
            return false;
        }

        return true;
    }


    // Methods from BookableEntity abstract
    public function getDisplayName(): string
    {
        return $this->user->name;
    }

    public function getDisplayTitle(): string
    {
        return $this->title ?: 'Staff Member';
    }

    public function getFullDisplayName(): string
    {
        return $this->getDisplayName() . ($this->title ? " - {$this->title}" : '');
    }

    public function canProvideService($serviceId): bool
    {
        return $this->services()->where('service_id', $serviceId)->exists();
    }

    public function getServicePrice($serviceId): ?float
    {
        $service = $this->services()->where('service_id', $serviceId)->first();
        if (!$service) {
            return null;
        }

        // Return custom price if set, otherwise default service price
        return $service->pivot->custom_price ?: $service->price;
    }

    public function getServiceDuration($serviceId): ?int
    {
        $service = $this->services()->where('service_id', $serviceId)->first();
        if (!$service) {
            return null;
        }

        // Return custom duration if set, otherwise default service duration
        return $service->pivot->custom_duration ?: $service->duration;
    }

    public function hasSpecialty($specialty): bool
    {
        return in_array($specialty, $this->specialties ?? []);
    }

    public function addSpecialty($specialty): self
    {
        $specialties = $this->specialties ?? [];
        if (!in_array($specialty, $specialties)) {
            $specialties[] = $specialty;
            $this->specialties = $specialties;
        }
        return $this;
    }

    public function removeSpecialty($specialty): self
    {
        $specialties = $this->specialties ?? [];
        $this->specialties = array_values(array_filter($specialties, fn($s) => $s !== $specialty));
        return $this;
    }

    public function hasCertification($certification): bool
    {
        return in_array($certification, $this->certifications ?? []);
    }

    public function addCertification($certification): self
    {
        $certifications = $this->certifications ?? [];
        if (!in_array($certification, $certifications)) {
            $certifications[] = $certification;
            $this->certifications = $certifications;
        }
        return $this;
    }

    public function removeCertification($certification): self
    {
        $certifications = $this->certifications ?? [];
        $this->certifications = array_values(array_filter($certifications, fn($c) => $c !== $certification));
        return $this;
    }

    public function getAvailabilityPreference($key, $default = null)
    {
        return data_get($this->availability_preferences, $key, $default);
    }

    public function setAvailabilityPreference($key, $value): self
    {
        $preferences = $this->availability_preferences ?? [];
        data_set($preferences, $key, $value);
        $this->availability_preferences = $preferences;
        return $this;
    }

    public function isAvailableAtLocation($locationId): bool
    {
        return $this->locations()->where('location_id', $locationId)->exists();
    }

    public function getPrimaryLocationId(): ?int
    {
        return $this->primaryLocation()->first()?->id;
    }

    public function setPrimaryLocation($locationId): self
    {
        // Remove primary flag from all locations
        $this->locations()->updateExistingPivot(
            $this->locations()->pluck('location_id'),
            ['is_primary' => false]
        );

        // Set new primary location
        if ($this->isAvailableAtLocation($locationId)) {
            $this->locations()->updateExistingPivot($locationId, ['is_primary' => true]);
        }

        return $this;
    }

    public function getYearsOfExperience(): int
    {
        if (!$this->hire_date) {
            return 0;
        }

        return $this->hire_date->diffInYears(now());
    }

    public function getCompletedBookingsCount(): int
    {
        return $this->bookings()
            ->where('booking_status_id', $this->getCompletedStatusId())
            ->count();
    }

    public function getAverageRating(): float
    {
        // This would require a ratings table/system
        // For now, return a default or calculated value
        return 4.5; // Placeholder
    }

    public function getTodaysBookings(): HasMany
    {
        return $this->bookings()
            ->whereDate('start_time', today())
            ->orderBy('start_time');
    }

    public function getUpcomingBookings($days = 7): HasMany
    {
        return $this->bookings()
            ->whereBetween('start_time', [now(), now()->addDays($days)])
            ->orderBy('start_time');
    }

    public function calculateEarnings($startDate = null, $endDate = null): array
    {
        $query = $this->bookings()
            ->where('booking_status_id', $this->getCompletedStatusId());

        if ($startDate) {
            $query->whereDate('start_time', '>=', $startDate);
        }

        if ($endDate) {
            $query->whereDate('start_time', '<=', $endDate);
        }

        $totalRevenue = $query->sum('price');
        $commission = $totalRevenue * ($this->commission_rate / 100);

        return [
            'total_revenue' => $totalRevenue,
            'commission_earned' => $commission,
            'bookings_count' => $query->count(),
        ];
    }

    public function isOnBreak(): bool
    {
        $now = now();
        return $this->schedules()
            ->where('type', 'break')
            ->where(function ($query) use ($now) {
                $query->where('specific_date', $now->format('Y-m-d'))
                    ->orWhere('day_of_week', $now->dayOfWeek);
            })
            ->where('start_time', '<=', $now->format('H:i:s'))
            ->where('end_time', '>=', $now->format('H:i:s'))
            ->exists();
    }

    public function getNextBreak(): ?Schedule
    {
        $now = now();
        return $this->schedules()
            ->where('type', 'break')
            ->where(function ($query) use ($now) {
                $query->where('specific_date', $now->format('Y-m-d'))
                    ->orWhere('day_of_week', $now->dayOfWeek);
            })
            ->where('start_time', '>', $now->format('H:i:s'))
            ->orderBy('start_time')
            ->first();
    }


    /**
     * Get the completed booking status ID
     * This should match your booking statuses system
     */
    protected function getCompletedStatusId(): int
    {
        return 3; // Assuming 3 is the completed status
    }

    /**
     * Get available booking slots for a specific date
     */
    public function getAvailableBookingSlots(string $date, int $serviceDuration = 60, int $slotInterval = 30): array
    {
        $slots = [];
        $searchDate = Carbon::parse($date);

        // Get working hours for this date
        $workingHours = $this->workingHours()
            ->where('date', $date)
            ->where('is_available', true)
            ->orderBy('start_time')
            ->get();

        // If no specific working hours, get regular schedule
        if ($workingHours->isEmpty()) {
            $dayOfWeek = $searchDate->dayOfWeek;
            $schedules = $this->schedules()
                ->where('day_of_week', $dayOfWeek)
                ->where('is_available', true)
                ->where('type', 'regular')
                ->orderBy('start_time')
                ->get();

            foreach ($schedules as $schedule) {
                $workingHours->push((object)[
                    'start_time' => $schedule->start_time,
                    'end_time' => $schedule->end_time,
                    'break_start' => null,
                    'break_end' => null,
                ]);
            }
        }

        foreach ($workingHours as $hours) {
            // Parse times properly by combining date and time
            $startTime = Carbon::parse($date)->setTimeFromTimeString($hours->start_time);
            $endTime = Carbon::parse($date)->setTimeFromTimeString($hours->end_time);

            // Generate slots
            $currentTime = $startTime->copy();
            while ($currentTime->copy()->addMinutes($serviceDuration)->lte($endTime)) {
                // Check if this slot conflicts with existing bookings
                $hasConflict = $this->bookings()
                    ->where('start_time', '<=', $currentTime)
                    ->where('end_time', '>', $currentTime)
                    ->whereNotIn('booking_status_id', [5, 6]) // Not cancelled or no-show
                    ->exists();

                // Check if this slot conflicts with breaks
                if ($hours->break_start && $hours->break_end) {
                    $breakStart = Carbon::parse($date)->setTimeFromTimeString($hours->break_start);
                    $breakEnd = Carbon::parse($date)->setTimeFromTimeString($hours->break_end);

                    if ($currentTime->gte($breakStart) && $currentTime->lt($breakEnd)) {
                        $hasConflict = true;
                    }
                }

                if (!$hasConflict) {
                    $slots[] = [
                        'datetime' => $currentTime->toDateTimeString(),
                        'time' => $currentTime->format('H:i'),
                        'formatted_time' => $currentTime->format('g:i A'),
                    ];
                }

                $currentTime->addMinutes($slotInterval);
            }
        }

        return $slots;
    }

    /**
     * Get schedules relationship (if not already defined)
     */
    public function schedules(): MorphMany
    {
        return $this->morphMany(Schedule::class, 'schedulable');
    }

    /**
     * Check if staff member has reached max bookings for a date
     */
    public function hasReachedMaxBookings(string $date = null): bool
    {
        if (!$this->max_bookings_per_day) {
            return false;
        }

        $date = $date ?: now()->format('Y-m-d');

        $bookingsCount = $this->bookings()
            ->whereDate('start_time', $date)
            ->whereNotIn('booking_status_id', [5, 6]) // Not cancelled or no-show
            ->count();

        return $bookingsCount >= $this->max_bookings_per_day;
    }

    /**
     * Get staff earnings for a specific period
     */
    public function getEarningsForPeriod($startDate, $endDate): array
    {
        $bookings = $this->bookings()
            ->where('booking_status_id', $this->getCompletedStatusId())
            ->whereBetween('start_time', [$startDate, $endDate])
            ->get();

        $totalRevenue = $bookings->sum('price');
        $commissionEarned = $totalRevenue * ($this->commission_rate / 100);
        $bookingsCount = $bookings->count();

        return [
            'total_revenue' => $totalRevenue,
            'commission_earned' => $commissionEarned,
            'net_earnings' => $totalRevenue - $commissionEarned,
            'bookings_count' => $bookingsCount,
            'average_booking_value' => $bookingsCount > 0 ? $totalRevenue / $bookingsCount : 0,
        ];
    }

    /**
     * Get popular services for this staff member
     */
    public function getPopularServices($limit = 5)
    {
        return $this->bookings()
            ->with('service')
            ->where('booking_status_id', $this->getCompletedStatusId())
            ->get()
            ->groupBy('service_id')
            ->map(function ($bookings) {
                $service = $bookings->first()->service;
                return [
                    'service' => $service,
                    'bookings_count' => $bookings->count(),
                    'total_revenue' => $bookings->sum('price'),
                ];
            })
            ->sortByDesc('bookings_count')
            ->take($limit);
    }

    /**
     * Get staff utilization rate for a period
     */
    public function getUtilizationRate($startDate, $endDate): float
    {
        // Get total available hours
        $totalAvailableMinutes = 0;
        $period = Carbon::parse($startDate);
        $endPeriod = Carbon::parse($endDate);

        while ($period->lte($endPeriod)) {
            $dayOfWeek = $period->dayOfWeek;

            // Check for specific working hours
            $workingHours = $this->workingHours()
                ->where('date', $period->format('Y-m-d'))
                ->where('is_available', true)
                ->get();

            if ($workingHours->isEmpty()) {
                // Use regular schedule
                $schedules = $this->schedules()
                    ->where('day_of_week', $dayOfWeek)
                    ->where('is_available', true)
                    ->where('type', 'regular')
                    ->get();

                foreach ($schedules as $schedule) {
                    $start = Carbon::parse($schedule->start_time);
                    $end = Carbon::parse($schedule->end_time);
                    $totalAvailableMinutes += $end->diffInMinutes($start);
                }
            } else {
                foreach ($workingHours as $hours) {
                    $start = Carbon::parse($hours->start_time);
                    $end = Carbon::parse($hours->end_time);
                    $totalAvailableMinutes += $end->diffInMinutes($start);

                    // Subtract break time
                    if ($hours->break_start && $hours->break_end) {
                        $breakStart = Carbon::parse($hours->break_start);
                        $breakEnd = Carbon::parse($hours->break_end);
                        $totalAvailableMinutes -= $breakEnd->diffInMinutes($breakStart);
                    }
                }
            }

            $period->addDay();
        }

        // Get total booked minutes
        $totalBookedMinutes = $this->bookings()
            ->whereBetween('start_time', [$startDate, $endDate])
            ->where('booking_status_id', $this->getCompletedStatusId())
            ->get()
            ->sum(function ($booking) {
                return Carbon::parse($booking->start_time)->diffInMinutes(Carbon::parse($booking->end_time));
            });

        return $totalAvailableMinutes > 0 ? ($totalBookedMinutes / $totalAvailableMinutes) * 100 : 0;
    }

    /**
     * Check if staff can work at a specific location
     */
    public function canWorkAtLocation($locationId): bool
    {
        return $this->locations()->where('location_id', $locationId)->exists();
    }

    /**
     * Get next upcoming booking
     */
    public function getNextUpcomingBooking(): ?Booking
    {
        return $this->bookings()
            ->where('start_time', '>', now())
            ->whereNotIn('booking_status_id', [5, 6]) // Not cancelled or no-show
            ->orderBy('start_time')
            ->first();
    }

    /**
     * Get staff performance summary
     */
    public function getPerformanceSummary($days = 30): array
    {
        $startDate = now()->subDays($days);
        $endDate = now();

        $bookings = $this->bookings()
            ->whereBetween('start_time', [$startDate, $endDate])
            ->get();

        $completedBookings = $bookings->where('booking_status_id', $this->getCompletedStatusId());
        $cancelledBookings = $bookings->where('booking_status_id', 5);

        return [
            'total_bookings' => $bookings->count(),
            'completed_bookings' => $completedBookings->count(),
            'cancelled_bookings' => $cancelledBookings->count(),
            'completion_rate' => $bookings->count() > 0 ? ($completedBookings->count() / $bookings->count()) * 100 : 0,
            'total_revenue' => $completedBookings->sum('price'),
            'average_rating' => $this->reviews()->where('created_at', '>=', $startDate)->avg('rating') ?? 0,
            'reviews_count' => $this->reviews()->where('created_at', '>=', $startDate)->count(),
        ];
    }
}

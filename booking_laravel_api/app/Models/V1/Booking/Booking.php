<?php

namespace App\Models\V1\Booking;

use App\Models\V1\Location\Location;
use App\Models\V1\Service\Service;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Customer\Customer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\V1\Traits\Tenantable;
use App\Models\V1\User\User;
use Carbon\Carbon;

class Booking extends Model
{
    use HasFactory, Tenantable;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'location_id',
        'staff_id',
        'service_id',
        'rating',
        'booking_status_id',
        'booking_number',
        'start_time',
        'end_time',
        'duration',
        'price',
        'deposit_paid',
        'total_paid',
        'customer_notes',
        'staff_notes',
        'cancellation_reason',
        'cancelled_at',
        'cancelled_by',
        'metadata',
        'is_public_booking',
        'special_requests',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'price' => 'decimal:2',
        'deposit_paid' => 'decimal:2',
        'total_paid' => 'decimal:2',
        'rating' => 'float',
        'cancelled_at' => 'datetime',
        'metadata' => 'array',
        'is_public_booking' => 'boolean',
    ];

    protected $attributes = [
        'deposit_paid' => 0,
        'total_paid' => 0,
        'metadata' => '{}',
        'is_public_booking' => false,
    ];

    // Boot method to generate booking number and set defaults
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($booking) {
            if (empty($booking->booking_number)) {
                $booking->booking_number = static::generateBookingNumber();
            }

            // Set end_time if not provided
            if (empty($booking->end_time) && !empty($booking->start_time) && !empty($booking->duration)) {
                $booking->end_time = Carbon::parse($booking->start_time)->addMinutes($booking->duration);
            }

            // Set default status if not provided
            if (empty($booking->booking_status_id)) {
                $defaultStatus = BookingStatus::where('slug', 'pending')->first();
                if ($defaultStatus) {
                    $booking->booking_status_id = $defaultStatus->id;
                }
            }
        });

        static::updating(function ($booking) {
            // Update end_time if start_time or duration changed
            if ($booking->isDirty(['start_time', 'duration'])) {
                $booking->end_time = Carbon::parse($booking->start_time)->addMinutes($booking->duration);
            }
        });
    }

    // Relationships
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(BookingStatus::class, 'booking_status_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(BookingHistory::class);
    }

    // Scopes
    public function scopeByStatus($query, $statusId)
    {
        return $query->where('booking_status_id', $statusId);
    }

    public function scopeByCustomer($query, $customerId)
    {
        return $query->where('customer_id', $customerId);
    }

    public function scopeByStaff($query, $staffId)
    {
        return $query->where('staff_id', $staffId);
    }

    public function scopeByLocation($query, $locationId)
    {
        return $query->where('location_id', $locationId);
    }

    public function scopeByService($query, $serviceId)
    {
        return $query->where('service_id', $serviceId);
    }

    public function scopeToday($query)
    {
        return $query->whereDate('start_time', today());
    }

    public function scopeUpcoming($query)
    {
        return $query->where('start_time', '>', now());
    }

    public function scopePast($query)
    {
        return $query->where('start_time', '<', now());
    }

    public function scopeThisWeek($query)
    {
        return $query->whereBetween('start_time', [
            now()->startOfWeek(),
            now()->endOfWeek()
        ]);
    }

    public function scopeThisMonth($query)
    {
        return $query->whereBetween('start_time', [
            now()->startOfMonth(),
            now()->endOfMonth()
        ]);
    }

    public function scopeActive($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('is_final', false);
        });
    }

    public function scopeCompleted($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('slug', 'completed');
        });
    }

    public function scopeCancelled($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('slug', 'cancelled');
        });
    }

    public function scopeConfirmed($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('slug', 'confirmed');
        });
    }

    public function scopePending($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('slug', 'pending');
        });
    }

    public function scopeInProgress($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('slug', 'in_progress');
        });
    }

    public function scopeNoShow($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('slug', 'no_show');
        });
    }

    public function scopeRated($query)
    {
        return $query->whereNotNull('rating');
    }

    public function scopeUnrated($query)
    {
        return $query->whereNull('rating');
    }

    public function scopeWithRating($query, $rating)
    {
        return $query->where('rating', $rating);
    }

    public function scopeMinRating($query, $minRating)
    {
        return $query->where('rating', '>=', $minRating);
    }

    // Methods
    public static function generateBookingNumber(): string
    {
        $prefix = 'BK';
        $timestamp = now()->format('ymd');
        $random = str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);

        return $prefix . $timestamp . $random;
    }

    public function isPending(): bool
    {
        return $this->status->slug === 'pending';
    }

    public function isConfirmed(): bool
    {
        return $this->status->slug === 'confirmed';
    }

    public function isCompleted(): bool
    {
        return $this->status->slug === 'completed';
    }

    public function isCancelled(): bool
    {
        return $this->status->slug === 'cancelled';
    }

    public function isInProgress(): bool
    {
        return $this->status->slug === 'in_progress';
    }

    public function isNoShow(): bool
    {
        return $this->status->slug === 'no_show';
    }

    public function canBeCancelled(): bool
    {
        return !$this->status->is_final && !$this->isCancelled();
    }

    public function canBeRescheduled(): bool
    {
        return !$this->status->is_final && !$this->isCancelled();
    }

    public function canBeModified(): bool
    {
        return $this->isPending() || $this->isConfirmed();
    }

    public function canBeRated(): bool
    {
        return $this->isCompleted() && is_null($this->rating);
    }

    public function isToday(): bool
    {
        return $this->start_time->isToday();
    }

    public function isUpcoming(): bool
    {
        return $this->start_time->isFuture();
    }

    public function isPast(): bool
    {
        return $this->start_time->isPast();
    }

    public function getTimeUntilBooking(): string
    {
        if ($this->start_time->isPast()) {
            return 'Past';
        }

        return $this->start_time->diffForHumans();
    }

    public function getDurationInHours(): float
    {
        return $this->duration / 60;
    }

    public function getFormattedDuration(): string
    {
        $hours = floor($this->duration / 60);
        $minutes = $this->duration % 60;

        if ($hours > 0 && $minutes > 0) {
            return "{$hours}h {$minutes}m";
        } elseif ($hours > 0) {
            return "{$hours}h";
        } else {
            return "{$minutes}m";
        }
    }

    public function getFormattedTimeRange(): string
    {
        return $this->start_time->format('g:i A') . ' - ' . $this->end_time->format('g:i A');
    }

    public function getFormattedDate(): string
    {
        return $this->start_time->format('M j, Y');
    }

    public function getFormattedDateTime(): string
    {
        return $this->start_time->format('M j, Y g:i A');
    }

    public function getRemainingBalance(): float
    {
        return max(0, $this->price - $this->total_paid);
    }

    public function isFullyPaid(): bool
    {
        return $this->total_paid >= $this->price;
    }

    public function hasDeposit(): bool
    {
        return $this->deposit_paid > 0;
    }

    public function getPaymentStatus(): string
    {
        if ($this->isFullyPaid()) {
            return 'paid';
        } elseif ($this->total_paid > 0) {
            return 'partial';
        } else {
            return 'unpaid';
        }
    }

    public function getPaymentPercentage(): float
    {
        if ($this->price <= 0) {
            return 0;
        }
        return min(100, ($this->total_paid / $this->price) * 100);
    }

    public function addPayment(float $amount, string $method = 'cash', array $metadata = []): self
    {
        $this->total_paid += $amount;

        // Log payment in metadata
        $payments = $this->getMetadata('payments', []);
        $payments[] = [
            'amount' => $amount,
            'method' => $method,
            'timestamp' => now()->toISOString(),
            'metadata' => $metadata,
        ];
        $this->setMetadata('payments', $payments);

        return $this;
    }

    public function cancel(string $reason, User $cancelledBy): self
    {
        $this->cancellation_reason = $reason;
        $this->cancelled_at = now();
        $this->cancelled_by = $cancelledBy->id;

        // Update status to cancelled
        $cancelledStatus = BookingStatus::where('slug', 'cancelled')->first();
        if ($cancelledStatus) {
            $this->booking_status_id = $cancelledStatus->id;
        }

        $this->save();

        // Log the cancellation
        if ($cancelledStatus) {
            $this->addHistory($cancelledStatus->id, $cancelledBy, $reason);
        }

        return $this;
    }

    public function reschedule(Carbon $newStartTime, int $newDuration = null): self
    {
        $oldStartTime = $this->start_time;
        $oldEndTime = $this->end_time;

        $this->start_time = $newStartTime;
        $this->duration = $newDuration ?: $this->duration;
        $this->end_time = $newStartTime->copy()->addMinutes($this->duration);

        $this->save();

        // Log the reschedule
        if (auth()->user()) {
            $this->addHistory(
                $this->booking_status_id,
                auth()->user(),
                "Rescheduled from {$oldStartTime->format('M j, Y g:i A')} to {$newStartTime->format('M j, Y g:i A')}"
            );
        }

        return $this;
    }

    public function updateStatus(int $statusId, User $user, string $notes = null): self
    {
        $oldStatusId = $this->booking_status_id;
        $this->booking_status_id = $statusId;
        $this->save();

        // Log the status change
        $this->addHistory($statusId, $user, $notes);

        return $this;
    }

    public function setRating(float $rating, User $ratedBy = null): self
    {
        $this->rating = max(1, min(5, $rating)); // Ensure rating is between 1-5

        // Store rating details in metadata
        $this->setMetadata('rating_details', [
            'rating' => $this->rating,
            'rated_by' => $ratedBy ? $ratedBy->id : auth()->id(),
            'rated_at' => now()->toISOString()
        ]);

        $this->save();

        // Log the rating
        if ($ratedBy || auth()->user()) {
            $this->addHistory(
                $this->booking_status_id,
                $ratedBy ?: auth()->user(),
                "Service rated: {$this->rating}/5 stars"
            );
        }

        return $this;
    }

    public function addHistory(int $statusId, User $user, string $notes = null): ?BookingHistory
    {
        // Check if BookingHistory model exists and table exists
        if (!class_exists(BookingHistory::class)) {
            return null;
        }

        try {
            return $this->histories()->create([
                'booking_status_id' => $statusId,
                'changed_by' => $user->id,
                'notes' => $notes,
                'changed_at' => now(),
            ]);
        } catch (\Exception $e) {
            // Silently fail if history table doesn't exist yet
            return null;
        }
    }

    public function getMetadata($key, $default = null)
    {
        return data_get($this->metadata, $key, $default);
    }

    public function setMetadata($key, $value): self
    {
        $metadata = $this->metadata ?? [];
        data_set($metadata, $key, $value);
        $this->metadata = $metadata;
        return $this;
    }

    public function addNote(string $note, string $type = 'general'): self
    {
        $notes = $this->getMetadata('notes', []);
        $notes[] = [
            'type' => $type,
            'note' => $note,
            'timestamp' => now()->toISOString(),
            'user_id' => auth()->id(),
        ];
        $this->setMetadata('notes', $notes);
        return $this;
    }

    public function hasConflict(Booking $otherBooking = null): bool
    {
        $query = static::where('staff_id', $this->staff_id)
            ->where('id', '!=', $this->id)
            ->whereHas('status', function ($q) {
                $q->where('is_final', false);
            })
            ->where(function ($q) {
                $q->where(function ($query) {
                    $query->where('start_time', '<', $this->end_time)
                          ->where('end_time', '>', $this->start_time);
                });
            });

        if ($otherBooking) {
            $query->where('id', '!=', $otherBooking->id);
        }

        return $query->exists();
    }

    public function getConflictingBookings(): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('staff_id', $this->staff_id)
            ->where('id', '!=', $this->id)
            ->whereHas('status', function ($q) {
                $q->where('is_final', false);
            })
            ->where(function ($q) {
                $q->where(function ($query) {
                    $query->where('start_time', '<', $this->end_time)
                          ->where('end_time', '>', $this->start_time);
                });
            })
            ->get();
    }

    public function sendConfirmationNotification(): void
    {
        // This would trigger email/SMS notifications
        // Implementation depends on your notification system
        $this->setMetadata('notifications.confirmation_sent', now()->toISOString());
    }

    public function sendReminderNotification(): void
    {
        // This would send reminder notifications
        // Implementation depends on your notification system
        $this->setMetadata('notifications.reminder_sent', now()->toISOString());
    }

    public function sendCancellationNotification(): void
    {
        // Send cancellation notification
        $this->setMetadata('notifications.cancellation_sent', now()->toISOString());
    }

    // Helper methods for smart saving
    public function smartSave(array $attributes = []): bool
    {
        // Auto-fill missing required attributes
        $this->fillMissingAttributes($attributes);

        // Validate before saving
        $this->validateBooking();

        return $this->save();
    }

    protected function fillMissingAttributes(array $attributes = []): void
    {
        // Set default values for missing attributes
        if (empty($this->booking_number)) {
            $this->booking_number = static::generateBookingNumber();
        }

        if (empty($this->booking_status_id)) {
            $defaultStatus = BookingStatus::where('slug', 'pending')->first();
            if ($defaultStatus) {
                $this->booking_status_id = $defaultStatus->id;
            }
        }

        if (empty($this->end_time) && !empty($this->start_time) && !empty($this->duration)) {
            $this->end_time = Carbon::parse($this->start_time)->addMinutes($this->duration);
        }

        if (empty($this->duration) && !empty($this->start_time) && !empty($this->end_time)) {
            $this->duration = Carbon::parse($this->start_time)->diffInMinutes(Carbon::parse($this->end_time));
        }

        // Set service defaults if service is loaded
        if ($this->service && empty($this->price)) {
            $this->price = $this->service->price ?? 0;
        }

        if ($this->service && empty($this->duration)) {
            $this->duration = $this->service->duration ?? 60;
            if (!empty($this->start_time)) {
                $this->end_time = Carbon::parse($this->start_time)->addMinutes($this->duration);
            }
        }

        // Apply passed attributes
        foreach ($attributes as $key => $value) {
            $this->{$key} = $value;
        }
    }

    protected function validateBooking(): void
    {
        // Basic validation
        if (empty($this->customer_id)) {
            throw new \InvalidArgumentException('Customer ID is required');
        }

        if (empty($this->staff_id)) {
            throw new \InvalidArgumentException('Staff ID is required');
        }

        if (empty($this->service_id)) {
            throw new \InvalidArgumentException('Service ID is required');
        }

        if (empty($this->start_time)) {
            throw new \InvalidArgumentException('Start time is required');
        }

        if (empty($this->duration) || $this->duration <= 0) {
            throw new \InvalidArgumentException('Valid duration is required');
        }

        if ($this->price < 0) {
            throw new \InvalidArgumentException('Price cannot be negative');
        }

        if ($this->total_paid < 0) {
            throw new \InvalidArgumentException('Total paid cannot be negative');
        }

        if ($this->total_paid > $this->price) {
            throw new \InvalidArgumentException('Total paid cannot exceed price');
        }
    }

    // Static methods for common operations
    public static function createWithDefaults(array $attributes): self
    {
        $booking = new static();
        $booking->fillMissingAttributes($attributes);
        $booking->validateBooking();
        $booking->save();

        return $booking;
    }

    public static function findByBookingNumber(string $bookingNumber): ?self
    {
        return static::where('booking_number', $bookingNumber)->first();
    }

    public static function getAverageRating(): float
    {
        return static::whereNotNull('rating')->avg('rating') ?? 0;
    }

    public static function getCompletionRate(): float
    {
        $total = static::count();
        if ($total === 0) {
            return 0;
        }

        $completed = static::completed()->count();
        return ($completed / $total) * 100;
    }

    public static function getCancellationRate(): float
    {
        $total = static::count();
        if ($total === 0) {
            return 0;
        }

        $cancelled = static::cancelled()->count();
        return ($cancelled / $total) * 100;
    }
}
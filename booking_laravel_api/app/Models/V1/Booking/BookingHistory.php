<?php

namespace App\Models\V1\Booking;

use App\Models\V1\User\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class BookingHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'booking_status_id',
        'changed_by',
        'notes',
        'changed_at',
        'previous_data',
        'new_data',
        'change_type',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
        'previous_data' => 'array',
        'new_data' => 'array',
    ];

    protected $attributes = [
        'previous_data' => '{}',
        'new_data' => '{}',
        'change_type' => 'status_change',
    ];

    // Relationships
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function bookingStatus(): BelongsTo
    {
        return $this->belongsTo(BookingStatus::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    // Scopes
    public function scopeForBooking($query, int $bookingId)
    {
        return $query->where('booking_id', $bookingId);
    }

    public function scopeByStatus($query, int $statusId)
    {
        return $query->where('booking_status_id', $statusId);
    }

    public function scopeByUser($query, int $userId)
    {
        return $query->where('changed_by', $userId);
    }

    public function scopeByChangeType($query, string $changeType)
    {
        return $query->where('change_type', $changeType);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('changed_at', '>=', now()->subDays($days));
    }

    public function scopeOrderByLatest($query)
    {
        return $query->orderBy('changed_at', 'desc');
    }

    public function scopeOrderByOldest($query)
    {
        return $query->orderBy('changed_at', 'asc');
    }

    // Methods
    public function getChangeDescription(): string
    {
        return match($this->change_type) {
            'status_change' => $this->getStatusChangeDescription(),
            'reschedule' => $this->getRescheduleDescription(),
            'modification' => $this->getModificationDescription(),
            'payment' => $this->getPaymentDescription(),
            'cancellation' => $this->getCancellationDescription(),
            'creation' => 'Booking created',
            default => $this->notes ?: 'Booking updated'
        };
    }

    private function getStatusChangeDescription(): string
    {
        $previousStatus = $this->getPreviousStatusName();
        $newStatus = $this->bookingStatus->name;

        if ($previousStatus) {
            return "Status changed from {$previousStatus} to {$newStatus}";
        }

        return "Status set to {$newStatus}";
    }

    private function getRescheduleDescription(): string
    {
        $previousData = $this->previous_data;
        $newData = $this->new_data;

        if (isset($previousData['start_time']) && isset($newData['start_time'])) {
            $oldTime = Carbon::parse($previousData['start_time'])->format('M j, Y g:i A');
            $newTime = Carbon::parse($newData['start_time'])->format('M j, Y g:i A');
            return "Rescheduled from {$oldTime} to {$newTime}";
        }

        return 'Booking rescheduled';
    }

    private function getModificationDescription(): string
    {
        $changes = $this->getChangedFields();

        if (empty($changes)) {
            return 'Booking modified';
        }

        $descriptions = [];
        foreach ($changes as $field => $change) {
            $descriptions[] = $this->getFieldChangeDescription($field, $change);
        }

        return 'Modified: ' . implode(', ', $descriptions);
    }

    private function getPaymentDescription(): string
    {
        $newData = $this->new_data;

        if (isset($newData['payment_amount'])) {
            return "Payment of \${$newData['payment_amount']} processed";
        }

        return 'Payment processed';
    }

    private function getCancellationDescription(): string
    {
        $reason = $this->notes ?: 'No reason provided';
        return "Booking cancelled. Reason: {$reason}";
    }

    private function getPreviousStatusName(): ?string
    {
        $previousData = $this->previous_data;

        if (isset($previousData['booking_status_id'])) {
            $previousStatus = BookingStatus::find($previousData['booking_status_id']);
            return $previousStatus?->name;
        }

        return null;
    }

    public function getChangedFields(): array
    {
        $previousData = $this->previous_data ?? [];
        $newData = $this->new_data ?? [];
        $changes = [];

        foreach ($newData as $field => $newValue) {
            $previousValue = $previousData[$field] ?? null;

            if ($previousValue !== $newValue) {
                $changes[$field] = [
                    'from' => $previousValue,
                    'to' => $newValue
                ];
            }
        }

        return $changes;
    }

    private function getFieldChangeDescription(string $field, array $change): string
    {
        return match($field) {
            'start_time' => 'time from ' . Carbon::parse($change['from'])->format('g:i A') .
                           ' to ' . Carbon::parse($change['to'])->format('g:i A'),
            'price' => 'price from $' . number_format($change['from'], 2) .
                      ' to $' . number_format($change['to'], 2),
            'duration' => 'duration from ' . $change['from'] . ' min to ' . $change['to'] . ' min',
            'staff_id' => 'staff member',
            'service_id' => 'service',
            'location_id' => 'location',
            default => $field
        };
    }

    public function getTimeSinceChange(): string
    {
        return $this->changed_at->diffForHumans();
    }

    public function getFormattedChangeTime(): string
    {
        return $this->changed_at->format('M j, Y g:i A');
    }

    public function hasNotes(): bool
    {
        return !empty($this->notes);
    }

    public function getUserName(): string
    {
        return $this->changedBy?->name ?? 'System';
    }

    public function getUserRole(): ?string
    {
        if (!$this->changedBy) {
            return null;
        }

        $booking = $this->booking;
        $tenant = $booking->tenant;

        return $this->changedBy->getRoleInTenant($tenant->id)?->name;
    }

    public function isSystemChange(): bool
    {
        return $this->changed_by === null;
    }

    public function isUserChange(): bool
    {
        return $this->changed_by !== null;
    }

    public function getChangeIcon(): string
    {
        return match($this->change_type) {
            'status_change' => 'activity',
            'reschedule' => 'calendar',
            'modification' => 'edit',
            'payment' => 'credit-card',
            'cancellation' => 'x-circle',
            'creation' => 'plus-circle',
            default => 'info'
        };
    }

    public function getChangeColor(): string
    {
        return match($this->change_type) {
            'status_change' => 'blue',
            'reschedule' => 'orange',
            'modification' => 'green',
            'payment' => 'emerald',
            'cancellation' => 'red',
            'creation' => 'blue',
            default => 'gray'
        };
    }

    public function isStatusChange(): bool
    {
        return $this->change_type === 'status_change';
    }

    public function isReschedule(): bool
    {
        return $this->change_type === 'reschedule';
    }

    public function isModification(): bool
    {
        return $this->change_type === 'modification';
    }

    public function isPayment(): bool
    {
        return $this->change_type === 'payment';
    }

    public function isCancellation(): bool
    {
        return $this->change_type === 'cancellation';
    }

    public function isCreation(): bool
    {
        return $this->change_type === 'creation';
    }

    public function getDurationInPreviousStatus(): ?int
    {
        // Get the previous history entry for this booking
        $previousHistory = static::where('booking_id', $this->booking_id)
            ->where('changed_at', '<', $this->changed_at)
            ->orderBy('changed_at', 'desc')
            ->first();

        if (!$previousHistory) {
            // This is the first status change, calculate from booking creation
            return $this->changed_at->diffInMinutes($this->booking->created_at);
        }

        return $this->changed_at->diffInMinutes($previousHistory->changed_at);
    }

    public function getMetadata(): array
    {
        return [
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'duration_in_previous_status' => $this->getDurationInPreviousStatus(),
            'changed_fields_count' => count($this->getChangedFields()),
            'has_notes' => $this->hasNotes()
        ];
    }

    // Static methods for creating history entries
    public static function createForStatusChange(Booking $booking, BookingStatus $newStatus, User $user = null, string $notes = null): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'booking_status_id' => $newStatus->id,
            'changed_by' => $user?->id,
            'notes' => $notes,
            'changed_at' => now(),
            'change_type' => 'status_change',
            'previous_data' => ['booking_status_id' => $booking->getOriginal('booking_status_id')],
            'new_data' => ['booking_status_id' => $newStatus->id],
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent()
        ]);
    }

    public static function createForReschedule(Booking $booking, array $previousData, User $user = null, string $notes = null): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'booking_status_id' => $booking->booking_status_id,
            'changed_by' => $user?->id,
            'notes' => $notes,
            'changed_at' => now(),
            'change_type' => 'reschedule',
            'previous_data' => $previousData,
            'new_data' => [
                'start_time' => $booking->start_time,
                'end_time' => $booking->end_time,
                'duration' => $booking->duration
            ],
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent()
        ]);
    }

    public static function createForPayment(Booking $booking, float $amount, User $user = null, string $notes = null): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'booking_status_id' => $booking->booking_status_id,
            'changed_by' => $user?->id,
            'notes' => $notes,
            'changed_at' => now(),
            'change_type' => 'payment',
            'new_data' => [
                'payment_amount' => $amount,
                'total_paid' => $booking->total_paid
            ],
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent()
        ]);
    }

    public static function createForCreation(Booking $booking, User $user = null): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'booking_status_id' => $booking->booking_status_id,
            'changed_by' => $user?->id,
            'notes' => 'Booking created',
            'changed_at' => $booking->created_at,
            'change_type' => 'creation',
            'new_data' => $booking->toArray(),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent()
        ]);
    }
}
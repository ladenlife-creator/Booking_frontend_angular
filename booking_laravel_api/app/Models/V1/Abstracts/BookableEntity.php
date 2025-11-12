<?php

namespace App\Models\V1\Abstracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\V1\Traits\Tenantable;
use App\Models\V1\Traits\HasSchedule;
use App\Models\V1\Booking\Booking;
use Carbon\Carbon;

abstract class BookableEntity extends Model
{
    use Tenantable, HasSchedule;

    /**
     * Get bookings for this entity
     */
    abstract public function bookings(): HasMany;

    /**
     * Get the entity's current bookings for a specific date
     */
    public function getBookingsForDate(string $date): HasMany
    {
        return $this->bookings()
            ->whereDate('start_time', $date)
            ->where('booking_status_id', '!=', $this->getCancelledStatusId());
    }

    /**
     * Get confirmed bookings for a date range
     */
    public function getConfirmedBookings(Carbon $startDate, Carbon $endDate): HasMany
    {
        return $this->bookings()
            ->whereBetween('start_time', [$startDate, $endDate])
            ->where('booking_status_id', $this->getConfirmedStatusId());
    }

    /**
     * Check if entity is available for booking at specific time
     */
    public function isAvailableForBooking(Carbon $dateTime, int $durationMinutes, int $bookingId = null): bool
    {
        // Check basic schedule availability
        if (!$this->isAvailableAt($dateTime, $durationMinutes)) {
            return false;
        }

        // Check for conflicting bookings
        $endTime = $dateTime->copy()->addMinutes($durationMinutes);

        $conflictingBookings = $this->bookings()
            ->where('booking_status_id', '!=', $this->getCancelledStatusId())
            ->where(function ($query) use ($dateTime, $endTime) {
                $query->where(function ($q) use ($dateTime, $endTime) {
                    // Booking overlaps with requested time
                    $q->where('start_time', '<', $endTime)
                      ->where('end_time', '>', $dateTime);
                });
            });

        // Exclude current booking if updating
        if ($bookingId) {
            $conflictingBookings->where('id', '!=', $bookingId);
        }

        return !$conflictingBookings->exists();
    }

    /**
     * Get available time slots considering existing bookings
     */
    public function getAvailableBookingSlots(string $date, int $serviceDuration = 60, int $slotInterval = 30): array
    {
        $basicSlots = $this->getAvailableSlots($date, $slotInterval, $serviceDuration);
        $availableSlots = [];

        foreach ($basicSlots as $slot) {
            $slotDateTime = Carbon::parse($slot['datetime']);
            if ($this->isAvailableForBooking($slotDateTime, $serviceDuration)) {
                $availableSlots[] = $slot;
            }
        }

        return $availableSlots;
    }

    /**
     * Get the next available slot after a given time
     */
    public function getNextAvailableSlot(Carbon $afterDateTime, int $serviceDuration = 60): ?array
    {
        $searchDate = $afterDateTime->copy()->startOfDay();
        $maxSearchDays = 30; // Limit search to 30 days
        $daysSearched = 0;

        while ($daysSearched < $maxSearchDays) {
            $slots = $this->getAvailableBookingSlots($searchDate->format('Y-m-d'), $serviceDuration);

            foreach ($slots as $slot) {
                $slotDateTime = Carbon::parse($slot['datetime']);
                if ($slotDateTime > $afterDateTime) {
                    return $slot;
                }
            }

            $searchDate->addDay();
            $daysSearched++;
        }

        return null;
    }

    /**
     * Get current queue/bookings count for today
     */
    public function getCurrentQueueCount(): int
    {
        $now = Carbon::now();
        return $this->bookings()
            ->whereDate('start_time', $now->format('Y-m-d'))
            ->where('start_time', '>', $now)
            ->where('booking_status_id', $this->getConfirmedStatusId())
            ->count();
    }

    /**
     * Get estimated wait time based on current queue
     */
    public function getEstimatedWaitTime(int $serviceDuration = 60): int
    {
        $queueCount = $this->getCurrentQueueCount();
        $averageServiceTime = $this->getAverageServiceTime();

        return $queueCount * $averageServiceTime;
    }

    /**
     * Get average service time for this entity
     */
    public function getAverageServiceTime(): int
    {
        $avgDuration = $this->bookings()
            ->where('booking_status_id', $this->getCompletedStatusId())
            ->avg('duration');

        return $avgDuration ? (int) $avgDuration : 60; // Default to 60 minutes
    }

    /**
     * Check if entity accepts walk-ins
     */
    public function acceptsWalkIns(): bool
    {
        return $this->accepts_walk_ins ?? false;
    }

    /**
     * Get the maximum bookings allowed per day
     */
    public function getMaxBookingsPerDay(): ?int
    {
        return $this->max_bookings_per_day;
    }

    /**
     * Check if entity can accept more bookings for a specific date
     */
    public function canAcceptMoreBookings(string $date): bool
    {
        $maxBookings = $this->getMaxBookingsPerDay();
        if (!$maxBookings) {
            return true;
        }

        $currentBookings = $this->getBookingsForDate($date)->count();
        return $currentBookings < $maxBookings;
    }

    /**
     * Get booking status IDs (these would typically come from a config or database)
     */
    protected function getConfirmedStatusId(): int
    {
        return 2; // Assuming confirmed status has ID 2
    }

    protected function getCancelledStatusId(): int
    {
        return 5; // Assuming cancelled status has ID 5
    }

    protected function getCompletedStatusId(): int
    {
        return 4; // Assuming completed status has ID 4
    }

    /**
     * Get the entity type for polymorphic relationships
     */
    public function getEntityType(): string
    {
        return class_basename(static::class);
    }

    /**
     * Get display name for the entity
     */
    abstract public function getDisplayName(): string;

    /**
     * Get color for calendar display
     */
    public function getDisplayColor(): string
    {
        return $this->color_hex ?? '#0066CC';
    }
}
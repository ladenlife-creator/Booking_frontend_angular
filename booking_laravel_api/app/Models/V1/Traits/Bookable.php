<?php
namespace App\Models\V1\Traits;

use App\Models\V1\Booking\Booking;
use Carbon\Carbon;

trait Bookable
{
    public function bookings()
    {
        return $this->hasMany(Booking::class, $this->getBookingForeignKey());
    }

    public function activeBookings()
    {
        return $this->bookings()->whereNotIn('status', ['cancelled', 'completed']);
    }

    public function getBookingsForDate($date)
    {
        return $this->bookings()
                   ->whereDate('start_time', $date)
                   ->orderBy('start_time')
                   ->get();
    }

    public function getBookingsForDateRange($startDate, $endDate)
    {
        return $this->bookings()
                   ->whereBetween('start_time', [$startDate, $endDate])
                   ->orderBy('start_time')
                   ->get();
    }

    public function hasBookingAt(Carbon $dateTime, int $duration = 60, $excludeBookingId = null)
    {
        $endTime = $dateTime->copy()->addMinutes($duration);

        $query = $this->bookings()
            ->where(function ($query) use ($dateTime, $endTime) {
                $query->whereBetween('start_time', [$dateTime, $endTime])
                      ->orWhereBetween('end_time', [$dateTime, $endTime])
                      ->orWhere(function ($q) use ($dateTime, $endTime) {
                          $q->where('start_time', '<=', $dateTime)
                            ->where('end_time', '>=', $endTime);
                      });
            })
            ->whereNotIn('status', ['cancelled']);

        if ($excludeBookingId) {
            $query->where('id', '!=', $excludeBookingId);
        }

        return $query->exists();
    }

    protected function getBookingForeignKey()
    {
        return strtolower(class_basename($this)) . '_id';
    }

    public function getBufferTime(): int
    {
        return $this->buffer_time ?? 15; // Default 15 minutes
    }
}
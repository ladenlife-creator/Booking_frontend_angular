<?php

namespace App\Models\V1\Traits;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Carbon\Carbon;
use App\Models\V1\Schedule\Schedule;

trait HasSchedule
{
    /**
     * Get all schedules for this entity
     */
    public function schedules(): MorphMany
    {
        return $this->morphMany(Schedule::class, 'schedulable');
    }

    /**
     * Get regular working schedules
     */
    public function regularSchedules(): MorphMany
    {
        return $this->schedules()->where('type', 'regular');
    }

    /**
     * Get schedule exceptions (holidays, special hours)
     */
    public function scheduleExceptions(): MorphMany
    {
        return $this->schedules()->where('type', 'exception');
    }

    /**
     * Get breaks in the schedule
     */
    public function breaks(): MorphMany
    {
        return $this->schedules()->where('type', 'break');
    }

    /**
     * Check if the entity is available at a specific date and time
     */
    public function isAvailableAt(Carbon $dateTime, int $durationMinutes = 60): bool
    {
        $date = $dateTime->format('Y-m-d');
        $time = $dateTime->format('H:i:s');
        $endTime = $dateTime->copy()->addMinutes($durationMinutes)->format('H:i:s');
        $dayOfWeek = $dateTime->dayOfWeek;

        // Check for specific date exceptions first
        $exception = $this->schedules()
            ->where('type', 'exception')
            ->where('specific_date', $date)
            ->first();

        if ($exception) {
            if (!$exception->is_available) {
                return false; // Closed on this date
            }
            // Use exception hours
            return $time >= $exception->start_time && $endTime <= $exception->end_time;
        }

        // Check regular schedule for the day of week
        $regularSchedule = $this->schedules()
            ->where('type', 'regular')
            ->where('day_of_week', $dayOfWeek)
            ->where('is_available', true)
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_from')
                    ->orWhere('effective_from', '<=', $date);
            })
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>=', $date);
            })
            ->first();

        if (!$regularSchedule) {
            return false; // No schedule for this day
        }

        // Check if the time falls within working hours
        if ($time < $regularSchedule->start_time || $endTime > $regularSchedule->end_time) {
            return false;
        }

        // Check for breaks during this time
        $hasBreak = $this->schedules()
            ->where('type', 'break')
            ->where(function ($query) use ($date, $dayOfWeek) {
                $query->where('specific_date', $date)
                    ->orWhere('day_of_week', $dayOfWeek);
            })
            ->where(function ($query) use ($time, $endTime) {
                $query->where(function ($q) use ($time, $endTime) {
                    // Break overlaps with requested time
                    $q->where('start_time', '<', $endTime)
                      ->where('end_time', '>', $time);
                });
            })
            ->exists();

        return !$hasBreak;
    }

    /**
     * Get available time slots for a specific date
     */
    public function getAvailableSlots(string $date, int $slotDuration = 30, int $serviceDuration = 60): array
    {
        $carbon = Carbon::parse($date);
        $dayOfWeek = $carbon->dayOfWeek;
        $slots = [];

        // Get the schedule for this day
        $schedule = $this->getScheduleForDate($carbon);

        if (!$schedule || !$schedule->is_available) {
            return [];
        }

        $startTime = Carbon::parse($date . ' ' . $schedule->start_time);
        $endTime = Carbon::parse($date . ' ' . $schedule->end_time);

        // Generate slots
        $currentSlot = $startTime->copy();
        while ($currentSlot->copy()->addMinutes($serviceDuration) <= $endTime) {
            if ($this->isAvailableAt($currentSlot, $serviceDuration)) {
                $slots[] = [
                    'start_time' => $currentSlot->format('H:i'),
                    'end_time' => $currentSlot->copy()->addMinutes($serviceDuration)->format('H:i'),
                    'datetime' => $currentSlot->toISOString(),
                ];
            }
            $currentSlot->addMinutes($slotDuration);
        }

        return $slots;
    }

    /**
     * Get the effective schedule for a specific date
     */
    public function getScheduleForDate(Carbon $date): ?Schedule
    {
        $dateString = $date->format('Y-m-d');
        $dayOfWeek = $date->dayOfWeek;

        // Check for specific date exception first
        $exception = $this->schedules()
            ->where('type', 'exception')
            ->where('specific_date', $dateString)
            ->first();

        if ($exception) {
            return $exception;
        }

        // Get regular schedule for the day
        return $this->schedules()
            ->where('type', 'regular')
            ->where('day_of_week', $dayOfWeek)
            ->where(function ($query) use ($dateString) {
                $query->whereNull('effective_from')
                    ->orWhere('effective_from', '<=', $dateString);
            })
            ->where(function ($query) use ($dateString) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>=', $dateString);
            })
            ->first();
    }

    /**
     * Get working hours for a date range
     */
    public function getWorkingHours(Carbon $startDate, Carbon $endDate): array
    {
        $workingHours = [];
        $current = $startDate->copy();

        while ($current <= $endDate) {
            $schedule = $this->getScheduleForDate($current);
            if ($schedule && $schedule->is_available) {
                $workingHours[$current->format('Y-m-d')] = [
                    'start_time' => $schedule->start_time,
                    'end_time' => $schedule->end_time,
                    'day_of_week' => $current->dayOfWeek,
                ];
            }
            $current->addDay();
        }

        return $workingHours;
    }

    /**
     * Add a regular schedule
     */
    public function addRegularSchedule(int $dayOfWeek, string $startTime, string $endTime, array $options = []): Schedule
    {
        return $this->schedules()->create(array_merge([
            'type' => 'regular',
            'day_of_week' => $dayOfWeek,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_available' => true,
        ], $options));
    }

    /**
     * Add a schedule exception (holiday, special hours)
     */
    public function addScheduleException(string $date, string $startTime = null, string $endTime = null, bool $isAvailable = false): Schedule
    {
        return $this->schedules()->create([
            'type' => 'exception',
            'specific_date' => $date,
            'start_time' => $startTime ?? '00:00:00',
            'end_time' => $endTime ?? '23:59:59',
            'is_available' => $isAvailable,
        ]);
    }

    /**
     * Add a break
     */
    public function addBreak(string $startTime, string $endTime, $dayOfWeek = null, string $date = null): Schedule
    {
        return $this->schedules()->create([
            'type' => 'break',
            'day_of_week' => $dayOfWeek,
            'specific_date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_available' => false,
        ]);
    }
}
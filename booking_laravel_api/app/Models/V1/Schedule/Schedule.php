<?php

namespace App\Models\V1\Schedule;

use App\Models\V1\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class Schedule extends Model
{
    use Tenantable;

    protected $fillable = [
        'tenant_id',
        'schedulable_id',
        'schedulable_type',
        'type',
        'day_of_week',
        'specific_date',
        'start_time',
        'end_time',
        'is_available',
        'notes',
        'effective_from',
        'effective_until'
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'specific_date' => 'date',
        'is_available' => 'boolean',
        'effective_from' => 'date',
        'effective_until' => 'date',
        'start_time' => 'datetime:H:i:s',
        'end_time' => 'datetime:H:i:s'
    ];

    protected $attributes = [
        'is_available' => true,
        'type' => 'regular'
    ];

    // Constants for schedule types
    const TYPE_REGULAR = 'regular';
    const TYPE_EXCEPTION = 'exception';
    const TYPE_HOLIDAY = 'holiday';
    const TYPE_BREAK = 'break';

    const TYPES = [
        self::TYPE_REGULAR,
        self::TYPE_EXCEPTION,
        self::TYPE_HOLIDAY,
        self::TYPE_BREAK
    ];

    // Relationships
    public function schedulable(): MorphTo
    {
        return $this->morphTo();
    }

    // Scopes
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_available', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_available', false);
    }

    public function scopeForDay(Builder $query, int $dayOfWeek): Builder
    {
        return $query->where('day_of_week', $dayOfWeek);
    }

    public function scopeForDate(Builder $query, string $date): Builder
    {
        $carbonDate = Carbon::parse($date);
        return $query->where(function ($q) use ($carbonDate) {
            // Check for specific date schedules
            $q->where('specific_date', $carbonDate->format('Y-m-d'))
              // Or regular weekly schedules for this day
              ->orWhere(function ($subQ) use ($carbonDate) {
                  $subQ->where('day_of_week', $carbonDate->dayOfWeek)
                       ->whereNull('specific_date');
              });
        });
    }

    public function scopeRegular(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_REGULAR);
    }

    public function scopeException(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_EXCEPTION);
    }

    public function scopeHoliday(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_HOLIDAY);
    }

    public function scopeBreak(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_BREAK);
    }

    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        $carbonDate = Carbon::parse($date);
        return $query->where(function ($q) use ($carbonDate) {
            $q->where(function ($subQ) use ($carbonDate) {
                // No effective dates set (always active)
                $subQ->whereNull('effective_from')
                     ->whereNull('effective_until');
            })
            ->orWhere(function ($subQ) use ($carbonDate) {
                // Within effective date range
                $subQ->where('effective_from', '<=', $carbonDate)
                     ->where('effective_until', '>=', $carbonDate);
            })
            ->orWhere(function ($subQ) use ($carbonDate) {
                // Only effective_from set
                $subQ->where('effective_from', '<=', $carbonDate)
                     ->whereNull('effective_until');
            })
            ->orWhere(function ($subQ) use ($carbonDate) {
                // Only effective_until set
                $subQ->where('effective_until', '>=', $carbonDate)
                     ->whereNull('effective_from');
            });
        });
    }

    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeForEntity(Builder $query, string $entityType, int $entityId): Builder
    {
        return $query->where('schedulable_type', $entityType)
                    ->where('schedulable_id', $entityId);
    }

    // Accessor methods
    public function getDayName(): string
    {
        if ($this->specific_date) {
            return Carbon::parse($this->specific_date)->format('l'); // Full day name
        }

        if ($this->day_of_week !== null) {
            $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            return $days[$this->day_of_week] ?? 'Unknown';
        }

        return 'Unknown';
    }

    public function getFormattedDateAttribute(): ?string
    {
        return $this->specific_date ? $this->specific_date->format('Y-m-d') : null;
    }

    public function getFormattedStartTimeAttribute(): string
    {
        return Carbon::parse($this->start_time)->format('H:i');
    }

    public function getFormattedEndTimeAttribute(): string
    {
        return Carbon::parse($this->end_time)->format('H:i');
    }

    public function getTimeRangeAttribute(): string
    {
        return $this->getFormattedStartTimeAttribute() . ' - ' . $this->getFormattedEndTimeAttribute();
    }

    // Helper methods
    public function getWorkingDuration(): int
    {
        $start = Carbon::parse($this->start_time);
        $end = Carbon::parse($this->end_time);
        return $end->diffInMinutes($start);
    }

    public function getDurationInHours(): float
    {
        return round($this->getWorkingDuration() / 60, 2);
    }

    public function isRegular(): bool
    {
        return $this->type === self::TYPE_REGULAR;
    }

    public function isException(): bool
    {
        return $this->type === self::TYPE_EXCEPTION;
    }

    public function isHoliday(): bool
    {
        return $this->type === self::TYPE_HOLIDAY;
    }

    public function isBreak(): bool
    {
        return $this->type === self::TYPE_BREAK;
    }

    public function isSpecificDate(): bool
    {
        return $this->specific_date !== null;
    }

    public function isRecurring(): bool
    {
        return $this->day_of_week !== null && $this->specific_date === null;
    }

    public function isEffectiveOn(string $date): bool
    {
        $checkDate = Carbon::parse($date);

        // If no effective dates are set, it's always effective
        if (!$this->effective_from && !$this->effective_until) {
            return true;
        }

        // Check if within effective date range
        $afterStart = !$this->effective_from || $checkDate->gte($this->effective_from);
        $beforeEnd = !$this->effective_until || $checkDate->lte($this->effective_until);

        return $afterStart && $beforeEnd;
    }

    public function appliesTo(string $date): bool
    {
        $checkDate = Carbon::parse($date);

        // Must be effective on this date
        if (!$this->isEffectiveOn($date)) {
            return false;
        }

        // Specific date schedules
        if ($this->specific_date) {
            return $this->specific_date->eq($checkDate);
        }

        // Recurring weekly schedules
        if ($this->day_of_week !== null) {
            return $this->day_of_week === $checkDate->dayOfWeek;
        }

        return false;
    }

    public function overlaps(Schedule $other): bool
    {
        // Check if they apply to the same entity
        if ($this->schedulable_type !== $other->schedulable_type ||
            $this->schedulable_id !== $other->schedulable_id) {
            return false;
        }

        // Check if they apply to the same day/date
        if ($this->specific_date && $other->specific_date) {
            if (!$this->specific_date->eq($other->specific_date)) {
                return false;
            }
        } elseif ($this->day_of_week !== null && $other->day_of_week !== null) {
            if ($this->day_of_week !== $other->day_of_week) {
                return false;
            }
        } else {
            return false; // One is specific date, other is recurring
        }

        // Check time overlap
        $thisStart = Carbon::parse($this->start_time);
        $thisEnd = Carbon::parse($this->end_time);
        $otherStart = Carbon::parse($other->start_time);
        $otherEnd = Carbon::parse($other->end_time);

        return $thisStart->lt($otherEnd) && $thisEnd->gt($otherStart);
    }

    public function getConflictingSchedules(): \Illuminate\Database\Eloquent\Collection
    {
        $query = self::where('schedulable_type', $this->schedulable_type)
                    ->where('schedulable_id', $this->schedulable_id)
                    ->where('id', '!=', $this->id)
                    ->where('is_available', true);

        // Same specific date or same day of week
        if ($this->specific_date) {
            $query->where('specific_date', $this->specific_date);
        } elseif ($this->day_of_week !== null) {
            $query->where(function ($q) {
                $q->where('day_of_week', $this->day_of_week)
                  ->whereNull('specific_date');
            });
        }

        return $query->get()->filter(function ($schedule) {
            return $this->overlaps($schedule);
        });
    }

    // Static helper methods
    public static function getAvailableTypes(): array
    {
        return self::TYPES;
    }

    public static function getWorkingSchedulesFor(string $entityType, int $entityId, string $date): \Illuminate\Database\Eloquent\Collection
    {
        return self::forEntity($entityType, $entityId)
                  ->forDate($date)
                  ->effectiveOn($date)
                  ->active()
                  ->whereIn('type', [self::TYPE_REGULAR, self::TYPE_EXCEPTION])
                  ->orderBy('start_time')
                  ->get();
    }

    public static function getBreaksFor(string $entityType, int $entityId, string $date): \Illuminate\Database\Eloquent\Collection
    {
        return self::forEntity($entityType, $entityId)
                  ->forDate($date)
                  ->effectiveOn($date)
                  ->break()
                  ->active()
                  ->orderBy('start_time')
                  ->get();
    }

    public static function getHolidaysFor(string $entityType, int $entityId, string $date): \Illuminate\Database\Eloquent\Collection
    {
        return self::forEntity($entityType, $entityId)
                  ->forDate($date)
                  ->effectiveOn($date)
                  ->holiday()
                  ->orderBy('start_time')
                  ->get();
    }

    public static function isEntityAvailableAt(string $entityType, int $entityId, string $datetime): bool
    {
        $checkTime = Carbon::parse($datetime);
        $date = $checkTime->format('Y-m-d');
        $time = $checkTime->format('H:i:s');

        // Check for holidays
        $holidays = self::getHolidaysFor($entityType, $entityId, $date);
        if ($holidays->isNotEmpty()) {
            return false;
        }

        // Get working schedules
        $workingSchedules = self::getWorkingSchedulesFor($entityType, $entityId, $date);

        // Check if time falls within any working schedule
        $isWithinWorkingHours = $workingSchedules->contains(function ($schedule) use ($time) {
            return $time >= $schedule->start_time && $time < $schedule->end_time;
        });

        if (!$isWithinWorkingHours) {
            return false;
        }

        // Check for breaks
        $breaks = self::getBreaksFor($entityType, $entityId, $date);
        $isDuringBreak = $breaks->contains(function ($break) use ($time) {
            return $time >= $break->start_time && $time < $break->end_time;
        });

        return !$isDuringBreak;
    }

    // Validation methods
    public function validateTimeRange(): bool
    {
        $start = Carbon::parse($this->start_time);
        $end = Carbon::parse($this->end_time);
        return $end->gt($start);
    }

    public function validateDateConsistency(): bool
    {
        // Can't have both specific_date and day_of_week
        return !($this->specific_date && $this->day_of_week !== null);
    }

    public function validateEffectiveDates(): bool
    {
        if (!$this->effective_from || !$this->effective_until) {
            return true;
        }
        return $this->effective_until->gte($this->effective_from);
    }

    // Boot method for model events
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($schedule) {
            // Validation before creating
            if (!$schedule->validateTimeRange()) {
                throw new \InvalidArgumentException('End time must be after start time');
            }

            if (!$schedule->validateDateConsistency()) {
                throw new \InvalidArgumentException('Cannot have both specific_date and day_of_week');
            }

            if (!$schedule->validateEffectiveDates()) {
                throw new \InvalidArgumentException('Effective until date must be after effective from date');
            }
        });

        static::updating(function ($schedule) {
            // Validation before updating
            if (!$schedule->validateTimeRange()) {
                throw new \InvalidArgumentException('End time must be after start time');
            }

            if (!$schedule->validateDateConsistency()) {
                throw new \InvalidArgumentException('Cannot have both specific_date and day_of_week');
            }

            if (!$schedule->validateEffectiveDates()) {
                throw new \InvalidArgumentException('Effective until date must be after effective from date');
            }
        });
    }
}
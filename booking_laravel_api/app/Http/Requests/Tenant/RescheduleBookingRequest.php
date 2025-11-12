<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\V1\Booking\Booking;
use Carbon\Carbon;

class RescheduleBookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization handled in controller
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'new_start_time' => 'required|date|after:now',
            'new_duration' => 'nullable|integer|min:15|max:480',
            'reason' => 'nullable|string|max:500',
            'notify_customer' => 'nullable|boolean',
            'send_email' => 'nullable|boolean',
            'send_sms' => 'nullable|boolean',
        ];
    }

    /**
     * Get custom validation messages
     */
    public function messages(): array
    {
        return [
            'new_start_time.required' => 'New appointment time is required.',
            'new_start_time.after' => 'New appointment time must be in the future.',
            'new_duration.integer' => 'Duration must be a whole number of minutes.',
            'new_duration.min' => 'Duration must be at least 15 minutes.',
            'new_duration.max' => 'Duration cannot exceed 8 hours (480 minutes).',
            'reason.max' => 'Reason cannot exceed 500 characters.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $this->validateBookingReschedulability($validator);
            $this->validateNewTimeSlot($validator);
            $this->validateReschedulePolicy($validator);
        });
    }

    /**
     * Validate that the booking can be rescheduled
     */
    protected function validateBookingReschedulability($validator)
    {
        $bookingId = $this->route('booking');
        if (!$bookingId) {
            return;
        }

        $booking = Booking::find($bookingId);
        if (!$booking) {
            $validator->errors()->add('booking', 'Booking not found.');
            return;
        }

        if (!$booking->canBeRescheduled()) {
            $validator->errors()->add('booking', 'This booking cannot be rescheduled in its current status.');
        }

        // Store booking for later validation
        $this->merge(['_booking' => $booking]);
    }

    /**
     * Validate the new time slot availability
     */
    protected function validateNewTimeSlot($validator)
    {
        $booking = $this->input('_booking');
        $newStartTime = $this->input('new_start_time');
        $newDuration = $this->input('new_duration');

        if (!$booking || !$newStartTime) {
            return;
        }

        $startTime = Carbon::parse($newStartTime);
        $duration = $newDuration ?: $booking->duration;
        $endTime = $startTime->copy()->addMinutes($duration);

        // Check if staff is available at the new time - COMMENTED OUT
        $staff = $booking->staff;
        // if (!$staff->isAvailableAt($startTime, $duration)) {
        //     $validator->errors()->add('new_start_time', 'The selected staff member is not available at the new time.');
        //     return;
        // }

        // Check for conflicts with other bookings
        $hasConflict = Booking::where('staff_id', $staff->id)
            ->where('id', '!=', $booking->id)
            ->whereHas('status', function($q) {
                $q->where('is_final', false);
            })
            ->where(function($q) use ($startTime, $endTime) {
                $q->where('start_time', '<', $endTime)
                  ->where('end_time', '>', $startTime);
            })
            ->exists();

        if ($hasConflict) {
            $validator->errors()->add('new_start_time', 'The new time slot conflicts with another booking.');
        }
    }

    /**
     * Validate reschedule policy compliance
     */
    protected function validateReschedulePolicy($validator)
    {
        $booking = $this->input('_booking');
        if (!$booking) {
            return;
        }

        $tenant = app('tenant');
        if (!$tenant) {
            return;
        }

        // Check minimum advance notice for rescheduling
        $minAdvanceHours = $tenant->getSetting('booking.reschedule_advance_hours', 24);
        $hoursUntilOriginal = now()->diffInHours($booking->start_time, false);

        if ($hoursUntilOriginal < $minAdvanceHours) {
            $validator->errors()->add('policy', "Rescheduling requires at least {$minAdvanceHours} hours advance notice.");
        }

        // Check reschedule frequency limits
        $recentReschedules = $booking->histories()
            ->where('change_type', 'reschedule')
            ->where('changed_at', '>=', now()->subDays(30))
            ->count();

        $maxMonthlyReschedules = $tenant->getSetting('booking.max_monthly_reschedules', 2);

        if ($recentReschedules >= $maxMonthlyReschedules) {
            $validator->errors()->add('limit', "Maximum reschedules per month ({$maxMonthlyReschedules}) exceeded.");
        }

        // Check if new time is within allowed booking window
        $newStartTime = Carbon::parse($this->input('new_start_time'));
        $maxAdvanceDays = $tenant->getSetting('booking.max_advance_days', 90);

        if ($newStartTime->diffInDays(now()) > $maxAdvanceDays) {
            $validator->errors()->add('new_start_time', "Cannot book more than {$maxAdvanceDays} days in advance.");
        }
    }

    /**
     * Get reschedule data prepared for processing
     */
    public function getRescheduleData(): array
    {
        $validated = $this->validated();
        $booking = $this->input('_booking');

        $newStartTime = Carbon::parse($validated['new_start_time']);
        $newDuration = $validated['new_duration'] ?: $booking->duration;
        $newEndTime = $newStartTime->copy()->addMinutes($newDuration);

        return [
            'previous_data' => [
                'start_time' => $booking->start_time,
                'end_time' => $booking->end_time,
                'duration' => $booking->duration,
            ],
            'new_data' => [
                'start_time' => $newStartTime,
                'end_time' => $newEndTime,
                'duration' => $newDuration,
            ],
            'reason' => $validated['reason'],
            'notification_settings' => [
                'notify_customer' => $validated['notify_customer'] ?? true,
                'send_email' => $validated['send_email'] ?? true,
                'send_sms' => $validated['send_sms'] ?? false,
            ],
            'booking_info' => [
                'booking_id' => $booking->id,
                'customer_name' => $booking->customer->name,
                'service_name' => $booking->service->name,
                'staff_name' => $booking->staff->getDisplayName(),
            ]
        ];
    }

    /**
     * Get time difference summary
     */
    public function getTimeDifference(): array
    {
        $booking = $this->input('_booking');
        $newStartTime = Carbon::parse($this->input('new_start_time'));

        if (!$booking) {
            return [];
        }

        $originalTime = $booking->start_time;
        $timeDiff = $originalTime->diff($newStartTime);

        $direction = $newStartTime->gt($originalTime) ? 'later' : 'earlier';

        return [
            'direction' => $direction,
            'days' => $timeDiff->days,
            'hours' => $timeDiff->h,
            'minutes' => $timeDiff->i,
            'human_readable' => $this->formatTimeDifference($timeDiff, $direction)
        ];
    }

    /**
     * Format time difference for human reading
     */
    private function formatTimeDifference(\DateInterval $diff, string $direction): string
    {
        $parts = [];

        if ($diff->days > 0) {
            $parts[] = $diff->days . ' day' . ($diff->days > 1 ? 's' : '');
        }

        if ($diff->h > 0) {
            $parts[] = $diff->h . ' hour' . ($diff->h > 1 ? 's' : '');
        }

        if ($diff->i > 0) {
            $parts[] = $diff->i . ' minute' . ($diff->i > 1 ? 's' : '');
        }

        if (empty($parts)) {
            return 'No time change';
        }

        $timeString = implode(', ', $parts);
        return "{$timeString} {$direction}";
    }

    /**
     * Check if this is a major reschedule (more than 24 hours difference)
     */
    public function isMajorReschedule(): bool
    {
        $booking = $this->input('_booking');
        $newStartTime = Carbon::parse($this->input('new_start_time'));

        if (!$booking) {
            return false;
        }

        return abs($booking->start_time->diffInHours($newStartTime)) >= 24;
    }

    /**
     * Get impact assessment
     */
    public function getImpactAssessment(): array
    {
        $booking = $this->input('_booking');
        $timeDiff = $this->getTimeDifference();

        $impact = [
            'level' => 'low',
            'factors' => [],
            'recommendations' => []
        ];

        if ($this->isMajorReschedule()) {
            $impact['level'] = 'high';
            $impact['factors'][] = 'Significant time change (24+ hours)';
            $impact['recommendations'][] = 'Consider calling customer to confirm';
        }

        if ($timeDiff['days'] > 7) {
            $impact['level'] = 'high';
            $impact['factors'][] = 'Moved to different week';
            $impact['recommendations'][] = 'Customer may need to adjust their schedule';
        }

        $newStartTime = Carbon::parse($this->input('new_start_time'));
        if ($newStartTime->isWeekend() !== $booking->start_time->isWeekend()) {
            $impact['level'] = 'medium';
            $impact['factors'][] = 'Moved between weekday and weekend';
        }

        return $impact;
    }
}
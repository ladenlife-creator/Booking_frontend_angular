<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\V1\Booking\Booking;

class CancelBookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Additional authorization is handled in the controller
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'reason' => 'required|string|max:500|min:3',
            'notify_customer' => 'nullable|boolean',
            'refund_type' => 'nullable|string|in:none,partial,full',
            'refund_amount' => 'nullable|numeric|min:0',
            'internal_notes' => 'nullable|string|max:1000',
            'send_sms' => 'nullable|boolean',
            'send_email' => 'nullable|boolean',
        ];
    }

    /**
     * Get custom validation messages
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'A cancellation reason is required.',
            'reason.min' => 'Cancellation reason must be at least 3 characters long.',
            'reason.max' => 'Cancellation reason cannot exceed 500 characters.',
            'refund_type.in' => 'Refund type must be one of: none, partial, or full.',
            'refund_amount.numeric' => 'Refund amount must be a valid number.',
            'refund_amount.min' => 'Refund amount cannot be negative.',
            'internal_notes.max' => 'Internal notes cannot exceed 1000 characters.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $this->validateBookingCancellability($validator);
            $this->validateRefundAmount($validator);
            $this->validateCancellationTiming($validator);
            $this->validateCancellationPolicy($validator);
        });
    }

    /**
     * Validate that the booking can be cancelled
     */
    protected function validateBookingCancellability($validator)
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

        if (!$booking->canBeCancelled()) {
            $validator->errors()->add('booking', 'This booking cannot be cancelled in its current status.');
        }

        // Store booking in request for later use
        $this->merge(['_booking' => $booking]);
    }

    /**
     * Validate refund amount
     */
    protected function validateRefundAmount($validator)
    {
        $refundType = $this->input('refund_type');
        $refundAmount = $this->input('refund_amount');
        $booking = $this->input('_booking');

        if (!$booking) {
            return;
        }

        switch ($refundType) {
            case 'none':
                if ($refundAmount && $refundAmount > 0) {
                    $validator->errors()->add('refund_amount', 'Refund amount should be 0 when refund type is "none".');
                }
                break;

            case 'partial':
                if (!$refundAmount || $refundAmount <= 0) {
                    $validator->errors()->add('refund_amount', 'Refund amount is required for partial refunds.');
                } elseif ($refundAmount > $booking->total_paid) {
                    $validator->errors()->add('refund_amount', 'Refund amount cannot exceed the amount paid.');
                }
                break;

            case 'full':
                if ($refundAmount && $refundAmount != $booking->total_paid) {
                    $validator->errors()->add('refund_amount', 'Full refund amount should equal the total amount paid.');
                }
                break;
        }
    }

    /**
     * Validate cancellation timing
     */
    protected function validateCancellationTiming($validator)
    {
        $booking = $this->input('_booking');
        if (!$booking) {
            return;
        }

        $now = now();
        $appointmentTime = $booking->start_time;
        $hoursUntilAppointment = $now->diffInHours($appointmentTime, false);

        // If appointment is in the past
        if ($hoursUntilAppointment < 0) {
            $validator->errors()->add('timing', 'Cannot cancel appointments that have already started or passed.');
            return;
        }

        // Get tenant cancellation policy
        $tenant = app('tenant');
        $cancellationPolicyHours = $tenant->getSetting('booking.cancellation_policy_hours', 24);

        // Check if cancellation is within policy timeframe
        if ($hoursUntilAppointment < $cancellationPolicyHours) {
            // Allow cancellation but add warning
            $this->merge([
                '_late_cancellation' => true,
                '_hours_until_appointment' => $hoursUntilAppointment,
                '_policy_hours' => $cancellationPolicyHours
            ]);
        }
    }

    /**
     * Validate against tenant cancellation policy
     */
    protected function validateCancellationPolicy($validator)
    {
        $booking = $this->input('_booking');
        $tenant = app('tenant');

        if (!$booking || !$tenant) {
            return;
        }

        // Check if user has permission to cancel this booking
        $user = auth()->user();
        $userRole = $user->getRoleInTenant($tenant->id);

        // Customers can only cancel their own bookings
        if ($userRole && $userRole->slug === 'customer' && $booking->customer_id !== $user->id) {
            $validator->errors()->add('authorization', 'You can only cancel your own bookings.');
        }

        // Check if this booking type allows cancellation
        if ($booking->service && $booking->service->getMetadata('no_cancellation')) {
            $validator->errors()->add('policy', 'This service type does not allow cancellations.');
        }

        // Check cancellation limits (e.g., max cancellations per month)
        $monthlyCancellations = Booking::where('customer_id', $booking->customer_id)
            ->whereMonth('created_at', now()->month)
            ->whereHas('status', function($q) {
                $q->where('slug', 'cancelled');
            })
            ->count();

        $maxMonthlyCancellations = $tenant->getSetting('booking.max_monthly_cancellations', 3);

        if ($monthlyCancellations >= $maxMonthlyCancellations) {
            $validator->errors()->add('limit', "Maximum cancellations per month ({$maxMonthlyCancellations}) exceeded.");
        }
    }

    /**
     * Get prepared data for cancellation
     */
    public function getCancellationData(): array
    {
        $validated = $this->validated();
        $booking = $this->input('_booking');

        return [
            'reason' => $validated['reason'],
            'cancelled_by' => auth()->id(),
            'cancelled_at' => now(),
            'refund_type' => $validated['refund_type'] ?? 'none',
            'refund_amount' => $validated['refund_amount'] ?? 0,
            'internal_notes' => $validated['internal_notes'],
            'notification_settings' => [
                'notify_customer' => $validated['notify_customer'] ?? true,
                'send_email' => $validated['send_email'] ?? true,
                'send_sms' => $validated['send_sms'] ?? false,
            ],
            'policy_info' => [
                'is_late_cancellation' => $this->input('_late_cancellation', false),
                'hours_until_appointment' => $this->input('_hours_until_appointment'),
                'policy_hours' => $this->input('_policy_hours'),
            ],
            'booking_info' => [
                'original_price' => $booking->price,
                'amount_paid' => $booking->total_paid,
                'service_name' => $booking->service->name,
                'appointment_time' => $booking->start_time,
            ]
        ];
    }

    /**
     * Get warning messages for late cancellation
     */
    public function getWarnings(): array
    {
        $warnings = [];

        if ($this->input('_late_cancellation')) {
            $policyHours = $this->input('_policy_hours');
            $warnings[] = "This cancellation is within {$policyHours} hours of the appointment and may incur penalties.";
        }

        $refundType = $this->input('refund_type');
        if ($refundType === 'none') {
            $warnings[] = "No refund will be processed for this cancellation.";
        } elseif ($refundType === 'partial') {
            $refundAmount = $this->input('refund_amount');
            $warnings[] = "Only a partial refund of \${$refundAmount} will be processed.";
        }

        return $warnings;
    }

    /**
     * Check if this is a late cancellation
     */
    public function isLateCancellation(): bool
    {
        return $this->input('_late_cancellation', false);
    }

    /**
     * Get hours until appointment
     */
    public function getHoursUntilAppointment(): ?float
    {
        return $this->input('_hours_until_appointment');
    }

    /**
     * Get suggested refund amount based on policy
     */
    public function getSuggestedRefund(): array
    {
        $booking = $this->input('_booking');
        if (!$booking) {
            return ['type' => 'none', 'amount' => 0];
        }

        $isLateCancellation = $this->isLateCancellation();
        $totalPaid = $booking->total_paid;

        if ($isLateCancellation) {
            // Late cancellation - suggest partial refund (50%)
            return [
                'type' => 'partial',
                'amount' => $totalPaid * 0.5,
                'reason' => 'Late cancellation policy applied'
            ];
        } else {
            // Normal cancellation - suggest full refund
            return [
                'type' => 'full',
                'amount' => $totalPaid,
                'reason' => 'Cancelled within policy timeframe'
            ];
        }
    }
}
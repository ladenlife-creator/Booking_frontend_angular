<?php

namespace App\Http\Requests\Tenant;

use App\Models\V1\Service\Service;
use App\Models\V1\Staff\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Carbon\Carbon;

class BookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization is handled by middleware
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            'customer_id' => 'required|exists:users,id',
            'location_id' => 'required|exists:locations,id',
            'staff_id' => 'required|exists:staff,id',
            'service_id' => 'required|exists:services,id',
            'start_time' => 'required|date',
            'customer_notes' => 'nullable|string|max:500',
            'staff_notes' => 'nullable|string|max:500',
        ];

        // For creation, start_time must be in the future
        if ($this->isMethod('post')) {
            $rules['start_time'] .= '|after:now';
        }

        // For updates, allow past dates for completed bookings
        if ($this->isMethod('put') || $this->isMethod('patch')) {
        }

        return $rules;
    }

    /**
     * Get custom validation messages
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => 'A customer must be selected for the booking.',
            'customer_id.exists' => 'The selected customer does not exist.',
            'location_id.required' => 'A location must be selected for the booking.',
            'location_id.exists' => 'The selected location does not exist.',
            'staff_id.required' => 'A staff member must be selected for the booking.',
            'staff_id.exists' => 'The selected staff member does not exist.',
            'service_id.required' => 'A service must be selected for the booking.',
            'service_id.exists' => 'The selected service does not exist.',
            'start_time.required' => 'The booking start time is required.',
            'start_time.date' => 'The start time must be a valid date and time.',
            'start_time.after' => 'The booking start time must be in the future.',
            'customer_notes.max' => 'Customer notes cannot exceed 500 characters.',
            'staff_notes.max' => 'Staff notes cannot exceed 500 characters.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Custom validation logic
            $this->validateStaffService($validator);
            $this->validateStaffLocation($validator);
            $this->validateBusinessHours($validator);
        });
    }

    /**
     * Validate that the staff member can provide the selected service
     */
    protected function validateStaffService($validator)
    {
        if ($this->staff_id && $this->service_id) {
            $staff = Staff::find($this->staff_id);
            if ($staff && !$staff->canProvideService($this->service_id)) {
                $validator->errors()->add('service_id', 'The selected staff member cannot provide this service.');
            }
        }
    }

    /**
     * Validate that the staff member works at the selected location
     */
    protected function validateStaffLocation($validator)
    {
        if ($this->staff_id && $this->location_id) {
            $staff = Staff::find($this->staff_id);
            if ($staff && !$staff->isAvailableAtLocation($this->location_id)) {
                $validator->errors()->add('location_id', 'The selected staff member does not work at this location.');
            }
        }
    }

    /**
     * Validate that the booking time falls within business hours
     */
    protected function validateBusinessHours($validator)
    {
        if ($this->start_time && $this->staff_id && $this->service_id) {
            $startTime = Carbon::parse($this->start_time);
            $staff = Staff::find($this->staff_id);
            $service = Service::find($this->service_id);

            if ($staff && $service) {
                $duration = $staff->getServiceDuration($this->service_id) ?: $service->duration;

                // Staff availability check - COMMENTED OUT
                // if (!$staff->isAvailableAt($startTime, $duration)) {
                //     $validator->errors()->add('start_time', 'The selected time slot is outside of business hours or unavailable.');
                // }
            }
        }
    }

    /**
     * Get validated data with additional computed fields
     */
    public function getValidatedWithComputed(): array
    {
        $validated = $this->validated();

        if (isset($validated['staff_id']) && isset($validated['service_id'])) {
            $staff = Staff::find($validated['staff_id']);
            $service = Service::find($validated['service_id']);

            if ($staff && $service) {
                $duration = $staff->getServiceDuration($validated['service_id']) ?: $service->duration;
                $price = $staff->getServicePrice($validated['service_id']) ?: $service->price;

                $startTime = Carbon::parse($validated['start_time']);
                $endTime = $startTime->copy()->addMinutes($duration);

                $validated['duration'] = $duration;
                $validated['price'] = $price;
                $validated['end_time'] = $endTime;
            }
        }

        return $validated;
    }
}
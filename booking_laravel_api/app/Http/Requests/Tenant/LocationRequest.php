<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class LocationRequest extends FormRequest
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
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'address' => 'required|string|max:255',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'postal_code' => 'required|string|max:20',
            'country' => 'nullable|string|max:2|in:US,CA,MX',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'phone' => 'nullable|string|max:20|regex:/^[\+]?[1-9][\d]{0,15}$/',
            'email' => 'nullable|email|max:255',
            'amenities' => 'nullable|array',
            'amenities.*' => 'string|max:100',
            'images' => 'nullable|array',
            'images.*' => 'url|max:500',
            'is_active' => 'nullable|boolean',
            'max_capacity' => 'nullable|integer|min:1|max:1000',
            'tenant_id' => 'sometimes|integer|exists:tenants,id',

        ];

        // For updates, make name unique except for current location
        if ($this->isMethod('put') || $this->isMethod('patch')) {
            $locationId = $this->route('location');
            $rules['name'] .= '|unique:locations,name,' . $locationId . ',id,tenant_id,' . app('tenant')->id;
        } else {
            // For creation, ensure name is unique within tenant
            $rules['name'] .= '|unique:locations,name,NULL,id,tenant_id,' . app('tenant')->id;
        }

        return $rules;
    }

    /**
     * Get custom validation messages
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Location name is required.',
            'name.unique' => 'A location with this name already exists.',
            'address.required' => 'Address is required.',
            'city.required' => 'City is required.',
            'state.required' => 'State/Province is required.',
            'postal_code.required' => 'Postal/ZIP code is required.',
            'latitude.between' => 'Latitude must be between -90 and 90 degrees.',
            'longitude.between' => 'Longitude must be between -180 and 180 degrees.',
            'phone.regex' => 'Phone number format is invalid.',
            'email.email' => 'Email address format is invalid.',
            'amenities.array' => 'Amenities must be provided as a list.',
            'images.array' => 'Images must be provided as a list.',
            'images.*.url' => 'Each image must be a valid URL.',
            'max_capacity.integer' => 'Maximum capacity must be a whole number.',
            'max_capacity.min' => 'Maximum capacity must be at least 1.',
            'max_capacity.max' => 'Maximum capacity cannot exceed 1000.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $this->validateCoordinates($validator);
            $this->validateAmenities($validator);
            $this->validateImages($validator);
            $this->validateBusinessCompatibility($validator);
        });
    }

    /**
     * Validate that coordinates are provided together
     */
    protected function validateCoordinates($validator)
    {
        $latitude = $this->input('latitude');
        $longitude = $this->input('longitude');

        if (($latitude && !$longitude) || (!$latitude && $longitude)) {
            $validator->errors()->add('coordinates', 'Both latitude and longitude must be provided together.');
        }
    }

    /**
     * Validate amenities against predefined list
     */
    protected function validateAmenities($validator)
    {
        $allowedAmenities = [
            'Free WiFi',
            'Parking Available',
            'Wheelchair Accessible',
            'Air Conditioning',
            'Heating',
            'Complimentary Beverages',
            'Waiting Area',
            'Child Friendly',
            'Pet Friendly',
            'Product Shop',
            'Gift Cards Available',
            'Online Booking',
            'Credit Cards Accepted',
            'Appointment Only',
            'Walk-ins Welcome',
            'Private Rooms',
            'Consultation Room',
            'Changing Rooms',
            'Lockers Available',
            'Refreshments',
            'Music System',
            'TV/Entertainment',
            'Reading Materials',
            'Valet Parking',
            'Public Transportation',
            'Easy Parking',
            'Street Parking',
            'Premium Refreshments',
            'VIP Room'
        ];

        $amenities = $this->input('amenities', []);

        foreach ($amenities as $amenity) {
            if (!in_array($amenity, $allowedAmenities)) {
                $validator->errors()->add('amenities', "'{$amenity}' is not a valid amenity option.");
                break;
            }
        }
    }

    /**
     * Validate image URLs
     */
    protected function validateImages($validator)
    {
        $images = $this->input('images', []);

        if (count($images) > 10) {
            $validator->errors()->add('images', 'Maximum of 10 images allowed per location.');
        }

        foreach ($images as $index => $imageUrl) {
            if (!filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                $validator->errors()->add("images.{$index}", 'Invalid image URL format.');
            }
        }
    }

    /**
     * Validate business type compatibility
     */
    protected function validateBusinessCompatibility($validator)
    {
        $tenant = app('tenant');
        if (!$tenant) {
            return;
        }

        $businessType = $tenant->business_type;
        $maxCapacity = $this->input('max_capacity');

        // Business-specific validation rules
        switch ($businessType) {
            case 'salon':
                if ($maxCapacity && $maxCapacity > 50) {
                    $validator->errors()->add('max_capacity', 'Salon locations typically have a maximum capacity of 50.');
                }
                break;

            case 'clinic':
                if ($maxCapacity && $maxCapacity > 100) {
                    $validator->errors()->add('max_capacity', 'Clinic locations typically have a maximum capacity of 100.');
                }
                break;

            case 'office':
                if ($maxCapacity && $maxCapacity > 200) {
                    $validator->errors()->add('max_capacity', 'Office locations typically have a maximum capacity of 200.');
                }
                break;
        }
    }

    /**
     * Get validated data with computed fields
     */
    public function getValidatedWithComputed(): array
    {
        $validated = $this->validated();

        // Add tenant_id
        $validated['tenant_id'] = app('tenant')->id;

        // Ensure arrays are properly formatted
        $validated['amenities'] = $validated['amenities'] ?? [];
        $validated['images'] = $validated['images'] ?? [];

        // Set default country if not provided
        if (empty($validated['country'])) {
            $validated['country'] = 'US';
        }

        // Set default active status for new locations
        if (!$this->isMethod('put') && !$this->isMethod('patch')) {
            $validated['is_active'] = $validated['is_active'] ?? true;
        }

        return $validated;
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function attributes(): array
    {
        return [
            'name' => 'location name',
            'address' => 'street address',
            'city' => 'city',
            'state' => 'state/province',
            'postal_code' => 'postal code',
            'country' => 'country',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
            'phone' => 'phone number',
            'email' => 'email address',
            'amenities' => 'amenities',
            'images' => 'images',
            'max_capacity' => 'maximum capacity',
        ];
    }
}

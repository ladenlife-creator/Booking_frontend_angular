<?php

namespace App\Http\Controllers\V1\Location;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Location\Location;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Service\Service;
use App\Services\TenantManager;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of locations
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Location::with(['staff', 'tenant']);

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->search($search);
            }

            // Filter by active status
            if ($request->has('active_only')) {
                $query->active();
            }

            // Filter by city
            if ($request->has('city')) {
                $query->byCity($request->city);
            }

            // Filter by state
            if ($request->has('state')) {
                $query->byState($request->state);
            }

            // Filter by coordinates (nearby locations)
            if ($request->has('latitude') && $request->has('longitude')) {
                $radius = $request->input('radius', 50); // Default 50km
                $query->nearCoordinates($request->latitude, $request->longitude, $radius);
            }

            // Sort options
            $sortBy = $request->input('sort_by', 'name');
            $sortOrder = $request->input('sort_order', 'asc');

            if ($sortBy === 'staff_count') {
                $query->withCount('staff')
                    ->orderBy('staff_count', $sortOrder);
            } else if ($sortBy === 'bookings_today') {
                $query->withCount(['bookings' => function($q) {
                    $q->whereDate('start_time', today());
                }])->orderBy('bookings_count', $sortOrder);
            } else {
                $query->orderBy($sortBy, $sortOrder);
            }

            $locations = $query->paginate($request->input('per_page', 15));

            return response()->json([
                'message' => 'Locations retrieved successfully',
                'data' => $locations->items(),
                'meta' => [
                    'current_page' => $locations->currentPage(),
                    'last_page' => $locations->lastPage(),
                    'per_page' => $locations->perPage(),
                    'total' => $locations->total(),
                ]
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve locations: ' . $e->getMessage(),
                'code' => 'LOCATIONS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created location
     */
    public function store(Request $request): JsonResponse
    {
        try {
            // Get current tenant context
            $currentTenantId = $this->tenantManager->getTenantId() ?? $request->input('tenant_id');

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'name' => [
                    'required',
                    'string',
                    'max:255',
                    'min:2',
                    Rule::unique('locations', 'name')->where('tenant_id', $currentTenantId)
                ],
                'description' => 'nullable|string|max:1000',
                'address' => 'required|string|max:255',
                'city' => 'required|string|max:100',
                'state' => 'required|string|max:100',
                'postal_code' => 'required|string|max:20',
                'country' => 'nullable|string',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180',
                'phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'email' => 'nullable|email|max:255',
                'amenities' => 'nullable|array',
                'amenities.*' => 'string|max:100',
                'images' => 'nullable|array|max:10',
                'images.*' => 'url|max:500',
                'is_active' => 'boolean',
                'max_capacity' => 'nullable|integer|min:1|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();
            $tenantId = $validated['tenant_id'] ?? $currentTenantId;

            // Ensure tenant_id is set
            if (!$tenantId) {
                return response()->json([
                    'message' => 'Tenant context is required',
                    'code' => 'TENANT_REQUIRED'
                ], 400);
            }

            // Validate coordinates together
            if (($validated['latitude'] ?? null) && !($validated['longitude'] ?? null) ||
                ($validated['longitude'] ?? null) && !($validated['latitude'] ?? null)) {
                return response()->json([
                    'message' => 'Both latitude and longitude must be provided together',
                    'code' => 'INCOMPLETE_COORDINATES'
                ], 422);
            }

            // Create location record
            $location = Location::create(array_merge(
                $validated,
                [
                    'tenant_id' => $tenantId,
                    'is_active' => $validated['is_active'] ?? true,
                    'country' => $validated['country'] ?? 'US',
                    'amenities' => $validated['amenities'] ?? [],
                    'images' => $validated['images'] ?? [],
                ]
            ));

            $location->load(['staff', 'tenant']);

            return response()->json([
                'message' => 'Location created successfully',
                'data' => $location
            ], 201);

        } catch (Exception $e) {
            Log::error($e->getMessage());
            return response()->json([
                'message' => 'Failed to create location: ' . $e->getMessage(),
                'code' => 'LOCATION_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified location
     */
    public function show(int $id): JsonResponse
    {
        try {
            $location = Location::with([
                'staff' => function($q) {
                    $q->where('is_active', true);
                },
                'tenant',
                'bookings' => function($q) {
                    $q->with(['customer', 'service', 'staff'])
                      ->latest()
                      ->limit(10);
                }
            ])->findOrFail($id);

            // Add computed fields
            $locationData = $location->toArray();
            $locationData['computed'] = [
                'full_address' => $location->getFullAddress(),
                'display_name' => $location->getDisplayName(),
                'has_coordinates' => $location->hasCoordinates(),
                'contact_info' => $location->getContactInfo(),
                'map_url' => $location->getMapUrl(),
                'active_staff_count' => $location->getActiveStaffCount(),
                'todays_bookings_count' => $location->getTodaysBookingsCount(),
                'current_capacity_utilization' => $location->getCurrentCapacityUtilization(),
                'can_accept_more_bookings' => $location->canAcceptMoreBookings(),
                'is_open_now' => $location->isOpenNow(),
                'operating_hours_today' => $location->getOperatingHours(),
            ];

            return response()->json([
                'message' => 'Location retrieved successfully',
                'data' => $locationData
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Location not found: ' . $e->getMessage(),
                'code' => 'LOCATION_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified location
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $location = Location::with(['staff', 'tenant'])->findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId() ?? $location->tenant_id;

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:255',
                    'min:2',
                    Rule::unique('locations', 'name')->where('tenant_id', $currentTenantId)->ignore($id)
                ],
                'description' => 'nullable|string|max:1000',
                'address' => 'sometimes|required|string|max:255',
                'city' => 'sometimes|required|string|max:100',
                'state' => 'sometimes|required|string|max:100',
                'postal_code' => 'sometimes|required|string|max:20',
                'country' => 'nullable|string|max:2',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180',
                'phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'email' => 'nullable|email|max:255',
                'amenities' => 'nullable|array',
                'amenities.*' => 'string|max:100',
                'images' => 'nullable|array|max:10',
                'images.*' => 'url|max:500',
                'is_active' => 'boolean',
                'max_capacity' => 'nullable|integer|min:1|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // Validate coordinates together if provided
            if ((isset($validated['latitude']) && !isset($validated['longitude'])) ||
                (isset($validated['longitude']) && !isset($validated['latitude']))) {
                return response()->json([
                    'message' => 'Both latitude and longitude must be provided together',
                    'code' => 'INCOMPLETE_COORDINATES'
                ], 422);
            }

            // Update location record
            $location->update($validated);
            $location->load(['staff', 'tenant']);

            return response()->json([
                'message' => 'Location updated successfully',
                'data' => $location
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to update location: ' . $e->getMessage(),
                'code' => 'LOCATION_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified location
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $location = Location::findOrFail($id);

            // Check if location has future bookings
            $futureBookings = $location->bookings()
                ->where('start_time', '>', now())
                ->whereNotIn('booking_status_id', [5, 6]) // Not cancelled or no-show
                ->count();

            if ($futureBookings > 0) {
                return response()->json([
                    'message' => 'Cannot delete location with future bookings',
                    'code' => 'LOCATION_HAS_BOOKINGS',
                    'meta' => [
                        'future_bookings_count' => $futureBookings
                    ]
                ], 422);
            }

            // Check if location has active staff
            $activeStaff = $location->staff()->where('is_active', true)->count();

            if ($activeStaff > 0) {
                return response()->json([
                    'message' => 'Cannot delete location with active staff members',
                    'code' => 'LOCATION_HAS_STAFF',
                    'meta' => [
                        'active_staff_count' => $activeStaff
                    ]
                ], 422);
            }

            $location->delete();

            return response()->json([
                'message' => 'Location deleted successfully'
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to delete location: ' . $e->getMessage(),
                'code' => 'LOCATION_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Get staff members for this location
     */
    public function getStaff(int $id): JsonResponse
    {
        try {
            $location = Location::findOrFail($id);
            $staff = $location->staff()->where('is_active', true)->with(['user', 'locations'])->get();

            return response()->json([
                'message' => 'Location staff retrieved successfully',
                'data' => $staff,
                'meta' => [
                    'location_id' => $id,
                    'location_name' => $location->name,
                    'total_staff' => $staff->count()
                ]
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to get location staff: ' . $e->getMessage(),
                'code' => 'LOCATION_STAFF_ERROR'
            ], 500);
        }
    }

    /**
     * Get services available at this location
     */
    public function getServices(int $id): JsonResponse
    {
        try {
            $location = Location::findOrFail($id);
            $services = $location->getAvailableServices();

            return response()->json([
                'message' => 'Location services retrieved successfully',
                'data' => $services,
                'meta' => [
                    'location_id' => $id,
                    'location_name' => $location->name,
                    'total_services' => $services->count()
                ]
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to get location services: ' . $e->getMessage(),
                'code' => 'LOCATION_SERVICES_ERROR'
            ], 500);
        }
    }

    /**
     * Get availability for this location
     */
    public function getAvailability(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'date' => 'required|date|after_or_equal:today',
                'service_id' => 'nullable|exists:services,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $location = Location::findOrFail($id);
            $date = $request->input('date');
            $serviceId = $request->input('service_id');

            // Get staff available at this location
            $staffQuery = $location->staff()->where('is_active', true);

            if ($serviceId) {
                $staffQuery->whereHas('services', function($q) use ($serviceId) {
                    $q->where('service_id', $serviceId);
                });
            }

            $staff = $staffQuery->get();
            $availability = [];

            foreach ($staff as $staffMember) {
                // You'll need to implement getAvailableBookingSlots method in Staff model
                // or use your existing availability service
                $slots = []; // Placeholder for actual availability logic

                $availability[] = [
                    'staff_id' => $staffMember->id,
                    'staff_name' => $staffMember->getDisplayName(),
                    'staff_title' => $staffMember->title ?? '',
                    'slots' => $slots
                ];
            }

            return response()->json([
                'message' => 'Location availability retrieved successfully',
                'data' => [
                    'location_id' => $id,
                    'location_name' => $location->name,
                    'date' => $date,
                    'service_id' => $serviceId,
                    'availability' => $availability
                ]
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to get location availability: ' . $e->getMessage(),
                'code' => 'LOCATION_AVAILABILITY_ERROR'
            ], 500);
        }
    }

    /**
     * Get location statistics
     */
    public function getStats(Request $request, int $id): JsonResponse
    {
        try {
            $location = Location::with(['staff', 'bookings'])->findOrFail($id);

            $validator = Validator::make($request->all(), [
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
            $endDate = $request->input('end_date', now()->endOfMonth()->toDateString());

            $stats = [
                'location_info' => [
                    'id' => $location->id,
                    'name' => $location->name,
                    'full_address' => $location->getFullAddress(),
                    'max_capacity' => $location->max_capacity,
                ],
                'bookings' => [
                    'total_bookings' => $location->bookings()
                        ->whereBetween('start_time', [$startDate, $endDate])
                        ->count(),
                    'confirmed_bookings' => $location->bookings()
                        ->whereBetween('start_time', [$startDate, $endDate])
                        ->where('booking_status_id', 2) // Confirmed
                        ->count(),
                    'completed_bookings' => $location->bookings()
                        ->whereBetween('start_time', [$startDate, $endDate])
                        ->where('booking_status_id', 3) // Completed
                        ->count(),
                    'cancelled_bookings' => $location->bookings()
                        ->whereBetween('start_time', [$startDate, $endDate])
                        ->where('booking_status_id', 5) // Cancelled
                        ->count(),
                ],
                'revenue' => [
                    'total_revenue' => $location->bookings()
                        ->whereBetween('start_time', [$startDate, $endDate])
                        ->where('booking_status_id', 3) // Completed
                        ->sum('price'),
                    'average_booking_value' => $location->bookings()
                        ->whereBetween('start_time', [$startDate, $endDate])
                        ->where('booking_status_id', 3)
                        ->avg('price') ?? 0,
                ],
                'capacity' => [
                    'staff_count' => $location->staff()->where('is_active', true)->count(),
                    'current_utilization' => $location->getCurrentCapacityUtilization(),
                    'can_accept_more' => $location->canAcceptMoreBookings(),
                    'todays_bookings' => $location->getTodaysBookingsCount(),
                ],
                'operational' => [
                    'is_open_now' => $location->isOpenNow(),
                    'operating_hours_today' => $location->getOperatingHours(),
                    'next_open_time' => $location->getNextOpenTime()?->toISOString(),
                ]
            ];

            return response()->json([
                'message' => 'Location statistics retrieved successfully',
                'data' => $stats,
                'meta' => [
                    'location_id' => $id,
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ]
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to get location statistics: ' . $e->getMessage(),
                'code' => 'LOCATION_STATS_ERROR'
            ], 500);
        }
    }

    /**
     * Get nearby locations
     */
    public function getNearby(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
                'radius' => 'nullable|integer|min:1|max:500',
                'limit' => 'nullable|integer|min:1|max:50'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $latitude = $request->input('latitude');
            $longitude = $request->input('longitude');
            $radius = $request->input('radius', 50);
            $limit = $request->input('limit', 10);

            $locations = Location::active()
                ->nearCoordinates($latitude, $longitude, $radius)
                ->with(['staff'])
                ->limit($limit)
                ->get()
                ->map(function($location) use ($latitude, $longitude) {
                    $locationArray = $location->toArray();
                    $locationArray['distance_km'] = $location->getDistanceFrom($latitude, $longitude);
                    return $locationArray;
                })
                ->sortBy('distance_km')
                ->values();

            return response()->json([
                'message' => 'Nearby locations retrieved successfully',
                'data' => $locations,
                'meta' => [
                    'search_latitude' => $latitude,
                    'search_longitude' => $longitude,
                    'search_radius_km' => $radius,
                    'total_found' => $locations->count()
                ]
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to get nearby locations: ' . $e->getMessage(),
                'code' => 'NEARBY_LOCATIONS_ERROR'
            ], 500);
        }
    }

    /**
     * Get location amenities list
     */
    public function getAvailableAmenities(): JsonResponse
    {
        try {
            $amenities = [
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

            return response()->json([
                'message' => 'Available amenities retrieved successfully',
                'data' => $amenities
            ]);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to get available amenities: ' . $e->getMessage(),
                'code' => 'AMENITIES_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk update locations
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'locations' => 'required|array|min:1|max:50',
                'locations.*.id' => 'required|integer|exists:locations,id',
                'locations.*.is_active' => 'sometimes|boolean',
                'locations.*.max_capacity' => 'sometimes|integer|min:1|max:1000',
                'locations.*.phone' => 'sometimes|nullable|string|max:20',
                'locations.*.email' => 'sometimes|nullable|email|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updatedLocations = [];
            $errors = [];

            foreach ($request->locations as $locationData) {
                try {
                    $location = Location::find($locationData['id']);

                    if (!$location) {
                        $errors[] = "Location with ID {$locationData['id']} not found";
                        continue;
                    }

                    $updateData = array_filter([
                        'is_active' => $locationData['is_active'] ?? null,
                        'max_capacity' => $locationData['max_capacity'] ?? null,
                        'phone' => $locationData['phone'] ?? null,
                        'email' => $locationData['email'] ?? null,
                    ], function($value) {
                        return $value !== null;
                    });

                    if (!empty($updateData)) {
                        $location->update($updateData);
                        $updatedLocations[] = $location->fresh(['staff']);
                    }

                } catch (Exception $e) {
                    $errors[] = "Failed to update location ID {$locationData['id']}: " . $e->getMessage();
                }
            }

            $response = [
                'message' => 'Bulk update completed',
                'data' => $updatedLocations,
                'meta' => [
                    'updated_count' => count($updatedLocations),
                    'total_requested' => count($request->locations),
                    'success_rate' => count($updatedLocations) / count($request->locations) * 100
                ]
            ];

            if (!empty($errors)) {
                $response['errors'] = $errors;
                $response['message'] = 'Bulk update completed with some errors';
            }

            return response()->json($response, !empty($errors) ? 207 : 200);

        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk update locations: ' . $e->getMessage(),
                'code' => 'BULK_UPDATE_ERROR'
            ], 500);
        }
    }
}
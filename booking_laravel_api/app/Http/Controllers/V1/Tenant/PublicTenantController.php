<?php

namespace App\Http\Controllers\V1\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use App\Services\TenantManager;
use App\Services\AvailabilityService;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Location\Location;
use App\Models\V1\Service\Service;
use App\Models\V1\Staff\Staff;
use Illuminate\Support\Facades\Log;

class PublicTenantController extends Controller
{
    protected TenantManager $tenantManager;
    protected AvailabilityService $availabilityService;

    public function __construct(
        TenantManager $tenantManager,
        AvailabilityService $availabilityService
    ) {
        $this->tenantManager = $tenantManager;
        $this->availabilityService = $availabilityService;
    }

    /**
     * Get tenant public information
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            // Validate tenant exists and is active
            if (!$this->tenantManager->tenantExists($id)) {
                return response()->json([
                    'message' => 'Tenant not found',
                    'code' => 'TENANT_NOT_FOUND'
                ], 404);
            }

            $tenant = $this->tenantManager->getTenantById($id);

            if (!$tenant->is_active) {
                return response()->json([
                    'message' => 'Tenant is not available',
                    'code' => 'TENANT_NOT_ACTIVE'
                ], 403);
            }

            // Get cached public tenant info
            $tenantInfo = Cache::remember(
                "public_tenant_info_{$id}",
                now()->addHours(2),
                function () use ($tenant) {
                    $config = $this->tenantManager->getTenantConfiguration($tenant->id);
                    $businessHours = $this->tenantManager->getTenantBusinessHours($tenant->id);

                    return [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                        'domain' => $tenant->domain,
                        'business_type' => $tenant->business_type,
                        'description' => $tenant->description,
                        'logo_url' => $tenant->logo_url,
                        'website' => $tenant->website,
                        'phone' => $tenant->phone,
                        'email' => $tenant->email,
                        'timezone' => $config['timezone'] ?? 'UTC',
                        'currency' => $config['currency'] ?? 'USD',
                        'business_hours' => $businessHours,
                        'booking_settings' => [
                            'advance_booking_days' => $config['booking_settings']['advance_booking_days'] ?? 30,
                            'min_advance_minutes' => $config['booking_settings']['min_advance_minutes'] ?? 60,
                            'allow_walk_ins' => $config['booking_settings']['allow_walk_ins'] ?? true,
                            'cancellation_policy_hours' => $config['booking_settings']['cancellation_policy_hours'] ?? 24,
                        ],
                        'contact_info' => [
                            'phone' => $tenant->phone,
                            'email' => $tenant->email,
                            'website' => $tenant->website,
                        ],
                        'social_media' => $config['social_media'] ?? [],
                        'features' => $this->getTenantFeatures($tenant),
                        'is_open_now' => $this->tenantManager->isTenantOpen($tenant->id, now()),
                        'next_opening' => $this->getNextOpening($tenant->id, $businessHours),
                    ];
                }
            );

            return response()->json([
                'message' => 'Tenant information retrieved successfully',
                'data' => $tenantInfo
            ], 200);

        } catch (\Exception $e) {
            Log::error('Failed to get public tenant info', [
                'tenant_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'An error occurred while retrieving tenant information',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }

    /**
     * Listar salões (tenants) publicamente
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Tenant::where('is_active', true);
            
            // Filter by business type if provided, otherwise return all active tenants
            if ($request->has('type') && $request->query('type')) {
                $type = $request->query('type');
                $query->where('business_type', $type);
            }
            
            $tenants = $query->orderBy('name', 'asc')->get();
            
            return response()->json([
                'message' => 'Tenants retrieved successfully',
                'data' => $tenants,
                'count' => $tenants->count()
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error in public tenants index', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'message' => 'An error occurred while retrieving tenants',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get tenant locations
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    public function getLocations(int $id, Request $request): JsonResponse
    {
        try {
            // Validate tenant
            if (!$this->validateTenantAccess($id)) {
                return $this->tenantNotFoundResponse();
            }

            $validator = Validator::make($request->all(), [
                'active_only' => 'boolean',
                'with_services' => 'boolean',
                'with_staff' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                    'code' => 'VALIDATION_ERROR'
                ], 422);
            }

            $activeOnly = $request->boolean('active_only', true);
            $withServices = $request->boolean('with_services', false);
            $withStaff = $request->boolean('with_staff', false);

            // Get cached locations
            $cacheKey = "public_tenant_locations_{$id}_{$activeOnly}_{$withServices}_{$withStaff}";

            $locations = Cache::remember(
                $cacheKey,
                now()->addHour(),
                function () use ($id, $activeOnly, $withServices, $withStaff) {
                    $query = Location::where('tenant_id', $id);

                    if ($activeOnly) {
                        $query->active();
                    }

                    if ($withServices) {
                        $query->with(['services' => function ($q) {
                            $q->active()->select('id', 'name', 'duration', 'price', 'description');
                        }]);
                    }

                    if ($withStaff) {
                        $query->with(['staff' => function ($q) {
                            $q->active()->select('id', 'name', 'title', 'bio', 'avatar_url');
                        }]);
                    }

                    return $query->get()->map(function ($location) {
                        return [
                            'id' => $location->id,
                            'name' => $location->name,
                            'address' => $location->address,
                            'city' => $location->city,
                            'state' => $location->state,
                            'postal_code' => $location->postal_code,
                            'country' => $location->country,
                            'phone' => $location->phone,
                            'email' => $location->email,
                            'coordinates' => [
                                'latitude' => $location->latitude,
                                'longitude' => $location->longitude,
                            ],
                            'amenities' => $location->amenities ?? [],
                            'images' => $location->images ?? [],
                            'description' => $location->description,
                            'is_primary' => $location->is_primary,
                            'services' => $location->services ?? null,
                            'staff' => $location->staff ?? null,
                        ];
                    });
                }
            );

            return response()->json([
                'message' => 'Locations retrieved successfully',
                'data' => $locations,
                'meta' => [
                    'total' => $locations->count(),
                    'active_only' => $activeOnly,
                    'with_services' => $withServices,
                    'with_staff' => $withStaff,
                ]
            ], 200);

        } catch (\Exception $e) {
            Log::error('Failed to get tenant locations', [
                'tenant_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'An error occurred while retrieving locations',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }

    /**
     * Get tenant services
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    public function getServices(int $id, Request $request): JsonResponse
    {
        try {
            // Validate tenant
            if (!$this->validateTenantAccess($id)) {
                return $this->tenantNotFoundResponse();
            }

            $validator = Validator::make($request->all(), [
                'category_id' => 'integer|exists:service_categories,id',
                'location_id' => 'integer|exists:locations,id',
                'active_only' => 'boolean',
                'bookable_only' => 'boolean',
                'with_staff' => 'boolean',
                'with_category' => 'boolean',
                'sort_by' => 'string|in:name,price,duration,popularity',
                'sort_order' => 'string|in:asc,desc',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                    'code' => 'VALIDATION_ERROR'
                ], 422);
            }

            $filters = [
                'category_id' => $request->input('category_id'),
                'location_id' => $request->input('location_id'),
                'active_only' => $request->boolean('active_only', true),
                'bookable_only' => $request->boolean('bookable_only', true),
                'with_staff' => $request->boolean('with_staff', false),
                'with_category' => $request->boolean('with_category', true),
                'sort_by' => $request->input('sort_by', 'name'),
                'sort_order' => $request->input('sort_order', 'asc'),
            ];

            // Get cached services
            $cacheKey = "public_tenant_services_{$id}_" . md5(serialize($filters));

            $services = Cache::remember(
                $cacheKey,
                now()->addHour(),
                function () use ($id, $filters) {
                    $query = Service::where('tenant_id', $id);

                    // Apply filters
                    if ($filters['active_only']) {
                        $query->active();
                    }

                    if ($filters['bookable_only']) {
                        $query->where('is_bookable', true);
                    }

                    if ($filters['category_id']) {
                        $query->where('service_category_id', $filters['category_id']);
                    }

                    if ($filters['location_id']) {
                        $query->whereHas('locations', function ($q) use ($filters) {
                            $q->where('location_id', $filters['location_id']);
                        });
                    }

                    // Include relationships
                    if ($filters['with_category']) {
                        $query->with('category:id,name,slug,description');
                    }

                    if ($filters['with_staff']) {
                        $query->with(['staff' => function ($q) {
                            $q->active()->select('id', 'name', 'title', 'avatar_url', 'bio');
                        }]);
                    }

                    // Apply sorting
                    $query->orderBy($filters['sort_by'], $filters['sort_order']);

                    return $query->get()->map(function ($service) {
                        return [
                            'id' => $service->id,
                            'name' => $service->name,
                            'description' => $service->description,
                            'short_description' => $service->short_description,
                            'duration' => $service->duration,
                            'price' => $service->price,
                            'deposit_required' => $service->deposit_required,
                            'deposit_amount' => $service->deposit_amount,
                            'is_bookable' => $service->is_bookable,
                            'booking_buffer' => $service->booking_buffer,
                            'max_advance_booking' => $service->max_advance_booking,
                            'images' => $service->images ?? [],
                            'category' => $service->category ?? null,
                            'staff' => $service->staff ?? null,
                            'prerequisites' => $service->prerequisites ?? [],
                            'features' => $service->features ?? [],
                            'popularity_score' => $service->popularity_score ?? 0,
                        ];
                    });
                }
            );

            // Group by category if requested
            $groupedServices = $request->boolean('group_by_category', false)
                ? $services->groupBy('category.name')
                : $services;

            return response()->json([
                'message' => 'Services retrieved successfully',
                'data' => $groupedServices,
                'meta' => [
                    'total' => $services->count(),
                    'filters' => $filters,
                    'grouped_by_category' => $request->boolean('group_by_category', false),
                ]
            ], 200);

        } catch (\Exception $e) {
            Log::error('Failed to get tenant services', [
                'tenant_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'An error occurred while retrieving services',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }

    /**
     * Get tenant staff
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    public function getStaff(int $id, Request $request): JsonResponse
    {
        try {
            // Validate tenant
            if (!$this->validateTenantAccess($id)) {
                return $this->tenantNotFoundResponse();
            }

            $validator = Validator::make($request->all(), [
                'location_id' => 'integer|exists:locations,id',
                'service_id' => 'integer|exists:services,id',
                'active_only' => 'boolean',
                'bookable_only' => 'boolean',
                'with_services' => 'boolean',
                'with_locations' => 'boolean',
                'with_schedule' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                    'code' => 'VALIDATION_ERROR'
                ], 422);
            }

            $filters = [
                'location_id' => $request->input('location_id'),
                'service_id' => $request->input('service_id'),
                'active_only' => $request->boolean('active_only', true),
                'bookable_only' => $request->boolean('bookable_only', true),
                'with_services' => $request->boolean('with_services', false),
                'with_locations' => $request->boolean('with_locations', false),
                'with_schedule' => $request->boolean('with_schedule', false),
            ];

            // Get cached staff
            $cacheKey = "public_tenant_staff_{$id}_" . md5(serialize($filters));

            $staff = Cache::remember(
                $cacheKey,
                now()->addMinutes(30),
                function () use ($id, $filters) {
                    $query = Staff::where('tenant_id', $id);

                    // Apply filters
                    if ($filters['active_only']) {
                        $query->active();
                    }

                    if ($filters['bookable_only']) {
                        $query->where('is_bookable', true);
                    }

                    if ($filters['location_id']) {
                        $query->whereHas('locations', function ($q) use ($filters) {
                            $q->where('location_id', $filters['location_id']);
                        });
                    }

                    if ($filters['service_id']) {
                        $query->whereHas('services', function ($q) use ($filters) {
                            $q->where('service_id', $filters['service_id']);
                        });
                    }

                    // Include relationships
                    if ($filters['with_services']) {
                        $query->with(['services' => function ($q) {
                            $q->active()->select('id', 'name', 'duration', 'price');
                        }]);
                    }

                    if ($filters['with_locations']) {
                        $query->with(['locations' => function ($q) {
                            $q->active()->select('id', 'name', 'address', 'city');
                        }]);
                    }

                    if ($filters['with_schedule']) {
                        $query->with(['schedules' => function ($q) {
                            $q->regular()->select('scheduleable_id', 'day_of_week', 'start_time', 'end_time');
                        }]);
                    }

                    return $query->orderBy('name')->get()->map(function ($staffMember) {
                        return [
                            'id' => $staffMember->id,
                            'name' => $staffMember->name,
                            'title' => $staffMember->title,
                            'bio' => $staffMember->bio,
                            'avatar_url' => $staffMember->avatar_url,
                            'specialties' => $staffMember->specialties ?? [],
                            'languages' => $staffMember->languages ?? [],
                            'experience_years' => $staffMember->experience_years,
                            'rating' => round($staffMember->average_rating ?? 0, 1),
                            'total_reviews' => $staffMember->reviews_count ?? 0,
                            'is_bookable' => $staffMember->is_bookable,
                            'services' => $staffMember->services ?? null,
                            'locations' => $staffMember->locations ?? null,
                            'schedule' => $staffMember->schedules ?? null,
                            'social_media' => $staffMember->social_media ?? [],
                        ];
                    });
                }
            );

            return response()->json([
                'message' => 'Staff retrieved successfully',
                'data' => $staff,
                'meta' => [
                    'total' => $staff->count(),
                    'filters' => $filters,
                ]
            ], 200);

        } catch (\Exception $e) {
            Log::error('Failed to get tenant staff', [
                'tenant_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'An error occurred while retrieving staff',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }

    /**
     * Get tenant availability
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    public function getAvailability(int $id, Request $request): JsonResponse
    {
        try {
            // Validate tenant
            if (!$this->validateTenantAccess($id)) {
                return $this->tenantNotFoundResponse();
            }

            $validator = Validator::make($request->all(), [
                'service_id' => 'required|integer|exists:services,id',
                'staff_id' => 'nullable|integer|exists:staff,id',
                'location_id' => 'nullable|integer|exists:locations,id',
                'date' => 'required|date|after_or_equal:today',
                'duration' => 'nullable|integer|min:15|max:480',
                'days_ahead' => 'integer|min:1|max:30',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                    'code' => 'VALIDATION_ERROR'
                ], 422);
            }

            $serviceId = $request->input('service_id');
            $staffId = $request->input('staff_id');
            $locationId = $request->input('location_id');
            $date = $request->input('date');
            $duration = $request->input('duration');
            $daysAhead = $request->input('days_ahead', 7);

            // Set tenant context temporarily
            $this->tenantManager->setTenant($id);

            // Verify service belongs to tenant
            $service = Service::where('tenant_id', $id)
                ->where('id', $serviceId)
                ->active()
                ->first();

            if (!$service) {
                return response()->json([
                    'message' => 'Service not found or not available',
                    'code' => 'SERVICE_NOT_FOUND'
                ], 404);
            }

            // Use service duration if not provided
            $duration = $duration ?? $service->duration;

            // Verify staff if provided
            if ($staffId) {
                $staff = Staff::where('tenant_id', $id)
                    ->where('id', $staffId)
                    ->active()
                    ->whereHas('services', function ($q) use ($serviceId) {
                        $q->where('service_id', $serviceId);
                    })
                    ->first();

                if (!$staff) {
                    return response()->json([
                        'message' => 'Staff member not found or cannot provide this service',
                        'code' => 'STAFF_NOT_FOUND'
                    ], 404);
                }
            }

            // Get availability for multiple days
            $availabilityData = [];
            $startDate = Carbon::parse($date);

            for ($i = 0; $i < $daysAhead; $i++) {
                $checkDate = $startDate->copy()->addDays($i);

                $dayAvailability = Cache::remember(
                    "public_availability_{$id}_{$serviceId}_{$staffId}_{$locationId}_{$checkDate->format('Y-m-d')}_{$duration}",
                    now()->addMinutes(15),
                    function () use ($serviceId, $staffId, $checkDate, $duration) {
                        return $this->availabilityService->getAvailableSlots(
                            $serviceId,
                            $staffId,
                            $checkDate->format('Y-m-d'),
                            $duration
                        );
                    }
                );

                $availabilityData[] = [
                    'date' => $checkDate->format('Y-m-d'),
                    'day_name' => $checkDate->format('l'),
                    'is_today' => $checkDate->isToday(),
                    'slots' => $dayAvailability,
                    'total_slots' => count($dayAvailability),
                    'is_available' => count($dayAvailability) > 0,
                ];
            }

            // Clear tenant context
            $this->tenantManager->clearTenant();

            return response()->json([
                'message' => 'Availability retrieved successfully',
                'data' => $availabilityData,
                'meta' => [
                    'service_id' => $serviceId,
                    'staff_id' => $staffId,
                    'location_id' => $locationId,
                    'duration' => $duration,
                    'start_date' => $startDate->format('Y-m-d'),
                    'days_ahead' => $daysAhead,
                    'timezone' => $this->tenantManager->getTenantSetting('timezone', 'UTC'),
                ]
            ], 200);

        } catch (\Exception $e) {
            // Clear tenant context on error
            $this->tenantManager->clearTenant();

            Log::error('Failed to get tenant availability', [
                'tenant_id' => $id,
                'service_id' => $request->input('service_id'),
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'An error occurred while retrieving availability',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }

     // ========================================
    // HELPER METHODS
    // ========================================

    /**
     * Validate tenant access for public endpoints
     */
    protected function validateTenantAccess(int $tenantId): bool
    {
        if (!$this->tenantManager->tenantExists($tenantId)) {
            return false;
        }

        $tenant = $this->tenantManager->getTenantById($tenantId);
        return $tenant && $tenant->is_active;
    }

    /**
     * Standard tenant not found response
     */
    protected function tenantNotFoundResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Tenant not found or not available',
            'code' => 'TENANT_NOT_FOUND'
        ], 404);
    }

    /**
     * Get tenant features based on business type and settings
     */
    protected function getTenantFeatures(Tenant $tenant): array
    {
        $features = [];

        // Base features for all business types
        $features[] = 'online_booking';
        $features[] = 'customer_profiles';

        // Business type specific features
        switch ($tenant->business_type) {
            case 'salon':
                $features = array_merge($features, [
                    'service_categories',
                    'staff_specialization',
                    'beauty_treatments',
                    'product_sales'
                ]);
                break;
            case 'clinic':
                $features = array_merge($features, [
                    'medical_records',
                    'prescription_management',
                    'patient_history',
                    'appointment_reminders'
                ]);
                break;
            case 'fitness':
                $features = array_merge($features, [
                    'class_scheduling',
                    'personal_training',
                    'membership_management',
                    'workout_tracking'
                ]);
                break;
            case 'restaurant':
                $features = array_merge($features, [
                    'table_reservations',
                    'menu_management',
                    'special_events',
                    'dietary_restrictions'
                ]);
                break;
        }

        // Additional features based on settings
        $settings = $tenant->settings ?? [];

        if ($settings['payment']['accept_deposits'] ?? false) {
            $features[] = 'deposit_payments';
        }

        if ($settings['notifications']['sms_enabled'] ?? false) {
            $features[] = 'sms_notifications';
        }

        if ($settings['booking']['allow_walk_ins'] ?? false) {
            $features[] = 'walk_in_appointments';
        }

        return array_unique($features);
    }

    /**
     * Get next opening time for the tenant
     */
    protected function getNextOpening(int $tenantId, array $businessHours): ?string
    {
        $now = Carbon::now();

        // Check next 7 days
        for ($i = 0; $i < 7; $i++) {
            $checkDate = $now->copy()->addDays($i);
            $dayName = strtolower($checkDate->format('l'));

            if (!isset($businessHours[$dayName]) || $businessHours[$dayName]['closed']) {
                continue;
            }

            $openTime = Carbon::parse($businessHours[$dayName]['start']);

            // If today, check if we're before opening time
            if ($i === 0) {
                if ($now->format('H:i') < $openTime->format('H:i')) {
                    return $checkDate->setTimeFromTimeString($businessHours[$dayName]['start'])->toISOString();
                }
            } else {
                // Future days
                return $checkDate->setTimeFromTimeString($businessHours[$dayName]['start'])->toISOString();
            }
        }

        return null;
    }
}
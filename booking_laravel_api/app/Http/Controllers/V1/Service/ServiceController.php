<?php

namespace App\Http\Controllers\V1\Service;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Service\Service;
use App\Models\V1\Service\ServiceCategory;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Location\Location;
use App\Services\TenantManager;
use App\Services\AvailabilityService;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    protected TenantManager $tenantManager;
    protected AvailabilityService $availabilityService;

    public function __construct(TenantManager $tenantManager, AvailabilityService $availabilityService)
    {
        $this->tenantManager = $tenantManager;
        $this->availabilityService = $availabilityService;
    }

    /**
     * Check if service is active using model method
     */
    public function checkStatus(int $id): JsonResponse
    {
        try {
            $service = Service::findOrFail($id);

            return response()->json([
                'message' => 'Service status checked successfully',
                'data' => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'is_active_field' => $service->is_active,
                    'is_active_method' => $service->isActive(), // Uses the model method
                    'formatted_price' => $service->getFormattedPrice(),
                    'formatted_duration' => $service->getFormattedDuration(),
                    'total_duration' => $service->getTotalDuration(),
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to check service status: ' . $e->getMessage(),
                'code' => 'SERVICE_STATUS_ERROR'
            ], 500);
        }
    }

    /**
     * Display a listing of services
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Service::with(['category', 'staff', 'locations']);

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            // Filter by category
            if ($request->has('category_id')) {
                $query->where('service_category_id', $request->category_id);
            }

            // Filter by status
            if ($request->has('active_only')) {
                $query->where('is_active', true);
            }

            // Filter by consultation requirement
            if ($request->has('consultation_only')) {
                $query->where('requires_consultation', true);
            }

            // Filter by price range
            if ($request->has('min_price')) {
                $query->where('price', '>=', $request->min_price);
            }

            if ($request->has('max_price')) {
                $query->where('price', '<=', $request->max_price);
            }

            // Filter by duration range
            if ($request->has('min_duration')) {
                $query->where('duration', '>=', $request->min_duration);
            }

            if ($request->has('max_duration')) {
                $query->where('duration', '<=', $request->max_duration);
            }

            // Sort options
            $sortBy = $request->input('sort_by', 'name');
            $sortOrder = strtolower($request->input('sort_order', 'asc'));

            // Validate sort order
            if (!in_array($sortOrder, ['asc', 'desc'])) {
                $sortOrder = 'asc';
            }

            if ($sortBy === 'category_name') {
                $query->leftJoin('service_categories', 'services.service_category_id', '=', 'service_categories.id')
                    ->select('services.*')
                    ->orderBy('service_categories.name', $sortOrder);
            } else if ($sortBy === 'popularity') {
                $query->withCount('bookings')
                    ->orderBy('bookings_count', $sortOrder);
            } else if ($sortBy === 'revenue') {
                $query->leftJoin('bookings', 'services.id', '=', 'bookings.service_id')
                    ->select('services.*')
                    ->selectRaw('SUM(bookings.price) as total_revenue')
                    ->groupBy('services.id')
                    ->orderBy('total_revenue', $sortOrder);
            } else {
                $query->orderBy($sortBy, $sortOrder);
            }

            $services = $query->paginate($request->input('per_page', 15));

            return response()->json([
                'message' => 'Services retrieved successfully',
                'data' => $services->items(),
                'meta' => [
                    'current_page' => $services->currentPage(),
                    'last_page' => $services->lastPage(),
                    'per_page' => $services->perPage(),
                    'total' => $services->total(),
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve services: ' . $e->getMessage(),
                'code' => 'SERVICES_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created service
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
                'service_category_id' => [
                    'required',
                    'integer',
                    Rule::exists('service_categories', 'id')->where('tenant_id', $currentTenantId)
                ],
                'name' => [
                    'required',
                    'string',
                    'max:255',
                    'min:2',
                    Rule::unique('services', 'name')->where('tenant_id', $currentTenantId)
                ],
                'description' => 'nullable|string|max:2000',
                'duration' => 'required|integer|min:5|max:1440', // 5 minutes to 24 hours
                'price' => 'required|numeric|min:0|max:999999.99',
                'deposit_amount' => 'nullable|numeric|min:0|max:999999.99',
                'buffer_time_before' => 'nullable|integer|min:0|max:120',
                'buffer_time_after' => 'nullable|integer|min:0|max:120',
                'prerequisites' => 'nullable|array',
                'prerequisites.*' => 'string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'url',
                'requires_consultation' => 'boolean',
                'is_active' => 'boolean',
                'sort_order' => 'nullable|integer|min:0|max:999',
                'staff_ids' => 'nullable|array',
                'staff_ids.*' => [
                    'integer',
                    Rule::exists('staff', 'id')->where('tenant_id', $currentTenantId)
                ],
                'location_ids' => 'nullable|array',
                'location_ids.*' => [
                    'integer',
                    Rule::exists('locations', 'id')->where('tenant_id', $currentTenantId)
                ],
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

            // Verify category belongs to tenant
            $category = ServiceCategory::where('id', $validated['service_category_id'])
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$category) {
                return response()->json([
                    'message' => 'Service category not found or does not belong to your tenant',
                    'code' => 'CATEGORY_NOT_FOUND'
                ], 404);
            }

            // Create service record
            $service = Service::create(array_merge(
                $validated,
                [
                    'tenant_id' => $tenantId,
                    'is_active' => $validated['is_active'] ?? true,
                    'requires_consultation' => $validated['requires_consultation'] ?? false,
                    'sort_order' => $validated['sort_order'] ?? 0,
                ]
            ));

            // Attach staff if provided
            if (!empty($validated['staff_ids'])) {
                // Verify staff belongs to tenant
                $validStaff = Staff::where('tenant_id', $tenantId)
                    ->whereIn('id', $validated['staff_ids'])
                    ->pluck('id');

                if ($validStaff->count() !== count($validated['staff_ids'])) {
                    return response()->json([
                        'message' => 'One or more staff members do not belong to your tenant',
                        'code' => 'INVALID_STAFF'
                    ], 422);
                }

                $service->staff()->attach($validated['staff_ids']);
            }

            // Attach locations if provided
            if (!empty($validated['location_ids'])) {
                // Verify locations belong to tenant
                $validLocations = Location::where('tenant_id', $tenantId)
                    ->whereIn('id', $validated['location_ids'])
                    ->pluck('id');

                if ($validLocations->count() !== count($validated['location_ids'])) {
                    return response()->json([
                        'message' => 'One or more locations do not belong to your tenant',
                        'code' => 'INVALID_LOCATIONS'
                    ], 422);
                }

                $service->locations()->attach($validated['location_ids']);
            }

            $service->load(['category', 'staff', 'locations']);

            return response()->json([
                'message' => 'Service created successfully',
                'data' => $service
            ], 201);
        } catch (Exception $e) {
            Log::error($e->getMessage());
            return response()->json([
                'message' => 'Failed to create service: ' . $e->getMessage(),
                'code' => 'SERVICE_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified service
     */
    public function show(int $id): JsonResponse
    {
        try {
            $service = Service::with([
                'category',
                'staff',
                'locations',
                'bookings' => function ($q) {
                    $q->with(['customer', 'staff', 'location'])->latest()->limit(10);
                }
            ])->findOrFail($id);

            return response()->json([
                'message' => 'Service retrieved successfully',
                'data' => $service
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Service not found: ' . $e->getMessage(),
                'code' => 'SERVICE_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified service
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $service = Service::with(['category', 'staff', 'locations'])->findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId() ?? $service->tenant_id;

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'service_category_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('service_categories', 'id')->where('tenant_id', $currentTenantId)
                ],
                'name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:255',
                    'min:2',
                    Rule::unique('services', 'name')->where('tenant_id', $currentTenantId)->ignore($id)
                ],
                'description' => 'nullable|string|max:2000',
                'duration' => 'sometimes|required|integer|min:5|max:1440',
                'price' => 'sometimes|required|numeric|min:0|max:999999.99',
                'deposit_amount' => 'nullable|numeric|min:0|max:999999.99',
                'buffer_time_before' => 'nullable|integer|min:0|max:120',
                'buffer_time_after' => 'nullable|integer|min:0|max:120',
                'prerequisites' => 'nullable|array',
                'prerequisites.*' => 'string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'url',
                'requires_consultation' => 'boolean',
                'is_active' => 'boolean',
                'sort_order' => 'nullable|integer|min:0|max:999',
                'staff_ids' => 'nullable|array',
                'staff_ids.*' => [
                    'integer',
                    Rule::exists('staff', 'id')->where('tenant_id', $currentTenantId)
                ],
                'location_ids' => 'nullable|array',
                'location_ids.*' => [
                    'integer',
                    Rule::exists('locations', 'id')->where('tenant_id', $currentTenantId)
                ],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // Update service record
            $service->update($validated);

            // Update staff associations if provided
            if (isset($validated['staff_ids'])) {
                if (!empty($validated['staff_ids'])) {
                    // Verify staff belongs to tenant
                    $validStaff = Staff::where('tenant_id', $currentTenantId)
                        ->whereIn('id', $validated['staff_ids'])
                        ->pluck('id');

                    if ($validStaff->count() !== count($validated['staff_ids'])) {
                        return response()->json([
                            'message' => 'One or more staff members do not belong to your tenant',
                            'code' => 'INVALID_STAFF'
                        ], 422);
                    }

                    $service->staff()->sync($validated['staff_ids']);
                } else {
                    $service->staff()->detach();
                }
            }

            // Update location associations if provided
            if (isset($validated['location_ids'])) {
                if (!empty($validated['location_ids'])) {
                    // Verify locations belong to tenant
                    $validLocations = Location::where('tenant_id', $currentTenantId)
                        ->whereIn('id', $validated['location_ids'])
                        ->pluck('id');

                    if ($validLocations->count() !== count($validated['location_ids'])) {
                        return response()->json([
                            'message' => 'One or more locations do not belong to your tenant',
                            'code' => 'INVALID_LOCATIONS'
                        ], 422);
                    }

                    $service->locations()->sync($validated['location_ids']);
                } else {
                    $service->locations()->detach();
                }
            }

            $service->load(['category', 'staff', 'locations']);

            return response()->json([
                'message' => 'Service updated successfully',
                'data' => $service
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to update service: ' . $e->getMessage(),
                'code' => 'SERVICE_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified service
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $service = Service::findOrFail($id);

            // Check if service has future bookings
            $futureBookings = $service->bookings()
                ->where('start_time', '>', now())
                ->whereNotIn('booking_status_id', [5, 6]) // Not cancelled or no-show
                ->count();

            if ($futureBookings > 0) {
                return response()->json([
                    'message' => 'Cannot delete service with future bookings',
                    'code' => 'SERVICE_HAS_BOOKINGS',
                    'meta' => [
                        'future_bookings_count' => $futureBookings
                    ]
                ], 422);
            }

            // Detach relationships before deleting
            $service->staff()->detach();
            $service->locations()->detach();

            $service->delete();

            return response()->json([
                'message' => 'Service deleted successfully'
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to delete service: ' . $e->getMessage(),
                'code' => 'SERVICE_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Get staff assigned to service
     */
    public function getStaff(int $id): JsonResponse
    {
        try {
            $service = Service::findOrFail($id);
            $staff = $service->staff()->where('is_active', true)->get();

            return response()->json([
                'message' => 'Service staff retrieved successfully',
                'data' => $staff,
                'meta' => [
                    'service_id' => $id,
                    'service_name' => $service->name,
                    'total_staff' => $staff->count()
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve service staff: ' . $e->getMessage(),
                'code' => 'SERVICE_STAFF_ERROR'
            ], 500);
        }
    }

    /**
     * Get service availability
     */
    public function getAvailability(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'date' => 'required|date|after_or_equal:today',
                'staff_id' => 'nullable|exists:staff,id',
                'location_id' => 'nullable|exists:locations,id',
                'duration' => 'nullable|integer|min:5|max:1440'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $service = Service::findOrFail($id);

            $availability = $this->availabilityService->getAvailableSlots(
                $id,
                $request->staff_id,
                $request->date,
                $request->location_id
            );

            return response()->json([
                'message' => 'Service availability retrieved successfully',
                'data' => $availability,
                'meta' => [
                    'service_id' => $id,
                    'service_name' => $service->name,
                    'date' => $request->date,
                    'staff_id' => $request->staff_id,
                    'location_id' => $request->location_id,
                    'service_duration' => $service->duration,
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve service availability: ' . $e->getMessage(),
                'code' => 'SERVICE_AVAILABILITY_ERROR'
            ], 500);
        }
    }

    /**
     * Get service statistics
     */
    public function getStats(int $id): JsonResponse
    {
        try {
            $service = Service::with(['bookings', 'staff', 'locations'])->findOrFail($id);

            $stats = [
                'service_info' => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'price' => $service->price,
                    'duration' => $service->duration,
                    'formatted_price' => $service->getFormattedPrice(),
                    'formatted_duration' => $service->getFormattedDuration(),
                ],
                'bookings' => [
                    'total_bookings' => $service->bookings()->count(),
                    'completed_bookings' => $service->bookings()->where('booking_status_id', 3)->count(),
                    'cancelled_bookings' => $service->bookings()->where('booking_status_id', 5)->count(),
                    'no_show_bookings' => $service->bookings()->where('booking_status_id', 4)->count(),
                ],
                'revenue' => [
                    'total_revenue' => $service->bookings()->where('booking_status_id', 3)->sum('price'),
                    'average_booking_value' => $service->bookings()->where('booking_status_id', 3)->avg('price') ?? 0,
                    'monthly_revenue' => $service->bookings()
                        ->where('booking_status_id', 3)
                        ->where('start_time', '>=', now()->startOfMonth())
                        ->sum('price'),
                ],
                'performance' => [
                    'average_rating' => $service->reviews()->avg('rating') ?? 0,
                    'total_reviews' => $service->reviews()->count(),
                    'completion_rate' => $service->bookings()->count() > 0
                        ? ($service->bookings()->where('booking_status_id', 3)->count() / $service->bookings()->count()) * 100
                        : 0,
                ],
                'resources' => [
                    'staff_count' => $service->staff()->where('is_active', true)->count(),
                    'location_count' => $service->locations()->where('is_active', true)->count(),
                ],
                'booking_trends' => $service->bookings()
                    ->selectRaw('DATE(start_time) as date, COUNT(*) as count, SUM(price) as revenue')
                    ->where('start_time', '>=', now()->subDays(30))
                    ->groupBy('date')
                    ->orderBy('date')
                    ->get(),
            ];

            return response()->json([
                'message' => 'Service statistics retrieved successfully',
                'data' => $stats
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve service statistics: ' . $e->getMessage(),
                'code' => 'SERVICE_STATS_ERROR'
            ], 500);
        }
    }

    /**
     * Get popular services
     */
    public function getPopular(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'period' => 'string|in:7d,30d,90d,1y,all',
                'limit' => 'integer|min:1|max:50'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $period = $request->input('period', '30d');
            $limit = $request->input('limit', 10);

            $startDate = match ($period) {
                '7d' => now()->subDays(7),
                '30d' => now()->subDays(30),
                '90d' => now()->subDays(90),
                '1y' => now()->subYear(),
                'all' => null,
                default => now()->subDays(30)
            };

            $query = Service::with(['category'])
                ->withCount(['bookings' => function ($q) use ($startDate) {
                    if ($startDate) {
                        $q->where('start_time', '>=', $startDate);
                    }
                    $q->where('booking_status_id', 3); // Completed bookings
                }])
                ->withSum(['bookings as revenue' => function ($q) use ($startDate) {
                    if ($startDate) {
                        $q->where('start_time', '>=', $startDate);
                    }
                    $q->where('booking_status_id', 3);
                }], 'price')
                ->where('is_active', true)
                ->orderBy('bookings_count', 'desc')
                ->limit($limit);

            $services = $query->get()->map(function ($service) {
                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'category' => $service->category->name ?? 'No Category',
                    'price' => $service->price,
                    'formatted_price' => $service->getFormattedPrice(),
                    'duration' => $service->duration,
                    'formatted_duration' => $service->getFormattedDuration(),
                    'total_bookings' => $service->bookings_count,
                    'total_revenue' => $service->revenue ?? 0,
                    'average_booking_value' => $service->bookings_count > 0
                        ? ($service->revenue ?? 0) / $service->bookings_count
                        : 0,
                ];
            });

            return response()->json([
                'message' => 'Popular services retrieved successfully',
                'data' => $services,
                'meta' => [
                    'period' => $period,
                    'limit' => $limit,
                    'total_found' => $services->count()
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve popular services: ' . $e->getMessage(),
                'code' => 'POPULAR_SERVICES_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk update services
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'services' => 'required|array|min:1|max:50',
                'services.*.id' => 'required|integer|exists:services,id',
                'services.*.price' => 'sometimes|numeric|min:0',
                'services.*.duration' => 'sometimes|integer|min:5|max:1440',
                'services.*.is_active' => 'sometimes|boolean',
                'services.*.sort_order' => 'sometimes|integer|min:0|max:999',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updatedServices = [];
            $errors = [];

            foreach ($request->services as $serviceData) {
                try {
                    $service = Service::find($serviceData['id']);

                    if (!$service) {
                        $errors[] = "Service with ID {$serviceData['id']} not found";
                        continue;
                    }

                    $updateData = array_filter([
                        'price' => $serviceData['price'] ?? null,
                        'duration' => $serviceData['duration'] ?? null,
                        'is_active' => $serviceData['is_active'] ?? null,
                        'sort_order' => $serviceData['sort_order'] ?? null,
                    ], function ($value) {
                        return $value !== null;
                    });

                    if (!empty($updateData)) {
                        $service->update($updateData);
                        $updatedServices[] = $service->fresh(['category']);
                    }
                } catch (Exception $e) {
                    $errors[] = "Failed to update service ID {$serviceData['id']}: " . $e->getMessage();
                }
            }

            $response = [
                'message' => 'Bulk update completed',
                'data' => $updatedServices,
                'meta' => [
                    'updated_count' => count($updatedServices),
                    'total_requested' => count($request->services),
                    'success_rate' => count($updatedServices) / count($request->services) * 100
                ]
            ];

            if (!empty($errors)) {
                $response['errors'] = $errors;
                $response['message'] = 'Bulk update completed with some errors';
            }

            return response()->json($response, !empty($errors) ? 207 : 200);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk update services: ' . $e->getMessage(),
                'code' => 'BULK_UPDATE_ERROR'
            ], 500);
        }
    }
}

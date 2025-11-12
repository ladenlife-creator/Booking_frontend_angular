<?php

namespace App\Http\Controllers\V1\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Staff\Staff;
use App\Models\V1\User\User;
use App\Models\V1\Service\Service;
use App\Models\V1\Location\Location;
use App\Models\V1\Schedule\Schedule;
use App\Models\V1\Tenant\TenantUser;
use App\Models\V1\Booking\Booking;
use App\Services\TenantManager;
use App\Services\AvailabilityService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;

class StaffController extends Controller
{
    protected TenantManager $tenantManager;
    protected AvailabilityService $availabilityService;

    public function __construct(TenantManager $tenantManager, AvailabilityService $availabilityService)
    {
        $this->tenantManager = $tenantManager;
        $this->availabilityService = $availabilityService;
    }


   /**
 * Display a listing of staff
 */
public function index(Request $request): JsonResponse
{
    try {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthorized',
                'code' => 'UNAUTHORIZED'
            ], 401);
        }

        // Get tenant ID from TenantManager (same approach as BookingController)
        $tenantId = $this->tenantManager->getTenantId();
        $currentTenant = $this->tenantManager->getTenant();

        // If no tenant context, try to get from user
        if (!$tenantId && $user) {
            // Try to get tenant from user relationships
            $tenantUser = \App\Models\V1\Tenant\TenantUser::where('user_id', $user->id)
                ->whereNull('deleted_at')
                ->first();
            
            if ($tenantUser) {
                $tenantId = $tenantUser->tenant_id;
            } elseif ($user->role_id === 2) {
                // Owner - get tenant by owner_id
                $tenant = \App\Models\V1\Tenant\Tenant::where('owner_id', $user->id)->first();
                if ($tenant) {
                    $tenantId = $tenant->id;
                }
            }
        }

        // Special handling for staff users (role_id === 4) - return only their own data
        if ($user->role_id === 4) {
            $staff = Staff::where('user_id', $user->id)
                ->with(['user', 'services', 'locations'])
                ->first();

            if (!$staff) {
                return response()->json([
                    'message' => 'Staff member not found',
                    'code' => 'STAFF_NOT_FOUND'
                ], 404);
            }

            // Add computed fields for staff view
            $staffData = $staff->toArray();
            $staffData['computed'] = [
                'display_name' => $staff->getDisplayName(),
                'full_name' => $staff->getFullDisplayName(),
                'total_bookings' => $staff->bookings()->count(),
                'completed_bookings' => $staff->bookings()->where('booking_status_id', 3)->count(),
                'average_rating' => $staff->reviews()->avg('rating') ?? 0,
                'total_reviews' => $staff->reviews()->count(),
                'is_available_today' => $staff->isAvailableToday(),
                'next_available_slot' => $staff->getNextAvailableSlot(now(), 60),
            ];

            return response()->json([
                'message' => 'Staff data retrieved successfully',
                'data' => [$staffData],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 1,
                    'total' => 1,
                ]
            ]);
        }

        // Build query for all other users
        $query = Staff::with(['user', 'services', 'locations', 'tenant']);

        // Apply tenant filtering if tenant ID is available
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        // Apply search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('bio', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('identifier', 'like', "%{$search}%");
                    });
            });
        }

        // Filter by tenant if explicitly requested in query
        if ($request->has('tenant_id')) {
            $query->where('tenant_id', $request->tenant_id);
        }

        // Filter by location
        if ($request->has('location_id')) {
            $query->whereHas('locations', function ($q) use ($request) {
                $q->where('location_id', $request->location_id);
            });
        }

        // Filter by service
        if ($request->has('service_id')) {
            $query->whereHas('services', function ($q) use ($request) {
                $q->where('service_id', $request->service_id);
            });
        }

        // Filter by active status
        if ($request->has('active_only')) {
            $query->where('is_active', true);
        }

        // Filter by bookable status (using accepts_walk_ins as equivalent to bookable)
        if ($request->has('bookable_only')) {
            $query->where('accepts_walk_ins', true);
        }

        // Filter by experience level (calculated from hire_date)
        if ($request->has('min_experience')) {
            $minDate = now()->subYears($request->min_experience);
            $query->where('hire_date', '<=', $minDate);
        }

        // Sort options
        $sortBy = $request->input('sort_by', 'id');
        $sortOrder = $request->input('sort_order', 'asc');

        // Handle sorting
        if ($sortBy === 'name') {
            // Sort by user name instead of staff name
            $query->join('users', 'staff.user_id', '=', 'users.id')
                ->select('staff.*')
                ->orderBy('users.name', $sortOrder);
        } elseif ($sortBy === 'experience') {
            $query->orderBy('hire_date', $sortOrder === 'asc' ? 'desc' : 'asc'); // Reverse order for hire_date
        } elseif ($sortBy === 'bookings_count') {
            $query->withCount('bookings')
                ->orderBy('bookings_count', $sortOrder);
        } elseif ($sortBy === 'rating') {
            $query->leftJoin('reviews', 'staff.id', '=', 'reviews.staff_id')
                ->select('staff.*')
                ->selectRaw('AVG(reviews.rating) as avg_rating')
                ->groupBy('staff.id')
                ->orderBy('avg_rating', $sortOrder);
        } elseif ($sortBy === 'tenant') {
            // Sort by tenant name (useful for global access)
            $query->join('tenants', 'staff.tenant_id', '=', 'tenants.id')
                ->select('staff.*')
                ->orderBy('tenants.name', $sortOrder);
        } else {
            // For other fields, ensure they exist in staff table
            $allowedSortFields = ['id', 'title', 'hire_date', 'hourly_rate', 'commission_rate', 'created_at', 'updated_at'];
            if (in_array($sortBy, $allowedSortFields)) {
                $query->orderBy($sortBy, $sortOrder);
            } else {
                $query->orderBy('id', $sortOrder);
            }
        }

        $staff = $query->paginate($request->input('per_page', 15));

        // Add computed fields to each staff member
        $staffData = $staff->getCollection()->map(function ($staffMember) {
            $data = $staffMember->toArray();
            $data['computed'] = [
                'display_name' => $staffMember->getDisplayName(),
                'full_name' => $staffMember->getFullDisplayName(),
                'years_of_experience' => $staffMember->getYearsOfExperience(),
                'total_bookings' => $staffMember->bookings()->count(),
                'completed_bookings' => $staffMember->getCompletedBookingsCount(),
                'average_rating' => $staffMember->getAverageRating(),
            ];

            // Add tenant information if available
            if ($staffMember->tenant) {
                $data['tenant_info'] = [
                    'tenant_id' => $staffMember->tenant->id,
                    'tenant_name' => $staffMember->tenant->name,
                    'tenant_slug' => $staffMember->tenant->slug ?? null,
                ];
            }

            return $data;
        });

        return response()->json([
            'message' => 'Staff retrieved successfully',
            'data' => $staffData,
            'meta' => [
                'current_page' => $staff->currentPage(),
                'last_page' => $staff->lastPage(),
                'per_page' => $staff->perPage(),
                'total' => $staff->total(),
                'tenant_id' => $tenantId,
            ]
        ]);
    } catch (Exception $e) {
        Log::error('Failed to retrieve staff', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'user_id' => Auth::id(),
            'request' => $request->all()
        ]);

        return response()->json([
            'message' => 'Failed to retrieve staff: ' . $e->getMessage(),
            'code' => 'STAFF_RETRIEVAL_ERROR'
        ], 500);
    }
}

    /**
     * Store a newly created staff member
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'message' => 'Unauthorized',
                    'code' => 'UNAUTHORIZED'
                ], 401);
            }

            // Get tenant ID from multiple sources (priority order)
            // 1. Request body/query parameter
            // 2. X-Tenant-ID header
            // 3. TenantManager
            // 4. User relationships
            
            $requestTenantId = $request->input('tenant_id');
            $headerTenantId = $request->header('X-Tenant-ID');
            
            $currentTenantId = $requestTenantId 
                ?? ($headerTenantId ? (int) $headerTenantId : null)
                ?? $this->tenantManager->getTenantId();
            
            $currentTenant = $this->tenantManager->getTenant();

            // If no tenant context, try to get from user
            if (!$currentTenantId && $user) {
                // Try to get tenant from user relationships
                $tenantUser = \App\Models\V1\Tenant\TenantUser::where('user_id', $user->id)
                    ->whereNull('deleted_at')
                    ->first();
                
                if ($tenantUser) {
                    $currentTenantId = $tenantUser->tenant_id;
                } elseif ($user->role_id === 2) {
                    // Owner - get tenant by owner_id
                    $tenant = \App\Models\V1\Tenant\Tenant::where('owner_id', $user->id)->first();
                    if ($tenant) {
                        $currentTenantId = $tenant->id;
                    }
                } elseif ($user->role_id === 1 || $user->isSuperAdmin()) {
                    // Super Admin - get from request (already checked above)
                    // If still no tenant, try to get first available tenant
                    if (!$currentTenantId) {
                        $firstTenant = \App\Models\V1\Tenant\Tenant::where('is_active', true)->first();
                        if ($firstTenant) {
                            $currentTenantId = $firstTenant->id;
                        }
                    }
                }
            }
            
            // Verify user has access to the tenant if we found one
            if ($currentTenantId && $user && !$user->isSuperAdmin()) {
                if (!$user->hasAccessToTenant($currentTenantId)) {
                    // User doesn't have access, try to get their default tenant
                    try {
                        $defaultTenant = $user->getDefaultTenant();
                        if ($defaultTenant) {
                            $currentTenantId = $defaultTenant->id;
                        } else {
                            $currentTenantId = null; // Will trigger error below
                        }
                    } catch (\Exception $e) {
                        $currentTenantId = null; // Will trigger error below
                    }
                }
            }
            
            // Final fallback: try to get default tenant from user
            if (!$currentTenantId && $user) {
                try {
                    $defaultTenant = $user->getDefaultTenant();
                    if ($defaultTenant) {
                        $currentTenantId = $defaultTenant->id;
                    }
                } catch (\Exception $e) {
                    // Ignore exception, will be handled below
                }
            }

            // Build validation rules
            $rules = [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')
                ],
                'user_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')
                ],
                'name' => 'required|string|max:255|min:2',
                'email' => [
                    'required',
                    'email',
                    'max:255',
                    Rule::unique('users', 'identifier')
                ],
                'phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'title' => 'required|string|max:255',
                'bio' => 'nullable|string|max:2000',
                'avatar_url' => 'nullable|url|max:500',
                'specialties' => 'nullable|array',
                'specialties.*' => 'string|max:100',
                'languages' => 'nullable|array',
                'languages.*' => 'string|max:50',
                'experience_years' => 'nullable|integer|min:0|max:50',
                'is_active' => 'boolean',
                'is_bookable' => 'boolean',
                'commission_rate' => 'nullable|numeric|min:0|max:100',
                'hourly_rate' => 'nullable|numeric|min:0|max:10000',
                'service_ids' => 'nullable|array',
                'location_ids' => 'nullable|array',
            ];
            
            // Add tenant-specific validation for services and locations only if tenant_id is available
            if ($currentTenantId) {
                $rules['service_ids.*'] = [
                    'integer',
                    Rule::exists('services', 'id')->where('tenant_id', $currentTenantId)
                ];
                $rules['location_ids.*'] = [
                    'integer',
                    Rule::exists('locations', 'id')->where('tenant_id', $currentTenantId)
                ];
            } else {
                // If no tenant context, just validate they are integers
                $rules['service_ids.*'] = 'integer|exists:services,id';
                $rules['location_ids.*'] = 'integer|exists:locations,id';
            }

            $validator = Validator::make($request->all(), $rules);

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
                $userInfo = [
                    'user_id' => $user->id,
                    'user_email' => $user->identifier,
                    'role_id' => $user->role_id,
                ];
                
                // Try to get user's tenants for debugging
                try {
                    $userTenants = $user->activeTenants()->pluck('id')->toArray();
                    $userInfo['available_tenants'] = $userTenants;
                } catch (\Exception $e) {
                    // Ignore
                }
                
                return response()->json([
                    'message' => 'Tenant context is required. Unable to determine which tenant to use for creating staff.',
                    'code' => 'TENANT_REQUIRED',
                    'hint' => 'Please ensure: 1) You have selected a tenant in the application, 2) Your user account is associated with at least one tenant, 3) For Super Admin, provide tenant_id in the request.',
                    'user_info' => $userInfo,
                    'suggestions' => [
                        'Check if your user account is associated with a tenant',
                        'Verify that you have selected a tenant in the frontend',
                        'For Super Admin users, include tenant_id in the request body',
                        'Ensure the X-Tenant-ID header is being sent (if applicable)'
                    ]
                ], 400);
            }
            
            // Final validation: verify service_ids and location_ids belong to tenant
            if (!empty($validated['service_ids'])) {
                $validServices = Service::where('tenant_id', $tenantId)
                    ->whereIn('id', $validated['service_ids'])
                    ->pluck('id');
                
                $invalidServices = array_diff($validated['service_ids'], $validServices->toArray());
                if (!empty($invalidServices)) {
                    return response()->json([
                        'message' => 'One or more services do not belong to your tenant',
                        'code' => 'INVALID_SERVICES',
                        'invalid_service_ids' => array_values($invalidServices),
                        'tenant_id' => $tenantId
                    ], 422);
                }
            }
            
            if (!empty($validated['location_ids'])) {
                $validLocations = Location::where('tenant_id', $tenantId)
                    ->whereIn('id', $validated['location_ids'])
                    ->pluck('id');
                
                $invalidLocations = array_diff($validated['location_ids'], $validLocations->toArray());
                if (!empty($invalidLocations)) {
                    return response()->json([
                        'message' => 'One or more locations do not belong to your tenant',
                        'code' => 'INVALID_LOCATIONS',
                        'invalid_location_ids' => array_values($invalidLocations),
                        'tenant_id' => $tenantId
                    ], 422);
                }
            }

            // Create or get user
            $user = null;
            if ($validated['user_id'] ?? null) {
                $tenantUser = TenantUser::where('user_id', $validated['user_id'])
                    ->where('tenant_id', $tenantId)
                    ->first();

                if (!$tenantUser) {
                    return response()->json([
                        'message' => 'User not found or does not belong to your tenant',
                        'code' => 'USER_NOT_FOUND'
                    ], 404);
                }

                $user = User::find($validated['user_id']);
            } else {
                // Create new user
                $user = User::create([
                    'name' => $validated['name'],
                    'identifier' => $validated['email'],
                    'phone' => $validated['phone'] ?? null,
                    'role_id' => 4, // Staff role
                    'password' => bcrypt('temp_password_' . Str::random(8)),
                    'email_verified_at' => now(),
                ]);

                // Add user to current tenant as staff
                $user->tenants()->attach($tenantId, [
                    'role_id' => 4, // Staff role
                    'is_active' => true,
                    'joined_at' => now(),
                ]);
            }

            if (!$user) {
                return response()->json([
                    'message' => 'Failed to create or retrieve user',
                    'code' => 'USER_CREATION_ERROR'
                ], 500);
            }

            // Create staff record
            $staff = Staff::create(array_merge(
                $validated,
                [
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'is_active' => $validated['is_active'] ?? true,
                    'is_bookable' => $validated['is_bookable'] ?? true,
                    'experience_years' => $validated['experience_years'] ?? 0,
                    'specialties' => $validated['specialties'] ?? [],
                    'languages' => $validated['languages'] ?? [],
                ]
            ));

            // Attach services if provided (already validated above)
            if (!empty($validated['service_ids'])) {
                $staff->services()->attach($validated['service_ids']);
            }

            // Attach locations if provided (already validated above)
            if (!empty($validated['location_ids'])) {
                $staff->locations()->attach($validated['location_ids']);
            }

            $staff->load(['user', 'services', 'locations']);

            return response()->json([
                'message' => 'Staff member created successfully',
                'data' => $staff
            ], 201);
        } catch (Exception $e) {
            Log::error($e->getMessage());
            return response()->json([
                'message' => 'Failed to create staff member: ' . $e->getMessage(),
                'code' => 'STAFF_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified staff member
     */
    public function show($id): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'message' => 'Unauthorized',
                    'code' => 'UNAUTHORIZED'
                ], 401);
            }

            $staff = null;
            $tenantId = null;

            // For role_id 1 (super admin) - can access any staff member
            if ($user->role_id === 1 || $user->isSuperAdmin()) {
                // Get tenant from TenantManager or request
                $tenantId = $this->tenantManager->getTenantId();
                
                // If tenant context exists, filter by tenant, otherwise allow access to any
                $query = Staff::where('id', $id)
                    ->with([
                        'user',
                        'services' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'locations' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'workingHours',
                        'bookings' => function ($q) {
                            $q->with(['customer', 'service', 'location'])
                                ->latest()
                                ->limit(10);
                        }
                    ]); 
                
                if ($tenantId) {
                    $query->where('tenant_id', $tenantId);
                }
                
                $staff = $query->first();
            }
            // For role_id 4 (staff), use their own user_id regardless of $id parameter
            elseif ($user->role_id === 4) {
                $staff = Staff::where('user_id', $user->id)
                    ->with([
                        'user',
                        'services' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'locations' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'workingHours',
                        'bookings' => function ($q) {
                            $q->with(['customer', 'service', 'location'])
                                ->latest()
                                ->limit(10);
                        }
                    ])->first();
            }
            // For role_id 2 (owner)
            elseif ($user->role_id === 2) {
                $tenant = \App\Models\V1\Tenant\Tenant::where('owner_id', $user->id)->first();
                if (!$tenant) {
                    return response()->json([
                        'message' => 'Tenant not found for owner',
                        'code' => 'TENANT_NOT_FOUND'
                    ], 404);
                }
                $tenantId = $tenant->id;

                $staff = Staff::where('id', $id)
                    ->where('tenant_id', $tenantId)
                    ->with([
                        'user',
                        'services' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'locations' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'workingHours',
                        'bookings' => function ($q) {
                            $q->with(['customer', 'service', 'location'])
                                ->latest()
                                ->limit(10);
                        }
                    ])->first();
            }
            // For role_id 3 (admin/manager)
            elseif ($user->role_id === 3) {
                $tenantUser = \App\Models\V1\Tenant\TenantUser::where('user_id', $user->id)->first();
                if (!$tenantUser) {
                    return response()->json([
                        'message' => 'User not associated with any tenant',
                        'code' => 'TENANT_USER_NOT_FOUND'
                    ], 404);
                }
                $tenantId = $tenantUser->tenant_id;

                $staff = Staff::where('id', $id)
                    ->where('tenant_id', $tenantId)
                    ->with([
                        'user',
                        'services' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'locations' => function ($q) {
                            $q->where('is_active', true);
                        },
                        'workingHours',
                        'bookings' => function ($q) {
                            $q->with(['customer', 'service', 'location'])
                                ->latest()
                                ->limit(10);
                        }
                    ])->first();
            }
            // For other roles, return unauthorized
            else {
                return response()->json([
                    'message' => 'Unauthorized access',
                    'code' => 'UNAUTHORIZED_ROLE'
                ], 403);
            }

            if (!$staff) {
                return response()->json([
                    'message' => 'Staff member not found',
                    'code' => 'STAFF_NOT_FOUND'
                ], 404);
            }

            // Add computed fields
            $staffData = $staff->toArray();
            $staffData['computed'] = [
                'display_name' => $staff->getDisplayName(),
                'full_name' => $staff->getFullDisplayName(),
                'display_title' => $staff->getDisplayTitle(),
                'years_of_experience' => $staff->getYearsOfExperience(),
                'total_bookings' => $staff->bookings()->count(),
                'completed_bookings' => $staff->getCompletedBookingsCount(),
                'average_rating' => $staff->getAverageRating(),
                'total_reviews' => $staff->reviews()->count(),
                'is_available_today' => $staff->isAvailableToday(),
                'next_available_slot' => $staff->getNextAvailableSlot(now(), 60),
                'is_on_break' => $staff->isOnBreak(),
                'next_break' => $staff->getNextBreak(),
                'primary_location_id' => $staff->getPrimaryLocationId(),
                'todays_bookings_count' => $staff->getTodaysBookings()->count(),
            ];

            // Add earnings data for staff users viewing their own data
            if ($user->role_id === 4) {
                $earnings = $staff->calculateEarnings(now()->startOfMonth(), now()->endOfMonth());
                $staffData['computed']['this_month_earnings'] = $earnings;
            }

            return response()->json([
                'message' => 'Staff member retrieved successfully',
                'data' => $staffData,
                'meta' => [
                    'user_role' => $user->role_id,
                    'tenant_id' => $tenantId,
                    'staff_id' => $staff->id,
                ]
            ]);
        } catch (Exception $e) {
            Log::error('Failed to retrieve staff member', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => Auth::id(),
                'staff_id' => $id,
            ]);

            return response()->json([
                'message' => 'Failed to retrieve staff member: ' . $e->getMessage(),
                'code' => 'STAFF_RETRIEVAL_ERROR'
            ], 500);
        }
    }


    /**
     * Update the specified staff member
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $staff = Staff::with(['user', 'services', 'locations'])->findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId() ?? $staff->tenant_id;

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'name' => 'sometimes|required|string|max:255|min:2',
                'phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'title' => 'sometimes|required|string|max:255',
                'bio' => 'nullable|string|max:2000',
                'avatar_url' => 'nullable|url|max:500',
                'specialties' => 'nullable|array',
                'specialties.*' => 'string|max:100',
                'languages' => 'nullable|array',
                'languages.*' => 'string|max:50',
                'experience_years' => 'nullable|integer|min:0|max:50',
                'is_active' => 'boolean',
                'is_bookable' => 'boolean',
                'commission_rate' => 'nullable|numeric|min:0|max:100',
                'hourly_rate' => 'nullable|numeric|min:0|max:10000',
                'service_ids' => 'nullable|array',
                'service_ids.*' => [
                    'integer',
                    Rule::exists('services', 'id')->where('tenant_id', $currentTenantId)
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

            // Update staff record
            $staff->update($validated);

            // Update user info if needed
            $userUpdateData = [];
            if (isset($validated['name'])) {
                $userUpdateData['name'] = $validated['name'];
            }
            if (isset($validated['phone'])) {
                $userUpdateData['phone'] = $validated['phone'];
            }

            if (!empty($userUpdateData)) {
                $staff->user->update($userUpdateData);
            }

            // Update service associations if provided
            if (isset($validated['service_ids'])) {
                if (!empty($validated['service_ids'])) {
                    // Verify services belong to tenant
                    $validServices = Service::where('tenant_id', $currentTenantId)
                        ->whereIn('id', $validated['service_ids'])
                        ->pluck('id');

                    if ($validServices->count() !== count($validated['service_ids'])) {
                        return response()->json([
                            'message' => 'One or more services do not belong to your tenant',
                            'code' => 'INVALID_SERVICES'
                        ], 422);
                    }

                    $staff->services()->sync($validated['service_ids']);
                } else {
                    $staff->services()->detach();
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

                    $staff->locations()->sync($validated['location_ids']);
                } else {
                    $staff->locations()->detach();
                }
            }

            $staff->load(['user', 'services', 'locations']);

            return response()->json([
                'message' => 'Staff member updated successfully',
                'data' => $staff
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to update staff member: ' . $e->getMessage(),
                'code' => 'STAFF_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified staff member
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $staff = Staff::findOrFail($id);

            // Check for future bookings
            $futureBookings = $staff->bookings()
                ->where('start_time', '>', now())
                ->whereNotIn('booking_status_id', [5, 6]) // Not cancelled or no-show
                ->count();

            if ($futureBookings > 0) {
                return response()->json([
                    'message' => 'Cannot delete staff member with future bookings',
                    'code' => 'STAFF_HAS_BOOKINGS',
                    'meta' => [
                        'future_bookings_count' => $futureBookings
                    ]
                ], 422);
            }

            // Detach relationships before deleting
            $staff->services()->detach();
            $staff->locations()->detach();

            $staff->delete();

            return response()->json([
                'message' => 'Staff member deleted successfully'
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to delete staff member: ' . $e->getMessage(),
                'code' => 'STAFF_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Get staff schedule
     */
    public function getSchedule(int $id): JsonResponse
    {
        try {
            $staff = Staff::findOrFail($id);
            $schedules = $staff->schedules()
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get();

            return response()->json([
                'message' => 'Staff schedule retrieved successfully',
                'data' => $schedules,
                'meta' => [
                    'staff_id' => $id,
                    'staff_name' => $staff->name,
                    'total_schedules' => $schedules->count()
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve staff schedule: ' . $e->getMessage(),
                'code' => 'SCHEDULE_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Get default working hours for staff (formatted for display)
     */
    public function getDefaultWorkingHours(int $id): JsonResponse
    {
        try {
            $staff = Staff::findOrFail($id);
            
            // Get regular schedules grouped by day
            $schedules = $staff->schedules()
                ->where('type', 'regular')
                ->where('is_available', true)
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get();

            // Day names mapping (Carbon uses 0=Sunday, 1=Monday, etc.)
            $dayNames = [
                0 => 'Domingo',
                1 => 'Segunda-feira',
                2 => 'Terça-feira',
                3 => 'Quarta-feira',
                4 => 'Quinta-feira',
                5 => 'Sexta-feira',
                6 => 'Sábado'
            ];

            $workingHours = [];
            foreach ($schedules as $schedule) {
                $dayOfWeek = $schedule->day_of_week;
                $startTime = Carbon::parse($schedule->start_time);
                $endTime = Carbon::parse($schedule->end_time);
                
                if (!isset($workingHours[$dayOfWeek])) {
                    $workingHours[$dayOfWeek] = [
                        'day_of_week' => $dayOfWeek,
                        'day_name' => $dayNames[$dayOfWeek] ?? '',
                        'periods' => []
                    ];
                }
                
                $workingHours[$dayOfWeek]['periods'][] = [
                    'start_time' => $schedule->start_time,
                    'end_time' => $schedule->end_time,
                    'formatted_start' => $startTime->format('g:i A'),
                    'formatted_end' => $endTime->format('g:i A'),
                    'formatted_range' => $startTime->format('g:i A') . ' - ' . $endTime->format('g:i A')
                ];
            }

            // Convert to indexed array
            $workingHoursArray = array_values($workingHours);

            return response()->json([
                'message' => 'Default working hours retrieved successfully',
                'data' => $workingHoursArray,
                'meta' => [
                    'staff_id' => $id,
                    'staff_name' => $staff->getDisplayName(),
                    'total_days' => count($workingHoursArray)
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve default working hours: ' . $e->getMessage(),
                'code' => 'WORKING_HOURS_ERROR'
            ], 500);
        }
    }

    /**
     * Update staff schedule
     */
    public function updateSchedule(Request $request, int $id): JsonResponse
    {
        try {
            $staff = Staff::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'schedules' => 'required|array|min:1|max:14',
                'schedules.*.day_of_week' => 'required|integer|between:0,6',
                'schedules.*.start_time' => 'required|date_format:H:i:s',
                'schedules.*.end_time' => 'required|date_format:H:i:s|after:schedules.*.start_time',
                'schedules.*.type' => 'nullable|string|in:regular,exception,break',
                'schedules.*.date' => 'nullable|date',
                'schedules.*.is_available' => 'boolean',
                'schedules.*.notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Delete existing regular schedules
            $staff->schedules()->where('type', 'regular')->delete();

            // Create new schedules
            $createdSchedules = [];
            foreach ($request->schedules as $scheduleData) {
                $schedule = $staff->schedules()->create(array_merge($scheduleData, [
                    'tenant_id' => $this->tenantManager->getTenantId() ?? $staff->tenant_id,
                    'type' => $scheduleData['type'] ?? 'regular',
                    'is_available' => $scheduleData['is_available'] ?? true,
                ]));
                $createdSchedules[] = $schedule;
            }

            return response()->json([
                'message' => 'Staff schedule updated successfully',
                'data' => $createdSchedules
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to update staff schedule: ' . $e->getMessage(),
                'code' => 'SCHEDULE_UPDATE_ERROR'
            ], 500);
        }
    }


    /**
     * Get staff bookings
     */
    public function getBookings(Request $request, $id): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json([
                    'message' => 'Unauthorized',
                    'code' => 'UNAUTHORIZED'
                ], 401);
            }

            $validator = Validator::make($request->all(), [
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'status' => 'nullable|string',
                'per_page' => 'integer|min:1|max:100'
            ]);

            if ($validator->fails()) {
                Log::warning('Validation failed', ['errors' => $validator->errors()]);
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $staff = null;
            $tenantId = null;

            // For role_id 1 (super admin) - can access any staff member
            if ($user->role_id === 1 || $user->isSuperAdmin()) {
                // Get tenant from TenantManager or request
                $tenantId = $this->tenantManager->getTenantId();
                
                // If tenant context exists, filter by tenant, otherwise allow access to any
                $query = Staff::where('id', $id);
                
                if ($tenantId) {
                    $query->where('tenant_id', $tenantId);
                }
                
                $staff = $query->first();
            }
            // For role_id 4 (staff), use their own user_id regardless of $id parameter
            elseif ($user->role_id === 4) {
                $staff = Staff::where('user_id', $user->id)->first();
            }
            // For role_id 2 (owner)
            elseif ($user->role_id === 2) {
                $tenant = \App\Models\V1\Tenant\Tenant::where('owner_id', $user->id)->first();
                if (!$tenant) {
                    return response()->json([
                        'message' => 'Tenant not found for owner',
                        'code' => 'TENANT_NOT_FOUND'
                    ], 404);
                }
                $tenantId = $tenant->id;
                $staff = Staff::where('id', $id)->where('tenant_id', $tenantId)->first();
            }
            // For role_id 3 (admin/manager)
            elseif ($user->role_id === 3) {
                $tenantUser = \App\Models\V1\Tenant\TenantUser::where('user_id', $user->id)->first();
                if (!$tenantUser) {
                    return response()->json([
                        'message' => 'User not associated with any tenant',
                        'code' => 'TENANT_USER_NOT_FOUND'
                    ], 404);
                }
                $tenantId = $tenantUser->tenant_id;
                $staff = Staff::where('id', $id)->where('tenant_id', $tenantId)->first();
            }
            // For other roles, return unauthorized
            else {
                return response()->json([
                    'message' => 'Unauthorized access',
                    'code' => 'UNAUTHORIZED_ROLE'
                ], 403);
            }

            if (!$staff) {
                return response()->json([
                    'message' => 'Staff member not found',
                    'code' => 'STAFF_NOT_FOUND'
                ], 404);
            }

            Log::info('Building bookings query', ['staff_id' => $staff->id]);
            $query = $staff->bookings()->with(['customer', 'service', 'location']);

            // Apply date filters
            if ($request->has('start_date')) {
                $query->whereDate('start_time', '>=', $request->start_date);
            }

            if ($request->has('end_date')) {
                $query->whereDate('start_time', '<=', $request->end_date);
            }

            // Apply status filter
            if ($request->has('status')) {
                $query->whereHas('status', function ($q) use ($request) {
                    $q->where('slug', $request->status);
                });
            }

            Log::info('Executing bookings query');
            $bookings = $query->orderBy('start_time', 'desc')
                ->paginate($request->input('per_page', 15));

            Log::info('Bookings retrieved successfully', [
                'staff_id' => $staff->id,
                'bookings_count' => $bookings->count()
            ]);

            // Add computed fields to each booking
            $bookingsData = $bookings->getCollection()->map(function ($booking) {
                $data = $booking->toArray();

                // Add computed fields if needed
                $data['computed'] = [
                    'duration_minutes' => $booking->start_time && $booking->end_time ?
                        Carbon::parse($booking->start_time)->diffInMinutes(Carbon::parse($booking->end_time)) : null,
                    'is_today' => $booking->start_time ?
                        Carbon::parse($booking->start_time)->isToday() : false,
                    'is_upcoming' => $booking->start_time ?
                        Carbon::parse($booking->start_time)->isFuture() : false,
                    'time_until_booking' => $booking->start_time && Carbon::parse($booking->start_time)->isFuture() ?
                        Carbon::parse($booking->start_time)->diffForHumans() : null,
                ];

                return $data;
            });

            return response()->json([
                'message' => 'Staff bookings retrieved successfully',
                'data' => $bookingsData,
                'meta' => [
                    'current_page' => $bookings->currentPage(),
                    'last_page' => $bookings->lastPage(),
                    'per_page' => $bookings->perPage(),
                    'total' => $bookings->total(),
                    'staff_id' => $staff->id,
                    'staff_name' => $staff->getDisplayName(),
                    'user_role' => $user->role_id,
                    'tenant_id' => $tenantId,
                    'filters_applied' => [
                        'start_date' => $request->start_date,
                        'end_date' => $request->end_date,
                        'status' => $request->status,
                    ]
                ]
            ]);
        } catch (Exception $e) {
            Log::error('Failed to get staff bookings', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => Auth::id(),
                'staff_id' => $id,
                'request' => $request->all()
            ]);

            return response()->json([
                'message' => 'Failed to get staff bookings: ' . $e->getMessage(),
                'code' => 'STAFF_BOOKINGS_ERROR'
            ], 500);
        }
    }
    /**
     * Get staff availability
     */
    public function getAvailability(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'date' => 'required|date|after_or_equal:today',
                'service_id' => 'nullable|exists:services,id',
                'duration' => 'nullable|integer|min:15|max:480'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $staff = Staff::findOrFail($id);

            $availability = $this->availabilityService->getAvailableSlots(
                $request->service_id,
                $id,
                $request->date,
                $request->duration
            );

            return response()->json([
                'message' => 'Staff availability retrieved successfully',
                'data' => $availability,
                'meta' => [
                    'staff_id' => $id,
                    'staff_name' => $staff->name,
                    'date' => $request->date,
                    'service_id' => $request->service_id,
                    'duration' => $request->duration,
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve staff availability: ' . $e->getMessage(),
                'code' => 'AVAILABILITY_ERROR'
            ], 500);
        }
    }

    /**
     * Check if staff is available at a specific time
     */
    public function checkAvailability(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'start_time' => 'required|date',
                'duration' => 'required|integer|min:15|max:480',
                'service_id' => 'nullable|exists:services,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $staff = Staff::findOrFail($id);
            $startTime = Carbon::parse($request->start_time);
            $duration = $request->duration;

            // Check if staff is available using AvailabilityService
            $isAvailable = $this->availabilityService->isStaffAvailable(
                $id,
                $startTime,
                $duration
            );

            if (!$isAvailable) {
                // Get reason why not available
                $reason = 'Staff member is not available at the selected time';
                
                // Check for booking conflicts first
                $endTime = $startTime->copy()->addMinutes($duration);
                $conflicts = Booking::where('staff_id', $id)
                    ->where('start_time', '<', $endTime)
                    ->whereRaw('DATE_ADD(start_time, INTERVAL duration MINUTE) > ?', [$startTime])
                    ->whereNotIn('booking_status_id', [5, 6]) // Not cancelled or no-show
                    ->exists();
                
                if ($conflicts) {
                    $reason = 'Staff member already has a booking at this time';
                } else {
                    // Check schedule - get day of week
                    $dayOfWeek = $startTime->dayOfWeek;
                    $time = $startTime->format('H:i:s');
                    $endTimeStr = $endTime->format('H:i:s');
                    
                    $hasSchedule = $staff->schedules()
                        ->where('day_of_week', $dayOfWeek)
                        ->where('type', 'regular')
                        ->where('is_available', true)
                        ->where('start_time', '<=', $time)
                        ->where('end_time', '>=', $endTimeStr)
                        ->exists();
                    
                    if (!$hasSchedule) {
                        $reason = 'Staff member does not work at this time';
                    }
                }

                return response()->json([
                    'available' => false,
                    'message' => $reason,
                    'code' => 'STAFF_UNAVAILABLE',
                    'reason' => $reason
                ], 200);
            }

            return response()->json([
                'available' => true,
                'message' => 'Staff member is available at the selected time',
                'code' => 'STAFF_AVAILABLE'
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to check staff availability: ' . $e->getMessage(),
                'code' => 'AVAILABILITY_CHECK_ERROR'
            ], 500);
        }
    }

    /**
     * Add break to staff schedule
     */
    public function addBreak(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'date' => 'required|date|after_or_equal:today',
                'start_time' => 'required|date_format:H:i:s',
                'end_time' => 'required|date_format:H:i:s|after:start_time',
                'reason' => 'nullable|string|max:255'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $staff = Staff::findOrFail($id);

            $break = $staff->schedules()->create([
                'tenant_id' => $this->tenantManager->getTenantId() ?? $staff->tenant_id,
                'type' => 'break',
                'date' => $request->date,
                'start_time' => $request->start_time,
                'end_time' => $request->end_time,
                'is_available' => false,
                'notes' => $request->reason
            ]);

            return response()->json([
                'message' => 'Break added successfully',
                'data' => $break
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to add break: ' . $e->getMessage(),
                'code' => 'BREAK_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Remove break from staff schedule
     */
    public function removeBreak(int $id, int $breakId): JsonResponse
    {
        try {
            $staff = Staff::findOrFail($id);
            $break = $staff->schedules()
                ->where('id', $breakId)
                ->where('type', 'break')
                ->first();

            if (!$break) {
                return response()->json([
                    'message' => 'Break not found',
                    'code' => 'BREAK_NOT_FOUND'
                ], 404);
            }

            $break->delete();

            return response()->json([
                'message' => 'Break removed successfully'
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to remove break: ' . $e->getMessage(),
                'code' => 'BREAK_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Get staff performance metrics
     */
    public function getPerformanceMetrics(Request $request, int $id): JsonResponse
    {
        try {
            $staff = Staff::with(['bookings', 'reviews'])->findOrFail($id);

            $validator = Validator::make($request->all(), [
                'period' => 'nullable|string|in:7d,30d,90d,1y,all'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $period = $request->input('period', '30d');
            $startDate = match ($period) {
                '7d' => Carbon::now()->subDays(7),
                '30d' => Carbon::now()->subDays(30),
                '90d' => Carbon::now()->subDays(90),
                '1y' => Carbon::now()->subYear(),
                'all' => null,
                default => Carbon::now()->subDays(30)
            };

            $bookingsQuery = $staff->bookings();
            $reviewsQuery = $staff->reviews();

            if ($startDate) {
                $bookingsQuery->where('start_time', '>=', $startDate);
                $reviewsQuery->where('created_at', '>=', $startDate);
            }

            $totalBookings = $bookingsQuery->count();
            $completedBookings = $bookingsQuery->where('booking_status_id', 3)->count();

            $metrics = [
                'staff_info' => [
                    'id' => $staff->id,
                    'name' => $staff->name,
                    'title' => $staff->title,
                    'experience_years' => $staff->experience_years,
                ],
                'bookings' => [
                    'total_bookings' => $totalBookings,
                    'completed_bookings' => $completedBookings,
                    'cancelled_bookings' => $bookingsQuery->where('booking_status_id', 5)->count(),
                    'no_show_bookings' => $bookingsQuery->where('booking_status_id', 4)->count(),
                ],
                'performance' => [
                    'total_revenue' => $bookingsQuery->where('booking_status_id', 3)->sum('price'),
                    'average_booking_value' => $bookingsQuery->where('booking_status_id', 3)->avg('price') ?? 0,
                    'completion_rate' => $totalBookings > 0 ? ($completedBookings / $totalBookings) * 100 : 0,
                    'average_rating' => $reviewsQuery->avg('rating') ?? 0,
                    'total_reviews' => $reviewsQuery->count(),
                ],
                'trends' => [
                    'booking_trends' => $staff->bookings()
                        ->selectRaw('DATE(start_time) as date, COUNT(*) as count')
                        ->when($startDate, fn($q) => $q->where('start_time', '>=', $startDate))
                        ->groupBy('date')
                        ->orderBy('date')
                        ->get(),
                    'service_breakdown' => $staff->bookings()
                        ->with('service:id,name')
                        ->when($startDate, fn($q) => $q->where('start_time', '>=', $startDate))
                        ->get()
                        ->groupBy('service.name')
                        ->map(function ($bookings) {
                            return [
                                'count' => $bookings->count(),
                                'revenue' => $bookings->where('booking_status_id', 3)->sum('price')
                            ];
                        })
                        ->sortByDesc('count')
                        ->take(5),
                ]
            ];

            return response()->json([
                'message' => 'Staff performance metrics retrieved successfully',
                'data' => $metrics,
                'meta' => [
                    'staff_id' => $id,
                    'period' => $period,
                    'start_date' => $startDate?->toDateString()
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve performance metrics: ' . $e->getMessage(),
                'code' => 'PERFORMANCE_METRICS_ERROR'
            ], 500);
        }
    }

    /**
     * Get staff utilization data
     */
    public function getUtilizationData(Request $request, int $id): JsonResponse
    {
        try {
            $staff = Staff::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'start_date' => 'required|date',
                'end_date' => 'required|date|after_or_equal:start_date'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Calculate utilization directly since the service method is not available
            $totalHours = 0;
            $bookedHours = 0;

            $schedules = $staff->schedules()
                ->whereBetween('date', [$request->start_date, $request->end_date])
                ->get();

            foreach ($schedules as $schedule) {
                $start = Carbon::parse($schedule->start_time);
                $end = Carbon::parse($schedule->end_time);
                $totalHours += $end->diffInHours($start);
            }

            $bookings = $staff->bookings()
                ->whereBetween('start_time', [$request->start_date, $request->end_date])
                ->where('booking_status_id', 3) // Completed bookings
                ->get();

            foreach ($bookings as $booking) {
                $start = Carbon::parse($booking->start_time);
                $end = Carbon::parse($booking->end_time);
                $bookedHours += $end->diffInHours($start);
            }

            $utilization = [
                'total_hours' => $totalHours,
                'booked_hours' => $bookedHours,
                'utilization_rate' => $totalHours > 0 ? ($bookedHours / $totalHours) * 100 : 0
            ];

            return response()->json([
                'message' => 'Staff utilization data retrieved successfully',
                'data' => $utilization,
                'meta' => [
                    'staff_id' => $id,
                    'staff_name' => $staff->name,
                    'start_date' => $request->start_date,
                    'end_date' => $request->end_date
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve utilization data: ' . $e->getMessage(),
                'code' => 'UTILIZATION_ERROR'
            ], 500);
        }
    }

    /**
     * Get staff statistics
     */
    public function getStats(int $id): JsonResponse
    {
        try {
            $staff = Staff::with(['bookings', 'services', 'locations', 'reviews'])->findOrFail($id);

            $stats = [
                'overview' => [
                    'total_bookings' => $staff->bookings()->count(),
                    'completed_bookings' => $staff->bookings()->where('booking_status_id', 3)->count(),
                    'total_revenue' => $staff->bookings()->where('booking_status_id', 3)->sum('price'),
                    'average_rating' => $staff->reviews()->avg('rating') ?? 0,
                    'total_reviews' => $staff->reviews()->count(),
                ],
                'this_month' => [
                    'bookings_count' => $staff->bookings()
                        ->whereMonth('start_time', now()->month)
                        ->whereYear('start_time', now()->year)
                        ->count(),
                    'revenue' => $staff->bookings()
                        ->whereMonth('start_time', now()->month)
                        ->whereYear('start_time', now()->year)
                        ->where('booking_status_id', 3)
                        ->sum('price'),
                ],
                'resources' => [
                    'services_count' => $staff->services()->where('is_active', true)->count(),
                    'locations_count' => $staff->locations()->where('is_active', true)->count(),
                ],
                'recent_activity' => [
                    'last_booking' => $staff->bookings()->latest('start_time')->first()?->start_time,
                    'next_booking' => $staff->bookings()
                        ->where('start_time', '>', now())
                        ->oldest('start_time')
                        ->first()?->start_time,
                ]
            ];

            return response()->json([
                'message' => 'Staff statistics retrieved successfully',
                'data' => $stats
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve staff statistics: ' . $e->getMessage(),
                'code' => 'STAFF_STATS_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk update staff members
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'staff' => 'required|array|min:1|max:50',
                'staff.*.id' => 'required|integer|exists:staff,id',
                'staff.*.is_active' => 'sometimes|boolean',
                'staff.*.is_bookable' => 'sometimes|boolean',
                'staff.*.commission_rate' => 'sometimes|numeric|min:0|max:100',
                'staff.*.hourly_rate' => 'sometimes|numeric|min:0|max:10000',
                'staff.*.title' => 'sometimes|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updatedStaff = [];
            $errors = [];

            foreach ($request->staff as $staffData) {
                try {
                    $staff = Staff::find($staffData['id']);

                    if (!$staff) {
                        $errors[] = "Staff member with ID {$staffData['id']} not found";
                        continue;
                    }

                    $updateData = array_filter([
                        'is_active' => $staffData['is_active'] ?? null,
                        'is_bookable' => $staffData['is_bookable'] ?? null,
                        'commission_rate' => $staffData['commission_rate'] ?? null,
                        'hourly_rate' => $staffData['hourly_rate'] ?? null,
                        'title' => $staffData['title'] ?? null,
                    ], function ($value) {
                        return $value !== null;
                    });

                    if (!empty($updateData)) {
                        $staff->update($updateData);
                        $updatedStaff[] = $staff->fresh(['user', 'services', 'locations']);
                    }
                } catch (Exception $e) {
                    $errors[] = "Failed to update staff ID {$staffData['id']}: " . $e->getMessage();
                }
            }

            $response = [
                'message' => 'Bulk update completed',
                'data' => $updatedStaff,
                'meta' => [
                    'updated_count' => count($updatedStaff),
                    'total_requested' => count($request->staff),
                    'success_rate' => count($updatedStaff) / count($request->staff) * 100
                ]
            ];

            if (!empty($errors)) {
                $response['errors'] = $errors;
                $response['message'] = 'Bulk update completed with some errors';
            }

            return response()->json($response, !empty($errors) ? 207 : 200);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk update staff: ' . $e->getMessage(),
                'code' => 'BULK_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get available staff for a service and date
     */
    public function getAvailableForService(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'service_id' => 'required|exists:services,id',
                'date' => 'required|date|after_or_equal:today',
                'time' => 'nullable|date_format:H:i:s',
                'location_id' => 'nullable|exists:locations,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $query = Staff::with(['user', 'services', 'locations'])
                ->where('is_active', true)
                ->where('is_bookable', true)
                ->whereHas('services', function ($q) use ($request) {
                    $q->where('service_id', $request->service_id);
                });

            if ($request->has('location_id')) {
                $query->whereHas('locations', function ($q) use ($request) {
                    $q->where('location_id', $request->location_id);
                });
            }

            $staff = $query->get();

            // Filter by availability if time is provided
            if ($request->has('time')) {
                $staff = $staff->filter(function ($member) use ($request) {
                    // You would implement availability checking logic here
                    // For now, just return all staff
                    return true;
                });
            }

            return response()->json([
                'message' => 'Available staff retrieved successfully',
                'data' => $staff->values(),
                'meta' => [
                    'service_id' => $request->service_id,
                    'date' => $request->date,
                    'time' => $request->time,
                    'location_id' => $request->location_id,
                    'total_available' => $staff->count()
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve available staff: ' . $e->getMessage(),
                'code' => 'AVAILABLE_STAFF_ERROR'
            ], 500);
        }
    }

    /**
     * Get top performing staff
     */
    public function getTopPerformers(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'period' => 'nullable|string|in:7d,30d,90d,1y',
                'metric' => 'nullable|string|in:revenue,bookings,rating',
                'limit' => 'nullable|integer|min:1|max:50'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $period = $request->input('period', '30d');
            $metric = $request->input('metric', 'revenue');
            $limit = $request->input('limit', 10);

            $startDate = match ($period) {
                '7d' => Carbon::now()->subDays(7),
                '30d' => Carbon::now()->subDays(30),
                '90d' => Carbon::now()->subDays(90),
                '1y' => Carbon::now()->subYear(),
                default => Carbon::now()->subDays(30)
            };

            $query = Staff::with(['user'])
                ->where('is_active', true)
                ->withCount(['bookings' => function ($q) use ($startDate) {
                    $q->where('start_time', '>=', $startDate)
                        ->where('booking_status_id', 3); // Completed
                }])
                ->withSum(['bookings as revenue' => function ($q) use ($startDate) {
                    $q->where('start_time', '>=', $startDate)
                        ->where('booking_status_id', 3);
                }], 'price')
                ->withAvg(['reviews as avg_rating' => function ($q) use ($startDate) {
                    $q->where('created_at', '>=', $startDate);
                }], 'rating');

            $staff = $query->get()->map(function ($member) use ($metric) {
                $memberArray = $member->toArray();
                $memberArray['sort_value'] = match ($metric) {
                    'revenue' => $member->revenue ?? 0,
                    'bookings' => $member->bookings_count ?? 0,
                    'rating' => $member->avg_rating ?? 0,
                    default => $member->revenue ?? 0
                };
                return $memberArray;
            })
                ->sortByDesc('sort_value')
                ->take($limit)
                ->values();

            return response()->json([
                'message' => 'Top performing staff retrieved successfully',
                'data' => $staff,
                'meta' => [
                    'period' => $period,
                    'metric' => $metric,
                    'limit' => $limit,
                    'start_date' => $startDate->toDateString()
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve top performers: ' . $e->getMessage(),
                'code' => 'TOP_PERFORMERS_ERROR'
            ], 500);
        }
    }

    /**
     * Get staff data based on user role
     */
    public function getStaffData(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $tenantId = $this->tenantManager->getTenantId();


            if (!$user) {
                return response()->json([
                    'message' => 'Unauthorized',
                    'code' => 'UNAUTHORIZED'
                ], 401);
            }

            // If user is staff (role_id = 4), return only their data
            if ($user->role_id === 4) {
                $staff = Staff::where('user_id', $user->id)
                    // ->where('tenant_id', $tenantId)
                    ->with(['user', 'services', 'locations', 'bookings' => function ($q) {
                        $q->with(['customer', 'service', 'location'])
                            ->latest()
                            ->limit(10);
                    }])
                    ->first();

                if (!$staff) {
                    return response()->json([
                        'message' => 'Staff member not found',
                        'code' => 'STAFF_NOT_FOUND'
                    ], 404);
                }

                // Add computed fields for staff view
                $staffData = $staff->toArray();
                $staffData['computed'] = [
                    'display_name' => $staff->getDisplayName(),
                    'full_name' => $staff->getFullDisplayName(),
                    'total_bookings' => $staff->bookings()->count(),
                    'completed_bookings' => $staff->bookings()->where('booking_status_id', 3)->count(),
                    'average_rating' => $staff->reviews()->avg('rating') ?? 0,
                    'total_reviews' => $staff->reviews()->count()
                ];

                return response()->json([
                    'message' => 'Staff data retrieved successfully',
                    'data' => $staffData
                ]);
            }

            // For admin users, return all staff data
            $query = Staff::with(['user', 'services', 'locations'])
                ->where('tenant_id', $tenantId);

            // Apply filters if provided
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('bio', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('identifier', 'like', "%{$search}%");
                        });
                });
            }

            if ($request->has('active_only')) {
                $query->where('is_active', true);
            }

            if ($request->has('bookable_only')) {
                $query->where('is_bookable', true);
            }

            $staff = $query->paginate($request->input('per_page', 15));

            return response()->json([
                'message' => 'Staff data retrieved successfully',
                'data' => $staff->items(),
                'meta' => [
                    'current_page' => $staff->currentPage(),
                    'last_page' => $staff->lastPage(),
                    'per_page' => $staff->perPage(),
                    'total' => $staff->total(),
                ]
            ]);
        } catch (Exception $e) {
            Log::error('Failed to retrieve staff data: ' . $e->getMessage(), [
                'user_id' => Auth::id(),
                'request' => $request->all()
            ]);

            return response()->json([
                'message' => 'Failed to retrieve staff data: ' . $e->getMessage(),
                'code' => 'STAFF_DATA_ERROR'
            ], 500);
        }
    }
}

<?php

namespace App\Http\Controllers\V1\Admin\Central;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\V1\User\User;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Role\Role;
use App\Models\V1\Booking\Booking;
use App\Mail\AdminUserNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\FacadesLog;
use Tymon\JWTAuth\Facades\JWTAuth;

class AdminUserController extends Controller
{
    /**
     * Display a listing of all users across all tenants
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Build the base query with counts and relationships
            $query = User::query()
                ->withCount([
                    'tenants as tenants_count',
                    'bookings as bookings_count'
                ])
                ->with([
                    'tenants:id,name,domain,business_type'
                ]);

            // Apply filters
            $this->applyFilters($query, $request);

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('identifier', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            // Apply sorting
            $sortBy = $request->input('sort_by', 'created_at');
            $sortOrder = $request->input('sort_order', 'desc');

            // Handle special sorting cases
            switch ($sortBy) {
                case 'tenant_count':
                    $query->orderBy('tenants_count', $sortOrder);
                    break;
                case 'booking_count':
                    $query->orderBy('bookings_count', $sortOrder);
                    break;
                case 'last_activity':
                    $query->orderBy('last_login_at', $sortOrder);
                    break;
                default:
                    if (in_array($sortBy, ['name', 'identifier', 'created_at', 'last_login_at', 'is_active'])) {
                        $query->orderBy($sortBy, $sortOrder);
                    } else {
                        $query->orderBy('created_at', $sortOrder);
                    }
            }

            // Get paginated results
            $users = $query->paginate($request->input('per_page', 15));

            // Transform users data
            $transformedUsers = $users->getCollection()->map(function($user) {
                return $this->transformUserData($user);
            });

            // Replace the collection in the paginator
            $users->setCollection($transformedUsers);

            return response()->json([
                'message' => 'Users retrieved successfully',
                'data' => $transformedUsers,
                'meta' => [
                    'current_page' => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                    'per_page' => $users->perPage(),
                    'total' => $users->total(),
                    'from' => $users->firstItem(),
                    'to' => $users->lastItem(),
                ],
                'summary' => $this->getUsersSummary(),
                'filters' => $this->getAvailableFilters()
            ]);

        } catch (\Exception $e) {
            Log::error('Admin users retrieval failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all()
            ]);

            return response()->json([
                'message' => 'Failed to retrieve users: ' . $e->getMessage(),
                'code' => 'USERS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created user
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'identifier' => [
                    'required',
                    'unique:users,identifier',
                    function ($attribute, $value, $fail) {
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL) && !preg_match('/^\+?[1-9]\d{1,14}$/', $value)) {
                            $fail('The identifier must be a valid email address or phone number.');
                        }
                    }
                ],
                'phone' => 'nullable|string|max:20',
                'password' => 'required|string|min:8|confirmed',
                'password_confirmation' => 'required|string',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'avatar_url' => 'nullable|url',
                'is_active' => 'boolean',
                'email_verified_at' => 'nullable|date',
                'tenants' => 'array',
                'role_id' => 'required|exists:roles,id',
                'tenants.*.tenant_id' => 'required|exists:tenants,id',
                'tenants.*.role_id' => 'required|exists:roles,id',
                'send_welcome_email' => 'boolean',
                'force_password_reset' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $userData = $validator->validated();
            unset($userData['password_confirmation'], $userData['tenants'], $userData['send_welcome_email'], $userData['force_password_reset']);

            $userData['password'] = Hash::make($request->password);
            $userData['email_verified_at'] = $request->email_verified_at ?? now();

            // Create user
            $user = User::create($userData);

            // Associate with tenants if provided
            if ($request->has('tenants')) {
                foreach ($request->tenants as $tenantData) {
                    $user->tenants()->attach($tenantData['tenant_id'], [
                        'user_id' => $user->id,
                        'role_id' => $tenantData['role_id'],
                        'created_at' => now(),
                        'updated_at' => now()
                    ]);
                }
            }

            // Send welcome email if requested
            if ($request->boolean('send_welcome_email', true)) {
                $this->sendWelcomeEmail($user, $request->boolean('force_password_reset', false));
            }

            // Log admin action
            $this->logAdminAction('user_created', [
                'user_id' => $user->id,
                'user_email' => $user->identifier,
                'admin_id' => auth()->id()
            ]);

            $user->load(['tenants.tenant', 'tenants.role']);

            return response()->json([
                'message' => 'User created successfully',
                'data' => $this->transformUserData($user)
            ], 201);
        } catch (\Exception $e) {
            Log::error('Admin user creation failed', [
                'email' => $request->identifier,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'Failed to create user: ' . $e->getMessage(),
                'code' => 'USER_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified user with detailed information
     */
    public function show(int $id): JsonResponse
    {
        try {
            $user = User::with([
                'tenants.tenant' => function ($q) {
                    $q->select('id', 'name', 'domain', 'business_type', 'is_active', 'created_at');
                },
                'tenants.role' => function ($q) {
                    $q->select('id', 'name');
                },
                'bookings' => function ($q) {
                    $q->with(['service:id,name', 'staff:id,name', 'tenant:id,name'])
                        ->latest()
                        ->limit(10);
                },
                'staff' => function ($q) {
                    $q->with('tenant:id,name');
                },
                'customerProfile'
            ])->findOrFail($id);

            // Get additional analytics
            $analytics = $this->getUserAnalytics($user);

            $userData = $this->transformUserData($user, true);
            $userData['analytics'] = $analytics;

            return response()->json([
                'message' => 'User retrieved successfully',
                'data' => $userData
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'User not found'. $e->getMessage(),
                'code' => 'USER_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified user
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = User::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'name' => 'string|max:255',
                'identifier' => [
                    'unique:users,identifier,' . $id,
                    function ($attribute, $value, $fail) {
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL) && !preg_match('/^[a-z0-9._@-]+$/', $value)) {
                            $fail('The identifier must be a valid email address or phone number.');
                        }
                    }
                ],
                'phone' => 'nullable|string|max:20',
                'date_of_birth' => 'nullable|date|before:today',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'avatar_url' => 'nullable|url',
                'is_active' => 'boolean',
                'email_verified_at' => 'nullable|date',
                'preferences' => 'array',
                'admin_notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $oldData = $user->toArray();
            $user->update($validator->validated());

            // Log significant changes
            $this->logUserChanges($user, $oldData, $validator->validated());

            return response()->json([
                'message' => 'User updated successfully',
                'data' => $this->transformUserData($user->fresh(['tenants.tenant', 'tenants.role']))
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update user: ' . $e->getMessage(),
                'code' => 'USER_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified user
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $user = User::findOrFail($id);

            // Comprehensive pre-deletion checks
            $blockingFactors = $this->checkUserDeletionBlocking($user);

            if (!empty($blockingFactors)) {
                return response()->json([
                    'message' => 'Cannot delete user due to existing dependencies',
                    'code' => 'USER_DELETION_BLOCKED',
                    'blocking_factors' => $blockingFactors
                ], 422);
            }

            // Store user data for logging
            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->identifier,
                'tenant_count' => $user->tenants()->count()
            ];

            // Remove user
            $user->delete();

            // Log admin action
            $this->logAdminAction('user_deleted', [
                'deleted_user' => $userData,
                'admin_id' => auth()->id()
            ]);

            return response()->json([
                'message' => 'User deleted successfully',
                'deleted_user' => $userData
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete user: ' . $e->getMessage(),
                'code' => 'USER_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Get user's tenants with detailed information
     */
    public function getTenants(int $id): JsonResponse
    {
        try {
            $user = User::findOrFail($id);

            $tenants = $user->tenants()
                ->with(['tenant', 'role'])
                ->get()
                ->map(function ($tenantUser) use ($user) {
                    $tenant = $tenantUser->tenant;
                    $role = $tenantUser->role;

                    return [
                        'tenant' => [
                            'id' => $tenant->id,
                            'name' => $tenant->name,
                            'domain' => $tenant->domain,
                            'business_type' => $tenant->business_type,
                            'is_active' => $tenant->is_active,
                            'logo_url' => $tenant->logo_url,
                            'created_at' => $tenant->created_at,
                        ],
                        'role' => [
                            'id' => $role->id,
                            'name' => $role->name,
                            'guard_name' => $role->guard_name,
                        ],
                        'relationship' => [
                            'joined_at' => $tenantUser->created_at,
                            'updated_at' => $tenantUser->updated_at,
                        ],
                        'activity' => [
                            'bookings_count' => $user->bookings()
                                ->where('tenant_id', $tenant->id)
                                ->count(),
                            'last_booking' => $user->bookings()
                                ->where('tenant_id', $tenant->id)
                                ->latest('start_time')
                                ->first()?->start_time,
                        ]
                    ];
                });

            return response()->json([
                'message' => 'User tenants retrieved successfully',
                'data' => $tenants,
                'meta' => [
                    'total_tenants' => $tenants->count(),
                    'active_tenants' => $tenants->where('tenant.is_active', true)->count(),
                    'roles_distribution' => $tenants->groupBy('role.guard_name')->map->count()
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve user tenants: ' . $e->getMessage(),
                'code' => 'USER_TENANTS_ERROR'
            ], 500);
        }
    }

    /**
     * Add user to tenant with specific role
     */
    public function addToTenant(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'tenant_id' => 'required|exists:tenants,id',
                'role_id' => 'required|exists:roles,id',
                'notes' => 'nullable|string|max:500'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::findOrFail($id);
            $tenant = Tenant::findOrFail($request->tenant_id);
            $role = Role::findOrFail($request->role_id);

            // Check if user is already in tenant
            if ($user->tenants()->where('tenant_id', $request->tenant_id)->exists()) {
                return response()->json([
                    'message' => 'User is already associated with this tenant',
                    'code' => 'USER_ALREADY_IN_TENANT'
                ], 422);
            }

            // Add user to tenant
            $user->tenants()->attach($request->tenant_id, [
                'role_id' => $request->role_id,
                'notes' => $request->notes,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            // Log admin action
            $this->logAdminAction('user_added_to_tenant', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'role_id' => $role->id,
                'role_name' => $role->name,
                'admin_id' => auth()->id()
            ]);

            // Send notification to user
            $this->sendTenantAddedNotification($user, $tenant, $role);

            return response()->json([
                'message' => 'User added to tenant successfully',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email
                    ],
                    'tenant' => [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                        'domain' => $tenant->domain
                    ],
                    'role' => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'guard_name' => $role->guard_name
                    ],
                    'added_at' => now()
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to add user to tenant: ' . $e->getMessage(),
                'code' => 'USER_TENANT_ADD_ERROR'
            ], 500);
        }
    }

    /**
     * Remove user from tenant
     */
    public function removeFromTenant(int $userId, int $tenantId): JsonResponse
    {
        try {
            $user = User::findOrFail($userId);
            $tenant = Tenant::findOrFail($tenantId);

            if (!$user->tenants()->where('tenant_id', $tenantId)->exists()) {
                return response()->json([
                    'message' => 'User is not associated with this tenant',
                    'code' => 'USER_NOT_IN_TENANT'
                ], 404);
            }

            // Check for blocking factors
            $blockingFactors = $this->checkTenantRemovalBlocking($user, $tenantId);

            if (!empty($blockingFactors)) {
                return response()->json([
                    'message' => 'Cannot remove user from tenant due to existing dependencies',
                    'code' => 'TENANT_REMOVAL_BLOCKED',
                    'blocking_factors' => $blockingFactors
                ], 422);
            }

            // Remove user from tenant
            $user->tenants()->detach($tenantId);

            // Log admin action
            $this->logAdminAction('user_removed_from_tenant', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'admin_id' => auth()->id()
            ]);

            return response()->json([
                'message' => 'User removed from tenant successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to remove user from tenant: ' . $e->getMessage(),
                'code' => 'USER_TENANT_REMOVE_ERROR'
            ], 500);
        }
    }

    /**
     * Impersonate user (for admin debugging/support)
     */
    public function impersonate(int $id): JsonResponse
    {
        try {
            $user = User::findOrFail($id);

            if (!$user->is_active) {
                return response()->json([
                    'message' => 'Cannot impersonate inactive user',
                    'code' => 'USER_INACTIVE'
                ], 422);
            }

            // Generate impersonation token
            $token = JWTAuth::fromUser($user);

            // Log impersonation
            $this->logAdminAction('user_impersonated', [
                'impersonated_user_id' => $user->id,
                'impersonated_user_email' => $user->email,
                'admin_id' => auth()->id(),
                'impersonation_token' => substr($token, 0, 20) . '...'
            ]);

            return response()->json([
                'message' => 'User impersonation started successfully',
                'data' => [
                    'access_token' => $token,
                    'token_type' => 'bearer',
                    'expires_in' => auth()->factory()->getTTL() * 60,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'avatar_url' => $user->avatar_url
                    ],
                    'impersonation' => [
                        'is_impersonated' => true,
                        'original_admin_id' => auth()->id(),
                        'started_at' => now(),
                        'expires_at' => now()->addMinutes(auth()->factory()->getTTL())
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to impersonate user: ' . $e->getMessage(),
                'code' => 'USER_IMPERSONATION_ERROR'
            ], 500);
        }
    }

    /**
     * Execute bulk actions on multiple users
     */
    public function bulkAction(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'action' => 'required|string|in:activate,deactivate,delete,verify_email,send_notification,export',
                'user_ids' => 'required|array|min:1|max:100',
                'user_ids.*' => 'exists:users,id',
                'parameters' => 'array', // Additional parameters for specific actions
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $action = $request->action;
            $userIds = $request->user_ids;
            $parameters = $request->input('parameters', []);

            $results = [
                'successful' => [],
                'failed' => [],
                'skipped' => []
            ];

            foreach ($userIds as $userId) {
                try {
                    $user = User::find($userId);
                    if (!$user) {
                        $results['failed'][] = [
                            'user_id' => $userId,
                            'reason' => 'User not found'
                        ];
                        continue;
                    }

                    $result = $this->executeBulkAction($action, $user, $parameters);

                    if ($result['success']) {
                        $results['successful'][] = [
                            'user_id' => $userId,
                            'user_name' => $user->name,
                            'user_email' => $user->email,
                            'action_result' => $result['data'] ?? null
                        ];
                    } else {
                        if ($result['skipped'] ?? false) {
                            $results['skipped'][] = [
                                'user_id' => $userId,
                                'reason' => $result['reason']
                            ];
                        } else {
                            $results['failed'][] = [
                                'user_id' => $userId,
                                'reason' => $result['reason']
                            ];
                        }
                    }
                } catch (\Exception $e) {
                    $results['failed'][] = [
                        'user_id' => $userId,
                        'reason' => $e->getMessage()
                    ];
                }
            }

            // Log bulk action
            $this->logAdminAction('bulk_action_executed', [
                'action' => $action,
                'total_users' => count($userIds),
                'successful' => count($results['successful']),
                'failed' => count($results['failed']),
                'skipped' => count($results['skipped']),
                'admin_id' => auth()->id()
            ]);

            return response()->json([
                'message' => 'Bulk action completed',
                'data' => $results,
                'summary' => [
                    'total_requested' => count($userIds),
                    'successful' => count($results['successful']),
                    'failed' => count($results['failed']),
                    'skipped' => count($results['skipped']),
                    'action' => $action,
                    'executed_at' => now()
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to execute bulk action: ' . $e->getMessage(),
                'code' => 'BULK_ACTION_ERROR'
            ], 500);
        }
    }

    // =========================================================================
    // PRIVATE HELPER METHODS
    // =========================================================================

    /**
     * Apply filters to user query
     */
    private function applyFilters($query, $request): void
    {
        // Status filters
        if ($request->has('status')) {
            switch ($request->status) {
                case 'active':
                    $query->where('is_active', true);
                    break;
                case 'inactive':
                    $query->where('is_active', false);
                    break;
                case 'verified':
                    $query->whereNotNull('identifier_verified_at');
                    break;
                case 'unverified':
                    $query->whereNull('identifier_verified_at');
                    break;
            }
        }

        // Tenant filter - users that belong to specific tenant
        if ($request->has('tenant_id')) {
            $query->whereHas('tenants', function ($q) use ($request) {
                $q->where('tenants.id', $request->tenant_id);
            });
        }

        // Users with or without tenants
        if ($request->has('has_tenants')) {
            if ($request->boolean('has_tenants')) {
                $query->has('tenants');
            } else {
                $query->doesntHave('tenants');
            }
        }

        // Role filter - users with specific role in any tenant
        if ($request->has('role_guard_name')) {
            $query->whereHas('tenants', function ($q) use ($request) {
                $q->whereHas('pivot', function ($pivotQuery) use ($request) {
                    $pivotQuery->whereHas('role', function ($roleQuery) use ($request) {
                        $roleQuery->where('guard_name', $request->role_guard_name);
                    });
                });
            });
        }

        // Date filters
        if ($request->has('created_from')) {
            $query->where('created_at', '>=', $request->created_from);
        }

        if ($request->has('created_to')) {
            $query->where('created_at', '<=', $request->created_to);
        }

        // Activity filters
        if ($request->has('last_login_from')) {
            $query->where('last_login_at', '>=', $request->last_login_from);
        }

        if ($request->has('last_login_to')) {
            $query->where('last_login_at', '<=', $request->last_login_to);
        }

        // Booking filters
        if ($request->has('has_bookings')) {
            if ($request->boolean('has_bookings')) {
                $query->has('bookings');
            } else {
                $query->doesntHave('bookings');
            }
        }

        // Staff filter
        if ($request->has('is_staff')) {
            if ($request->boolean('is_staff')) {
                $query->has('staff');
            } else {
                $query->doesntHave('staff');
            }
        }

        // Identifier type filter
        if ($request->has('identifier_type')) {
            $query->where('identifier_type', $request->identifier_type);
        }
    }


    /**
     * Transform user data for API response (UPDATED)
     */
    private function transformUserData($user, $detailed = false): array
    {
        // Get counts - check if they exist from withCount or calculate manually
        $tenantsCount = $user->tenants_count ?? $user->tenants()->count();
        $bookingsCount = $user->bookings_count ?? $user->bookings()->count();

        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'identifier' => $user->identifier,
            'identifier_type' => $user->identifier_type,
            'phone' => $user->phone,
            'gender' => $user->gender,
            'avatar_url' => $user->avatar_url,
            'is_active' => $user->is_active,
            'identifier_verified_at' => $user->identifier_verified_at,
            'last_login_at' => $user->last_login_at,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
            'counts' => [
                'tenants' => $tenantsCount,
                'bookings' => $bookingsCount,
            ],
            'has_tenants' => $tenantsCount > 0,
            'is_staff' => $user->staff()->exists(),
        ];

        // Add tenant information if user has tenants
        if ($user->relationLoaded('tenants') && $user->tenants->isNotEmpty()) {
            $data['tenants'] = $user->tenants->map(function ($tenant) {
                $role = null;
                if ($tenant->pivot && $tenant->pivot->role_id) {
                    $role = \App\Models\V1\Role\Role::find($tenant->pivot->role_id);
                }

                return [
                    'tenant' => [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                        'domain' => $tenant->domain,
                        'business_type' => $tenant->business_type,
                    ],
                    'role' => $role ? [
                        'id' => $role->id,
                        'name' => $role->name,
                        'guard_name' => $role->guard_name,
                    ] : null,
                    'is_active' => $tenant->pivot->is_active ?? true,
                    'joined_at' => $tenant->pivot->joined_at ?? $tenant->pivot->created_at,
                ];
            })->toArray();
        } else {
            $data['tenants'] = [];
        }

        // Add detailed information if requested
        if ($detailed) {
            $data['preferences'] = $user->preferences ?? [];

            // Add recent bookings if loaded
            if ($user->relationLoaded('bookings')) {
                $data['recent_bookings'] = $user->bookings->take(5)->map(function ($booking) {
                    return [
                        'id' => $booking->id,
                        'service_name' => $booking->service->name ?? 'Unknown',
                        'staff_name' => $booking->staff->name ?? 'Unknown',
                        'tenant_name' => $booking->tenant->name ?? 'Unknown',
                        'start_time' => $booking->start_time,
                        'status' => $booking->status->name ?? 'Unknown',
                    ];
                })->toArray();
            }

            // Add staff profile if user is staff
            if ($user->relationLoaded('staff') && $user->staff) {
                $data['staff_profile'] = [
                    'id' => $user->staff->id,
                    'title' => $user->staff->title,
                    'bio' => $user->staff->bio,
                    'specialties' => $user->staff->specialties ?? [],
                    'tenant' => [
                        'id' => $user->staff->tenant->id,
                        'name' => $user->staff->tenant->name,
                    ]
                ];
            }
        }

        return $data;
    }

    /**
     * Get user analytics and statistics
     */
    private function getUserAnalytics($user): array
    {
        return [
            'registration_date' => $user->created_at,
            'days_since_registration' => $user->created_at->diffInDays(now()),
            'email_verification_status' => $user->email_verified_at ? 'verified' : 'unverified',
            'last_activity' => [
                'last_login' => $user->last_login_at,
                'days_since_last_login' => $user->last_login_at ? $user->last_login_at->diffInDays(now()) : null,
            ],
            'booking_statistics' => [
                'total_bookings' => $user->bookings()->count(),
                'completed_bookings' => $user->bookings()->where('booking_status_id', 3)->count(),
                'cancelled_bookings' => $user->bookings()->where('booking_status_id', 5)->count(),
                'upcoming_bookings' => $user->bookings()->where('start_time', '>', now())->count(),
                'total_spent' => $user->bookings()->where('booking_status_id', 3)->sum('price'),
                'average_booking_value' => $user->bookings()->where('booking_status_id', 3)->avg('price') ?? 0,
                'first_booking' => $user->bookings()->min('start_time'),
                'last_booking' => $user->bookings()->max('start_time'),
            ],
            'tenant_activity' => $user->tenants->map(function ($tenantUser) use ($user) {
                $tenant = $tenantUser->tenant;
                return [
                    'tenant_id' => $tenant->id,
                    'tenant_name' => $tenant->name,
                    'role' => $tenantUser->role->name,
                    'joined_at' => $tenantUser->created_at,
                    'bookings_in_tenant' => $user->bookings()->where('tenant_id', $tenant->id)->count(),
                    'last_booking_in_tenant' => $user->bookings()
                        ->where('tenant_id', $tenant->id)
                        ->latest('start_time')
                        ->first()?->start_time,
                ];
            }),
        ];
    }

    /**
     * Get users summary for dashboard
     */
    private function getUsersSummary(): array
    {
        return Cache::remember('admin_users_summary', now()->addMinutes(10), function () {
            return [
                'total' => User::count(),
                'active' => User::where('is_active', true)->count(),
                'inactive' => User::where('is_active', false)->count(),
                'verified' => User::whereNotNull('identifier_verified_at')->count(),
                'unverified' => User::whereNull('identifier_verified_at')->count(),
                'registered_this_month' => User::where('created_at', '>=', now()->startOfMonth())->count(),
                'registered_this_week' => User::where('created_at', '>=', now()->startOfWeek())->count(),
                'active_last_30_days' => User::where('last_login_at', '>=', now()->subDays(30))->count(),
                'with_tenants' => User::has('tenants')->count(),
                'without_tenants' => User::doesntHave('tenants')->count(),
                'with_multiple_tenants' => User::has('tenants', '>', 1)->count(),
                'staff_members' => User::has('staff')->count(),
                'with_bookings' => User::has('bookings')->count(),
                'identifier_types' => [
                    'email' => User::where('identifier_type', 'email')->count(),
                    'phone' => User::where('identifier_type', 'phone')->count(),
                ],
                'top_business_types' => DB::table('tenant_users')
                    ->join('tenants', 'tenant_users.tenant_id', '=', 'tenants.id')
                    ->select('tenants.business_type', DB::raw('COUNT(DISTINCT tenant_users.user_id) as user_count'))
                    ->groupBy('tenants.business_type')
                    ->orderBy('user_count', 'desc')
                    ->limit(5)
                    ->pluck('user_count', 'business_type')
                    ->toArray(),
                'role_distribution' => DB::table('tenant_users')
                    ->join('roles', 'tenant_users.role_id', '=', 'roles.id')
                    ->select('roles.name as role_name', DB::raw('COUNT(DISTINCT tenant_users.user_id) as user_count'))
                    ->groupBy('roles.id', 'roles.name')
                    ->orderBy('user_count', 'desc')
                    ->pluck('user_count', 'role_name')
                    ->toArray(),
            ];
        });
    }
    /**
     * Get available filters for frontend
     */
    private function getAvailableFilters(): array
    {
        return [
            'status' => ['active', 'inactive', 'verified', 'unverified'],
            'sort_by' => ['name', 'email', 'created_at', 'last_login_at', 'tenant_count', 'booking_count'],
            'sort_order' => ['asc', 'desc'],
            'business_types' => Tenant::distinct('business_type')->pluck('business_type'),
            'roles' => Role::select('id', 'name', 'guard_name')->get(),
        ];
    }

    /**
     * Check factors that would block user deletion
     */
    private function checkUserDeletionBlocking($user): array
    {
        $blockingFactors = [];

        // Check for future bookings
        $futureBookings = $user->bookings()
            ->where('start_time', '>', now())
            ->where('booking_status_id', '!=', 5) // Not cancelled
            ->count();

        if ($futureBookings > 0) {
            $blockingFactors[] = [
                'type' => 'future_bookings',
                'count' => $futureBookings,
                'message' => "User has {$futureBookings} future booking(s)"
            ];
        }

        // Check if user is staff with upcoming assignments
        if ($user->staff) {
            $staffBookings = $user->staff->bookings()
                ->where('start_time', '>', now())
                ->where('booking_status_id', '!=', 5)
                ->count();

            if ($staffBookings > 0) {
                $blockingFactors[] = [
                    'type' => 'staff_assignments',
                    'count' => $staffBookings,
                    'message' => "User is staff with {$staffBookings} upcoming assignment(s)"
                ];
            }
        }

        // Check if user is the only admin in any tenant
        foreach ($user->tenants as $tenantUser) {
            if ($tenantUser->role->guard_name === 'admin') {
                $adminCount = $tenantUser->tenant->usersAdmin()
                    ->whereHas('tenants', function ($q) use ($tenantUser) {
                        $q->where('tenant_id', $tenantUser->tenant_id)
                            ->whereHas('role', function ($roleQuery) {
                                $roleQuery->where('guard_name', 'admin');
                            });
                    })
                    ->count();

                if ($adminCount <= 1) {
                    $blockingFactors[] = [
                        'type' => 'sole_admin',
                        'tenant_id' => $tenantUser->tenant->id,
                        'tenant_name' => $tenantUser->tenant->name,
                        'message' => "User is the only admin in tenant '{$tenantUser->tenant->name}'"
                    ];
                }
            }
        }

        return $blockingFactors;
    }

    /**
     * Check factors that would block tenant removal
     */
    private function checkTenantRemovalBlocking($user, $tenantId): array
    {
        $blockingFactors = [];

        // Check for future bookings in this tenant
        $futureBookings = $user->bookings()
            ->where('tenant_id', $tenantId)
            ->where('start_time', '>', now())
            ->where('booking_status_id', '!=', 5)
            ->count();

        if ($futureBookings > 0) {
            $blockingFactors[] = [
                'type' => 'future_bookings',
                'count' => $futureBookings,
                'message' => "User has {$futureBookings} future booking(s) in this tenant"
            ];
        }

        // Check if user is staff in this tenant
        $staffInTenant = $user->staff()->where('tenant_id', $tenantId)->exists();
        if ($staffInTenant) {
            $staffBookings = $user->staff->bookings()
                ->where('tenant_id', $tenantId)
                ->where('start_time', '>', now())
                ->where('booking_status_id', '!=', 5)
                ->count();

            if ($staffBookings > 0) {
                $blockingFactors[] = [
                    'type' => 'staff_assignments',
                    'count' => $staffBookings,
                    'message' => "User is staff with {$staffBookings} upcoming assignment(s) in this tenant"
                ];
            }
        }

        // Check if user is the only admin in this tenant
        $userRole = $user->tenants()->where('tenant_id', $tenantId)->first()?->role;
        if ($userRole && $userRole->guard_name === 'admin') {
            $adminCount = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)
                    ->whereHas('role', function ($roleQuery) {
                        $roleQuery->where('guard_name', 'admin');
                    });
            })->count();

            if ($adminCount <= 1) {
                $blockingFactors[] = [
                    'type' => 'sole_admin',
                    'message' => 'User is the only admin in this tenant'
                ];
            }
        }

        return $blockingFactors;
    }

    /**
     * Execute individual bulk action
     */
    private function executeBulkAction($action, $user, $parameters): array
    {
        switch ($action) {
            case 'activate':
                if ($user->is_active) {
                    return ['success' => false, 'skipped' => true, 'reason' => 'User is already active'];
                }
                $user->update(['is_active' => true]);
                return ['success' => true, 'data' => 'User activated'];

            case 'deactivate':
                if (!$user->is_active) {
                    return ['success' => false, 'skipped' => true, 'reason' => 'User is already inactive'];
                }
                $user->update(['is_active' => false]);
                return ['success' => true, 'data' => 'User deactivated'];

            case 'delete':
                $blockingFactors = $this->checkUserDeletionBlocking($user);
                if (!empty($blockingFactors)) {
                    return [
                        'success' => false,
                        'reason' => 'User has blocking dependencies: ' . implode(', ', array_column($blockingFactors, 'message'))
                    ];
                }
                $user->delete();
                return ['success' => true, 'data' => 'User deleted'];

            case 'verify_email':
                if ($user->email_verified_at) {
                    return ['success' => false, 'skipped' => true, 'reason' => 'Email is already verified'];
                }
                $user->update(['email_verified_at' => now()]);
                return ['success' => true, 'data' => 'Email verified'];

            case 'send_notification':
                $message = $parameters['message'] ?? 'System notification from admin';
                $subject = $parameters['subject'] ?? 'System Notification';

                try {
                    Mail::to($user->email)->send(new AdminUserNotification($user, $subject, $message));
                    return ['success' => true, 'data' => 'Notification sent'];
                } catch (\Exception $e) {
                    return ['success' => false, 'reason' => 'Failed to send notification: ' . $e->getMessage()];
                }

            case 'export':
                // This would be handled differently in a real implementation
                return ['success' => true, 'data' => 'User data prepared for export'];

            default:
                return ['success' => false, 'reason' => 'Unknown action'];
        }
    }

    /**
     * Log user changes for audit
     */
    private function logUserChanges($user, $oldData, $newData): void
    {
        $changes = [];

        foreach ($newData as $field => $newValue) {
            $oldValue = $oldData[$field] ?? null;
            if ($oldValue !== $newValue) {
                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue
                ];
            }
        }

        if (!empty($changes)) {
            $this->logAdminAction('user_updated', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'changes' => $changes,
                'admin_id' => auth()->id()
            ]);
        }
    }

    /**
     * Log admin actions for audit trail
     */
    private function logAdminAction($action, $data): void
    {
        Log::channel('admin')->info("Admin Action: {$action}", array_merge($data, [
            'timestamp' => now(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent()
        ]));
    }

    /**
     * Send welcome email to new user
     */
    private function sendWelcomeEmail($user, $forcePasswordReset = false): void
    {
        try {
            Mail::to($user->identifier)->send(new AdminUserNotification(
                $user,
                'Welcome to the Platform',
                'Your account has been created by an administrator.',
                $forcePasswordReset
            ));
        } catch (\Exception $e) {
            Log::error('Failed to send welcome email', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Send notification when user is added to tenant
     */
    private function sendTenantAddedNotification($user, $tenant, $role): void
    {
        try {
            Mail::to($user->email)->send(new AdminUserNotification(
                $user,
                'Added to Organization',
                "You have been added to '{$tenant->name}' with the role of '{$role->name}'."
            ));
        } catch (\Exception $e) {
            Log::error('Failed to send tenant addition notification', [
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get user activity timeline
     */
    public function getActivityTimeline(int $id): JsonResponse
    {
        try {
            $user = User::findOrFail($id);

            $activities = [];

            // Registration
            $activities[] = [
                'type' => 'registration',
                'title' => 'User Registered',
                'description' => 'User account was created',
                'timestamp' => $user->created_at,
                'data' => null
            ];

            // Email verification
            if ($user->email_verified_at) {
                $activities[] = [
                    'type' => 'email_verification',
                    'title' => 'Email Verified',
                    'description' => 'User verified their email address',
                    'timestamp' => $user->email_verified_at,
                    'data' => null
                ];
            }

            // Tenant joins
            foreach ($user->tenants as $tenantUser) {
                $activities[] = [
                    'type' => 'tenant_join',
                    'title' => 'Joined Organization',
                    'description' => "Joined '{$tenantUser->tenant->name}' as {$tenantUser->role->name}",
                    'timestamp' => $tenantUser->created_at,
                    'data' => [
                        'tenant_id' => $tenantUser->tenant->id,
                        'tenant_name' => $tenantUser->tenant->name,
                        'role' => $tenantUser->role->name
                    ]
                ];
            }

            // Recent bookings
            $recentBookings = $user->bookings()
                ->with(['service', 'staff', 'tenant', 'status'])
                ->latest('created_at')
                ->limit(10)
                ->get();

            foreach ($recentBookings as $booking) {
                $activities[] = [
                    'type' => 'booking',
                    'title' => 'Booking Created',
                    'description' => "Booked '{$booking->service->name}' with {$booking->staff->name}",
                    'timestamp' => $booking->created_at,
                    'data' => [
                        'booking_id' => $booking->id,
                        'service_name' => $booking->service->name,
                        'staff_name' => $booking->staff->name,
                        'tenant_name' => $booking->tenant->name,
                        'start_time' => $booking->start_time,
                        'status' => $booking->status->name
                    ]
                ];
            }

            // Sort activities by timestamp (newest first)
            usort($activities, function ($a, $b) {
                return $b['timestamp'] <=> $a['timestamp'];
            });

            return response()->json([
                'message' => 'User activity timeline retrieved successfully',
                'data' => $activities,
                'meta' => [
                    'total_activities' => count($activities),
                    'date_range' => [
                        'from' => $user->created_at,
                        'to' => now()
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve user activity timeline: ' . $e->getMessage(),
                'code' => 'ACTIVITY_TIMELINE_ERROR'
            ], 500);
        }
    }

    /**
     * Reset user password (admin action)
     */
    public function resetPassword(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'new_password' => 'required|string|min:8|confirmed',
                'new_password_confirmation' => 'required|string',
                'force_change_on_login' => 'boolean',
                'send_notification' => 'boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::findOrFail($id);

            // Update password
            $user->update([
                'password' => Hash::make($request->new_password),
                'password_changed_at' => now(),
                'force_password_change' => $request->boolean('force_change_on_login', false)
            ]);

            // Send notification if requested
            if ($request->boolean('send_notification', true)) {
                Mail::to($user->email)->send(new AdminUserNotification(
                    $user,
                    'Password Reset',
                    'Your password has been reset by an administrator. Please log in with your new password.',
                    $request->boolean('force_change_on_login', false)
                ));
            }

            // Log admin action
            $this->logAdminAction('password_reset', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'force_change_on_login' => $request->boolean('force_change_on_login', false),
                'notification_sent' => $request->boolean('send_notification', true),
                'admin_id' => auth()->id()
            ]);

            return response()->json([
                'message' => 'User password reset successfully',
                'data' => [
                    'user_id' => $user->id,
                    'force_change_on_login' => $request->boolean('force_change_on_login', false),
                    'notification_sent' => $request->boolean('send_notification', true),
                    'reset_at' => now()
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to reset user password: ' . $e->getMessage(),
                'code' => 'PASSWORD_RESET_ERROR'
            ], 500);
        }
    }

    /**
     * Export users data
     */
    public function export(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'format' => 'string|in:csv,json,xlsx',
                'filters' => 'array',
                'fields' => 'array',
                'include_sensitive' => 'boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // This would typically generate a file and return a download link
            // For this example, we'll return a summary of what would be exported

            $query = User::query();

            // Apply any filters from the request
            if ($request->has('filters')) {
                $this->applyFilters($query, new Request($request->filters));
            }

            $users = $query->with(['tenants.tenant', 'tenants.role'])->get();

            $exportData = $users->map(function ($user) use ($request) {
                $data = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'is_active' => $user->is_active,
                    'email_verified_at' => $user->email_verified_at,
                    'created_at' => $user->created_at,
                    'tenant_count' => $user->tenants->count(),
                    'booking_count' => $user->bookings()->count(),
                ];

                // Include sensitive data only if requested and authorized
                if ($request->boolean('include_sensitive', false)) {
                    $data['date_of_birth'] = $user->date_of_birth;
                    $data['gender'] = $user->gender;
                    $data['last_login_at'] = $user->last_login_at;
                }

                return $data;
            });

            // Log export action
            $this->logAdminAction('users_exported', [
                'format' => $request->input('format', 'json'),
                'user_count' => $exportData->count(),
                'include_sensitive' => $request->boolean('include_sensitive', false),
                'admin_id' => auth()->id()
            ]);

            return response()->json([
                'message' => 'Users data exported successfully',
                'data' => [
                    'format' => $request->input('format', 'json'),
                    'records_count' => $exportData->count(),
                    'generated_at' => now(),
                    'download_expires_at' => now()->addHours(24),
                    // In a real implementation, this would be a download URL
                    'download_url' => 'https://example.com/downloads/users-export-' . time() . '.json',
                    'file_size' => strlen(json_encode($exportData)) . ' bytes'
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to export users data: ' . $e->getMessage(),
                'code' => 'EXPORT_ERROR'
            ], 500);
        }
    }
}

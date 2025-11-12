<?php

namespace App\Http\Controllers\V1\Admin\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use App\Models\V1\User\User;
use App\Models\V1\Role\Role;
use App\Services\TenantManager;
use App\Mail\TenantUserInvitation;
use App\Mail\TenantUserNotification;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Tenant\TenantUser;
use App\Models\V1\Customer\CustomerTenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UserManagementController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Check if user has required permissions and get tenant context
     */
    private function checkUserPermissions(): JsonResponse|array
    {
        $user = Auth::user();

        // Verify user is authenticated
        if (!$user) {
            return response()->json([
                'message' => 'User Not Authenticated',
                'code' => 'ACCESS_DENIED'
            ], 403);
        }

        // Check if user has one of the allowed role_ids (1, 2, 3)
        $allowedRoleIds = [1, 2, 3];
        if (!in_array($user->role_id, $allowedRoleIds)) {
            return response()->json([
                'message' => 'Insufficient permissions to access this resource',
                'code' => 'INSUFFICIENT_PERMISSIONS'
            ], 403);
        }

        $tenantId = null;
        $tenant = null;

        // Role-based tenant resolution
        switch ($user->role_id) {
            case 1: // Super Admin - can access any tenant, get from TenantManager
                try {
                    $tenantId = $this->tenantManager->getTenantId();
                    if ($tenantId) {
                        $tenant = Tenant::find($tenantId);
                    }
                } catch (\Exception $e) {
                    return response()->json([
                        'message' => 'Tenant context required for this operation',
                        'code' => 'TENANT_CONTEXT_REQUIRED'
                    ], 400);
                }
                break;

            case 2: // Owner - must own the tenant
                $tenant = Tenant::where('owner_id', $user->id)->first();
                if (!$tenant) {
                    return response()->json([
                        'message' => 'You do not own any tenant organization',
                        'code' => 'NO_OWNED_TENANT'
                    ], 403);
                }
                $tenantId = $tenant->id;
                break;

            case 3: // Admin/Manager - must be associated with tenant
                $tenantUser = TenantUser::where('user_id', $user->id)->first();
                if (!$tenantUser) {
                    return response()->json([
                        'message' => 'User not associated with any tenant organization',
                        'code' => 'NO_TENANT_ASSOCIATION'
                    ], 403);
                }
                $tenantId = $tenantUser->tenant_id;
                $tenant = Tenant::find($tenantId);
                if (!$tenant) {
                    return response()->json([
                        'message' => 'Associated tenant not found',
                        'code' => 'TENANT_NOT_FOUND'
                    ], 404);
                }
                break;
        }

        // Ensure we have a valid tenant context
        if (!$tenantId || !$tenant) {
            return response()->json([
                'message' => 'Valid tenant context required',
                'code' => 'INVALID_TENANT_CONTEXT'
            ], 400);
        }

        return [
            'success' => true,
            'user' => $user,
            'tenant_id' => $tenantId,
            'tenant' => $tenant
        ];
    }

    /**
     * Display a listing of users in current tenant
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $user = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];
            $tenant = $permissionResult['tenant'];

            // Query users with proper relationships - corrigir ambiguidade
            $query = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->with([
                'tenants' => function ($q) use ($tenantId) {
                    $q->where('tenants.id', $tenantId);
                },
                'staff' => function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId);
                },
                // Corrigir o relacionamento de customers
                'customerProfile.customerTenants' => function ($q) use ($tenantId) {
                    $q->byTenant($tenantId);
                }
            ]);

            // Apply filters
            $this->applyFilters($query, $request, $tenantId);

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            // Apply sorting
            $sortBy = $request->input('sort_by', 'name');
            $sortOrder = $request->input('sort_order', 'asc');

            // Handle special sorting for role
            if ($sortBy === 'role') {
                $query->leftJoin('tenant_user', function ($join) use ($tenantId) {
                    $join->on('users.id', '=', 'tenant_user.user_id')
                        ->where('tenant_user.tenant_id', $tenantId);
                })
                    ->leftJoin('roles', 'tenant_user.role_id', '=', 'roles.id')
                    ->orderBy('roles.name', $sortOrder)
                    ->select('users.*');
            } else {
                $query->orderBy($sortBy, $sortOrder);
            }

            // Get paginated results
            $perPage = $request->input('per_page', 15);
            $users = $query->paginate($perPage);

            // Transform users data and include role information
            $transformedUsers = $users->getCollection()->map(function ($user) use ($tenantId) {
                return $this->transformUserData($user, $tenantId);
            });

            // Get available roles for the response
            $availableRoles = Role::where('name', '!=', 'super_admin')->get(['id', 'name', 'name']);

            return response()->json([
                'message' => 'Users retrieved successfully',
                'data' => $transformedUsers,
                'meta' => [
                    'current_page' => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                    'per_page' => $users->perPage(),
                    'total' => $users->total(),
                ],
                'summary' => $this->getUsersSummary($tenantId),
                'permissions' => $this->getUserPermissions($user, $tenantId),
                'available_roles' => $availableRoles,
                'tenant_context' => [
                    'tenant_id' => $tenantId,
                    'tenant_name' => $tenant->name,
                    'user_role_id' => $user->role_id
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Tenant users retrieval failed', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'Failed to retrieve users: ' . $e->getMessage(),
                'code' => 'USERS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created user in current tenant
     */
    public function store(Request $request): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];
            $tenant = $permissionResult['tenant'];

            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'identifier' => 'required|string|max:255',
                'identifier_type' => 'required|in:email,phone',
                'phone' => 'nullable|string|max:20',
                'role_id' => 'required|exists:roles,id',
                'password' => 'nullable|string|min:8|confirmed',
                'password_confirmation' => 'nullable|string',
                'send_invitation' => 'boolean',
                'avatar_url' => 'nullable|url',
                'date_of_birth' => 'nullable|date|before:today',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'notes' => 'nullable|string|max:1000',
                'start_date' => 'nullable|date|after_or_equal:today',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Verify role exists and is not restricted
            $role = Role::findOrFail($request->role_id);
            if ($role->name === 'super_admin') {
                return response()->json([
                    'message' => 'Cannot assign super admin role from tenant context',
                    'code' => 'INVALID_ROLE'
                ], 422);
            }

            // Additional validation for identifier type
            if ($request->identifier_type === 'email' && !filter_var($request->identifier, FILTER_VALIDATE_EMAIL)) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => [
                        'identifier' => ['Invalid email format']
                    ]
                ], 422);
            }

            if ($request->identifier_type === 'phone' && !preg_match('/^\+?[1-9]\d{1,14}$/', $request->identifier)) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => [
                        'identifier' => ['Invalid phone number format']
                    ]
                ], 422);
            }

            // Check if user already exists with this identifier
            $existingUser = User::where('identifier', $request->identifier)
                ->where('identifier_type', $request->identifier_type)
                ->first();

            if ($existingUser) {
                // Check if already in this tenant
                if ($existingUser->tenants()->where('tenants.id', $tenantId)->exists()) {
                    return response()->json([
                        'message' => 'User already exists in this organization',
                        'code' => 'USER_ALREADY_EXISTS'
                    ], 422);
                }

                // Add existing user to tenant
                $existingUser->tenants()->attach($tenantId, [
                    'role_id' => $request->role_id,
                    'notes' => $request->notes,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);

                $user = $existingUser;
                $isNewUser = false;
            } else {
                // Create new user
                $userData = $validator->validated();
                unset($userData['role_id'], $userData['send_invitation'], $userData['notes'], $userData['start_date']);

                // Generate password if not provided
                if (empty($userData['password'])) {
                    $userData['password'] = 'temp_' . \Str::random(12);
                }

                $userData['password'] = Hash::make($userData['password']);

                $user = User::create($userData);

                // Attach user to current tenant with role
                $user->tenants()->attach($tenantId, [
                    'role_id' => $request->role_id,
                    'notes' => $request->notes,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);

                $isNewUser = true;
            }

            // Create staff or customer profile based on role
            $this->createUserProfile($user, $role, $tenantId, $request);

            // Send invitation if requested
            if ($request->boolean('send_invitation', true)) {
                $this->sendUserInvitation($user, $role, $tenantId, $isNewUser);
            }

            // Log action
            $this->logTenantAction('user_created', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'role_id' => $role->id,
                'role_name' => $role->name,
                'is_new_user' => $isNewUser,
                'invitation_sent' => $request->boolean('send_invitation', true)
            ], $tenantId);

            $user->load(['tenants' => function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)->with('role');
            }]);

            return response()->json([
                'message' => $isNewUser ? 'User created successfully' : 'User added to organization successfully',
                'data' => $this->transformUserData($user, $tenantId)
            ], 201);
        } catch (\Exception $e) {
            Log::error('Tenant user creation failed', [
                'user_id' => Auth::id(),
                'email' => $request->email,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'Failed to create user' . $e->getMessage(),
                'code' => 'USER_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified user
     */
    public function show(int $id): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->with([
                'tenants' => function ($q) use ($tenantId) {
                    $q->where('tenants.id', $tenantId);
                },
                'staff' => function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId)->with(['services', 'locations']);
                },
                // Corrigir o relacionamento com customers
                'customerProfile.customerTenants' => function ($q) use ($tenantId) {
                    $q->byTenant($tenantId);
                },
                'bookings' => function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId)
                        ->with(['service', 'staff', 'location', 'status'])
                        ->latest()
                        ->limit(10);
                }
            ])->findOrFail($id);

            // Get user analytics
            $analytics = $this->getUserAnalytics($user, $tenantId);

            $userData = $this->transformUserData($user, $tenantId, true);
            $userData['analytics'] = $analytics;

            return response()->json([
                'message' => 'User retrieved successfully',
                'data' => $userData
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'User not found',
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
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->findOrFail($id);

            $validator = Validator::make($request->all(), [
                'name' => 'string|max:255',
                'phone' => 'nullable|string|max:20',
                'avatar_url' => 'nullable|url',
                'date_of_birth' => 'nullable|date|before:today',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'is_active' => 'boolean',
                'notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $oldData = $user->toArray();
            $user->update($validator->validated());

            // Update notes in pivot table if provided
            if ($request->has('notes')) {
                $user->tenants()->updateExistingPivot($tenantId, [
                    'notes' => $request->notes,
                    'updated_at' => now()
                ]);
            }

            // Log changes
            $this->logUserChanges($user, $oldData, $validator->validated(), $tenantId);

            return response()->json([
                'message' => 'User updated successfully',
                'data' => $this->transformUserData($user->fresh(['tenants']), $tenantId)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update user',
                'code' => 'USER_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified user from tenant
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->findOrFail($id);

            // Prevent removing self
            if ($user->id === auth()->id()) {
                return response()->json([
                    'message' => 'Cannot remove yourself from the organization',
                    'code' => 'CANNOT_REMOVE_SELF'
                ], 422);
            }

            // Check for blocking factors
            $blockingFactors = $this->checkUserRemovalBlocking($user, $tenantId);

            if (!empty($blockingFactors)) {
                return response()->json([
                    'message' => 'Cannot remove user due to existing dependencies',
                    'code' => 'USER_REMOVAL_BLOCKED',
                    'blocking_factors' => $blockingFactors
                ], 422);
            }

            // Store user data for logging
            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRoleInTenant($tenantId)?->name
            ];

            // Remove user from tenant
            $user->tenants()->detach($tenantId);

            // Remove related profiles
            $user->staff()->where('tenant_id', $tenantId)->delete();

            // Corrigir remoção do customer profile
            if ($user->customerProfile) {
                $customer = $user->customerProfile;
                $customer->removeFromTenant($tenantId);
            }

            // Log action
            $this->logTenantAction('user_removed', [
                'removed_user' => $userData,
                'removed_by' => auth()->id()
            ], $tenantId);

            return response()->json([
                'message' => 'User removed from organization successfully',
                'removed_user' => $userData
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to remove user',
                'code' => 'USER_REMOVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Send invitation to user
     */
    public function sendInvite(int $id): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->findOrFail($id);

            $role = $user->getRoleInTenant($tenantId);

            if (!$role) {
                return response()->json([
                    'message' => 'User role not found in current tenant',
                    'code' => 'ROLE_NOT_FOUND'
                ], 404);
            }

            // Send invitation
            $this->sendUserInvitation($user, $role, $tenantId);

            // Log action
            $this->logTenantAction('invitation_sent', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'role_name' => $role->name,
                'sent_by' => auth()->id()
            ], $tenantId);

            return response()->json([
                'message' => 'Invitation sent successfully',
                'data' => [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'email' => $user->email,
                    'sent_at' => now(),
                    'expires_at' => now()->addDays(7)
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to send invitation',
                'code' => 'INVITATION_ERROR'
            ], 500);
        }
    }

    /**
     * Update user role in current tenant
     */
    public function updateRole(Request $request, int $id): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $validator = Validator::make($request->all(), [
                'role_id' => 'required|exists:roles,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->findOrFail($id);

            $oldRole = $user->getRoleInTenant($tenantId);
            $newRole = Role::findOrFail($request->role_id);

            // Prevent changing own role to lower privilege
            if ($user->id === auth()->id() && $this->isRoleDowngrade($oldRole, $newRole)) {
                return response()->json([
                    'message' => 'Cannot downgrade your own role',
                    'code' => 'CANNOT_DOWNGRADE_SELF'
                ], 422);
            }

            // Prevent assigning super admin role
            if ($newRole->name === 'super_admin') {
                return response()->json([
                    'message' => 'Cannot assign super admin role from tenant context',
                    'code' => 'INVALID_ROLE'
                ], 422);
            }

            // Update role in pivot table
            $user->tenants()->updateExistingPivot($tenantId, [
                'role_id' => $request->role_id,
                'updated_at' => now()
            ]);

            // Update user profile based on new role
            $this->updateUserProfile($user, $newRole, $tenantId);

            // Log action
            $this->logTenantAction('role_updated', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'old_role' => $oldRole?->name,
                'new_role' => $newRole->name,
                'updated_by' => auth()->id()
            ], $tenantId);

            return response()->json([
                'message' => 'User role updated successfully',
                'data' => [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'old_role' => [
                        'id' => $oldRole?->id,
                        'name' => $oldRole?->name,
                        'name' => $oldRole?->name
                    ],
                    'new_role' => [
                        'id' => $newRole->id,
                        'name' => $newRole->name,
                        'name' => $newRole->name
                    ],
                    'updated_at' => now()
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update user role',
                'code' => 'ROLE_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Activate user in current tenant
     */
    public function activate(int $id): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->findOrFail($id);

            if ($user->is_active) {
                return response()->json([
                    'message' => 'User is already active',
                    'code' => 'USER_ALREADY_ACTIVE'
                ], 422);
            }

            $user->update(['is_active' => true]);

            // Send activation notification
            $this->sendUserNotification($user, 'Account Activated', 'Your account has been activated and you can now access the platform.');

            // Log action
            $this->logTenantAction('user_activated', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'activated_by' => auth()->id()
            ], $tenantId);

            return response()->json([
                'message' => 'User activated successfully',
                'data' => $this->transformUserData($user->fresh(['tenants']), $tenantId)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to activate user',
                'code' => 'USER_ACTIVATION_ERROR'
            ], 500);
        }
    }

    /**
     * Deactivate user in current tenant
     */
    public function deactivate(int $id): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->findOrFail($id);

            // Prevent deactivating self
            if ($user->id === auth()->id()) {
                return response()->json([
                    'message' => 'Cannot deactivate yourself',
                    'code' => 'CANNOT_DEACTIVATE_SELF'
                ], 422);
            }

            if (!$user->is_active) {
                return response()->json([
                    'message' => 'User is already inactive',
                    'code' => 'USER_ALREADY_INACTIVE'
                ], 422);
            }

            $user->update(['is_active' => false]);

            // Send deactivation notification
            $this->sendUserNotification($user, 'Account Deactivated', 'Your account has been deactivated. Please contact support if you believe this is an error.');

            // Log action
            $this->logTenantAction('user_deactivated', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'deactivated_by' => auth()->id()
            ], $tenantId);

            return response()->json([
                'message' => 'User deactivated successfully',
                'data' => $this->transformUserData($user->fresh(['tenants']), $tenantId)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to deactivate user',
                'code' => 'USER_DEACTIVATION_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk invite users to current tenant
     */
    public function bulkInvite(Request $request): JsonResponse
    {
        try {
            // Check user permissions and get tenant context
            $permissionResult = $this->checkUserPermissions();
            if (!is_array($permissionResult)) {
                return $permissionResult;
            }

            $authUser = $permissionResult['user'];
            $tenantId = $permissionResult['tenant_id'];

            $validator = Validator::make($request->all(), [
                'invitations' => 'required|array|min:1|max:50',
                'invitations.*.name' => 'required|string|max:255',
                'invitations.*.email' => 'required|email',
                'invitations.*.role_id' => 'required|exists:roles,id',
                'invitations.*.phone' => 'nullable|string|max:20',
                'invitations.*.notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $results = [
                'successful' => [],
                'failed' => [],
                'duplicates' => [],
                'existing_users' => []
            ];

            DB::beginTransaction();

            try {
                foreach ($request->invitations as $index => $invitation) {
                    try {
                        // Check if role is valid
                        $role = Role::find($invitation['role_id']);
                        if (!$role || $role->name === 'super_admin') {
                            $results['failed'][] = [
                                'index' => $index,
                                'email' => $invitation['email'],
                                'reason' => 'Invalid role specified'
                            ];
                            continue;
                        }

                        // Check if user already exists
                        $existingUser = User::where('email', $invitation['email'])->first();

                        if ($existingUser && $existingUser->tenants()->where('tenants.id', $tenantId)->exists()) {
                            $results['duplicates'][] = [
                                'index' => $index,
                                'email' => $invitation['email'],
                                'reason' => 'User already exists in this organization'
                            ];
                            continue;
                        }

                        if ($existingUser) {
                            // Add existing user to tenant
                            $existingUser->tenants()->attach($tenantId, [
                                'role_id' => $invitation['role_id'],
                                'notes' => $invitation['notes'] ?? null,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]);

                            $user = $existingUser;
                            $isNewUser = false;
                        } else {
                            // Create new user
                            $user = User::create([
                                'name' => $invitation['name'],
                                'email' => $invitation['email'],
                                'phone' => $invitation['phone'] ?? null,
                                'password' => Hash::make('temp_' . \Str::random(12))
                            ]);

                            // Attach to tenant
                            $user->tenants()->attach($tenantId, [
                                'role_id' => $invitation['role_id'],
                                'notes' => $invitation['notes'] ?? null,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]);

                            $isNewUser = true;
                        }

                        // Create user profile
                        $this->createUserProfile($user, $role, $tenantId, new Request($invitation));

                        // Send invitation
                        $this->sendUserInvitation($user, $role, $tenantId, $isNewUser);

                        if ($isNewUser) {
                            $results['successful'][] = [
                                'index' => $index,
                                'user_id' => $user->id,
                                'email' => $user->email,
                                'name' => $user->name,
                                'role' => $role->name,
                                'type' => 'new_user'
                            ];
                        } else {
                            $results['existing_users'][] = [
                                'index' => $index,
                                'user_id' => $user->id,
                                'email' => $user->email,
                                'name' => $user->name,
                                'role' => $role->name,
                                'type' => 'existing_user_added'
                            ];
                        }
                    } catch (\Exception $e) {
                        $results['failed'][] = [
                            'index' => $index,
                            'email' => $invitation['email'],
                            'error' => $e->getMessage()
                        ];
                    }
                }

                DB::commit();

                // Log bulk action
                $this->logTenantAction('bulk_invite_completed', [
                    'total_invitations' => count($request->invitations),
                    'successful' => count($results['successful']),
                    'existing_users' => count($results['existing_users']),
                    'failed' => count($results['failed']),
                    'duplicates' => count($results['duplicates']),
                    'invited_by' => auth()->id()
                ], $tenantId);

                return response()->json([
                    'message' => 'Bulk invitation completed',
                    'data' => $results,
                    'summary' => [
                        'total_requested' => count($request->invitations),
                        'new_users_created' => count($results['successful']),
                        'existing_users_added' => count($results['existing_users']),
                        'failed' => count($results['failed']),
                        'duplicates' => count($results['duplicates']),
                        'total_success' => count($results['successful']) + count($results['existing_users'])
                    ]
                ]);
            } catch (\Exception $e) {
                DB::rollback();
                throw $e;
            }
        } catch (\Exception $e) {
            Log::error('Bulk invite failed', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'Failed to process bulk invitations',
                'code' => 'BULK_INVITE_ERROR'
            ], 500);
        }
    }

    // =========================================================================
    // PRIVATE HELPER METHODS
    // =========================================================================

    /**
     * Apply filters to user query
     */
    private function applyFilters($query, $request, $tenantId): void
    {
        // Role filter
        if ($request->has('role_id')) {
            $query->whereHas('tenants', function ($q) use ($tenantId, $request) {
                $q->where('tenants.id', $tenantId)
                    ->where('tenant_users.role_id', $request->role_id);
            });
        }

        if ($request->has('role_slug')) {
            $query->whereHas('tenants', function ($q) use ($request, $tenantId) {
                $q->where('tenants.id', $tenantId)
                    ->whereHas('roles', function ($roleQuery) use ($request) {
                        $roleQuery->where('name', $request->role_slug);
                    });
            });
        }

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

        // User type filter
        if ($request->has('user_type')) {
            switch ($request->user_type) {
                case 'staff':
                    $query->whereHas('staff', function ($q) use ($tenantId) {
                        $q->where('tenant_id', $tenantId);
                    });
                    break;
                case 'customer':
                    // Corrigir filtro de customers
                    $query->whereHas('customerProfile.customerTenants', function ($q) use ($tenantId) {
                        $q->byTenant($tenantId)->active();
                    });
                    break;
            }
        }

        // Date filters
        if ($request->has('joined_from')) {
            $query->whereHas('tenants', function ($q) use ($tenantId, $request) {
                $q->where('tenants.id', $tenantId)
                    ->where('tenant_users.created_at', '>=', $request->joined_from);
            });
        }

        if ($request->has('joined_to')) {
            $query->whereHas('tenants', function ($q) use ($tenantId, $request) {
                $q->where('tenants.id', $tenantId)
                    ->where('tenant_users.created_at', '<=', $request->joined_to);
            });
        }

        // Activity filter
        if ($request->has('last_login_from')) {
            $query->where('users.last_login_at', '>=', $request->last_login_from);
        }

        // Has bookings filter
        if ($request->has('has_bookings')) {
            if ($request->boolean('has_bookings')) {
                $query->whereHas('bookings', function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId);
                });
            } else {
                $query->whereDoesntHave('bookings', function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId);
                });
            }
        }
    }

    /**
     * Transform user data for API response - VERSÃO CORRIGIDA
     */
    private function transformUserData($user, $tenantId, $detailed = false): array
    {
        // Get tenant relationship with role
        $tenantUser = $user->tenants->where('id', $tenantId)->first();

        // Get role from tenant_users pivot table
        $role = null;
        if ($tenantUser && $tenantUser->pivot && $tenantUser->pivot->role_id) {
            $role = Role::find($tenantUser->pivot->role_id);
        }

        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'date_of_birth' => $user->date_of_birth,
            'gender' => $user->gender,
            'avatar_url' => $user->avatar_url,
            'is_active' => $user->is_active,
            'identifier_verified_at' => $user->identifier_verified_at,
            'last_login_at' => $user->last_login_at,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
            'role_id' => $tenantUser && $tenantUser->pivot ? $tenantUser->pivot->role_id : null,
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
                'name' => $role->name,
            ] : null,
            'tenant_relationship' => [
                'joined_at' => $tenantUser ? $tenantUser->pivot->created_at : null,
                'updated_at' => $tenantUser ? $tenantUser->pivot->updated_at : null,
                'notes' => $tenantUser && $tenantUser->pivot ? $tenantUser->pivot->notes : null,
            ],
        ];

        // Add profile information
        if ($user->staff) {
            $staff = $user->staff->where('tenant_id', $tenantId)->first();
            if ($staff) {
                $data['staff_profile'] = [
                    'id' => $staff->id,
                    'title' => $staff->title,
                    'bio' => $staff->bio,
                    'specialties' => $staff->specialties ?? [],
                    'is_bookable' => $staff->is_bookable,
                    'commission_rate' => $staff->commission_rate,
                    'service_count' => $staff->services ? $staff->services()->count() : 0,
                    'location_count' => $staff->locations ? $staff->locations()->count() : 0,
                ];
            }
        }

        // Corrigir o relacionamento de customer profile
        if ($user->customerProfile) {
            $customerProfile = $user->customerProfile;

            // Buscar o registro CustomerTenant específico
            $customerTenantRecord = $customerProfile->getCustomerTenantRecord($tenantId);

            if ($customerTenantRecord || $customerProfile->is_global) {
                $data['customer_profile'] = [
                    'id' => $customerProfile->id,
                    'first_name' => $customerProfile->first_name,
                    'last_name' => $customerProfile->last_name,
                    'full_name' => $customerProfile->full_name,
                    'customer_number' => $customerTenantRecord?->customer_number,
                    'status' => $customerTenantRecord?->status ?? 'active',
                    'notes' => $customerTenantRecord?->notes,
                    'joined_at' => $customerTenantRecord?->joined_at,
                    'is_global' => $customerProfile->is_global,
                    'total_bookings' => $user->bookings ? $user->bookings()->where('tenant_id', $tenantId)->count() : 0,
                    'total_spent' => $user->bookings ? $user->bookings()
                        ->where('tenant_id', $tenantId)
                        ->where('booking_status_id', 3)
                        ->sum('price') : 0,
                ];
            }
        }

        if ($detailed) {
            $data['recent_bookings'] = $user->bookings ? $user->bookings()
                ->where('tenant_id', $tenantId)
                ->with(['service', 'staff', 'status'])
                ->latest()
                ->take(5)
                ->get()
                ->map(function ($booking) {
                    return [
                        'id' => $booking->id,
                        'service_name' => $booking->service?->name,
                        'staff_name' => $booking->staff?->name,
                        'start_time' => $booking->start_time,
                        'status' => $booking->status?->name,
                        'price' => $booking->price,
                    ];
                }) : [];

            $data['permissions'] = $this->getUserPermissions($user, $tenantId);
        }

        return $data;
    }

    /**
     * Get user analytics for the tenant
     */
    private function getUserAnalytics($user, $tenantId): array
    {
        $bookingsQuery = $user->bookings()->where('tenant_id', $tenantId);

        return [
            'tenant_activity' => [
                'joined_at' => $user->tenants()->where('tenants.id', $tenantId)->first()?->pivot->created_at ?? null,
                'days_in_organization' => $user->tenants()->where('tenants.id', $tenantId)->first()?->pivot->created_at?->diffInDays(now()) ?? null,
                'last_activity' => $user->last_login_at,
            ],
            'booking_statistics' => [
                'total_bookings' => $bookingsQuery->count(),
                'completed_bookings' => $bookingsQuery->where('booking_status_id', 3)->count(),
                'cancelled_bookings' => $bookingsQuery->where('booking_status_id', 5)->count(),
                'upcoming_bookings' => $bookingsQuery->where('start_time', '>', now())->count(),
                'total_spent' => $bookingsQuery->where('booking_status_id', 3)->sum('price'),
                'average_booking_value' => $bookingsQuery->where('booking_status_id', 3)->avg('price') ?? 0,
                'first_booking' => $bookingsQuery->min('start_time'),
                'last_booking' => $bookingsQuery->max('start_time'),
            ],
            'engagement_metrics' => [
                'booking_frequency' => $this->calculateBookingFrequency($user, $tenantId),
                'favorite_services' => $this->getFavoriteServices($user, $tenantId),
                'preferred_staff' => $this->getPreferredStaff($user, $tenantId),
            ]
        ];
    }

    /**
     * Get users summary for current tenant
     */
    private function getUsersSummary($tenantId): array
    {
        return [
            'total_users' => User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->count(),
            'active_users' => User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->where('users.is_active', true)->count(),
            'verified_users' => User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId);
            })->whereNotNull('users.identifier_verified_at')->count(),
            'staff_members' => User::whereHas('staff', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->count(),
            // Corrigir contagem de customers
            'customers' => User::whereHas('customerProfile.customerTenants', function ($q) use ($tenantId) {
                $q->byTenant($tenantId)->active();
            })->count(),
            'roles_distribution' => $this->getRolesDistribution($tenantId),
            'recent_additions' => User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenants.id', $tenantId)
                    ->where('tenant_users.created_at', '>=', now()->subDays(7));
            })->count(),
        ];
    }

    /**
     * Get roles distribution for current tenant
     */
    private function getRolesDistribution($tenantId): array
    {
        $rolesCounts = DB::table('tenant_users as tu')
            ->join('roles', 'tu.role_id', '=', 'roles.id')
            ->where('tu.tenant_id', $tenantId)
            ->select('roles.name', DB::raw('COUNT(*) as count'))
            ->groupBy('roles.id', 'roles.name')
            ->pluck('count', 'name')
            ->toArray();

        return $rolesCounts;
    }

    /**
     * Get user permissions for current tenant
     */
    private function getUserPermissions($user, $tenantId): array
    {
        $role = $user->getRoleInTenant($tenantId);

        if (!$role) {
            return [];
        }

        return $role->permissions->pluck('name')->toArray();
    }

    /**
     * Check factors that would block user removal
     */
    private function checkUserRemovalBlocking($user, $tenantId): array
    {
        $blockingFactors = [];

        // Check for future bookings
        $futureBookings = $user->bookings()
            ->where('tenant_id', $tenantId)
            ->where('start_time', '>', now())
            ->where('booking_status_id', '!=', 5)
            ->count();

        if ($futureBookings > 0) {
            $blockingFactors[] = [
                'type' => 'future_bookings',
                'count' => $futureBookings,
                'message' => "User has {$futureBookings} future booking(s)"
            ];
        }

        // Check if user is staff with future assignments
        if ($user->staff && $user->staff->tenant_id === $tenantId) {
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

        // Check if user is the only admin
        $role = $user->getRoleInTenant($tenantId);
        if ($role && $role->name === 'admin') {
            $adminCount = DB::table('tenant_users as tu')
                ->join('roles', 'tu.role_id', '=', 'roles.id')
                ->where('tu.tenant_id', $tenantId)
                ->where('roles.name', 'admin')
                ->count();

            if ($adminCount <= 1) {
                $blockingFactors[] = [
                    'type' => 'sole_admin',
                    'message' => 'User is the only admin in this organization'
                ];
            }
        }

        return $blockingFactors;
    }

    /**
     * Create user profile based on role
     */
    private function createUserProfile($user, $role, $tenantId, $request): void
    {
        switch ($role->name) {
            case 'staff':
            case 'manager':
                if (!$user->staff()->where('tenant_id', $tenantId)->exists()) {
                    $user->staff()->create([
                        'tenant_id' => $tenantId,
                        'title' => $request->input('title', $role->name),
                        'bio' => $request->input('bio'),
                        'is_active' => true,
                        'is_bookable' => true,
                        'commission_rate' => $request->input('commission_rate', 0.6),
                    ]);
                }
                break;

            case 'customer':
                // Corrigir criação do customer profile
                if (!$user->customerProfile) {
                    $customer = \App\Models\V1\Customer\Customer::create([
                        'user_id' => $user->id,
                        'first_name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'date_of_birth' => $user->date_of_birth,
                        'gender' => $user->gender,
                        'is_global' => false,
                    ]);
                } else {
                    $customer = $user->customerProfile;
                }

                // Adicionar customer ao tenant usando o método do modelo
                if (!$customer->belongsToTenant($tenantId)) {
                    $customer->addToTenant($tenantId, [
                        'notes' => $request->input('notes'),
                    ]);
                }
                break;
        }
    }

    /**
     * Update user profile based on role change
     */
    private function updateUserProfile($user, $newRole, $tenantId): void
    {
        // Remove old profiles that don't match new role
        if (!in_array($newRole->name, ['staff', 'manager'])) {
            $user->staff()->where('tenant_id', $tenantId)->delete();
        }

        if ($newRole->name !== 'customer') {
            // Remover customer do tenant
            if ($user->customerProfile) {
                $customer = $user->customerProfile;
                $customer->removeFromTenant($tenantId);
            }
        }

        // Create new profile if needed
        $this->createUserProfile($user, $newRole, $tenantId, new Request());
    }

    /**
     * Check if role change is a downgrade
     */
    private function isRoleDowngrade($oldRole, $newRole): bool
    {
        if (!$oldRole || !$newRole) {
            return false;
        }

        $roleHierarchy = [
            'super_admin' => 100,
            'admin' => 90,
            'owner' => 80,
            'manager' => 70,
            'staff' => 60,
            'receptionist' => 50,
            'customer' => 10,
        ];

        $oldLevel = $roleHierarchy[$oldRole->name] ?? 0;
        $newLevel = $roleHierarchy[$newRole->name] ?? 0;

        return $newLevel < $oldLevel;
    }

    /**
     * Send user invitation email
     */
    private function sendUserInvitation($user, $role, $tenantId, $isNewUser = true): void
    {
        try {
            $tenant = Tenant::find($tenantId);

            Mail::to($user->email)->send(new TenantUserInvitation(
                $user,
                $tenant,
                $role,
                $isNewUser
            ));
        } catch (\Exception $e) {
            Log::error('Failed to send user invitation', [
                'user_id' => $user->id,
                'tenant_id' => $tenantId,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Send user notification email
     */
    private function sendUserNotification($user, $subject, $message): void
    {
        try {
            $tenant = Tenant::find($this->getCurrentTenantId());

            Mail::to($user->email)->send(new TenantUserNotification(
                $user,
                $tenant,
                $subject,
                $message
            ));
        } catch (\Exception $e) {
            Log::error('Failed to send user notification', [
                'user_id' => $user->id,
                'subject' => $subject,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get current tenant ID based on user role
     */
    protected function getCurrentTenantId($requestedTenantId = null): ?int
    {
        if ($requestedTenantId) {
            return $requestedTenantId;
        }

        $permissionResult = $this->checkUserPermissions();
        if (is_array($permissionResult)) {
            return $permissionResult['tenant_id'];
        }
        return null;
    }

    /**
     * Log user changes for audit
     */
    private function logUserChanges($user, $oldData, $newData, $tenantId): void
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
            $this->logTenantAction('user_updated', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'changes' => $changes,
            ], $tenantId);
        }
    }

    /**
     * Log tenant-specific actions
     */
    private function logTenantAction($action, $data, $tenantId): void
    {
        Log::channel('tenant')->info("Tenant Action: {$action}", array_merge($data, [
            'tenant_id' => $tenantId,
            'performed_by' => auth()->id(),
            'timestamp' => now(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent()
        ]));
    }

    /**
     * Calculate booking frequency for user
     */
    private function calculateBookingFrequency($user, $tenantId): string
    {
        $bookings = $user->bookings()
            ->where('tenant_id', $tenantId)
            ->where('booking_status_id', 3)
            ->count();

        if ($bookings === 0) {
            return 'none';
        }

        $firstBooking = $user->bookings()
            ->where('tenant_id', $tenantId)
            ->min('start_time');

        if (!$firstBooking) {
            return 'unknown';
        }

        $daysSinceFirstBooking = Carbon::parse($firstBooking)->diffInDays(now());

        if ($daysSinceFirstBooking === 0) {
            return 'new';
        }

        $averageDaysBetween = $daysSinceFirstBooking / $bookings;

        if ($averageDaysBetween <= 30) {
            return 'high';
        } elseif ($averageDaysBetween <= 90) {
            return 'medium';
        } else {
            return 'low';
        }
    }

    /**
     * Get user's favorite services
     */
    private function getFavoriteServices($user, $tenantId): array
    {
        return $user->bookings()
            ->where('tenant_id', $tenantId)
            ->where('booking_status_id', 3)
            ->with('service:id,name')
            ->get()
            ->groupBy('service.name')
            ->map(function ($bookings) {
                return [
                    'count' => $bookings->count(),
                    'total_spent' => $bookings->sum('price')
                ];
            })
            ->sortByDesc('count')
            ->take(3)
            ->toArray();
    }

    /**
     * Get user's preferred staff members
     */
    private function getPreferredStaff($user, $tenantId): array
    {
        return $user->bookings()
            ->where('tenant_id', $tenantId)
            ->where('booking_status_id', 3)
            ->with('staff:id,name')
            ->get()
            ->groupBy('staff.name')
            ->map(function ($bookings) {
                return [
                    'count' => $bookings->count(),
                    'total_spent' => $bookings->sum('price')
                ];
            })
            ->sortByDesc('count')
            ->take(3)
            ->toArray();
    }
}

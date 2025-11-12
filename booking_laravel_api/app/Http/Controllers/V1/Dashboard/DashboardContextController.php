<?php

namespace App\Http\Controllers\V1\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\V1\Role\Role;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Tenant\TenantUser;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DashboardContextController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }


    /**
     * Get complete dashboard context with enhanced debugging
     */
    public function getContext(Request $request)
    {
        try {
            // Check authentication
            $user = Auth::user();
            if (!$user) {
                return response()->json([
                    'message' => 'User not authenticated',
                    'debug' => [
                        'guard' => Auth::getDefaultDriver(),
                        'token_present' => $request->hasHeader('Authorization')
                    ]
                ], 404);
            }
            // Load user with relationships
            $userWithRelations = $user->load(['roles', 'permissions']);

            // Determine user role
            $userRole = $this->getUserPrimaryRole($user);

            if (!$userRole) {
                return response()->json([
                    'message' => 'Could not determine user role',
                    'debug' => [
                        'user_role_id' => $user->role_id,
                        'role_exists' => Role::where('id', $user->role_id)->exists()
                    ]
                ], 422);
            }
            // Get tenant context based on role
            $currentTenant = null;
            $tenantLookupResult = $this->getTenantContextByRole($user, $userRole);

            if ($tenantLookupResult['error']) {
                return response()->json($tenantLookupResult['response'], $tenantLookupResult['status']);
            }

            $currentTenant = $tenantLookupResult['tenant'];

            // Get user permissions
            $permissions = $this->getUserPermissions($userWithRelations, $currentTenant);


            // Get navigation context
            $navigationContext = $this->getNavigationContext($userRole, $currentTenant);

            $contextData = [
                'user' => $this->formatUser($userWithRelations, $userRole),
                'tenant' => $currentTenant ? $this->formatTenant($currentTenant) : null,
                'permissions' => $permissions,
                'navigation' => $navigationContext,
                'dashboard_route' => $this->getDashboardRoute($userRole),
                'requires_tenant_selection' => false
            ];


            return response()->json([
                'message' => 'Dashboard context retrieved successfully',
                'data' => $contextData
            ]);
        } catch (\Exception $e) {

            return response()->json([
                'message' => 'Failed to load dashboard context',
                'error' => $e->getMessage(),
                'debug' => [
                    'file' => basename($e->getFile()),
                    'line' => $e->getLine()
                ]
            ], 500);
        }
    }

    /**
     * Enhanced tenant context lookup by role
     */
    private function getTenantContextByRole($user, $userRole): array
    {
        $currentTenant = null;

        switch ($userRole) {
            case 'superadmin':
                return ['tenant' => null, 'error' => false];

            case 'customer':
                return ['tenant' => null, 'error' => false];

            case 'owner':
                $currentTenant = Tenant::where('owner_id', $user->id)->first();
                if (!$currentTenant) {
                    // Check if user owns multiple tenants
                    $allOwnedTenants = Tenant::where('owner_id', $user->id)->get();
                    return [
                        'error' => true,
                        'status' => 422,
                        'response' => [
                            'message' => 'Tenant context required but not found for owner',
                            'error' => 'TENANT_CONTEXT_MISSING',
                            'debug' => [
                                'user_id' => $user->id,
                                'owned_tenants_count' => $allOwnedTenants->count(),
                                'lookup_method' => 'owner_id'
                            ],
                            'data' => [
                                'user' => $this->formatUser($user, $userRole),
                                'tenant' => null,
                                'permissions' => [],
                                'requires_tenant_selection' => true
                            ]
                        ]
                    ];
                }
                break;

            default: // admin, professional, staff
                $tenantUser = TenantUser::where('user_id', $user->id)
                    ->where('role_id', $user->role_id)
                    ->first();

                if ($tenantUser) {
                    $currentTenant = Tenant::where('id', $tenantUser->tenant_id)->first();
                } else {
                    // Alternative lookup methods
                    $alternativeLookup = $this->tryAlternativeTenantLookup($user, $userRole);
                    $currentTenant = $alternativeLookup['tenant'];
                }

                if (!$currentTenant && in_array($userRole, ['admin', 'professional'])) {
                    // Detailed debugging for failed lookup
                    $debugInfo = [
                        'user_id' => $user->id,
                        'role' => $userRole,
                        'role_id' => $user->role_id,
                        'tenant_users_count' => TenantUser::where('user_id', $user->id)->count(),
                        'all_tenant_users' => TenantUser::where('user_id', $user->id)->get()->toArray()
                    ];

                    return [
                        'error' => true,
                        'status' => 422,
                        'response' => [
                            'message' => 'Tenant context required but not found',
                            'error' => 'TENANT_CONTEXT_MISSING',
                            'debug' => $debugInfo,
                            'data' => [
                                'user' => $this->formatUser($user, $userRole),
                                'tenant' => null,
                                'permissions' => [],
                                'requires_tenant_selection' => true
                            ]
                        ]
                    ];
                }
                break;
        }

        return ['tenant' => $currentTenant, 'error' => false];
    }

    /**
     * Try alternative tenant lookup methods
     */
    private function tryAlternativeTenantLookup($user, $userRole): array
    {
        // Method 1: Look for any tenant association regardless of role
        $anyTenantUser = TenantUser::where('user_id', $user->id)->first();
        if ($anyTenantUser) {
            $tenant = Tenant::find($anyTenantUser->tenant_id);
            if ($tenant) {
                return ['tenant' => $tenant, 'method' => 'any_role_association'];
            }
        }

        // Method 2: For professionals, look in staff table
        if ($userRole === 'professional') {
            $staff = DB::table('staff')->where('user_id', $user->id)->first();
            if ($staff) {
                $tenant = Tenant::find($staff->tenant_id);
                if ($tenant) {
                    return ['tenant' => $tenant, 'method' => 'staff_table'];
                }
            }
        }

        // Method 3: Check if user is somehow associated through other means
        // Add your custom logic here based on your database structure

        return ['tenant' => null, 'method' => 'none'];
    }

    /**
     * Enhanced user role lookup
     */
    private function getUserPrimaryRole($user): ?string
    {
        try {
            $role = Role::find($user->role_id);
            return $role?->name;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Format user data for frontend
     */
    private function formatUser($user, $roleName = null): array
    {
        if (!$roleName) {
            $roleName = $this->getUserPrimaryRole($user);
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'identifier' => $user->identifier ?? $user->email,
            'email' => $user->email ?? $user->identifier,
            'phone' => $user->phone,
            'avatar' => $user->avatar_url,
            'gender' => $user->gender,
            'is_active' => $user->is_active,
            'role' => [
                'id' => $user->role_id,
                'name' => $roleName,
                'guard_name' => 'api'
            ],
            'roles' => $user->roles->map(function ($role) {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'guard_name' => $role->guard_name
                ];
            }),
            'created_at' => $user->created_at,
            'last_login_at' => $user->last_login_at ?? null,
        ];
    }

    /**
     * Format tenant data for frontend
     */
    private function formatTenant($tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'domain' => $tenant->domain,
            'business_type' => $tenant->business_type,
            'is_active' => $tenant->is_active,
            'subscription_status' => $tenant->hasActiveSubscription() ? 'active' : 'trial',
            'trial_days_remaining' => $tenant->isOnTrial() ? $tenant->trial_ends_at?->diffInDays(now()) : null,
            'trial_ends_at' => $tenant->trial_ends_at,
            'subscription_ends_at' => $tenant->subscription_ends_at,
            'settings' => $tenant->settings ?? new \stdClass(),
        ];
    }

    /**
     * Get user permissions (combine role permissions + direct permissions)
     */
    private function getUserPermissions($user, $tenant = null): array
    {
        $permissions = [];

        // Get role-based permissions
        foreach ($user->roles as $role) {
            $rolePermissions = $role->permissions->pluck('name')->toArray();
            $permissions = array_merge($permissions, $rolePermissions);
        }

        // Get direct user permissions
        $directPermissions = $user->permissions->pluck('name')->toArray();
        $permissions = array_merge($permissions, $directPermissions);

        // Add tenant-specific permissions if applicable
        if ($tenant) {
            $tenantPermissions = $this->getTenantSpecificPermissions($user, $tenant);
            $permissions = array_merge($permissions, $tenantPermissions);
        }

        return array_unique($permissions);
    }

    /**
     * Get tenant-specific permissions
     */
    private function getTenantSpecificPermissions($user, $tenant): array
    {
        // Check pivot table for tenant-specific roles/permissions
        $tenantUser = DB::table('tenant_users')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        if (!$tenantUser) {
            return [];
        }

        // You can extend this based on your tenant_users pivot table structure
        // For example, if you have tenant-specific roles or permissions
        return [];
    }

    /**
     * Get navigation context based on user role
     */
    private function getNavigationContext($userRole, $tenant): array
    {
        $baseNavigation = [
            'dashboard_title' => $this->getDashboardTitle($userRole),
            'show_tenant_selector' => !in_array($userRole, ['superadmin']),
            'show_admin_menu' => in_array($userRole, ['superadmin']),
            'show_tenant_menu' => in_array($userRole, ['owner', 'admin']),
            'show_staff_menu' => in_array($userRole, ['professional']),
            'show_customer_menu' => in_array($userRole, ['customer']),
        ];

        if ($tenant) {
            $baseNavigation['tenant_name'] = $tenant->name;
            $baseNavigation['business_type'] = $tenant->business_type;
        }

        return $baseNavigation;
    }

    /**
     * Get dashboard title based on role
     */
    private function getDashboardTitle($userRole): string
    {
        return match ($userRole) {
            'superadmin' => 'System Administration',
            'owner' => 'Business Overview',
            'admin' => 'Management Dashboard',
            'professional' => 'Staff Dashboard',
            'customer' => 'My Account',
            default => 'Dashboard'
        };
    }

    /**
     * Get appropriate dashboard route for user role
     */
    private function getDashboardRoute($userRole): string
    {
        return match ($userRole) {
            'superadmin' => '/dashboard/superadmin',
            'owner', 'admin' => '/dashboard/tenant',
            'professional' => '/dashboard/staff',
            'customer' => '/dashboard/customer',
            default => '/dashboard'
        };
    }

    /**
     * Get notifications for current user context
     */
    public function getNotifications(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $userRole = $this->getUserPrimaryRole($user);
            $notifications = [];

            switch ($userRole) {
                case 'superadmin':
                    $notifications = $this->getSuperAdminNotifications();
                    break;
                case 'owner':
                case 'admin':
                    $notifications = $this->getTenantNotifications();
                    break;
                case 'professional':
                    $notifications = $this->getStaffNotifications($user);
                    break;
                case 'customer':
                    $notifications = $this->getCustomerNotifications($user);
                    break;
            }

            return response()->json([
                'data' => $notifications
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to load notifications',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Subscribe to real-time updates
     */
    public function subscribe(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $userRole = $this->getUserPrimaryRole($user);
            $tenant = $this->tenantManager->getTenant();

            $channels = [];

            switch ($userRole) {
                case 'superadmin':
                    $channels[] = 'system.dashboard';
                    $channels[] = 'system.alerts';
                    break;
                case 'owner':
                case 'admin':
                    if ($tenant) {
                        $channels[] = "tenant.{$tenant->id}.dashboard";
                        $channels[] = "tenant.{$tenant->id}.bookings";
                    }
                    break;
                case 'professional':
                    if ($tenant) {
                        $staff = $user->staff()->where('tenant_id', $tenant->id)->first();
                        if ($staff) {
                            $channels[] = "tenant.{$tenant->id}.staff.{$staff->id}";
                        }
                    }
                    break;
                case 'customer':
                    $channels[] = "user.{$user->id}.bookings";
                    break;
            }

            return response()->json([
                'data' => [
                    'channels' => $channels,
                    'user_id' => $user->id,
                    'tenant_id' => $tenant?->id
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to subscribe to updates',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // Helper methods for notifications
    private function getSuperAdminNotifications(): array
    {
        // System-wide notifications for super admin
        return [
            // Implementation depends on your notification system
        ];
    }

    private function getTenantNotifications(): array
    {
        // Tenant-specific notifications
        return [
            // Implementation depends on your notification system
        ];
    }

    private function getStaffNotifications($user): array
    {
        // Staff-specific notifications
        return [
            // Implementation depends on your notification system
        ];
    }

    private function getCustomerNotifications($user): array
    {
        // Customer-specific notifications
        return [
            // Implementation depends on your notification system
        ];
    }
}

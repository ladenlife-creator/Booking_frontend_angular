<?php
namespace App\Http\Controllers\V1\Admin\Central;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\User\User;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AdminTenantController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of all tenants
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Tenant::with(['owner'])
                ->withCount(['users', 'bookings', 'locations', 'services']);

            // Apply filters
            if ($request->has('business_type')) {
                $query->where('business_type', $request->business_type);
            }

            if ($request->has('status')) {
                switch ($request->status) {
                    case 'active':
                        $query->where('is_active', true);
                        break;
                    case 'inactive':
                        $query->where('is_active', false);
                        break;
                    case 'trial':
                        $query->whereNotNull('trial_ends_at')
                              ->where('trial_ends_at', '>', now());
                        break;
                    case 'expired':
                        $query->whereNotNull('subscription_ends_at')
                              ->where('subscription_ends_at', '<', now());
                        break;
                }
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('domain', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }

            // Date filters
            if ($request->has('created_from')) {
                $query->where('created_at', '>=', $request->created_from);
            }

            if ($request->has('created_to')) {
                $query->where('created_at', '<=', $request->created_to);
            }

            // Sorting
            $sortBy = $request->input('sort_by', 'created_at');
            $sortOrder = $request->input('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            $tenants = $query->paginate($request->input('per_page', 15));

            // Add computed fields
            $transformedTenants = $tenants->getCollection()->map(function($tenant) {
                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'domain' => $tenant->domain,
                    'business_type' => $tenant->business_type,
                    'email' => $tenant->email,
                    'phone' => $tenant->phone,
                    'website' => $tenant->website,
                    'description' => $tenant->description,
                    'is_active' => $tenant->is_active,
                    'logo_url' => $tenant->logo_url,
                    'settings' => $tenant->settings,
                    'trial_ends_at' => $tenant->trial_ends_at,
                    'subscription_ends_at' => $tenant->subscription_ends_at,
                    'owner_id' => $tenant->owner_id,
                    'owner' => $tenant->owner ? [
                        'id' => $tenant->owner->id,
                        'name' => $tenant->owner->name,
                        'email' => $tenant->owner->identifier ?? $tenant->owner->email ?? null,
                    ] : null,
                    'created_at' => $tenant->created_at,
                    'updated_at' => $tenant->updated_at,
                    'counts' => [
                        'users' => $tenant->users_count,
                        'bookings' => $tenant->bookings_count,
                        'locations' => $tenant->locations_count,
                        'services' => $tenant->services_count,
                    ],
                    'status' => $this->getTenantStatus($tenant),
                    'days_since_created' => $tenant->created_at->diffInDays(now()),
                ];
            });

            return response()->json([
                'message' => 'Tenants retrieved successfully',
                'data' => $transformedTenants,
                'meta' => [
                    'current_page' => $tenants->currentPage(),
                    'last_page' => $tenants->lastPage(),
                    'per_page' => $tenants->perPage(),
                    'total' => $tenants->total(),
                ],
                'summary' => $this->getTenantsSummary()
            ]);

        } catch (\Exception $e) {
            Log::error('Admin tenants retrieval failed', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'Failed to retrieve tenants: ' . $e->getMessage(),
                'code' => 'TENANTS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created tenant
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'domain' => 'required|string|max:255|unique:tenants,domain|regex:/^[a-z0-9-]+$/',
                'business_type' => 'required|in:salon,office,clinic,restaurant,fitness,other',
                'email' => 'required|email|unique:tenants,email',
                'phone' => 'nullable|string|max:20',
                'website' => 'nullable|url',
                'description' => 'nullable|string|max:1000',
                'logo_url' => 'nullable|url',
                'settings' => 'array',
                'trial_days' => 'integer|min:0|max:365',
                'is_active' => 'boolean',
                'owner_id' => 'required|exists:users,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $validator->validated();

            // Set trial end date if trial_days provided
            if (isset($data['trial_days']) && $data['trial_days'] > 0) {
                $data['trial_ends_at'] = now()->addDays($data['trial_days']);
                unset($data['trial_days']);
            }

            $tenant = Tenant::create($data);

            return response()->json([
                'message' => 'Tenant created successfully',
                'data' => $tenant
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create tenant: ' . $e->getMessage(),
                'code' => 'TENANT_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified tenant
     */
    public function show(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::with([
                'users.roles',
                'locations' => function($q) { $q->withCount('bookings'); },
                'services' => function($q) { $q->withCount('bookings'); },
                'staff' => function($q) { $q->withCount('bookings'); }
            ])->findOrFail($id);

            // Add additional computed data
            $tenantData = $tenant->toArray();
            $tenantData['status'] = $this->getTenantStatus($tenant);
            $tenantData['statistics'] = $this->tenantManager->getTenantStatsById($id);

            return response()->json([
                'message' => 'Tenant retrieved successfully',
                'data' => $tenantData
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Tenant not found: ' . $e->getMessage(),
                'code' => 'TENANT_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified tenant
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'name' => 'string|max:255',
                'domain' => 'string|max:255|unique:tenants,domain,' . $id . '|regex:/^[a-z0-9-]+$/',
                'business_type' => 'in:salon,office,clinic,restaurant,fitness,other',
                'email' => 'email|unique:tenants,email,' . $id,
                'phone' => 'nullable|string|max:20',
                'website' => 'nullable|url',
                'description' => 'nullable|string|max:1000',
                'logo_url' => 'nullable|url',
                'settings' => 'array',
                'trial_ends_at' => 'nullable|date|after:now',
                'subscription_ends_at' => 'nullable|date',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenant->update($validator->validated());

            return response()->json([
                'message' => 'Tenant updated successfully',
                'data' => $tenant->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update tenant: ' . $e->getMessage(),
                'code' => 'TENANT_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified tenant
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);

            // Check for active bookings
            $activeBookings = $tenant->bookings()
                ->where('start_time', '>', now())
                ->where('booking_status_id', '!=', 5)
                ->count();

            if ($activeBookings > 0) {
                return response()->json([
                    'message' => 'Cannot delete tenant with active bookings',
                    'code' => 'TENANT_HAS_ACTIVE_BOOKINGS',
                    'active_bookings_count' => $activeBookings
                ], 422);
            }

            $tenant->delete();

            return response()->json([
                'message' => 'Tenant deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete tenant: ' . $e->getMessage(),
                'code' => 'TENANT_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Activate tenant
     */
    public function activate(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);
            $tenant->update(['is_active' => true]);

            return response()->json([
                'message' => 'Tenant activated successfully',
                'data' => $tenant->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to activate tenant: ' . $e->getMessage(),
                'code' => 'TENANT_ACTIVATION_ERROR'
            ], 500);
        }
    }

    /**
     * Deactivate tenant
     */
    public function deactivate(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);
            $tenant->update(['is_active' => false]);

            return response()->json([
                'message' => 'Tenant deactivated successfully',
                'data' => $tenant->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to deactivate tenant: ' . $e->getMessage(),
                'code' => 'TENANT_DEACTIVATION_ERROR'
            ], 500);
        }
    }

    /**
     * Get tenant statistics
     */
    public function getStats(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);
            $stats = $this->tenantManager->getTenantStatsById($id);

            // Additional admin-specific stats
            $additionalStats = [
                'monthly_revenue_trend' => $this->getMonthlyRevenueTrend($tenant),
                'user_activity' => $this->getUserActivity($tenant),
                'booking_trends' => $this->getBookingTrends($tenant),
                'service_performance' => $this->getServicePerformance($tenant),
                'capacity_utilization' => $this->getCapacityUtilization($tenant),
            ];

            return response()->json([
                'message' => 'Tenant statistics retrieved successfully',
                'data' => array_merge($stats, $additionalStats)
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve tenant statistics: ' . $e->getMessage(),
                'code' => 'TENANT_STATS_ERROR'
            ], 500);
        }
    }

    /**
     * Get tenant users
     */
    public function getUsers(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);

            $users = $tenant->users()
                ->with(['roles'])
                ->get()
                ->map(function($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'is_active' => $user->is_active,
                        'last_login_at' => $user->last_login_at,
                        'roles' => $user->roles->map(function($role) {
                            return [
                                'id' => $role->id,
                                'name' => $role->name,
                                'slug' => $role->slug
                            ];
                        }),
                        'joined_at' => $user->pivot->created_at
                    ];
                });

            return response()->json([
                'message' => 'Tenant users retrieved successfully',
                'data' => $users,
                'meta' => [
                    'total_users' => $users->count(),
                    'roles_distribution' => $users->pluck('roles.*.slug')->flatten()->countBy()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve tenant users: ' . $e->getMessage(),
                'code' => 'TENANT_USERS_ERROR'
            ], 500);
        }
    }

    /**
     * Add user to tenant
     */
    public function addUser(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_id' => 'required|exists:users,id',
                'role_id' => 'required|exists:roles,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenant = Tenant::findOrFail($id);
            $user = User::findOrFail($request->user_id);

            // Check if user is already in tenant
            if ($user->tenants()->where('tenant_id', $id)->exists()) {
                return response()->json([
                    'message' => 'User is already associated with this tenant',
                    'code' => 'USER_ALREADY_IN_TENANT'
                ], 422);
            }

            $user->tenants()->attach($id, [
                'role_id' => $request->role_id,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            return response()->json([
                'message' => 'User added to tenant successfully',
                'data' => [
                    'user_id' => $user->id,
                    'tenant_id' => $id,
                    'role_id' => $request->role_id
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
    public function removeUser(int $tenantId, int $userId): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($tenantId);
            $user = User::findOrFail($userId);

            if (!$user->tenants()->where('tenant_id', $tenantId)->exists()) {
                return response()->json([
                    'message' => 'User is not associated with this tenant',
                    'code' => 'USER_NOT_IN_TENANT'
                ], 404);
            }

            $user->tenants()->detach($tenantId);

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
     * Suspend tenant
     */
    public function suspend(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);

            $settings = $tenant->settings ?? [];
            $settings['suspended'] = true;
            $settings['suspended_at'] = now();
            $settings['suspended_reason'] = request('reason', 'Administrative action');

            $tenant->update([
                'is_active' => false,
                'settings' => $settings
            ]);

            return response()->json([
                'message' => 'Tenant suspended successfully',
                'data' => $tenant->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to suspend tenant: ' . $e->getMessage(),
                'code' => 'TENANT_SUSPENSION_ERROR'
            ], 500);
        }
    }

    /**
     * Unsuspend tenant
     */
    public function unsuspend(int $id): JsonResponse
    {
        try {
            $tenant = Tenant::findOrFail($id);

            $settings = $tenant->settings ?? [];
            unset($settings['suspended'], $settings['suspended_at'], $settings['suspended_reason']);

            $tenant->update([
                'is_active' => true,
                'settings' => $settings
            ]);

            return response()->json([
                'message' => 'Tenant unsuspended successfully',
                'data' => $tenant->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to unsuspend tenant: ' . $e->getMessage(),
                'code' => 'TENANT_UNSUSPENSION_ERROR'
            ], 500);
        }
    }

    // Helper methods
    private function getTenantStatus($tenant): string
    {
        if (isset($tenant->settings['suspended']) && $tenant->settings['suspended']) {
            return 'suspended';
        }

        if (!$tenant->is_active) {
            return 'inactive';
        }

        if ($tenant->trial_ends_at && $tenant->trial_ends_at > now()) {
            return 'trial';
        }

        if ($tenant->subscription_ends_at && $tenant->subscription_ends_at < now()) {
            return 'expired';
        }

        return 'active';
    }

    private function getTenantsSummary(): array
    {
        return Cache::remember('admin_tenants_summary', now()->addMinutes(10), function() {
            return [
                'total' => Tenant::count(),
                'active' => Tenant::where('is_active', true)->count(),
                'inactive' => Tenant::where('is_active', false)->count(),
                'on_trial' => Tenant::whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '>', now())->count(),
                'expired' => Tenant::whereNotNull('subscription_ends_at')
                    ->where('subscription_ends_at', '<', now())->count(),
                'by_business_type' => Tenant::selectRaw('business_type, COUNT(*) as count')
                    ->groupBy('business_type')
                    ->pluck('count', 'business_type'),
                'recent_signups' => Tenant::where('created_at', '>=', now()->subDays(7))->count(),
            ];
        });
    }

    private function getMonthlyRevenueTrend($tenant): array
    {
        return $tenant->bookings()
            ->selectRaw('YEAR(start_time) as year, MONTH(start_time) as month, SUM(price) as revenue')
            ->where('booking_status_id', 3) // Completed
            ->where('start_time', '>=', now()->subMonths(12))
            ->groupBy('year', 'month')
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get()
            ->toArray();
    }

    private function getUserActivity($tenant): array
    {
        return [
            'active_users_last_30_days' => $tenant->users()
                ->where('last_login_at', '>=', now()->subDays(30))
                ->count(),
            'new_users_last_30_days' => $tenant->users()
                ->wherePivot('created_at', '>=', now()->subDays(30))
                ->count(),
        ];
    }

    private function getBookingTrends($tenant): array
    {
        return [
            'bookings_last_30_days' => $tenant->bookings()
                ->where('created_at', '>=', now()->subDays(30))
                ->count(),
            'completion_rate' => $tenant->bookings()->count() > 0
                ? ($tenant->bookings()->where('booking_status_id', 3)->count() / $tenant->bookings()->count()) * 100
                : 0,
            'cancellation_rate' => $tenant->bookings()->count() > 0
                ? ($tenant->bookings()->where('booking_status_id', 5)->count() / $tenant->bookings()->count()) * 100
                : 0,
        ];
    }

    private function getServicePerformance($tenant): array
    {
        return $tenant->services()
            ->withCount(['bookings' => function($q) {
                $q->where('booking_status_id', 3); // Completed
            }])
            ->orderBy('bookings_count', 'desc')
            ->limit(5)
            ->get(['id', 'name'])
            ->toArray();
    }

    private function getCapacityUtilization($tenant): float
    {
        // Simplified capacity calculation
        $totalSlots = $tenant->staff()->count() * 8 * 30; // Assuming 8 hours/day, 30 days
        $bookedSlots = $tenant->bookings()
            ->where('start_time', '>=', now()->subDays(30))
            ->where('booking_status_id', '!=', 5) // Not cancelled
            ->count();

        return $totalSlots > 0 ? ($bookedSlots / $totalSlots) * 100 : 0;
    }
}

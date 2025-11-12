<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\User\User;
use App\Services\TenantManager;

class UserController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Get current user profile
     */
    public function me(): JsonResponse
    {
        try {
            $user = Auth::user();
            $currentTenant = $this->tenantManager->getTenant();

            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_url' => $user->avatar_url,
                'date_of_birth' => $user->date_of_birth,
                'gender' => $user->gender,
                'email_verified_at' => $user->email_verified_at,
                'preferences' => $user->preferences ?? [],
                'last_login_at' => $user->last_login_at,
                'current_tenant' => $currentTenant ? [
                    'id' => $currentTenant->id,
                    'name' => $currentTenant->name,
                    'domain' => $currentTenant->domain,
                    'business_type' => $currentTenant->business_type,
                    'role' => $this->tenantManager->getUserRoleInCurrentTenant(),
                    'permissions' => $this->getUserPermissions($user, $currentTenant->id)
                ] : null,
                'tenants' => $this->getUserTenants($user)
            ];

            return response()->json([
                'message' => 'User profile retrieved successfully',
                'data' => $userData
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve user profile',
                'code' => 'PROFILE_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Update user profile
     */
    public function updateProfile(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            $validator = Validator::make($request->all(), [
                'name' => 'string|max:255',
                'phone' => 'nullable|string|max:20',
                'avatar_url' => 'nullable|url',
                'date_of_birth' => 'nullable|date|before:today',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'preferences' => 'array',
                'preferences.language' => 'string|max:10',
                'preferences.timezone' => 'string|max:50',
                'preferences.notifications' => 'array',
                'preferences.theme' => 'string|in:light,dark,auto'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user->update($validator->validated());

            return response()->json([
                'message' => 'Profile updated successfully',
                'data' => $user->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update profile',
                'code' => 'PROFILE_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Change user password
     */
    public function changePassword(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'current_password' => 'required|string',
                'new_password' => [
                    'required',
                    'string',
                    'min:8',
                    'confirmed',
                    'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/'
                ],
                'new_password_confirmation' => 'required|string'
            ], [
                'new_password.regex' => 'Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character.'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();

            // Verify current password
            if (!Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'message' => 'Current password is incorrect',
                    'code' => 'INVALID_CURRENT_PASSWORD'
                ], 422);
            }

            // Update password
            $user->update([
                'password' => Hash::make($request->new_password)
            ]);

            return response()->json([
                'message' => 'Password changed successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to change password',
                'code' => 'PASSWORD_CHANGE_ERROR'
            ], 500);
        }
    }

    /**
     * Get user's tenants
     */
    public function getTenants(): JsonResponse
    {
        try {
            $user = Auth::user();
            $tenants = $this->getUserTenants($user);

            return response()->json([
                'message' => 'User tenants retrieved successfully',
                'data' => $tenants
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve user tenants',
                'code' => 'TENANTS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Switch to different tenant
     */
    public function switchTenant(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'tenant_id' => 'required|integer|exists:tenants,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            $tenantId = $request->tenant_id;

            // Check if user has access to this tenant
            if (!$user->hasAccessToTenant($tenantId)) {
                return response()->json([
                    'message' => 'Access denied to this tenant',
                    'code' => 'TENANT_ACCESS_DENIED'
                ], 403);
            }

            // Switch tenant
            $this->tenantManager->switchTenant($tenantId);
            $newTenant = $this->tenantManager->getTenant();

            return response()->json([
                'message' => 'Tenant switched successfully',
                'data' => [
                    'current_tenant' => [
                        'id' => $newTenant->id,
                        'name' => $newTenant->name,
                        'domain' => $newTenant->domain,
                        'business_type' => $newTenant->business_type,
                        'role' => $this->tenantManager->getUserRoleInCurrentTenant()
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to switch tenant',
                'code' => 'TENANT_SWITCH_ERROR'
            ], 500);
        }
    }

    // Helper methods
    private function getUserTenants($user)
    {
        return $user->tenants()
            ->where('tenants.is_active', true)
            ->get()
            ->map(function($tenant) use ($user) {
                $role = $user->getRoleInTenant($tenant->id);
                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'domain' => $tenant->domain,
                    'business_type' => $tenant->business_type,
                    'email' => $tenant->email,
                    'phone' => $tenant->phone,
                    'website' => $tenant->website,
                    'description' => $tenant->description,
                    'logo_url' => $tenant->logo_url,
                    'is_active' => $tenant->is_active,
                    'owner_id' => $tenant->owner_id,
                    'owner' => $tenant->owner ? [
                        'id' => $tenant->owner->id,
                        'name' => $tenant->owner->name,
                        'email' => $tenant->owner->identifier ?? $tenant->owner->email ?? null,
                    ] : null,
                    'role' => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'slug' => $role->slug
                    ],
                    'joined_at' => $tenant->pivot->created_at
                ];
            })
            ->values() // Re-index array
            ->toArray(); // Ensure it's an array, not a Collection
    }

    private function getUserPermissions($user, $tenantId)
    {
        $role = $user->getRoleInTenant($tenantId);

        if (!$role) {
            return [];
        }

        return $role->permissions->pluck('slug')->toArray();
    }
}
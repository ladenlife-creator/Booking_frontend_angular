<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Models\V1\User\User;
use App\Services\TenantManager;

class LoginController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Handle user login
     */
    public function login(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required|string|min:6',
                'tenant_id' => 'nullable|exists:tenants,id',
                'remember_me' => 'nullable|boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $credentials = $request->only('email', 'password');
            $user = User::where('email', $credentials['email'])->first();

            if (!$user) {
                return response()->json([
                    'message' => 'Invalid credentials',
                    'code' => 'INVALID_CREDENTIALS'
                ], 401);
            }

            if (!$user->is_active) {
                return response()->json([
                    'message' => 'Account is deactivated',
                    'code' => 'ACCOUNT_DEACTIVATED'
                ], 401);
            }

            if (!Hash::check($credentials['password'], $user->password)) {
                return response()->json([
                    'message' => 'Invalid credentials',
                    'code' => 'INVALID_CREDENTIALS'
                ], 401);
            }

            // Set tenant context if provided
            if ($request->tenant_id) {
                if (!$user->hasAccessToTenant($request->tenant_id)) {
                    return response()->json([
                        'message' => 'Access denied to the specified tenant',
                        'code' => 'TENANT_ACCESS_DENIED'
                    ], 403);
                }
                $this->tenantManager->setTenant($request->tenant_id);
            } else {
                // Use user's default tenant
                $defaultTenant = $user->getDefaultTenant();
                if ($defaultTenant) {
                    $this->tenantManager->setTenant($defaultTenant->id);
                }
            }

            // Generate JWT token
            $token = JWTAuth::fromUser($user);

            // Update last login
            $user->updateLastLogin();

            // Get user tenants
            $userTenants = $user->activeTenants()->get()->map(function ($tenant) use ($user) {
                $role = $user->getRoleInTenant($tenant->id);
                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'domain' => $tenant->domain,
                    'business_type' => $tenant->business_type,
                    'role' => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'slug' => $role->slug
                    ]
                ];
            });

            return response()->json([
                'message' => 'Login successful',
                'data' => [
                    'access_token' => $token,
                    'token_type' => 'bearer',
                    'expires_in' => JWTAuth::factory()->getTTL() * 60,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'avatar_url' => $user->getAvatarUrl(),
                        'preferences' => $user->preferences
                    ],
                    'current_tenant' => $this->tenantManager->getTenant() ? [
                        'id' => $this->tenantManager->getTenant()->id,
                        'name' => $this->tenantManager->getTenant()->name,
                        'domain' => $this->tenantManager->getTenant()->domain,
                        'business_type' => $this->tenantManager->getTenant()->business_type,
                        'role' => $this->tenantManager->getUserRoleInCurrentTenant()
                    ] : null,
                    'tenants' => $userTenants
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Login failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle user logout
     */
    public function logout(): JsonResponse
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());

            return response()->json([
                'message' => 'Successfully logged out'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Logout failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Refresh JWT token
     */
    public function refresh(): JsonResponse
    {
        try {
            $token = JWTAuth::refresh(JWTAuth::getToken());

            return response()->json([
                'message' => 'Token refreshed successfully',
                'data' => [
                    'access_token' => $token,
                    'token_type' => 'bearer',
                    'expires_in' => JWTAuth::factory()->getTTL() * 60,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Token refresh failed',
                'error' => $e->getMessage()
            ], 401);
        }
    }

    /**
     * Get authenticated user details
     */
    public function me(): JsonResponse
    {
        try {
            $user = auth()->user();

            if (!$user) {
                return response()->json([
                    'message' => 'User not authenticated'
                ], 401);
            }

            return response()->json([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'avatar_url' => $user->getAvatarUrl(),
                    'preferences' => $user->preferences,
                    'email_verified_at' => $user->email_verified_at,
                    'last_login_at' => $user->last_login_at,
                    'current_tenant' => $this->tenantManager->getTenant() ? [
                        'id' => $this->tenantManager->getTenant()->id,
                        'name' => $this->tenantManager->getTenant()->name,
                        'domain' => $this->tenantManager->getTenant()->domain,
                        'business_type' => $this->tenantManager->getTenant()->business_type,
                        'role' => $this->tenantManager->getUserRoleInCurrentTenant()
                    ] : null
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get user details',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
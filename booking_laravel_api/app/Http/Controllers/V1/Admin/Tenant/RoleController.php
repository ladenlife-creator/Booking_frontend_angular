<?php
namespace App\Http\Controllers\V1\Admin\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Services\TenantManager;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of roles
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Role::withCount(['users', 'permissions']);

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $roles = $query->orderBy('name')
                ->paginate($request->input('per_page', 20));

            return response()->json([
                'message' => 'Roles retrieved successfully',
                'data' => $roles->items(),
                'meta' => [
                    'current_page' => $roles->currentPage(),
                    'last_page' => $roles->lastPage(),
                    'per_page' => $roles->perPage(),
                    'total' => $roles->total(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve roles',
                'code' => 'ROLES_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created role
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255|unique:roles,name',
                'slug' => 'nullable|string|max:255|unique:roles,slug',
                'description' => 'nullable|string|max:1000',
                'permissions' => 'array',
                'permissions.*' => 'exists:permissions,id',
                'is_system_role' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $validator->validated();

            // Generate slug if not provided
            if (empty($data['slug'])) {
                $data['slug'] = Str::slug($data['name']);
            }

            $role = Role::create($data);

            // Attach permissions if provided
            if ($request->has('permissions')) {
                $role->permissions()->attach($request->permissions);
            }

            $role->load(['permissions']);

            return response()->json([
                'message' => 'Role created successfully',
                'data' => $role
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create role',
                'code' => 'ROLE_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified role
     */
    public function show(int $id): JsonResponse
    {
        try {
            $role = Role::with(['permissions', 'users'])->findOrFail($id);

            return response()->json([
                'message' => 'Role retrieved successfully',
                'data' => $role
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Role not found',
                'code' => 'ROLE_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified role
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $role = Role::findOrFail($id);

            // Prevent modification of system roles
            if ($role->is_system_role) {
                return response()->json([
                    'message' => 'System roles cannot be modified',
                    'code' => 'SYSTEM_ROLE_PROTECTED'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'name' => 'string|max:255|unique:roles,name,' . $id,
                'slug' => 'string|max:255|unique:roles,slug,' . $id,
                'description' => 'nullable|string|max:1000',
                'permissions' => 'array',
                'permissions.*' => 'exists:permissions,id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $validator->validated();

            // Update slug if name changed
            if (isset($data['name']) && empty($data['slug'])) {
                $data['slug'] = Str::slug($data['name']);
            }

            $role->update($data);

            // Update permissions if provided
            if ($request->has('permissions')) {
                $role->permissions()->sync($request->permissions);
            }

            $role->load(['permissions']);

            return response()->json([
                'message' => 'Role updated successfully',
                'data' => $role
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update role',
                'code' => 'ROLE_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified role
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $role = Role::findOrFail($id);

            // Prevent deletion of system roles
            if ($role->is_system_role) {
                return response()->json([
                    'message' => 'System roles cannot be deleted',
                    'code' => 'SYSTEM_ROLE_PROTECTED'
                ], 422);
            }

            // Check if role is assigned to users
            if ($role->users()->count() > 0) {
                return response()->json([
                    'message' => 'Cannot delete role that is assigned to users',
                    'code' => 'ROLE_HAS_USERS'
                ], 422);
            }

            $role->delete();

            return response()->json([
                'message' => 'Role deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete role',
                'code' => 'ROLE_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Attach permissions to role
     */
    public function attachPermissions(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'permission_ids' => 'required|array',
                'permission_ids.*' => 'exists:permissions,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $role = Role::findOrFail($id);

            // Prevent modification of system roles
            if ($role->is_system_role) {
                return response()->json([
                    'message' => 'System roles cannot be modified',
                    'code' => 'SYSTEM_ROLE_PROTECTED'
                ], 422);
            }

            $role->permissions()->attach($request->permission_ids);

            $role->load('permissions');

            return response()->json([
                'message' => 'Permissions attached successfully',
                'data' => $role
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to attach permissions',
                'code' => 'PERMISSION_ATTACH_ERROR'
            ], 500);
        }
    }

    /**
     * Detach permissions from role
     */
    public function detachPermissions(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'permission_ids' => 'required|array',
                'permission_ids.*' => 'exists:permissions,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $role = Role::findOrFail($id);

            // Prevent modification of system roles
            if ($role->is_system_role) {
                return response()->json([
                    'message' => 'System roles cannot be modified',
                    'code' => 'SYSTEM_ROLE_PROTECTED'
                ], 422);
            }

            $role->permissions()->detach($request->permission_ids);

            $role->load('permissions');

            return response()->json([
                'message' => 'Permissions detached successfully',
                'data' => $role
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to detach permissions',
                'code' => 'PERMISSION_DETACH_ERROR'
            ], 500);
        }
    }

    /**
     * Get users with specific role
     */
    public function getUsers(int $id): JsonResponse
    {
        try {
            $role = Role::findOrFail($id);

            $tenantId = $this->tenantManager->getTenantId();

            $users = $role->users()
                ->whereHas('tenants', function($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId);
                })
                ->with(['tenants' => function($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId);
                }])
                ->get();

            return response()->json([
                'message' => 'Role users retrieved successfully',
                'data' => [
                    'role' => $role,
                    'users' => $users,
                    'user_count' => $users->count()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve role users',
                'code' => 'ROLE_USERS_ERROR'
            ], 500);
        }
    }
}
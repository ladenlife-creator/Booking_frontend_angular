<?php
namespace App\Http\Controllers\V1\Admin\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    /**
     * Display a listing of permissions
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Permission::withCount('roles');

            // Filter by group
            if ($request->has('group')) {
                $query->where('group', $request->group);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $permissions = $query->orderBy('group')
                ->orderBy('name')
                ->paginate($request->input('per_page', 50));

            // Group permissions by category
            $groupedPermissions = $permissions->getCollection()->groupBy('group');

            return response()->json([
                'message' => 'Permissions retrieved successfully',
                'data' => $groupedPermissions,
                'meta' => [
                    'current_page' => $permissions->currentPage(),
                    'last_page' => $permissions->lastPage(),
                    'per_page' => $permissions->perPage(),
                    'total' => $permissions->total(),
                ],
                'groups' => Permission::distinct('group')->pluck('group')->sort()->values()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve permissions',
                'code' => 'PERMISSIONS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created permission
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255|unique:permissions,name',
                'slug' => 'nullable|string|max:255|unique:permissions,slug',
                'description' => 'nullable|string|max:1000',
                'group' => 'required|string|max:100',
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

            $permission = Permission::create($data);

            return response()->json([
                'message' => 'Permission created successfully',
                'data' => $permission
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create permission',
                'code' => 'PERMISSION_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified permission
     */
    public function show(int $id): JsonResponse
    {
        try {
            $permission = Permission::with(['roles'])->findOrFail($id);

            return response()->json([
                'message' => 'Permission retrieved successfully',
                'data' => $permission
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Permission not found',
                'code' => 'PERMISSION_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified permission
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $permission = Permission::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'name' => 'string|max:255|unique:permissions,name,' . $id,
                'slug' => 'string|max:255|unique:permissions,slug,' . $id,
                'description' => 'nullable|string|max:1000',
                'group' => 'string|max:100',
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

            $permission->update($data);

            return response()->json([
                'message' => 'Permission updated successfully',
                'data' => $permission
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update permission',
                'code' => 'PERMISSION_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified permission
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $permission = Permission::findOrFail($id);

            // Check if permission is assigned to roles
            if ($permission->roles()->count() > 0) {
                return response()->json([
                    'message' => 'Cannot delete permission that is assigned to roles',
                    'code' => 'PERMISSION_HAS_ROLES'
                ], 422);
            }

            $permission->delete();

            return response()->json([
                'message' => 'Permission deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete permission',
                'code' => 'PERMISSION_DELETION_ERROR'
            ], 500);
        }
    }
}
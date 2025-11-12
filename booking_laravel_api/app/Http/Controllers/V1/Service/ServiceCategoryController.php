<?php

namespace App\Http\Controllers\V1\Service;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Service\ServiceCategory;
use App\Services\TenantManager;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ServiceCategoryController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of service categories
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = ServiceCategory::withCount('services');

            if ($request->has('active_only')) {
                $query->active();
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $categories = $query->orderBy('sort_order', 'asc')
                ->orderBy('name', 'asc')
                ->paginate($request->input('per_page', 20));

            return response()->json([
                'message' => 'Service categories retrieved successfully',
                'data' => $categories->items(),
                'meta' => [
                    'current_page' => $categories->currentPage(),
                    'last_page' => $categories->lastPage(),
                    'per_page' => $categories->perPage(),
                    'total' => $categories->total(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve service categories: ' . $e->getMessage(),
                'code' => 'CATEGORIES_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created service category
     */
    public function store(Request $request): JsonResponse
    {

        try {
            // Get current tenant context
            $currentTenantId = $this->tenantManager->getTenantId() ?? $request->input('tenant_id');

            $validator = Validator::make($request->all(), [
                'name' => [
                    'required',
                    'string',
                    'max:255',
                    'min:2',
                    Rule::unique('service_categories', 'name')->where(function ($query) use ($currentTenantId) {
                        return $query->where('tenant_id', $currentTenantId);
                    })
                ],
                'description' => 'nullable|string|max:1000',
                'color_hex' => [
                    'nullable',
                    'string',
                    'regex:/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/' // Valid hex color
                ],
                'icon' => 'nullable|string|max:50',
                'sort_order' => 'nullable|integer|min:0|max:999',
                'is_active' => 'boolean',
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        // Only allow current tenant
                        $query->where('id', $currentTenantId)->where('is_active', true);
                    })
                ]
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // Ensure tenant_id is set
            $tenantId = $validated['tenant_id'] ?? $currentTenantId;

            if (!$tenantId) {
                return response()->json([
                    'message' => 'Tenant context is required',
                    'code' => 'TENANT_REQUIRED'
                ], 400);
            }

            // Set defaults if not provided
            $categoryData = array_merge([
                'tenant_id' => $tenantId,
                'color_hex' => '#0066CC',
                'sort_order' => 0,
                'is_active' => true,
            ], $validated);

            // Auto-generate sort_order if not provided
            if (!isset($validated['sort_order'])) {
                $maxSortOrder = ServiceCategory::where('tenant_id', $tenantId)->max('sort_order') ?? 0;
                $categoryData['sort_order'] = $maxSortOrder + 1;
            }

            $category = ServiceCategory::create($categoryData);

            // Load relationships for response
            $category->load(['services']);

            return response()->json([
                'message' => 'Service category created successfully',
                'data' => $category
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create service category: ' . $e->getMessage(),
                'code' => 'CATEGORY_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified service category
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $category = ServiceCategory::with(['services'])->findOrFail($id);

            return response()->json([
                'message' => 'Service category retrieved successfully',
                'data' => $category
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Service category not found: ' . $e->getMessage(),
                'code' => 'CATEGORY_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified service category
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $category = ServiceCategory::findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId() ?? $category->tenant_id;

            $validator = Validator::make($request->all(), [
                'name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:255',
                    'min:2',
                    // Unique name per tenant, excluding current category
                    Rule::unique('service_categories', 'name')->where(function ($query) use ($currentTenantId) {
                        return $query->where('tenant_id', $currentTenantId);
                    })->ignore($id)
                ],
                'description' => 'nullable|string|max:1000',
                'color_hex' => [
                    'nullable',
                    'string',
                    'regex:/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/'
                ],
                'icon' => 'nullable|string|max:50',
                'sort_order' => 'nullable|integer|min:0|max:999',
                'is_active' => 'boolean',
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId)->where('is_active', true);
                    })
                ]
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // Update only provided fields
            $category->update($validated);

            // Load relationships for response
            $category->load(['services']);

            return response()->json([
                'message' => 'Service category updated successfully',
                'data' => $category
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update service category: ' . $e->getMessage(),
                'code' => 'CATEGORY_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified service category
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $category = ServiceCategory::findOrFail($id);

            // Check if category has services
            if ($category->services()->count() > 0) {
                return response()->json([
                    'message' => 'Cannot delete category with associated services',
                    'code' => 'CATEGORY_HAS_SERVICES',
                    'meta' => [
                        'services_count' => $category->services()->count(),
                        'active_services_count' => $category->services()->where('is_active', true)->count()
                    ]
                ], 422);
            }

            $category->delete();

            return response()->json([
                'message' => 'Service category deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete service category: ' . $e->getMessage(),
                'code' => 'CATEGORY_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk update categories (reorder, activate/deactivate)
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'categories' => 'required|array|min:1|max:100',
                'categories.*.id' => 'required|exists:service_categories,id',
                'categories.*.sort_order' => 'nullable|integer|min:0|max:999',
                'categories.*.is_active' => 'nullable|boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updatedCategories = [];
            $errors = [];

            foreach ($request->categories as $index => $categoryData) {
                try {
                    $category = ServiceCategory::find($categoryData['id']);

                    if (!$category) {
                        $errors[] = "Category with ID {$categoryData['id']} not found";
                        continue;
                    }

                    $updateData = array_filter([
                        'sort_order' => $categoryData['sort_order'] ?? null,
                        'is_active' => $categoryData['is_active'] ?? null,
                    ], function ($value) {
                        return $value !== null;
                    });

                    if (!empty($updateData)) {
                        $category->update($updateData);
                        $updatedCategories[] = $category->fresh(['services']);
                    }
                } catch (\Exception $e) {
                    $errors[] = "Failed to update category ID {$categoryData['id']}: " . $e->getMessage();
                }
            }

            $response = [
                'message' => 'Bulk update completed',
                'data' => $updatedCategories,
                'meta' => [
                    'updated_count' => count($updatedCategories),
                    'total_requested' => count($request->categories),
                    'success_rate' => count($updatedCategories) / count($request->categories) * 100
                ]
            ];

            if (!empty($errors)) {
                $response['errors'] = $errors;
                $response['message'] = 'Bulk update completed with some errors';
            }

            return response()->json($response, !empty($errors) ? 207 : 200); // 207 = Multi-Status

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk update categories: ' . $e->getMessage(),
                'code' => 'BULK_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get category statistics
     */
    public function getStats(int $id): JsonResponse
    {
        try {
            $category = ServiceCategory::with(['services.bookings'])->findOrFail($id);

            $stats = $category->getCategoryStats();

            return response()->json([
                'message' => 'Category statistics retrieved successfully',
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve category statistics: ' . $e->getMessage(),
                'code' => 'STATS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Duplicate a category
     */
    public function duplicate(Request $request, int $id): JsonResponse
    {
        try {
            $category = ServiceCategory::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'name' => 'nullable|string|max:255',
                'copy_services' => 'boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $newName = $request->input('name', $category->name . ' (Copy)');
            $copyServices = $request->input('copy_services', false);

            // Check if name already exists
            if (ServiceCategory::where('name', $newName)->where('tenant_id', $category->tenant_id)->exists()) {
                return response()->json([
                    'message' => 'A category with this name already exists',
                    'code' => 'DUPLICATE_NAME'
                ], 422);
            }

            $newCategory = $category->duplicate($newName);

            if (!$copyServices) {
                // Remove services if not copying them
                $newCategory->services()->delete();
            }

            $newCategory->load(['services']);

            return response()->json([
                'message' => 'Category duplicated successfully',
                'data' => $newCategory
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to duplicate category: ' . $e->getMessage(),
                'code' => 'DUPLICATION_ERROR'
            ], 500);
        }
    }
}

<?php

namespace App\Http\Controllers\V1\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Customer\CustomerAddress;
use App\Models\V1\Customer\Customer;
use App\Services\TenantManager;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CustomerAddressController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of customer addresses
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = CustomerAddress::with(['customer']);

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('street_address', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('state', 'like', "%{$search}%")
                        ->orWhere('postal_code', 'like', "%{$search}%")
                        ->orWhere('country', 'like', "%{$search}%");
                });
            }

            // Filter by customer
            if ($request->has('customer_id')) {
                $query->where('customer_id', $request->customer_id);
            }

            // Filter by type
            if ($request->has('type')) {
                $query->byType($request->type);
            }

            // Filter by default addresses only
            if ($request->has('default_only')) {
                $query->default();
            }

            // Sort options
            $sortBy = $request->input('sort_by', 'is_default');
            $sortOrder = $request->input('sort_order', 'desc');

            if ($sortBy === 'customer_name') {
                $query->leftJoin('customers', 'customer_addresses.customer_id', '=', 'customers.id')
                    ->select('customer_addresses.*')
                    ->orderBy('customers.first_name', $sortOrder)
                    ->orderBy('customers.last_name', $sortOrder);
            } else {
                $query->orderBy($sortBy, $sortOrder);
            }

            $addresses = $query->orderBy('created_at', 'desc')
                ->paginate($request->input('per_page', 15));

            return response()->json([
                'message' => 'Customer addresses retrieved successfully',
                'data' => $addresses->items(),
                'meta' => [
                    'current_page' => $addresses->currentPage(),
                    'last_page' => $addresses->lastPage(),
                    'per_page' => $addresses->perPage(),
                    'total' => $addresses->total(),
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve customer addresses: ' . $e->getMessage(),
                'code' => 'ADDRESSES_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created customer address
     */
    public function store(Request $request): JsonResponse
    {
        try {
            // Get current tenant context
            $currentTenantId = $this->tenantManager->getTenantId() ?? $request->input('tenant_id');

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'customer_id' => [
                    'required',
                    'integer',
                    'exists:customers,id' // Remove the tenant_id constraint here
                ],
                'type' => [
                    'required',
                    'string',
                    Rule::in(array_keys(CustomerAddress::getTypes()))
                ],
                'street_address' => 'required|string|max:255',
                'city' => 'required|string|max:100',
                'state' => 'required|string|max:100',
                'postal_code' => 'required|string|max:20',
                'country' => 'required|string|max:100',
                'is_default' => 'boolean'
            ]);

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
                return response()->json([
                    'message' => 'Tenant context is required',
                    'code' => 'TENANT_REQUIRED'
                ], 400);
            }

            // Verify customer exists
            $customer = Customer::find($validated['customer_id']);

            if (!$customer) {
                return response()->json([
                    'message' => 'Customer not found',
                    'code' => 'CUSTOMER_NOT_FOUND'
                ], 404);
            }

            // Verify customer belongs to tenant (using the proper many-to-many relationship)
            if (!$customer->belongsToTenant($tenantId)) {
                return response()->json([
                    'message' => 'Customer does not belong to your tenant',
                    'code' => 'CUSTOMER_NOT_IN_TENANT'
                ], 403);
            }

            // Optionally check if customer is active in tenant
            if (!$customer->isActiveInTenant($tenantId)) {
                return response()->json([
                    'message' => 'Customer is not active in your tenant',
                    'code' => 'CUSTOMER_NOT_ACTIVE'
                ], 403);
            }

            // Create address record
            $address = CustomerAddress::create(array_merge(
                $validated,
                [
                    'tenant_id' => $tenantId,
                    'is_default' => $validated['is_default'] ?? false,
                ]
            ));

            // If this is set as default, remove default from other addresses
            if ($address->is_default) {
                CustomerAddress::where('customer_id', $validated['customer_id'])
                    ->where('tenant_id', $tenantId)
                    ->where('id', '!=', $address->id)
                    ->update(['is_default' => false]);
            }

            // If this is the first address for customer, make it default
            $existingAddresses = CustomerAddress::where('customer_id', $validated['customer_id'])
                ->where('tenant_id', $tenantId)
                ->where('id', '!=', $address->id)
                ->count();

            if ($existingAddresses === 0) {
                $address->update(['is_default' => true]);
            }

            $address->load(['customer']);

            return response()->json([
                'message' => 'Customer address created successfully',
                'data' => $address
            ], 201);
        } catch (Exception $e) {
            Log::error($e->getMessage());
            return response()->json([
                'message' => 'Failed to create customer address: ' . $e->getMessage(),
                'code' => 'ADDRESS_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified customer address
     */
    public function show(int $id): JsonResponse
    {
        try {
            $address = CustomerAddress::with([
                'customer'
            ])->findOrFail($id);

            return response()->json([
                'message' => 'Customer address retrieved successfully',
                'data' => $address
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Customer address not found: ' . $e->getMessage(),
                'code' => 'ADDRESS_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified customer address
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $address = CustomerAddress::with('customer')->findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId() ?? $address->tenant_id;

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'customer_id' => [
                    'sometimes',
                    'integer',
                    'exists:customers,id' // Remove the tenant_id constraint here
                ],
                'type' => [
                    'sometimes',
                    'string',
                    Rule::in(array_keys(CustomerAddress::getTypes()))
                ],
                'street_address' => 'sometimes|required|string|max:255',
                'city' => 'sometimes|required|string|max:100',
                'state' => 'sometimes|required|string|max:100',
                'postal_code' => 'sometimes|required|string|max:20',
                'country' => 'sometimes|required|string|max:100',
                'is_default' => 'boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // If customer_id is being updated, verify the new customer belongs to tenant
            if (isset($validated['customer_id'])) {
                $customer = Customer::find($validated['customer_id']);

                if (!$customer) {
                    return response()->json([
                        'message' => 'Customer not found',
                        'code' => 'CUSTOMER_NOT_FOUND'
                    ], 404);
                }

                $tenantId = $validated['tenant_id'] ?? $address->tenant_id;

                if (!$customer->belongsToTenant($tenantId)) {
                    return response()->json([
                        'message' => 'Customer does not belong to your tenant',
                        'code' => 'CUSTOMER_NOT_IN_TENANT'
                    ], 403);
                }

                if (!$customer->isActiveInTenant($tenantId)) {
                    return response()->json([
                        'message' => 'Customer is not active in your tenant',
                        'code' => 'CUSTOMER_NOT_ACTIVE'
                    ], 403);
                }
            }

            // Update address record
            $address->update($validated);

            // Handle default address logic
            if (isset($validated['is_default']) && $validated['is_default']) {
                $customerId = $validated['customer_id'] ?? $address->customer_id;
                $tenantId = $validated['tenant_id'] ?? $address->tenant_id;

                // Remove default from other addresses for this customer
                CustomerAddress::where('customer_id', $customerId)
                    ->where('tenant_id', $tenantId)
                    ->where('id', '!=', $id)
                    ->update(['is_default' => false]);
            }

            $address->load('customer');

            return response()->json([
                'message' => 'Customer address updated successfully',
                'data' => $address
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to update customer address: ' . $e->getMessage(),
                'code' => 'ADDRESS_UPDATE_ERROR'
            ], 500);
        }
    }


    /**
     * Remove the specified customer address
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $address = CustomerAddress::findOrFail($id);

            $customerId = $address->customer_id;
            $tenantId = $address->tenant_id;
            $wasDefault = $address->is_default;

            $address->delete();

            // If deleted address was default, set another address as default
            if ($wasDefault) {
                $nextAddress = CustomerAddress::where('customer_id', $customerId)
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($nextAddress) {
                    $nextAddress->update(['is_default' => true]);
                }
            }

            return response()->json([
                'message' => 'Customer address deleted successfully'
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to delete customer address: ' . $e->getMessage(),
                'code' => 'ADDRESS_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Get addresses for a specific customer
     */
    public function getCustomerAddresses(Request $request, int $customerId): JsonResponse
    {
        try {
            $customer = Customer::findOrFail($customerId);

            $validator = Validator::make($request->all(), [
                'type' => [
                    'nullable',
                    Rule::in(array_keys(CustomerAddress::getTypes()))
                ],
                'per_page' => 'integer|min:1|max:100'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $query = CustomerAddress::where('customer_id', $customerId);

            // Filter by type
            if ($request->has('type')) {
                $query->byType($request->type);
            }

            $addresses = $query->orderBy('is_default', 'desc')
                ->orderBy('type')
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'message' => 'Customer addresses retrieved successfully',
                'data' => $addresses,
                'customer' => $customer,
                'meta' => [
                    'total' => $addresses->count(),
                    'default_address' => $addresses->where('is_default', true)->first(),
                    'types_used' => $addresses->pluck('type')->unique()->values()
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve customer addresses: ' . $e->getMessage(),
                'code' => 'CUSTOMER_ADDRESSES_ERROR'
            ], 500);
        }
    }

    /**
     * Set an address as default for customer
     */
    public function setAsDefault(Request $request, int $id): JsonResponse
    {
        try {
            $address = CustomerAddress::findOrFail($id);

            $address->setAsDefault();

            return response()->json([
                'message' => 'Address set as default successfully',
                'data' => $address->fresh(['customer'])
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to set address as default: ' . $e->getMessage(),
                'code' => 'SET_DEFAULT_ERROR'
            ], 500);
        }
    }

    /**
     * Get available address types
     */
    public function getTypes(): JsonResponse
    {
        return response()->json([
            'message' => 'Address types retrieved successfully',
            'data' => CustomerAddress::getTypes()
        ]);
    }

    /**
     * Bulk update addresses
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'addresses' => 'required|array|min:1|max:50',
                'addresses.*.id' => 'required|integer|exists:customer_addresses,id',
                'addresses.*.type' => [
                    'sometimes',
                    Rule::in(array_keys(CustomerAddress::getTypes()))
                ],
                'addresses.*.street_address' => 'sometimes|string|max:255',
                'addresses.*.city' => 'sometimes|string|max:100',
                'addresses.*.state' => 'sometimes|string|max:100',
                'addresses.*.postal_code' => 'sometimes|string|max:20',
                'addresses.*.country' => 'sometimes|string|max:100',
                'addresses.*.is_default' => 'sometimes|boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updatedAddresses = [];
            $errors = [];

            foreach ($request->addresses as $addressData) {
                try {
                    $address = CustomerAddress::find($addressData['id']);

                    if (!$address) {
                        $errors[] = "Address with ID {$addressData['id']} not found";
                        continue;
                    }

                    $updateData = array_filter([
                        'type' => $addressData['type'] ?? null,
                        'street_address' => $addressData['street_address'] ?? null,
                        'city' => $addressData['city'] ?? null,
                        'state' => $addressData['state'] ?? null,
                        'postal_code' => $addressData['postal_code'] ?? null,
                        'country' => $addressData['country'] ?? null,
                        'is_default' => $addressData['is_default'] ?? null,
                    ], function ($value) {
                        return $value !== null;
                    });

                    if (!empty($updateData)) {
                        // Handle default logic
                        if (isset($updateData['is_default']) && $updateData['is_default']) {
                            CustomerAddress::where('customer_id', $address->customer_id)
                                ->where('tenant_id', $address->tenant_id)
                                ->where('id', '!=', $address->id)
                                ->update(['is_default' => false]);
                        }

                        $address->update($updateData);
                        $updatedAddresses[] = $address->fresh(['customer']);
                    }
                } catch (Exception $e) {
                    $errors[] = "Failed to update address ID {$addressData['id']}: " . $e->getMessage();
                }
            }

            $response = [
                'message' => 'Bulk update completed',
                'data' => $updatedAddresses,
                'meta' => [
                    'updated_count' => count($updatedAddresses),
                    'total_requested' => count($request->addresses),
                    'success_rate' => count($updatedAddresses) / count($request->addresses) * 100
                ]
            ];

            if (!empty($errors)) {
                $response['errors'] = $errors;
                $response['message'] = 'Bulk update completed with some errors';
            }

            return response()->json($response, !empty($errors) ? 207 : 200);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk update addresses: ' . $e->getMessage(),
                'code' => 'BULK_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get address statistics
     */
    public function getStats(): JsonResponse
    {
        try {
            $stats = [
                'total_addresses' => CustomerAddress::count(),
                'addresses_by_type' => CustomerAddress::selectRaw('type, count(*) as count')
                    ->groupBy('type')
                    ->pluck('count', 'type'),
                'addresses_by_country' => CustomerAddress::selectRaw('country, count(*) as count')
                    ->groupBy('country')
                    ->orderBy('count', 'desc')
                    ->limit(10)
                    ->pluck('count', 'country'),
                'customers_with_multiple_addresses' => Customer::has('addresses', '>', 1)->count(),
                'customers_without_addresses' => Customer::doesntHave('addresses')->count(),
                'default_addresses_count' => CustomerAddress::where('is_default', true)->count(),
            ];

            return response()->json([
                'message' => 'Address statistics retrieved successfully',
                'data' => $stats
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve address statistics: ' . $e->getMessage(),
                'code' => 'STATS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Get addresses by type
     */
    public function getByType(Request $request, string $type): JsonResponse
    {
        try {
            if (!array_key_exists($type, CustomerAddress::getTypes())) {
                return response()->json([
                    'message' => 'Invalid address type',
                    'code' => 'INVALID_TYPE'
                ], 400);
            }

            $query = CustomerAddress::with(['customer'])->byType($type);

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('street_address', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('state', 'like', "%{$search}%")
                        ->orWhere('country', 'like', "%{$search}%");
                });
            }

            $addresses = $query->orderBy('created_at', 'desc')
                ->paginate($request->input('per_page', 15));

            return response()->json([
                'message' => "Addresses of type '{$type}' retrieved successfully",
                'data' => $addresses->items(),
                'meta' => [
                    'current_page' => $addresses->currentPage(),
                    'last_page' => $addresses->lastPage(),
                    'per_page' => $addresses->perPage(),
                    'total' => $addresses->total(),
                    'type' => $type,
                    'type_label' => CustomerAddress::getTypes()[$type]
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve addresses by type: ' . $e->getMessage(),
                'code' => 'TYPE_RETRIEVAL_ERROR'
            ], 500);
        }
    }
}

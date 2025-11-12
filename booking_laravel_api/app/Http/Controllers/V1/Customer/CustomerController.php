<?php

namespace App\Http\Controllers\V1\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Customer\Customer;
use App\Models\V1\User\User;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of customers
     */
    public function index(Request $request)
    {
        try {
            $currentTenantId = $this->tenantManager->getTenantId();

            $query = Customer::with(['user']);

            // Se há tenant atual, incluir informações específicas do tenant
            if ($currentTenantId) {
                $query->with(['customerTenants' => function ($q) use ($currentTenantId) {
                    $q->where('tenant_id', $currentTenantId);
                }]);

                // Filtrar por customers do tenant atual ou globais
                if (!$request->has('include_all')) {
                    $query->where(function ($q) use ($currentTenantId) {
                        $q->byTenant($currentTenantId)->orWhere('is_global', true);
                    });
                }
            }

            // Apply search
            if ($request->has('search')) {
                $query->search($request->search);
            }

            // Filter by status (apenas para tenant específico)
            if ($request->has('status') && $currentTenantId) {
                $query->whereHas('customerTenants', function ($q) use ($request, $currentTenantId) {
                    $q->where('tenant_id', $currentTenantId)
                      ->where('status', $request->status);
                });
            }

            // Filter by global customers
            if ($request->has('global_only')) {
                $query->global();
            }

            // Filter by registration date
            if ($request->has('registered_from')) {
                $query->where('created_at', '>=', $request->registered_from);
            }

            if ($request->has('registered_to')) {
                $query->where('created_at', '<=', $request->registered_to);
            }

            // Sort options
            $sortBy = $request->input('sort_by', 'first_name');
            $sortOrder = $request->input('sort_order', 'asc');

            if ($sortBy === 'name') {
                $query->orderBy('first_name', $sortOrder)
                      ->orderBy('last_name', $sortOrder);
            } else {
                $query->orderBy($sortBy, $sortOrder);
            }

            $customers = $query->paginate($request->input('per_page', 15));

            // Adicionar informações específicas do tenant para cada customer
            $customers->getCollection()->transform(function ($customer) use ($currentTenantId) {
                if ($currentTenantId) {
                    $customerTenant = $customer->customerTenants->where('tenant_id', $currentTenantId)->first();
                    $customer->tenant_specific = [
                        'customer_number' => $customerTenant?->customer_number,
                        'status' => $customerTenant?->status,
                        'notes' => $customerTenant?->notes,
                        'joined_at' => $customerTenant?->joined_at,
                        'belongs_to_tenant' => $customerTenant !== null
                    ];
                }
                unset($customer->customerTenants);
                return $customer;
            });

            return response()->json([
                'message' => 'Customers retrieved successfully',
                'data' => $customers->items(),
                'meta' => [
                    'current_page' => $customers->currentPage(),
                    'last_page' => $customers->lastPage(),
                    'per_page' => $customers->perPage(),
                    'total' => $customers->total(),
                    'tenant_id' => $currentTenantId
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve customers: ' . $e->getMessage(),
                'code' => 'CUSTOMERS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created customer
     */
    public function store(Request $request)
    {
        try {
            $currentTenantId = $this->tenantManager->getTenantId() ?? $request->input('tenant_id');

            $validator = Validator::make($request->all(), [
                'tenant_id' => 'sometimes|integer|exists:tenants,id',
                'first_name' => 'required|string|max:255|min:2',
                'last_name' => 'required|string|max:255|min:2',
                'email' => [
                    'nullable',
                    'email',
                    'max:255',
                    Rule::unique('customers', 'email')
                ],
                'phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'secondary_phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'date_of_birth' => 'nullable|date|before:today|after:1900-01-01',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'is_global' => 'boolean',
                'tenant_status' => 'sometimes|in:active,inactive,suspended',
                'tenant_notes' => 'nullable|string|max:1000',
                'customer_number' => 'nullable|string|max:50'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();
            $tenantId = $validated['tenant_id'] ?? $currentTenantId;
            $isGlobal = $validated['is_global'] ?? false;

            if (!$isGlobal && !$tenantId) {
                return response()->json([
                    'message' => 'Customer must belong to a tenant or be marked as global',
                    'code' => 'TENANT_OR_GLOBAL_REQUIRED'
                ], 400);
            }

            // Verificar se já existe customer com mesmo email/phone
            $existingCustomer = null;
            if (!empty($validated['email'])) {
                $existingCustomer = Customer::where('email', $validated['email'])->first();
            } elseif (!empty($validated['phone'])) {
                $existingCustomer = Customer::byPhone($validated['phone'])->first();
            }

            if ($existingCustomer) {
                // Se já existe e queremos adicionar a um tenant
                if ($tenantId && !$existingCustomer->belongsToTenant($tenantId)) {
                    $customerTenant = $existingCustomer->addToTenant($tenantId, [
                        'status' => $validated['tenant_status'] ?? 'active',
                        'notes' => $validated['tenant_notes'] ?? null,
                        'customer_number' => $validated['customer_number'] ?? null
                    ]);

                    $existingCustomer->load(['customerTenants' => function ($q) use ($tenantId) {
                        $q->where('tenant_id', $tenantId);
                    }]);

                    return response()->json([
                        'message' => 'Existing customer added to tenant successfully',
                        'data' => $existingCustomer,
                        'tenant_specific' => [
                            'customer_number' => $customerTenant->customer_number,
                            'status' => $customerTenant->status,
                            'notes' => $customerTenant->notes,
                            'joined_at' => $customerTenant->joined_at
                        ]
                    ], 201);
                } else {
                    return response()->json([
                        'message' => 'Customer already exists',
                        'code' => 'CUSTOMER_EXISTS'
                    ], 409);
                }
            }

            // Criar novo customer
            $customer = Customer::create([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'secondary_phone' => $validated['secondary_phone'] ?? null,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'is_global' => $isGlobal,
                'email_verified_at' => !empty($validated['email']) ? now() : null
            ]);

            // Se não é global, adicionar ao tenant
            $customerTenant = null;
            if (!$isGlobal && $tenantId) {
                $customerTenant = $customer->addToTenant($tenantId, [
                    'status' => $validated['tenant_status'] ?? 'active',
                    'notes' => $validated['tenant_notes'] ?? null,
                    'customer_number' => $validated['customer_number'] ?? null
                ]);
            }

            $response = [
                'message' => 'Customer created successfully',
                'data' => $customer
            ];

            if ($customerTenant) {
                $response['tenant_specific'] = [
                    'customer_number' => $customerTenant->customer_number,
                    'status' => $customerTenant->status,
                    'notes' => $customerTenant->notes,
                    'joined_at' => $customerTenant->joined_at
                ];
            }

            return response()->json($response, 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create customer: ' . $e->getMessage(),
                'code' => 'CUSTOMER_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified customer
     */
    public function show(int $id): JsonResponse
    {
        try {
            $currentTenantId = $this->tenantManager->getTenantId();

            $customer = Customer::with([
                'user',
                'tenants',
                'addresses' => function ($q) use ($currentTenantId) {
                    if ($currentTenantId) {
                        $q->forCustomerAndTenant($id, $currentTenantId);
                    } else {
                        $q->global();
                    }
                },
                'bookings' => function ($q) use ($currentTenantId) {
                    if ($currentTenantId) {
                        $q->whereHas('service', function ($sq) use ($currentTenantId) {
                            $sq->where('tenant_id', $currentTenantId);
                        });
                    }
                    $q->with(['service', 'staff', 'location'])->latest();
                }
            ])->findOrFail($id);

            $response = [
                'message' => 'Customer retrieved successfully',
                'data' => $customer
            ];

            // Adicionar informações específicas do tenant atual
            if ($currentTenantId) {
                $customerTenant = $customer->customerTenants()
                    ->where('tenant_id', $currentTenantId)
                    ->first();

                $response['tenant_specific'] = [
                    'customer_number' => $customerTenant?->customer_number,
                    'status' => $customerTenant?->status,
                    'notes' => $customerTenant?->notes,
                    'joined_at' => $customerTenant?->joined_at,
                    'belongs_to_tenant' => $customerTenant !== null
                ];
            }

            return response()->json($response);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Customer not found: ' . $e->getMessage(),
                'code' => 'CUSTOMER_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified customer
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $customer = Customer::with('user')->findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId();

            $validator = Validator::make($request->all(), [
                'first_name' => 'sometimes|required|string|max:255|min:2',
                'last_name' => 'sometimes|required|string|max:255|min:2',
                'email' => [
                    'nullable',
                    'email',
                    'max:255',
                    Rule::unique('customers', 'email')->ignore($id)
                ],
                'phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'secondary_phone' => 'nullable|string|max:20|regex:/^[\+]?[0-9\s\-\(\)]+$/',
                'date_of_birth' => 'nullable|date|before:today|after:1900-01-01',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'is_global' => 'boolean',
                'tenant_status' => 'sometimes|in:active,inactive,suspended',
                'tenant_notes' => 'nullable|string|max:1000'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // Atualizar dados básicos do customer
            $customerData = array_intersect_key($validated, array_flip([
                'first_name', 'last_name', 'email', 'phone', 'secondary_phone',
                'date_of_birth', 'gender', 'is_global'
            ]));

            if (!empty($customerData)) {
                $customer->update($customerData);
            }

            // Atualizar informações específicas do tenant
            if ($currentTenantId && ($request->has('tenant_status') || $request->has('tenant_notes'))) {
                $tenantData = array_filter([
                    'status' => $validated['tenant_status'] ?? null,
                    'notes' => $validated['tenant_notes'] ?? null
                ], function($value) { return $value !== null; });

                if (!empty($tenantData)) {
                    $customer->customerTenants()
                        ->where('tenant_id', $currentTenantId)
                        ->update($tenantData);
                }
            }

            $customer->load('user');

            $response = [
                'message' => 'Customer updated successfully',
                'data' => $customer
            ];

            // Adicionar informações específicas do tenant
            if ($currentTenantId) {
                $customerTenant = $customer->customerTenants()
                    ->where('tenant_id', $currentTenantId)
                    ->first();

                $response['tenant_specific'] = [
                    'customer_number' => $customerTenant?->customer_number,
                    'status' => $customerTenant?->status,
                    'notes' => $customerTenant?->notes,
                    'joined_at' => $customerTenant?->joined_at
                ];
            }

            return response()->json($response);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update customer: ' . $e->getMessage(),
                'code' => 'CUSTOMER_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified customer
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $customer = Customer::findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId();

            // Check for future bookings
            $futureBookingsQuery = $customer->bookings()
                ->where('start_time', '>', now())
                ->where('booking_status_id', '!=', 5); // Not cancelled

            // Se há tenant atual, verificar apenas bookings deste tenant
            if ($currentTenantId) {
                $futureBookingsQuery->whereHas('service', function ($q) use ($currentTenantId) {
                    $q->where('tenant_id', $currentTenantId);
                });
            }

            $futureBookings = $futureBookingsQuery->count();

            if ($futureBookings > 0) {
                return response()->json([
                    'message' => 'Cannot delete customer with future bookings',
                    'code' => 'CUSTOMER_HAS_BOOKINGS'
                ], 422);
            }

            // Se há tenant atual, remover apenas do tenant
            if ($currentTenantId && $customer->getTenantsCount() > 1) {
                $customer->removeFromTenant($currentTenantId);
                $message = 'Customer removed from tenant successfully';
            } else {
                // Soft delete completo
                $customer->delete();
                $message = 'Customer deleted successfully';
            }

            return response()->json([
                'message' => $message
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete customer: ' . $e->getMessage(),
                'code' => 'CUSTOMER_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Add customer to tenant
     */
    public function addToTenant(Request $request, int $id): JsonResponse
    {
        try {
            $customer = Customer::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'tenant_id' => 'required|integer|exists:tenants,id',
                'status' => 'sometimes|in:active,inactive,suspended',
                'notes' => 'nullable|string|max:1000',
                'customer_number' => 'nullable|string|max:50'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();
            $tenantId = $validated['tenant_id'];

            if ($customer->belongsToTenant($tenantId)) {
                return response()->json([
                    'message' => 'Customer already belongs to this tenant',
                    'code' => 'CUSTOMER_ALREADY_IN_TENANT'
                ], 409);
            }

            $customerTenant = $customer->addToTenant($tenantId, [
                'status' => $validated['status'] ?? 'active',
                'notes' => $validated['notes'] ?? null,
                'customer_number' => $validated['customer_number'] ?? null
            ]);

            return response()->json([
                'message' => 'Customer added to tenant successfully',
                'data' => [
                    'customer_number' => $customerTenant->customer_number,
                    'status' => $customerTenant->status,
                    'notes' => $customerTenant->notes,
                    'joined_at' => $customerTenant->joined_at
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to add customer to tenant: ' . $e->getMessage(),
                'code' => 'ADD_TO_TENANT_ERROR'
            ], 500);
        }
    }

    /**
     * Remove customer from tenant
     */
    public function removeFromTenant(Request $request, int $id): JsonResponse
    {
        try {
            $customer = Customer::findOrFail($id);
            $tenantId = $request->input('tenant_id') ?? $this->tenantManager->getTenantId();

            if (!$tenantId) {
                return response()->json([
                    'message' => 'Tenant ID is required',
                    'code' => 'TENANT_ID_REQUIRED'
                ], 400);
            }

            if (!$customer->belongsToTenant($tenantId)) {
                return response()->json([
                    'message' => 'Customer does not belong to this tenant',
                    'code' => 'CUSTOMER_NOT_IN_TENANT'
                ], 404);
            }

            // Check for future bookings in this tenant
            $futureBookings = $customer->bookings()
                ->where('start_time', '>', now())
                ->where('booking_status_id', '!=', 5)
                ->whereHas('service', function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId);
                })
                ->count();

            if ($futureBookings > 0) {
                return response()->json([
                    'message' => 'Cannot remove customer with future bookings in this tenant',
                    'code' => 'CUSTOMER_HAS_BOOKINGS'
                ], 422);
            }

            $customer->removeFromTenant($tenantId);

            return response()->json([
                'message' => 'Customer removed from tenant successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to remove customer from tenant: ' . $e->getMessage(),
                'code' => 'REMOVE_FROM_TENANT_ERROR'
            ], 500);
        }
    }

    /**
     * Get customer tenants
     */
    public function getTenants(int $id): JsonResponse
    {
        try {
            $customer = Customer::with(['tenants'])->findOrFail($id);

            return response()->json([
                'message' => 'Customer tenants retrieved successfully',
                'data' => $customer->tenants,
                'meta' => [
                    'total_tenants' => $customer->getTenantsCount(),
                    'active_tenants' => $customer->getActiveTenantsCount(),
                    'is_global' => $customer->isGlobal()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve customer tenants: ' . $e->getMessage(),
                'code' => 'TENANTS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Find customer by phone or email
     */
    public function findByIdentifier(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'identifier' => 'required|string',
                'tenant_id' => 'sometimes|integer|exists:tenants,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $identifier = $request->input('identifier');
            $tenantId = $request->input('tenant_id') ?? $this->tenantManager->getTenantId();

            $customer = null;

            if ($tenantId) {
                $customer = Customer::findByTenantAndIdentifier($tenantId, $identifier);
            } else {
                $customer = Customer::findByEmailOrPhone($identifier);
            }

            if (!$customer) {
                return response()->json([
                    'message' => 'Customer not found',
                    'code' => 'CUSTOMER_NOT_FOUND'
                ], 404);
            }

            $response = [
                'message' => 'Customer found successfully',
                'data' => $customer
            ];

            // Adicionar informações específicas do tenant se aplicável
            if ($tenantId) {
                $customerTenant = $customer->customerTenants()
                    ->where('tenant_id', $tenantId)
                    ->first();

                $response['tenant_specific'] = [
                    'customer_number' => $customerTenant?->customer_number,
                    'status' => $customerTenant?->status,
                    'notes' => $customerTenant?->notes,
                    'joined_at' => $customerTenant?->joined_at,
                    'belongs_to_tenant' => $customerTenant !== null
                ];
            }

            return response()->json($response);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to find customer: ' . $e->getMessage(),
                'code' => 'CUSTOMER_SEARCH_ERROR'
            ], 500);
        }
    }
}

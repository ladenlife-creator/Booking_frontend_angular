<?php

namespace App\Http\Controllers\V1\Booking;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Booking\Booking;
use App\Models\V1\Booking\BookingStatus;
use App\Models\V1\Customer\Customer;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Service\Service;
use App\Models\V1\Location\Location;
use App\Models\V1\Tenant\Tenant;
use App\Services\TenantManager;
use App\Services\AvailabilityService;
use Carbon\Carbon;
use Illuminate\Support\Str;

class PublicBookingController extends Controller
{
    protected TenantManager $tenantManager;
    protected AvailabilityService $availabilityService;

    public function __construct(
        TenantManager $tenantManager,
        AvailabilityService $availabilityService
    ) {
        $this->tenantManager = $tenantManager;
        $this->availabilityService = $availabilityService;
    }

    /**
     * Get available slots for a specific service and staff member
     */
    public function getAvailableSlots(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'tenant_id' => 'required|integer|exists:tenants,id',
                'service_id' => 'required|integer|exists:services,id',
                'staff_id' => 'nullable|integer|exists:staff,id',
                'location_id' => 'nullable|integer|exists:locations,id',
                'date' => 'required|date|after_or_equal:today',
                'duration' => 'nullable|integer|min:15'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenantId = $request->tenant_id;
            $serviceId = $request->service_id;
            $staffId = $request->staff_id;
            $locationId = $request->location_id;
            $date = Carbon::parse($request->date);
            $duration = $request->duration;

            // Get service details
            $service = Service::where('id', $serviceId)
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->first();

            if (!$service) {
                return response()->json([
                    'message' => 'Service not found or not available',
                    'code' => 'SERVICE_NOT_FOUND'
                ], 404);
            }

            // Use service duration if not provided
            if (!$duration) {
                $duration = $service->duration;
            }

            // Get available staff for this service
            $staffQuery = Staff::where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->whereHas('services', function ($q) use ($serviceId) {
                    $q->where('services.id', $serviceId);
                });

            if ($staffId) {
                $staffQuery->where('id', $staffId);
            }

            $staffMembers = $staffQuery->with(['user', 'schedule'])->get();

            if ($staffMembers->isEmpty()) {
                return response()->json([
                    'message' => 'No staff available for this service',
                    'code' => 'NO_STAFF_AVAILABLE'
                ], 404);
            }

            $availableSlots = [];

            foreach ($staffMembers as $staff) {
                $slots = $this->availabilityService->getAvailableSlots(
                    $staff->id,
                    $date,
                    $duration,
                    $locationId
                );

                if (!empty($slots)) {
                    $availableSlots[] = [
                        'staff' => [
                            'id' => $staff->id,
                            'name' => $staff->user->name,
                            'title' => $staff->title,
                            'avatar_url' => $staff->avatar_url
                        ],
                        'slots' => $slots
                    ];
                }
            }

            return response()->json([
                'message' => 'Available slots retrieved successfully',
                'data' => [
                    'service' => [
                        'id' => $service->id,
                        'name' => $service->name,
                        'duration' => $service->duration,
                        'price' => $service->price,
                        'description' => $service->description
                    ],
                    'available_slots' => $availableSlots,
                    'date' => $date->format('Y-m-d'),
                    'duration' => $duration
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get available slots: ' . $e->getMessage(),
                'code' => 'SLOTS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Create a public booking
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'tenant_id' => 'required|integer|exists:tenants,id',
                'service_id' => 'required|integer|exists:services,id',
                'staff_id' => 'required|integer|exists:staff,id',
                'location_id' => 'nullable|integer|exists:locations,id',
                'start_time' => 'required|date|after:now',
                'customer' => 'required|array',
                'customer.name' => 'required|string|max:255',
                'customer.email' => 'required|email|max:255',
                'customer.phone' => 'required|string|max:20',
                'customer.notes' => 'nullable|string|max:1000',
                'special_requests' => 'nullable|string|max:1000'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenantId = $request->tenant_id;
            $serviceId = $request->service_id;
            $staffId = $request->staff_id;
            $locationId = $request->location_id;
            $startTime = Carbon::parse($request->start_time);
            $customerData = $request->customer;

            // Validate tenant is active
            $tenant = Tenant::where('id', $tenantId)
                ->where('is_active', true)
                ->first();

            if (!$tenant) {
                return response()->json([
                    'message' => 'Salon not available',
                    'code' => 'TENANT_NOT_ACTIVE'
                ], 404);
            }

            // Get service details
            $service = Service::where('id', $serviceId)
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->first();

            if (!$service) {
                return response()->json([
                    'message' => 'Service not found or not available',
                    'code' => 'SERVICE_NOT_FOUND'
                ], 404);
            }

            // Get staff details
            $staff = Staff::where('id', $staffId)
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->whereHas('services', function ($q) use ($serviceId) {
                    $q->where('services.id', $serviceId);
                })
                ->first();

            if (!$staff) {
                return response()->json([
                    'message' => 'Staff member not found or not available for this service',
                    'code' => 'STAFF_NOT_FOUND'
                ], 404);
            }

            // Check if slot is still available
            $isAvailable = $this->availabilityService->isSlotAvailable(
                $staffId,
                $startTime,
                $service->duration,
                $locationId
            );

            if (!$isAvailable) {
                return response()->json([
                    'message' => 'Selected time slot is no longer available',
                    'code' => 'SLOT_NOT_AVAILABLE'
                ], 409);
            }

            // Find or create customer
            $customer = Customer::where('email', $customerData['email'])
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$customer) {
                $customer = Customer::create([
                    'tenant_id' => $tenantId,
                    'name' => $customerData['name'],
                    'email' => $customerData['email'],
                    'phone' => $customerData['phone'],
                    'is_active' => true
                ]);
            } else {
                // Update customer info if needed
                $customer->update([
                    'name' => $customerData['name'],
                    'phone' => $customerData['phone']
                ]);
            }

            // Get pending status
            $pendingStatus = BookingStatus::where('slug', 'pending')->first();
            if (!$pendingStatus) {
                return response()->json([
                    'message' => 'Booking status not found',
                    'code' => 'STATUS_NOT_FOUND'
                ], 500);
            }

            // Create booking
            $booking = Booking::create([
                'tenant_id' => $tenantId,
                'customer_id' => $customer->id,
                'staff_id' => $staff->id,
                'service_id' => $service->id,
                'location_id' => $locationId,
                'booking_number' => 'BK' . strtoupper(Str::random(8)),
                'start_time' => $startTime,
                'end_time' => $startTime->copy()->addMinutes($service->duration),
                'duration' => $service->duration,
                'price' => $service->price,
                'total_paid' => 0,
                'status_id' => $pendingStatus->id,
                'notes' => $customerData['notes'] ?? null,
                'special_requests' => $request->special_requests,
                'is_public_booking' => true
            ]);

            return response()->json([
                'message' => 'Booking created successfully',
                'data' => [
                    'booking' => [
                        'id' => $booking->id,
                        'booking_number' => $booking->booking_number,
                        'start_time' => $booking->start_time->format('Y-m-d H:i:s'),
                        'end_time' => $booking->end_time->format('Y-m-d H:i:s'),
                        'price' => $booking->price,
                        'status' => $pendingStatus->name
                    ],
                    'customer' => [
                        'id' => $customer->id,
                        'name' => $customer->name,
                        'email' => $customer->email,
                        'phone' => $customer->phone
                    ],
                    'service' => [
                        'id' => $service->id,
                        'name' => $service->name,
                        'duration' => $service->duration
                    ],
                    'staff' => [
                        'id' => $staff->id,
                        'name' => $staff->user->name,
                        'title' => $staff->title
                    ]
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create booking: ' . $e->getMessage(),
                'code' => 'BOOKING_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Get booking details by booking number
     */
    public function show(string $bookingNumber): JsonResponse
    {
        try {
            $booking = Booking::where('booking_number', $bookingNumber)
                ->where('is_public_booking', true)
                ->with(['customer', 'staff.user', 'service', 'location', 'status'])
                ->first();

            if (!$booking) {
                return response()->json([
                    'message' => 'Booking not found',
                    'code' => 'BOOKING_NOT_FOUND'
                ], 404);
            }

            return response()->json([
                'message' => 'Booking retrieved successfully',
                'data' => [
                    'booking' => [
                        'id' => $booking->id,
                        'booking_number' => $booking->booking_number,
                        'start_time' => $booking->start_time->format('Y-m-d H:i:s'),
                        'end_time' => $booking->end_time->format('Y-m-d H:i:s'),
                        'duration' => $booking->duration,
                        'price' => $booking->price,
                        'total_paid' => $booking->total_paid,
                        'status' => $booking->status->name,
                        'notes' => $booking->notes,
                        'special_requests' => $booking->special_requests
                    ],
                    'customer' => [
                        'id' => $booking->customer->id,
                        'name' => $booking->customer->name,
                        'email' => $booking->customer->email,
                        'phone' => $booking->customer->phone
                    ],
                    'service' => [
                        'id' => $booking->service->id,
                        'name' => $booking->service->name,
                        'description' => $booking->service->description,
                        'duration' => $booking->service->duration,
                        'price' => $booking->service->price
                    ],
                    'staff' => [
                        'id' => $booking->staff->id,
                        'name' => $booking->staff->user->name,
                        'title' => $booking->staff->title,
                        'avatar_url' => $booking->staff->avatar_url
                    ],
                    'location' => $booking->location ? [
                        'id' => $booking->location->id,
                        'name' => $booking->location->name,
                        'address' => $booking->location->address,
                        'city' => $booking->location->city,
                        'state' => $booking->location->state
                    ] : null
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve booking: ' . $e->getMessage(),
                'code' => 'BOOKING_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Cancel a public booking
     */
    public function cancel(Request $request, string $bookingNumber): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'reason' => 'nullable|string|max:500'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $booking = Booking::where('booking_number', $bookingNumber)
                ->where('is_public_booking', true)
                ->with(['status'])
                ->first();

            if (!$booking) {
                return response()->json([
                    'message' => 'Booking not found',
                    'code' => 'BOOKING_NOT_FOUND'
                ], 404);
            }

            // Check if booking can be cancelled
            if (!in_array($booking->status->slug, ['pending', 'confirmed'])) {
                return response()->json([
                    'message' => 'Booking cannot be cancelled in its current status',
                    'code' => 'BOOKING_CANNOT_CANCEL'
                ], 400);
            }

            // Check cancellation policy (24 hours before)
            $cancellationDeadline = $booking->start_time->subHours(24);
            if (now()->isAfter($cancellationDeadline)) {
                return response()->json([
                    'message' => 'Booking cannot be cancelled within 24 hours of appointment',
                    'code' => 'CANCELLATION_DEADLINE_PASSED'
                ], 400);
            }

            // Get cancelled status
            $cancelledStatus = BookingStatus::where('slug', 'cancelled')->first();
            if (!$cancelledStatus) {
                return response()->json([
                    'message' => 'Cancelled status not found',
                    'code' => 'STATUS_NOT_FOUND'
                ], 500);
            }

            // Update booking status
            $booking->update([
                'status_id' => $cancelledStatus->id,
                'notes' => $booking->notes . "\nCancelled: " . ($request->reason ?? 'No reason provided')
            ]);

            return response()->json([
                'message' => 'Booking cancelled successfully',
                'data' => [
                    'booking_number' => $booking->booking_number,
                    'status' => $cancelledStatus->name
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to cancel booking: ' . $e->getMessage(),
                'code' => 'BOOKING_CANCELLATION_ERROR'
            ], 500);
        }
    }
} 
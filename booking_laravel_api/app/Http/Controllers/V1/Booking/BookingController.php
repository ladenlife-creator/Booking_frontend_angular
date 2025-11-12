<?php

namespace App\Http\Controllers\V1\Booking;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\V1\Booking\Booking;
use App\Models\V1\Booking\BookingStatus;
use App\Models\V1\Customer\Customer;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Service\Service;
use App\Models\V1\Location\Location;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Support\Arr;

class BookingController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of bookings
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'status' => 'nullable|string',
                'customer_id' => 'nullable|integer|exists:customers,id',
                'staff_id' => 'nullable|integer|exists:staff,id',
                'location_id' => 'nullable|integer|exists:locations,id',
                'service_id' => 'nullable|integer|exists:services,id',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'search' => 'nullable|string|max:255',
                'sort_by' => 'nullable|string|in:start_time,created_at,customer_name,service_name,price',
                'sort_order' => 'nullable|string|in:asc,desc',
                'per_page' => 'nullable|integer|min:1|max:100',
                'include_cancelled' => 'nullable|in:true,false,1,0,yes,no',  // Accept multiple boolean formats
                'payment_status' => 'nullable|string|in:paid,partial,unpaid',
                'time_filter' => 'nullable|string|in:today,upcoming,past,this_week,this_month'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $query = Booking::with([
                'customer',
                'staff.user',
                'service',
                'location',
                'status'
            ]);

            // Apply filters
            if ($request->has('status')) {
                $query->whereHas('status', function ($q) use ($request) {
                    $q->where('slug', $request->status);
                });
            }

            if ($request->has('customer_id')) {
                $query->where('customer_id', $request->customer_id);
            }

            if ($request->has('staff_id')) {
                $query->where('staff_id', $request->staff_id);
            }

            if ($request->has('location_id')) {
                $query->where('location_id', $request->location_id);
            }

            if ($request->has('service_id')) {
                $query->where('service_id', $request->service_id);
            }

            if ($request->has('start_date')) {
                $query->whereDate('start_time', '>=', $request->start_date);
            }

            if ($request->has('end_date')) {
                $query->whereDate('start_time', '<=', $request->end_date);
            }

            // Time-based filters
            if ($request->has('time_filter')) {
                switch ($request->time_filter) {
                    case 'today':
                        $query->today();
                        break;
                    case 'upcoming':
                        $query->upcoming();
                        break;
                    case 'past':
                        $query->past();
                        break;
                    case 'this_week':
                        $query->thisWeek();
                        break;
                    case 'this_month':
                        $query->thisMonth();
                        break;
                }
            }

            // Payment status filter
            if ($request->has('payment_status')) {
                switch ($request->payment_status) {
                    case 'paid':
                        $query->whereRaw('total_paid >= price');
                        break;
                    case 'partial':
                        $query->where('total_paid', '>', 0)
                            ->whereRaw('total_paid < price');
                        break;
                    case 'unpaid':
                        $query->where('total_paid', 0);
                        break;
                }
            }

            // Exclude cancelled bookings by default
            // Fixed: Better handling of boolean parameters
            $includeCancelled = $this->parseBooleanParam($request->input('include_cancelled', 'false'));
            if (!$includeCancelled) {
                $query->whereHas('status', function ($q) {
                    $q->where('slug', '!=', 'cancelled');
                });
            }

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('booking_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($subQ) use ($search) {
                            $subQ->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        })
                        ->orWhereHas('service', function ($subQ) use ($search) {
                            $subQ->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('staff.user', function ($subQ) use ($search) {
                            $subQ->where('name', 'like', "%{$search}%");
                        });
                });
            }

            // Apply sorting
            $sortBy = $request->input('sort_by', 'start_time');
            $sortOrder = $request->input('sort_order', 'desc');

            if ($sortBy === 'customer_name') {
                $query->join('customers', 'bookings.customer_id', '=', 'customers.id')
                    ->orderBy('customers.name', $sortOrder)
                    ->select('bookings.*');
            } elseif ($sortBy === 'service_name') {
                $query->join('services', 'bookings.service_id', '=', 'services.id')
                    ->orderBy('services.name', $sortOrder)
                    ->select('bookings.*');
            } else {
                $query->orderBy($sortBy, $sortOrder);
            }

            $bookings = $query->paginate($request->input('per_page', 15));

            return response()->json([
                'message' => 'Bookings retrieved successfully',
                'data' => $bookings->items(),
                'meta' => [
                    'current_page' => $bookings->currentPage(),
                    'last_page' => $bookings->lastPage(),
                    'per_page' => $bookings->perPage(),
                    'total' => $bookings->total(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve bookings: ' . $e->getMessage(),
                'code' => 'BOOKINGS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created booking
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $currentTenantId = $this->tenantManager->getTenantId() ?? $request->input('tenant_id');

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'customer_id' => 'required|integer|exists:customers,id',
                'staff_id' => 'required|integer|exists:staff,id',
                'service_id' => 'required|integer|exists:services,id',
                'location_id' => 'nullable|integer|exists:locations,id',
                'start_time' => 'required|date|after:now',
                'duration' => 'nullable|integer|min:15|max:480',
                'price' => 'nullable|numeric|min:0',
                'deposit_paid' => 'nullable|numeric|min:0',
                'rating' => 'nullable|numeric|min:1|max:5',
                'customer_notes' => 'nullable|string|max:1000',
                'staff_notes' => 'nullable|string|max:1000',
                'send_confirmation' => 'nullable|in:true,false,1,0,yes,no',
                'auto_confirm' => 'nullable|in:true,false,1,0,yes,no',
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

            // Validate entities belong to tenant and exist
            $customer = Customer::where('id', $request->customer_id)
                ->where(function ($query) use ($tenantId) {
                    $query->whereHas('tenants', function ($q) use ($tenantId) {
                        $q->where('tenant_id', $tenantId);
                    })->orWhere('is_global', true);
                })
                ->first();
            
            if (!$customer) {
                return response()->json([
                    'message' => 'Customer not found or not accessible',
                    'code' => 'CUSTOMER_NOT_FOUND'
                ], 404);
            }
            
            // Verify customer belongs to tenant (if not global)
            if (!$customer->is_global && !$customer->belongsToTenant($tenantId)) {
                return response()->json([
                    'message' => 'Customer not found or not accessible',
                    'code' => 'CUSTOMER_NOT_FOUND'
                ], 404);
            }

            $staff = Staff::where('id', $request->staff_id)
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->first();
            if (!$staff) {
                return response()->json([
                    'message' => 'Staff member not found, not accessible, or not active',
                    'code' => 'STAFF_NOT_FOUND'
                ], 404);
            }

            $service = Service::where('id', $request->service_id)
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->first();
            if (!$service) {
                return response()->json([
                    'message' => 'Service not found, not accessible, or not active',
                    'code' => 'SERVICE_NOT_FOUND'
                ], 404);
            }

            $location = null;
            if ($request->has('location_id')) {
                $location = Location::where('id', $request->location_id)
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', true)
                    ->first();
                if (!$location) {
                    return response()->json([
                        'message' => 'Location not found, not accessible, or not active',
                        'code' => 'LOCATION_NOT_FOUND'
                    ], 404);
                }
            }

            // Calculate booking details
            $startTime = Carbon::parse($request->start_time);
            $duration = $request->duration ?? $service->duration ?? 60;
            $endTime = $startTime->copy()->addMinutes($duration);
            $price = $request->price ?? $service->price ?? 0;

            // Check for scheduling conflicts
            $conflictingBooking = Booking::where('staff_id', $request->staff_id)
                ->whereHas('status', function ($q) {
                    $q->where('is_final', false);
                })
                ->where(function ($q) use ($startTime, $endTime) {
                    $q->where('start_time', '<', $endTime)
                        ->where('end_time', '>', $startTime);
                })
                ->first();

            if ($conflictingBooking) {
                return response()->json([
                    'message' => 'Time slot conflicts with existing booking',
                    'code' => 'TIME_CONFLICT',
                    'conflicting_booking' => $conflictingBooking->booking_number
                ], 422);
            }

            // Check staff availability - COMMENTED OUT
            // if (!$this->isStaffAvailable($staff, $startTime, $duration)) {
            //     return response()->json([
            //         'message' => 'Staff member is not available at the selected time',
            //         'code' => 'STAFF_UNAVAILABLE'
            //     ], 422);
            // }

            // Determine initial status
            $autoConfirm = $this->parseBooleanParam($request->input('auto_confirm', 'false'));
            $initialStatusSlug = $autoConfirm ? 'confirmed' : 'pending';
            $status = BookingStatus::where('slug', $initialStatusSlug)->first();

            if (!$status) {
                return response()->json([
                    'message' => "Booking status '{$initialStatusSlug}' not found in system",
                    'code' => 'STATUS_NOT_FOUND'
                ], 500);
            }

            // Create booking using smart save method
            $bookingData = array_merge(
                Arr::except($validated, ['send_confirmation', 'auto_confirm']),
                [
                    'tenant_id' => $tenantId,
                    'booking_status_id' => $status->id,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'duration' => $duration,
                    'price' => $price,
                    'total_paid' => $validated['deposit_paid'] ?? 0
                ]
            );

            try {
                $booking = Booking::createWithDefaults($bookingData);
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'message' => 'Validation error: ' . $e->getMessage(),
                    'code' => 'BOOKING_VALIDATION_ERROR'
                ], 422);
            }

            $booking->load([
                'customer',
                'staff.user',
                'service',
                'location',
                'status'
            ]);

            // Send confirmation if requested
            $sendConfirmation = $this->parseBooleanParam($request->input('send_confirmation', 'true'));
            if ($sendConfirmation) {
                // Implement notification sending logic here
                $booking->setMetadata('confirmation_sent', true);
                $booking->save();
            }

            return response()->json([
                'message' => 'Booking created successfully',
                'data' => $booking
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create booking: ' . $e->getMessage(),
                'code' => 'BOOKING_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified booking
     */
    public function show(int $id): JsonResponse
    {
        try {
            $booking = Booking::with([
                'customer',
                'staff.user',
                'service',
                'location',
                'status',
                'histories.changedBy',
                'cancelledBy'
            ])->findOrFail($id);

            return response()->json([
                'message' => 'Booking retrieved successfully',
                'data' => $booking
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Booking not found',
                'code' => 'BOOKING_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified booking
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $booking = Booking::with(['customer', 'staff', 'service', 'status'])->findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId() ?? $booking->tenant_id;

            // Check if booking can be modified
            if (!$booking->canBeModified()) {
                return response()->json([
                    'message' => 'Booking cannot be modified in current status',
                    'code' => 'BOOKING_NOT_MODIFIABLE'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'customer_id' => 'sometimes|integer|exists:customers,id',
                'staff_id' => 'sometimes|integer|exists:staff,id',
                'service_id' => 'sometimes|integer|exists:services,id',
                'location_id' => 'nullable|integer|exists:locations,id',
                'start_time' => 'sometimes|date',
                'duration' => 'sometimes|integer|min:15|max:480',
                'price' => 'sometimes|numeric|min:0',
                'customer_notes' => 'nullable|string|max:1000',
                'staff_notes' => 'nullable|string|max:1000',
                'update_reason' => 'nullable|string|max:500'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // If updating time, check for conflicts
            if (isset($validated['start_time']) || isset($validated['duration'])) {
                $newStartTime = isset($validated['start_time'])
                    ? Carbon::parse($validated['start_time'])
                    : $booking->start_time;

                $newDuration = $validated['duration'] ?? $booking->duration;
                $newEndTime = $newStartTime->copy()->addMinutes($newDuration);

                $staffId = $validated['staff_id'] ?? $booking->staff_id;

                // Check for conflicts
                $conflictingBooking = Booking::where('staff_id', $staffId)
                    ->where('id', '!=', $id)
                    ->whereHas('status', function ($q) {
                        $q->where('is_final', false);
                    })
                    ->where(function ($q) use ($newStartTime, $newEndTime) {
                        $q->where('start_time', '<', $newEndTime)
                            ->where('end_time', '>', $newStartTime);
                    })
                    ->first();

                if ($conflictingBooking) {
                    return response()->json([
                        'message' => 'Updated time conflicts with existing booking',
                        'code' => 'TIME_CONFLICT'
                    ], 422);
                }

                $validated['end_time'] = $newEndTime;
            }

            $booking->update($validated);

            // Log the update
            if (isset($validated['update_reason'])) {
                $booking->addHistory(
                    $booking->booking_status_id,
                    auth()->user(),
                    'Booking updated: ' . $validated['update_reason']
                );
            }

            $booking->load([
                'customer',
                'staff.user',
                'service',
                'location',
                'status'
            ]);

            return response()->json([
                'message' => 'Booking updated successfully',
                'data' => $booking
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update booking: ' . $e->getMessage(),
                'code' => 'BOOKING_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Cancel a booking
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'reason' => 'required|string|max:500',
                'send_notification' => 'nullable|in:true,false,1,0,yes,no',
                'refund_amount' => 'nullable|numeric|min:0'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $booking = Booking::with(['customer', 'staff.user', 'service', 'status'])->findOrFail($id);

            if (!$booking->canBeCancelled()) {
                return response()->json([
                    'message' => 'Booking cannot be cancelled in current status',
                    'code' => 'BOOKING_NOT_CANCELLABLE'
                ], 422);
            }

            $cancelledStatus = BookingStatus::where('slug', 'cancelled')->first();
            if (!$cancelledStatus) {
                return response()->json([
                    'message' => 'Cancelled status not found in system',
                    'code' => 'STATUS_NOT_FOUND'
                ], 500);
            }

            $booking->cancel($request->reason, auth()->user());

            // Handle refund if specified
            if ($request->has('refund_amount') && $request->refund_amount > 0) {
                $refundAmount = min($request->refund_amount, $booking->total_paid);
                $booking->setMetadata('refund', [
                    'amount' => $refundAmount,
                    'processed_at' => now()->toISOString(),
                    'processed_by' => auth()->id()
                ]);
                $booking->save();
            }

            // Send notification if requested
            $sendNotification = $this->parseBooleanParam($request->input('send_notification', 'true'));
            if ($sendNotification) {
                // Implement notification logic
                $booking->setMetadata('cancellation_notification_sent', true);
                $booking->save();
            }

            return response()->json([
                'message' => 'Booking cancelled successfully',
                'data' => $booking->fresh([
                    'customer',
                    'staff.user',
                    'service',
                    'location',
                    'status'
                ])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to cancel booking: ' . $e->getMessage(),
                'code' => 'BOOKING_CANCELLATION_ERROR'
            ], 500);
        }
    }

    /**
     * Reschedule a booking
     */
    public function reschedule(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'new_start_time' => 'required|date|after:now',
                'new_duration' => 'nullable|integer|min:15|max:480',
                'reason' => 'nullable|string|max:500',
                'send_notification' => 'nullable|in:true,false,1,0,yes,no'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $booking = Booking::with(['customer', 'staff.user', 'service', 'status'])->findOrFail($id);

            if (!$booking->canBeRescheduled()) {
                return response()->json([
                    'message' => 'Booking cannot be rescheduled in current status',
                    'code' => 'BOOKING_NOT_RESCHEDULABLE'
                ], 422);
            }

            $newStartTime = Carbon::parse($request->new_start_time);
            $newDuration = $request->new_duration ?? $booking->duration;
            $newEndTime = $newStartTime->copy()->addMinutes($newDuration);

            // Check for conflicts
            $conflictingBooking = Booking::where('staff_id', $booking->staff_id)
                ->where('id', '!=', $id)
                ->whereHas('status', function ($q) {
                    $q->where('is_final', false);
                })
                ->where(function ($q) use ($newStartTime, $newEndTime) {
                    $q->where('start_time', '<', $newEndTime)
                        ->where('end_time', '>', $newStartTime);
                })
                ->first();

            if ($conflictingBooking) {
                return response()->json([
                    'message' => 'New time slot conflicts with existing booking',
                    'code' => 'TIME_CONFLICT'
                ], 422);
            }

            // Check staff availability - COMMENTED OUT
            // if (!$this->isStaffAvailable($booking->staff, $newStartTime, $newDuration)) {
            //     return response()->json([
            //         'message' => 'Staff member is not available at the new time',
            //         'code' => 'STAFF_UNAVAILABLE'
            //     ], 422);
            // }

            $oldStartTime = $booking->start_time;
            $booking->reschedule($newStartTime, $newDuration);

            // Add detailed reschedule note
            $rescheduleNote = "Rescheduled from {$oldStartTime->format('M j, Y g:i A')} to {$newStartTime->format('M j, Y g:i A')}";
            if ($request->has('reason')) {
                $rescheduleNote .= ". Reason: {$request->reason}";
            }

            $booking->addHistory(
                $booking->booking_status_id,
                auth()->user(),
                $rescheduleNote
            );

            // Send notification if requested
            $sendNotification = $this->parseBooleanParam($request->input('send_notification', 'true'));
            if ($sendNotification) {
                // Implement notification logic
                $booking->setMetadata('reschedule_notification_sent', true);
                $booking->save();
            }

            return response()->json([
                'message' => 'Booking rescheduled successfully',
                'data' => $booking->fresh([
                    'customer',
                    'staff.user',
                    'service',
                    'location',
                    'status'
                ])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to reschedule booking: ' . $e->getMessage(),
                'code' => 'BOOKING_RESCHEDULE_ERROR'
            ], 500);
        }
    }

    /**
     * Helper method to parse boolean parameters from requests
     */
    private function parseBooleanParam($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $value = strtolower(trim($value));
            return in_array($value, ['true', '1', 'yes', 'on'], true);
        }

        if (is_numeric($value)) {
            return (bool) $value;
        }

        return false;
    }

    // ... Rest of your existing methods remain the same ...
    // (confirm, complete, addPayment, getAvailableSlots, getStats, etc.)


    /**
     * Confirm a booking
     */
    public function confirm(int $id): JsonResponse
    {
        try {
            $booking = Booking::with(['customer', 'staff.user', 'service', 'status'])->findOrFail($id);

            if (!$booking->isPending()) {
                return response()->json([
                    'message' => 'Only pending bookings can be confirmed',
                    'code' => 'BOOKING_NOT_PENDING'
                ], 422);
            }

            $confirmedStatus = BookingStatus::where('slug', 'confirmed')->first();
            if (!$confirmedStatus) {
                return response()->json([
                    'message' => 'Confirmed status not found in system',
                    'code' => 'STATUS_NOT_FOUND'
                ], 500);
            }

            $booking->updateStatus($confirmedStatus->id, auth()->user(), 'Booking confirmed');

            return response()->json([
                'message' => 'Booking confirmed successfully',
                'data' => $booking->fresh([
                    'customer',
                    'staff.user',
                    'service',
                    'location',
                    'status'
                ])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to confirm booking: ' . $e->getMessage(),
                'code' => 'BOOKING_CONFIRMATION_ERROR'
            ], 500);
        }
    }

    /**
     * Mark booking as completed
     */
    public function complete(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'completion_notes' => 'nullable|string|max:1000',
                'service_rating' => 'nullable|integer|min:1|max:5',
                'additional_charges' => 'nullable|numeric|min:0'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $booking = Booking::with(['customer', 'staff.user', 'service', 'status'])->findOrFail($id);

            if ($booking->isCompleted()) {
                return response()->json([
                    'message' => 'Booking is already completed',
                    'code' => 'BOOKING_ALREADY_COMPLETED'
                ], 422);
            }

            $completedStatus = BookingStatus::where('slug', 'completed')->first();
            if (!$completedStatus) {
                return response()->json([
                    'message' => 'Completed status not found in system',
                    'code' => 'STATUS_NOT_FOUND'
                ], 500);
            }

            // Handle additional charges
            if ($request->has('additional_charges') && $request->additional_charges > 0) {
                $booking->price += $request->additional_charges;
                $booking->setMetadata('additional_charges', [
                    'amount' => $request->additional_charges,
                    'added_at' => now()->toISOString(),
                    'added_by' => auth()->id()
                ]);
            }

            $completionNote = $request->completion_notes ?? 'Service completed successfully';
            $booking->updateStatus($completedStatus->id, auth()->user(), $completionNote);

            // Store service rating if provided
            if ($request->has('service_rating')) {
                $booking->setMetadata('service_rating', [
                    'rating' => $request->service_rating,
                    'rated_at' => now()->toISOString(),
                    'rated_by' => auth()->id()
                ]);
            }

            $booking->save();

            return response()->json([
                'message' => 'Booking marked as completed',
                'data' => $booking->fresh([
                    'customer',
                    'staff.user',
                    'service',
                    'location',
                    'status'
                ])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to complete booking: ' . $e->getMessage(),
                'code' => 'BOOKING_COMPLETION_ERROR'
            ], 500);
        }
    }

    /**
     * Add payment to booking
     */
    public function addPayment(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'amount' => 'required|numeric|min:0.01',
                'method' => 'required|string|in:cash,card,bank_transfer,pix,other',
                'reference' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:255'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $booking = Booking::with(['customer', 'service', 'status'])->findOrFail($id);

            $amount = $request->amount;
            $remainingBalance = $booking->getRemainingBalance();

            if ($amount > $remainingBalance) {
                return response()->json([
                    'message' => 'Payment amount exceeds remaining balance',
                    'remaining_balance' => $remainingBalance,
                    'code' => 'PAYMENT_EXCEEDS_BALANCE'
                ], 422);
            }

            $paymentData = [
                'reference' => $request->reference,
                'notes' => $request->notes,
                'processed_by' => auth()->id()
            ];

            $booking->addPayment($amount, $request->method, $paymentData);
            $booking->save();

            // Add payment history
            $booking->addHistory(
                $booking->booking_status_id,
                auth()->user(),
                "Payment received: {$request->method} - R$ {$amount}"
            );

            return response()->json([
                'message' => 'Payment added successfully',
                'data' => [
                    'booking' => $booking->fresh(['customer', 'staff.user', 'service', 'location', 'status']),
                    'payment_status' => $booking->getPaymentStatus(),
                    'remaining_balance' => $booking->getRemainingBalance(),
                    'total_paid' => $booking->total_paid
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to add payment: ' . $e->getMessage(),
                'code' => 'PAYMENT_ERROR'
            ], 500);
        }
    }

    /**
     * Get available time slots for booking
     */
    public function getAvailableSlots(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'service_id' => 'required|integer|exists:services,id',
                'staff_id' => 'required|integer|exists:staff,id',
                'date' => 'required|date|after_or_equal:today',
                'location_id' => 'nullable|integer|exists:locations,id',
                'duration' => 'nullable|integer|min:15|max:480'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $service = Service::findOrFail($request->service_id);
            $staff = Staff::findOrFail($request->staff_id);
            $date = Carbon::parse($request->date);
            $duration = $request->duration ?? $service->duration ?? 60;

            $availableSlots = $this->calculateAvailableSlots($staff, $date, $duration, $request->location_id);

            return response()->json([
                'message' => 'Available slots retrieved successfully',
                'data' => [
                    'date' => $date->format('Y-m-d'),
                    'staff' => [
                        'id' => $staff->id,
                        'name' => $staff->user->name
                    ],
                    'service' => [
                        'id' => $service->id,
                        'name' => $service->name,
                        'duration' => $duration
                    ],
                    'slots' => $availableSlots,
                    'slot_count' => count($availableSlots)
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
     * Get booking statistics
     */
    public function getStats(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'staff_id' => 'nullable|integer|exists:staff,id',
                'location_id' => 'nullable|integer|exists:locations,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $startDate = $request->start_date ? Carbon::parse($request->start_date) : now()->startOfMonth();
            $endDate = $request->end_date ? Carbon::parse($request->end_date) : now()->endOfMonth();

            $query = Booking::whereBetween('start_time', [$startDate, $endDate]);

            if ($request->has('staff_id')) {
                $query->where('staff_id', $request->staff_id);
            }

            if ($request->has('location_id')) {
                $query->where('location_id', $request->location_id);
            }

            $stats = [
                'period' => [
                    'start_date' => $startDate->format('Y-m-d'),
                    'end_date' => $endDate->format('Y-m-d'),
                ],
                'bookings' => [
                    'total' => $query->count(),
                    'confirmed' => $query->clone()->confirmed()->count(),
                    'completed' => $query->clone()->completed()->count(),
                    'cancelled' => $query->clone()->cancelled()->count(),
                    'pending' => $query->clone()->pending()->count()
                ],
                'revenue' => [
                    'total_value' => $query->clone()->sum('price'),
                    'total_paid' => $query->clone()->sum('total_paid'),
                    'completed_revenue' => $query->clone()->completed()->sum('price'),
                    'pending_revenue' => $query->clone()->whereRaw('total_paid < price')->sum('price') - $query->clone()->whereRaw('total_paid < price')->sum('total_paid')
                ],
                'popular_services' => $this->getPopularServices($startDate, $endDate, $request),
                'daily_breakdown' => $this->getDailyBreakdown($startDate, $endDate, $request)
            ];

            return response()->json([
                'message' => 'Booking statistics retrieved successfully',
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get booking statistics: ' . $e->getMessage(),
                'code' => 'STATS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Get today's bookings
     */
    public function getToday(): JsonResponse
    {
        try {
            $bookings = Booking::with([
                'customer',
                'staff.user',
                'service',
                'location',
                'status'
            ])
                ->today()
                ->orderBy('start_time')
                ->get();

            $grouped = $bookings->groupBy(function ($booking) {
                return $booking->start_time->format('H:i');
            });

            return response()->json([
                'message' => "Today's bookings retrieved successfully",
                'data' => [
                    'date' => now()->format('Y-m-d'),
                    'total_bookings' => $bookings->count(),
                    'bookings_by_time' => $grouped,
                    'bookings' => $bookings
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => "Failed to get today's bookings: " . $e->getMessage(),
                'code' => 'TODAY_BOOKINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Get upcoming bookings
     */
    public function getUpcoming(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'days' => 'nullable|integer|min:1|max:30',
                'staff_id' => 'nullable|integer|exists:staff,id',
                'customer_id' => 'nullable|integer|exists:customers,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $days = $request->input('days', 7);
            $endDate = now()->addDays($days);

            $query = Booking::with([
                'customer',
                'staff.user',
                'service',
                'location',
                'status'
            ])
                ->upcoming()
                ->where('start_time', '<=', $endDate);

            if ($request->has('staff_id')) {
                $query->where('staff_id', $request->staff_id);
            }

            if ($request->has('customer_id')) {
                $query->where('customer_id', $request->customer_id);
            }

            $bookings = $query->orderBy('start_time')->get();

            $grouped = $bookings->groupBy(function ($booking) {
                return $booking->start_time->format('Y-m-d');
            });

            return response()->json([
                'message' => 'Upcoming bookings retrieved successfully',
                'data' => [
                    'period' => "{$days} days",
                    'end_date' => $endDate->format('Y-m-d'),
                    'total_bookings' => $bookings->count(),
                    'bookings_by_date' => $grouped,
                    'bookings' => $bookings
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get upcoming bookings: ' . $e->getMessage(),
                'code' => 'UPCOMING_BOOKINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Get bookings by customer
     */
    public function getByCustomer(Request $request, int $customerId): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'status' => 'nullable|string|in:upcoming,past,cancelled,all',
                'per_page' => 'nullable|integer|min:1|max:100'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $customer = Customer::findOrFail($customerId);

            $query = $customer->bookings()->with([
                'staff.user',
                'service',
                'location',
                'status'
            ]);

            $status = $request->input('status', 'all');
            switch ($status) {
                case 'upcoming':
                    $query->upcoming();
                    break;
                case 'past':
                    $query->past();
                    break;
                case 'cancelled':
                    $query->cancelled();
                    break;
                case 'all':
                default:
                    // No additional filter
                    break;
            }

            $bookings = $query->orderBy('start_time', 'desc')
                ->paginate($request->input('per_page', 15));

            return response()->json([
                'message' => 'Customer bookings retrieved successfully',
                'data' => [
                    'customer' => [
                        'id' => $customer->id,
                        'name' => $customer->name,
                        'email' => $customer->email
                    ],
                    'status_filter' => $status,
                    'bookings' => $bookings->items()
                ],
                'meta' => [
                    'current_page' => $bookings->currentPage(),
                    'last_page' => $bookings->lastPage(),
                    'per_page' => $bookings->perPage(),
                    'total' => $bookings->total(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get customer bookings: ' . $e->getMessage(),
                'code' => 'CUSTOMER_BOOKINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Get bookings by staff member
     */
    public function getByStaff(Request $request, int $staffId): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'date' => 'nullable|date',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $staff = Staff::with('user')->findOrFail($staffId);

            $query = $staff->bookings()->with([
                'customer',
                'service',
                'location',
                'status'
            ]);

            if ($request->has('date')) {
                $query->whereDate('start_time', $request->date);
            } elseif ($request->has('start_date') && $request->has('end_date')) {
                $query->whereBetween('start_time', [
                    $request->start_date,
                    $request->end_date
                ]);
            } else {
                // Default to today
                $query->today();
            }

            $bookings = $query->orderBy('start_time')->get();

            return response()->json([
                'message' => 'Staff bookings retrieved successfully',
                'data' => [
                    'staff' => [
                        'id' => $staff->id,
                        'name' => $staff->user->name,
                        'email' => $staff->user->email
                    ],
                    'total_bookings' => $bookings->count(),
                    'bookings' => $bookings
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get staff bookings: ' . $e->getMessage(),
                'code' => 'STAFF_BOOKINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Get booking calendar data
     */
    public function getCalendarData(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'start_date' => 'required|date',
                'end_date' => 'required|date|after_or_equal:start_date',
                'staff_id' => 'nullable|integer|exists:staff,id',
                'location_id' => 'nullable|integer|exists:locations,id',
                'view' => 'nullable|string|in:month,week,day'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $query = Booking::with(['customer', 'staff.user', 'service', 'status'])
                ->whereBetween('start_time', [
                    $request->start_date,
                    $request->end_date
                ]);

            if ($request->has('staff_id')) {
                $query->where('staff_id', $request->staff_id);
            }

            if ($request->has('location_id')) {
                $query->where('location_id', $request->location_id);
            }

            $bookings = $query->get();

            // Format bookings for calendar display
            $calendarEvents = $bookings->map(function ($booking) {
                $statusColor = $this->getStatusColor($booking->status->slug);

                return [
                    'id' => $booking->id,
                    'title' => $booking->service->name . ' - ' . $booking->customer->name,
                    'start' => $booking->start_time->toISOString(),
                    'end' => $booking->end_time->toISOString(),
                    'backgroundColor' => $statusColor['background'],
                    'borderColor' => $statusColor['border'],
                    'textColor' => $statusColor['text'],
                    'extendedProps' => [
                        'booking_number' => $booking->booking_number,
                        'customer_name' => $booking->customer->name,
                        'customer_phone' => $booking->customer->phone,
                        'staff_name' => $booking->staff->user->name,
                        'service_name' => $booking->service->name,
                        'status' => $booking->status->name,
                        'status_slug' => $booking->status->slug,
                        'price' => $booking->price,
                        'duration' => $booking->getFormattedDuration(),
                        'customer_notes' => $booking->customer_notes,
                        'can_reschedule' => $booking->canBeRescheduled(),
                        'can_cancel' => $booking->canBeCancelled(),
                        'payment_status' => $booking->getPaymentStatus()
                    ]
                ];
            });

            return response()->json([
                'message' => 'Calendar data retrieved successfully',
                'data' => [
                    'events' => $calendarEvents,
                    'period' => [
                        'start_date' => $request->start_date,
                        'end_date' => $request->end_date
                    ],
                    'total_events' => $calendarEvents->count()
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get calendar data: ' . $e->getMessage(),
                'code' => 'CALENDAR_DATA_ERROR'
            ], 500);
        }
    }

    /**
     * Rate a completed booking
     */
    public function rate(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'rating' => 'required|numeric|min:1|max:5',
                'review_notes' => 'nullable|string|max:1000'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $booking = Booking::with(['customer', 'staff.user', 'service', 'status'])->findOrFail($id);

            if (!$booking->canBeRated()) {
                return response()->json([
                    'message' => 'This booking cannot be rated (must be completed and not already rated)',
                    'code' => 'BOOKING_NOT_RATABLE'
                ], 422);
            }

            $booking->setRating($request->rating, auth()->user());

            // Store review notes if provided
            if ($request->has('review_notes')) {
                $booking->setMetadata('review_notes', $request->review_notes);
                $booking->save();
            }

            return response()->json([
                'message' => 'Booking rated successfully',
                'data' => $booking->fresh([
                    'customer',
                    'staff.user',
                    'service',
                    'location',
                    'status'
                ])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to rate booking: ' . $e->getMessage(),
                'code' => 'BOOKING_RATING_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk update booking statuses
     */
    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'booking_ids' => 'required|array|min:1|max:50',
                'booking_ids.*' => 'integer|exists:bookings,id',
                'status' => 'required|string|exists:booking_statuses,slug',
                'reason' => 'nullable|string|max:500'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $status = BookingStatus::where('slug', $request->status)->first();
            $bookings = Booking::whereIn('id', $request->booking_ids)->get();

            $updated = 0;
            $errors = [];

            foreach ($bookings as $booking) {
                try {
                    $booking->updateStatus(
                        $status->id,
                        auth()->user(),
                        $request->reason ?? "Bulk status update to {$status->name}"
                    );
                    $updated++;
                } catch (\Exception $e) {
                    $errors[] = "Booking {$booking->booking_number}: {$e->getMessage()}";
                }
            }

            $response = [
                'message' => "{$updated} bookings updated successfully",
                'updated_count' => $updated,
                'total_count' => count($request->booking_ids)
            ];

            if (!empty($errors)) {
                $response['errors'] = $errors;
                $response['error_count'] = count($errors);
            }

            return response()->json($response, empty($errors) ? 200 : 207);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk update bookings: ' . $e->getMessage(),
                'code' => 'BULK_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get all booking statuses
     */
    public function getStatuses(): JsonResponse
    {
        try {
            $statuses = BookingStatus::all();

            return response()->json([
                'message' => 'Booking statuses retrieved successfully',
                'data' => $statuses
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve booking statuses: ' . $e->getMessage(),
                'code' => 'STATUSES_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    // Helper Methods

    /**
     * Check if staff is available at given time
     */
    private function isStaffAvailable(Staff $staff, Carbon $startTime, int $duration): bool
    {
        // Check staff schedules
        $dayOfWeek = $startTime->dayOfWeek;
        $time = $startTime->format('H:i:s');
        $endTime = $startTime->copy()->addMinutes($duration)->format('H:i:s');

        $workingSchedule = $staff->schedules()
            ->where('day_of_week', $dayOfWeek)
            ->where('type', 'regular')
            ->where('is_available', true)
            ->where('start_time', '<=', $time)
            ->where('end_time', '>=', $endTime)
            ->exists();

        if (!$workingSchedule) {
            return false;
        }

        // Check for breaks
        $hasBreak = $staff->schedules()
            ->where('day_of_week', $dayOfWeek)
            ->where('type', 'break')
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $time)
            ->exists();

        return !$hasBreak;
    }

    /**
     * Calculate available time slots
     */
    private function calculateAvailableSlots(Staff $staff, Carbon $date, int $duration, ?int $locationId = null): array
    {
        $dayOfWeek = $date->dayOfWeek;
        $slots = [];

        // Get working schedules for the day
        $workingSchedules = $staff->schedules()
            ->where('day_of_week', $dayOfWeek)
            ->where('type', 'regular')
            ->where('is_available', true)
            ->orderBy('start_time')
            ->get();

        // Get breaks for the day
        $breaks = $staff->schedules()
            ->where('day_of_week', $dayOfWeek)
            ->where('type', 'break')
            ->orderBy('start_time')
            ->get();

        // Get existing bookings for the day
        $existingBookings = $staff->bookings()
            ->whereDate('start_time', $date)
            ->whereHas('status', function ($q) {
                $q->where('is_final', false);
            })
            ->orderBy('start_time')
            ->get();

        foreach ($workingSchedules as $schedule) {
            $scheduleStart = Carbon::parse($date->format('Y-m-d') . ' ' . $schedule->start_time);
            $scheduleEnd = Carbon::parse($date->format('Y-m-d') . ' ' . $schedule->end_time);

            // Generate slots in 15-minute intervals
            $currentTime = $scheduleStart->copy();
            while ($currentTime->copy()->addMinutes($duration)->lte($scheduleEnd)) {
                $slotEnd = $currentTime->copy()->addMinutes($duration);

                // Check if slot conflicts with breaks
                $conflictsWithBreak = $breaks->contains(function ($break) use ($currentTime, $slotEnd, $date) {
                    $breakStart = Carbon::parse($date->format('Y-m-d') . ' ' . $break->start_time);
                    $breakEnd = Carbon::parse($date->format('Y-m-d') . ' ' . $break->end_time);

                    return $currentTime->lt($breakEnd) && $slotEnd->gt($breakStart);
                });

                // Check if slot conflicts with existing bookings
                $conflictsWithBooking = $existingBookings->contains(function ($booking) use ($currentTime, $slotEnd) {
                    return $currentTime->lt($booking->end_time) && $slotEnd->gt($booking->start_time);
                });

                // If no conflicts and slot is in the future, add it
                if (!$conflictsWithBreak && !$conflictsWithBooking && $currentTime->isFuture()) {
                    $slots[] = [
                        'start_time' => $currentTime->format('H:i'),
                        'end_time' => $slotEnd->format('H:i'),
                        'start_datetime' => $currentTime->toISOString(),
                        'end_datetime' => $slotEnd->toISOString(),
                        'duration_minutes' => $duration,
                        'available' => true
                    ];
                }

                $currentTime->addMinutes(15); // 15-minute intervals
            }
        }

        return $slots;
    }

    /**
     * Get popular services for stats
     */
    private function getPopularServices(Carbon $startDate, Carbon $endDate, Request $request): array
    {
        $query = Booking::join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->selectRaw('services.id, services.name, COUNT(*) as booking_count, SUM(bookings.price) as total_revenue')
            ->groupBy('services.id', 'services.name');

        if ($request->has('staff_id')) {
            $query->where('bookings.staff_id', $request->staff_id);
        }

        if ($request->has('location_id')) {
            $query->where('bookings.location_id', $request->location_id);
        }

        return $query->orderBy('booking_count', 'desc')
            ->limit(10)
            ->get()
            ->toArray();
    }

    /**
     * Get daily breakdown for stats
     */
    private function getDailyBreakdown(Carbon $startDate, Carbon $endDate, Request $request): array
    {
        $query = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->selectRaw('DATE(start_time) as date, COUNT(*) as booking_count, SUM(price) as daily_revenue')
            ->groupBy('date');

        if ($request->has('staff_id')) {
            $query->where('staff_id', $request->staff_id);
        }

        if ($request->has('location_id')) {
            $query->where('location_id', $request->location_id);
        }

        return $query->orderBy('date')
            ->get()
            ->toArray();
    }

    /**
     * Get status colors for calendar
     */
    private function getStatusColor(string $statusSlug): array
    {
        $colors = [
            'pending' => [
                'background' => '#fbbf24',
                'border' => '#f59e0b',
                'text' => '#000000'
            ],
            'confirmed' => [
                'background' => '#34d399',
                'border' => '#10b981',
                'text' => '#000000'
            ],
            'completed' => [
                'background' => '#60a5fa',
                'border' => '#3b82f6',
                'text' => '#ffffff'
            ],
            'cancelled' => [
                'background' => '#f87171',
                'border' => '#ef4444',
                'text' => '#ffffff'
            ],
            'no_show' => [
                'background' => '#a78bfa',
                'border' => '#8b5cf6',
                'text' => '#ffffff'
            ]
        ];

        return $colors[$statusSlug] ?? [
            'background' => '#6b7280',
            'border' => '#4b5563',
            'text' => '#ffffff'
        ];
    }

    /**
     * Remove the specified booking
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $booking = $this->bookingRepository->find($id);

            if (!$booking) {
                return response()->json([
                    'message' => 'Booking not found'
                ], 404);
            }

            // Soft delete the booking (you might want to implement this)
            $this->bookingRepository->delete($id);

            return response()->json([
                'message' => 'Booking deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete booking',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Mark booking as no-show
     */
    public function noShow(int $id): JsonResponse
    {
        try {
            $booking = Booking::findOrFail($id);

            if (!$booking) {
                return response()->json([
                    'message' => 'Booking not found'
                ], 404);
            }

            // Get no-show status
            $noShowStatus = BookingStatus::where('slug', 'no_show')->first();
            if (!$noShowStatus) {
                return response()->json([
                    'message' => 'No-show status not found'
                ], 500);
            }

            $booking->updateStatus($noShowStatus->id, auth()->user(), 'Customer did not show up');

            return response()->json([
                'message' => 'Booking marked as no-show',
                'data' => $booking->load(['customer', 'staff.user', 'service', 'location', 'status'])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to mark booking as no-show',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}

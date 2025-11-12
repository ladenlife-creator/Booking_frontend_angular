<?php

namespace App\Services;

use App\Models\V1\Booking\Booking;
use App\Models\V1\Booking\BookingStatus;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Service\Service;
use App\Models\V1\User\User;
use App\Repositories\Interfaces\BookingRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BookingService
{
    protected BookingRepositoryInterface $bookingRepository;
    protected AvailabilityService $availabilityService;
    protected TenantManager $tenantManager;

    public function __construct(
        BookingRepositoryInterface $bookingRepository,
        AvailabilityService $availabilityService,
        TenantManager $tenantManager
    ) {
        $this->bookingRepository = $bookingRepository;
        $this->availabilityService = $availabilityService;
        $this->tenantManager = $tenantManager;
    }

    /**
     * Create a new booking
     */
    public function createBooking(array $data): array
    {
        try {
            // Validate tenant context
            $this->tenantManager->validateTenantContext();

            // Validate and prepare booking data
            $validatedData = $this->validateBookingData($data);

            // Check availability
            if (!$this->isTimeSlotAvailable($validatedData)) {
                return [
                    'success' => false,
                    'message' => 'The selected time slot is not available',
                    'code' => 'TIME_SLOT_UNAVAILABLE'
                ];
            }

            // Create booking in a transaction
            $booking = DB::transaction(function () use ($validatedData) {
                return $this->createBookingRecord($validatedData);
            });

            // Send notifications
            $this->sendBookingNotifications($booking, 'created');

            return [
                'success' => true,
                'message' => 'Booking created successfully',
                'booking' => $booking->load(['customer', 'staff', 'service', 'location', 'status'])
            ];

        } catch (\Exception $e) {
            Log::error('Booking creation failed', [
                'error' => $e->getMessage(),
                'data' => $data,
                'tenant_id' => $this->tenantManager->getTenantId()
            ]);

            return [
                'success' => false,
                'message' => 'Failed to create booking: ' . $e->getMessage(),
                'code' => 'BOOKING_CREATION_FAILED'
            ];
        }
    }

    /**
     * Update an existing booking
     */
    public function updateBooking(int $bookingId, array $data): array
    {
        try {
            $booking = $this->bookingRepository->find($bookingId);

            if (!$booking) {
                return [
                    'success' => false,
                    'message' => 'Booking not found',
                    'code' => 'BOOKING_NOT_FOUND'
                ];
            }

            if (!$booking->canBeModified()) {
                return [
                    'success' => false,
                    'message' => 'Booking cannot be modified in its current status',
                    'code' => 'BOOKING_NOT_MODIFIABLE'
                ];
            }

            // Validate updated data
            $validatedData = $this->validateBookingData($data, $booking);

            // Check availability for new time slot if changed
            if ($this->isTimeSlotChanged($booking, $validatedData)) {
                if (!$this->isTimeSlotAvailable($validatedData, $booking->id)) {
                    return [
                        'success' => false,
                        'message' => 'The new time slot is not available',
                        'code' => 'TIME_SLOT_UNAVAILABLE'
                    ];
                }
            }

            // Update booking in transaction
            $updatedBooking = DB::transaction(function () use ($booking, $validatedData) {
                return $this->updateBookingRecord($booking, $validatedData);
            });

            // Send notifications
            $this->sendBookingNotifications($updatedBooking, 'updated');

            return [
                'success' => true,
                'message' => 'Booking updated successfully',
                'booking' => $updatedBooking->load(['customer', 'staff', 'service', 'location', 'status'])
            ];

        } catch (\Exception $e) {
            Log::error('Booking update failed', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
                'data' => $data
            ]);

            return [
                'success' => false,
                'message' => 'Failed to update booking: ' . $e->getMessage(),
                'code' => 'BOOKING_UPDATE_FAILED'
            ];
        }
    }

    /**
     * Cancel a booking
     */
    public function cancelBooking(int $bookingId, string $reason, User $cancelledBy): array
    {
        try {
            $booking = $this->bookingRepository->find($bookingId);

            if (!$booking) {
                return [
                    'success' => false,
                    'message' => 'Booking not found',
                    'code' => 'BOOKING_NOT_FOUND'
                ];
            }

            if (!$booking->canBeCancelled()) {
                return [
                    'success' => false,
                    'message' => 'Booking cannot be cancelled',
                    'code' => 'BOOKING_NOT_CANCELLABLE'
                ];
            }

            // Cancel booking in transaction
            $cancelledBooking = DB::transaction(function () use ($booking, $reason, $cancelledBy) {
                return $booking->cancel($reason, $cancelledBy);
            });

            // Send notifications
            $this->sendBookingNotifications($cancelledBooking, 'cancelled');

            return [
                'success' => true,
                'message' => 'Booking cancelled successfully',
                'booking' => $cancelledBooking->load(['customer', 'staff', 'service', 'location', 'status'])
            ];

        } catch (\Exception $e) {
            Log::error('Booking cancellation failed', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
                'reason' => $reason
            ]);

            return [
                'success' => false,
                'message' => 'Failed to cancel booking: ' . $e->getMessage(),
                'code' => 'BOOKING_CANCELLATION_FAILED'
            ];
        }
    }

    /**
     * Reschedule a booking
     */
    public function rescheduleBooking(int $bookingId, Carbon $newStartTime, int $newDuration = null): array
    {
        try {
            $booking = $this->bookingRepository->find($bookingId);

            if (!$booking) {
                return [
                    'success' => false,
                    'message' => 'Booking not found',
                    'code' => 'BOOKING_NOT_FOUND'
                ];
            }

            if (!$booking->canBeRescheduled()) {
                return [
                    'success' => false,
                    'message' => 'Booking cannot be rescheduled',
                    'code' => 'BOOKING_NOT_RESCHEDULABLE'
                ];
            }

            $duration = $newDuration ?: $booking->duration;

            // Check if new time slot is available - COMMENTED OUT
            // if (!$this->availabilityService->isStaffAvailable(
            //     $booking->staff_id,
            //     $newStartTime,
            //     $duration,
            //     $booking->id
            // )) {
            //     return [
            //         'success' => false,
            //         'message' => 'The new time slot is not available',
            //         'code' => 'TIME_SLOT_UNAVAILABLE'
            //     ];
            // }

            // Reschedule booking in transaction
            $rescheduledBooking = DB::transaction(function () use ($booking, $newStartTime, $duration) {
                return $booking->reschedule($newStartTime, $duration);
            });

            // Send notifications
            $this->sendBookingNotifications($rescheduledBooking, 'rescheduled');

            return [
                'success' => true,
                'message' => 'Booking rescheduled successfully',
                'booking' => $rescheduledBooking->load(['customer', 'staff', 'service', 'location', 'status'])
            ];

        } catch (\Exception $e) {
            Log::error('Booking reschedule failed', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
                'new_start_time' => $newStartTime->toISOString()
            ]);

            return [
                'success' => false,
                'message' => 'Failed to reschedule booking: ' . $e->getMessage(),
                'code' => 'BOOKING_RESCHEDULE_FAILED'
            ];
        }
    }

    /**
     * Get available time slots for booking
     */
    public function getAvailableTimeSlots(int $serviceId, int $staffId, string $date, int $locationId = null): array
    {
        try {
            $service = Service::find($serviceId);
            $staff = Staff::find($staffId);

            if (!$service || !$staff) {
                return [];
            }

            // Check if staff can provide this service
            if (!$staff->canProvideService($serviceId)) {
                return [];
            }

            // Check if staff works at this location (if specified)
            if ($locationId && !$staff->isAvailableAtLocation($locationId)) {
                return [];
            }

            // Get service duration for this staff member
            $duration = $staff->getServiceDuration($serviceId) ?: $service->duration;

            // Get available slots from staff
            $slots = $staff->getAvailableBookingSlots($date, $duration);

            // Add pricing information
            foreach ($slots as &$slot) {
                $slot['service_id'] = $serviceId;
                $slot['staff_id'] = $staffId;
                $slot['duration'] = $duration;
                $slot['price'] = $staff->getServicePrice($serviceId) ?: $service->price;
            }

            return $slots;

        } catch (\Exception $e) {
            Log::error('Failed to get available time slots', [
                'service_id' => $serviceId,
                'staff_id' => $staffId,
                'date' => $date,
                'error' => $e->getMessage()
            ]);

            return [];
        }
    }

    /**
     * Get booking statistics for a date range
     */
    public function getBookingStats(Carbon $startDate, Carbon $endDate): array
    {
        try {
            $tenantId = $this->tenantManager->getTenantId();

            return [
                'total_bookings' => $this->bookingRepository->getBookingsCountByDateRange($startDate, $endDate),
                'confirmed_bookings' => $this->bookingRepository->getConfirmedBookingsCount($startDate, $endDate),
                'cancelled_bookings' => $this->bookingRepository->getCancelledBookingsCount($startDate, $endDate),
                'completed_bookings' => $this->bookingRepository->getCompletedBookingsCount($startDate, $endDate),
                'total_revenue' => $this->bookingRepository->getTotalRevenue($startDate, $endDate),
                'average_booking_value' => $this->bookingRepository->getAverageBookingValue($startDate, $endDate),
                'popular_services' => $this->bookingRepository->getPopularServices($startDate, $endDate, 5),
                'top_staff' => $this->bookingRepository->getTopStaffByBookings($startDate, $endDate, 5),
            ];

        } catch (\Exception $e) {
            Log::error('Failed to get booking statistics', [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'error' => $e->getMessage()
            ]);

            return [];
        }
    }

    /**
     * Validate booking data
     */
    protected function validateBookingData(array $data, Booking $existingBooking = null): array
    {
        $rules = [
            'customer_id' => 'required|exists:users,id',
            'location_id' => 'required|exists:locations,id',
            'staff_id' => 'required|exists:staff,id',
            'service_id' => 'required|exists:services,id',
            'start_time' => 'required|date|after:now',
            'customer_notes' => 'nullable|string|max:500',
            'staff_notes' => 'nullable|string|max:500',
        ];

        // If updating, allow start_time to be in the past for completed bookings
        if ($existingBooking) {
            $rules['start_time'] = 'required|date';
        }

        $validated = validator($data, $rules)->validate();

        // Calculate end time and duration
        $service = Service::find($validated['service_id']);
        $staff = Staff::find($validated['staff_id']);

        $duration = $staff->getServiceDuration($validated['service_id']) ?: $service->duration;
        $price = $staff->getServicePrice($validated['service_id']) ?: $service->price;

        $startTime = Carbon::parse($validated['start_time']);
        $endTime = $startTime->copy()->addMinutes($duration);

        return array_merge($validated, [
            'tenant_id' => $this->tenantManager->getTenantId(),
            'duration' => $duration,
            'price' => $price,
            'end_time' => $endTime,
            'booking_status_id' => $this->getDefaultBookingStatusId(),
        ]);
    }

    /**
     * Check if time slot is available
     */
    protected function isTimeSlotAvailable(array $data, int $excludeBookingId = null): bool
    {
        return $this->availabilityService->isStaffAvailable(
            $data['staff_id'],
            Carbon::parse($data['start_time']),
            $data['duration'],
            $excludeBookingId
        );
    }

    /**
     * Check if time slot has changed
     */
    protected function isTimeSlotChanged(Booking $booking, array $newData): bool
    {
        return $booking->staff_id != $newData['staff_id'] ||
               $booking->start_time->ne(Carbon::parse($newData['start_time'])) ||
               $booking->duration != $newData['duration'];
    }

    /**
     * Create booking record
     */
    protected function createBookingRecord(array $data): Booking
    {
        $booking = $this->bookingRepository->create($data);

        // Add initial history record
        $booking->addHistory(
            $data['booking_status_id'],
            auth()->user() ?: User::find($data['customer_id']),
            'Booking created'
        );

        return $booking;
    }

    /**
     * Update booking record
     */
    protected function updateBookingRecord(Booking $booking, array $data): Booking
    {
        $booking->update($data);

        // Add history record for update
        $booking->addHistory(
            $data['booking_status_id'],
            auth()->user(),
            'Booking updated'
        );

        return $booking;
    }

    /**
     * Send booking notifications
     */
    protected function sendBookingNotifications(Booking $booking, string $event): void
    {
        try {
            // This would integrate with your notification system
            // For now, just log the event
            Log::info("Booking {$event}", [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'customer_id' => $booking->customer_id,
                'staff_id' => $booking->staff_id,
                'event' => $event
            ]);

            // You could dispatch events here for email/SMS notifications
            // event(new BookingCreated($booking));
            // event(new BookingUpdated($booking));
            // event(new BookingCancelled($booking));

        } catch (\Exception $e) {
            Log::warning('Failed to send booking notifications', [
                'booking_id' => $booking->id,
                'event' => $event,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get default booking status ID
     */
    protected function getDefaultBookingStatusId(): int
    {
        // This could be configurable per tenant
        $defaultStatus = BookingStatus::where('slug', 'pending')->first();
        return $defaultStatus?->id ?: 1;
    }
}
<?php

namespace App\Services;

use App\Models\V1\Staff\Staff;
use App\Models\V1\Service\Service;
use App\Models\V1\Location\Location;
use App\Models\V1\Booking\Booking;
use App\Repositories\Interfaces\BookingRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AvailabilityService
{
    protected BookingRepositoryInterface $bookingRepository;

    public function __construct(BookingRepositoryInterface $bookingRepository)
    {
        $this->bookingRepository = $bookingRepository;
    }

    /**
     * Check if a staff member is available at a specific time
     */
    public function isStaffAvailable(int $staffId, Carbon $dateTime, int $durationMinutes, int $excludeBookingId = null): bool
    {
        $staff = Staff::find($staffId);
        if (!$staff || !$staff->is_active) {
            return false;
        }

        $endTime = $dateTime->copy()->addMinutes($durationMinutes);

        // Check basic schedule availability
        if (!$staff->isAvailableAt($dateTime, $durationMinutes)) {
            return false;
        }

        // Check for booking conflicts
        return !$this->bookingRepository->hasConflicts($staffId, $dateTime, $endTime, $excludeBookingId);
    }

    /**
     * Get available time slots for a service with a specific staff member
     */
    public function getAvailableSlots(int $serviceId, int $staffId, string $date, int $slotInterval = 30): array
    {
        $service = Service::find($serviceId);
        $staff = Staff::find($staffId);

        if (!$service || !$staff) {
            return [];
        }

        // Check if staff can provide this service
        if (!$staff->canProvideService($serviceId)) {
            return [];
        }

        // Get service duration for this staff member
        $duration = $staff->getServiceDuration($serviceId) ?: $service->duration;

        // Get available slots from staff schedule
        return $staff->getAvailableBookingSlots($date, $duration, $slotInterval);
    }

    /**
     * Get available slots for any staff member who can provide the service
     */
    public function getAvailableSlotsForService(int $serviceId, string $date, int $locationId = null, int $slotInterval = 30): array
    {
        $service = Service::find($serviceId);
        if (!$service) {
            return [];
        }

        // Get staff who can provide this service
        $staffQuery = $service->staff()->active();

        // Filter by location if specified
        if ($locationId) {
            $staffQuery->whereHas('locations', function($q) use ($locationId) {
                $q->where('location_id', $locationId);
            });
        }

        $availableStaff = $staffQuery->get();
        $allSlots = [];

        foreach ($availableStaff as $staff) {
            $staffSlots = $this->getAvailableSlots($serviceId, $staff->id, $date, $slotInterval);

            foreach ($staffSlots as $slot) {
                $slot['staff_id'] = $staff->id;
                $slot['staff_name'] = $staff->getDisplayName();
                $allSlots[] = $slot;
            }
        }

        // Sort by time
        usort($allSlots, function($a, $b) {
            return strcmp($a['start_time'], $b['start_time']);
        });

        return $allSlots;
    }

    /**
     * Get available slots for multiple days
     */
    public function getAvailableSlotsForDateRange(int $serviceId, Carbon $startDate, Carbon $endDate, int $staffId = null, int $locationId = null): array
    {
        $slots = [];
        $currentDate = $startDate->copy();

        while ($currentDate <= $endDate) {
            $dateString = $currentDate->format('Y-m-d');

            $daySlots = $staffId
                ? $this->getAvailableSlots($serviceId, $staffId, $dateString)
                : $this->getAvailableSlotsForService($serviceId, $dateString, $locationId);

            if (!empty($daySlots)) {
                $slots[$dateString] = $daySlots;
            }

            $currentDate->addDay();
        }

        return $slots;
    }

    /**
     * Find the next available slot for a service
     */
    public function getNextAvailableSlot(int $serviceId, int $staffId = null, int $locationId = null, Carbon $afterDateTime = null): ?array
    {
        $afterDateTime = $afterDateTime ?: now();
        $service = Service::find($serviceId);

        if (!$service) {
            return null;
        }

        $maxSearchDays = 30;
        $searchDate = $afterDateTime->copy()->startOfDay();

        for ($day = 0; $day < $maxSearchDays; $day++) {
            $dateString = $searchDate->format('Y-m-d');

            $slots = $staffId
                ? $this->getAvailableSlots($serviceId, $staffId, $dateString)
                : $this->getAvailableSlotsForService($serviceId, $dateString, $locationId);

            foreach ($slots as $slot) {
                $slotDateTime = Carbon::parse($slot['datetime']);
                if ($slotDateTime > $afterDateTime) {
                    return $slot;
                }
            }

            $searchDate->addDay();
        }

        return null;
    }

    /**
     * Check location availability for a specific time
     */
    public function isLocationAvailable(int $locationId, Carbon $dateTime, int $durationMinutes): bool
    {
        $location = Location::find($locationId);
        if (!$location || !$location->is_active) {
            return false;
        }

        // Check if location can accept more bookings
        if (!$location->canAcceptMoreBookings()) {
            return false;
        }

        // Check location schedule availability
        return $location->isAvailableAt($dateTime, $durationMinutes);
    }

    /**
     * Get staff availability summary for a date
     */
    public function getStaffAvailabilitySummary(int $staffId, string $date): array
    {
        $staff = Staff::find($staffId);
        if (!$staff) {
            return [];
        }

        $schedule = $staff->getScheduleForDate(Carbon::parse($date));
        if (!$schedule || !$schedule->is_available) {
            return [
                'available' => false,
                'reason' => 'Not scheduled to work',
                'working_hours' => null,
                'total_slots' => 0,
                'booked_slots' => 0,
                'available_slots' => 0
            ];
        }

        // Calculate total possible slots
        $workingMinutes = Carbon::parse($schedule->end_time)->diffInMinutes(Carbon::parse($schedule->start_time));
        $averageServiceDuration = 60; // Default service duration
        $totalSlots = floor($workingMinutes / $averageServiceDuration);

        // Get booked slots
        $bookedSlots = $this->bookingRepository->getStaffBookingsForDate($staffId, $date)->count();
        $availableSlots = max(0, $totalSlots - $bookedSlots);

        return [
            'available' => true,
            'working_hours' => [
                'start' => $schedule->start_time,
                'end' => $schedule->end_time
            ],
            'total_slots' => $totalSlots,
            'booked_slots' => $bookedSlots,
            'available_slots' => $availableSlots,
            'utilization_rate' => $totalSlots > 0 ? ($bookedSlots / $totalSlots) * 100 : 0
        ];
    }

    /**
     * Get availability heatmap for a date range
     */
    public function getAvailabilityHeatmap(Carbon $startDate, Carbon $endDate, int $serviceId = null, int $locationId = null): array
    {
        $heatmap = [];
        $currentDate = $startDate->copy();

        while ($currentDate <= $endDate) {
            $dateString = $currentDate->format('Y-m-d');

            // Get all staff for the location or service
            $staffQuery = Staff::active();

            if ($serviceId) {
                $staffQuery->whereHas('services', function($q) use ($serviceId) {
                    $q->where('service_id', $serviceId);
                });
            }

            if ($locationId) {
                $staffQuery->whereHas('locations', function($q) use ($locationId) {
                    $q->where('location_id', $locationId);
                });
            }

            $staff = $staffQuery->get();
            $totalCapacity = 0;
            $totalBooked = 0;

            foreach ($staff as $staffMember) {
                $summary = $this->getStaffAvailabilitySummary($staffMember->id, $dateString);
                if ($summary['available']) {
                    $totalCapacity += $summary['total_slots'];
                    $totalBooked += $summary['booked_slots'];
                }
            }

            $availabilityPercentage = $totalCapacity > 0 ? (($totalCapacity - $totalBooked) / $totalCapacity) * 100 : 0;

            $heatmap[$dateString] = [
                'date' => $dateString,
                'total_capacity' => $totalCapacity,
                'total_booked' => $totalBooked,
                'available_slots' => $totalCapacity - $totalBooked,
                'availability_percentage' => round($availabilityPercentage, 1),
                'status' => $this->getAvailabilityStatus($availabilityPercentage)
            ];

            $currentDate->addDay();
        }

        return $heatmap;
    }

    /**
     * Get capacity utilization for a specific period
     */
    public function getCapacityUtilization(Carbon $startDate, Carbon $endDate, int $locationId = null): array
    {
        $staff = Staff::active();

        if ($locationId) {
            $staff = $staff->whereHas('locations', function($q) use ($locationId) {
                $q->where('location_id', $locationId);
            });
        }

        $totalStaff = $staff->count();
        $workingDays = $this->getWorkingDaysBetween($startDate, $endDate);

        // Assuming 8 hours per day, 2 bookings per hour average
        $theoreticalCapacity = $totalStaff * $workingDays * 16; // 16 slots per day per staff

        $actualBookings = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('status', function($q) {
                $q->whereIn('slug', ['confirmed', 'completed']);
            });

        if ($locationId) {
            $actualBookings = $actualBookings->where('location_id', $locationId);
        }

        $actualBookings = $actualBookings->count();

        $utilizationRate = $theoreticalCapacity > 0 ? ($actualBookings / $theoreticalCapacity) * 100 : 0;

        return [
            'theoretical_capacity' => $theoreticalCapacity,
            'actual_bookings' => $actualBookings,
            'utilization_rate' => round($utilizationRate, 1),
            'available_capacity' => $theoreticalCapacity - $actualBookings,
            'period_days' => $workingDays,
            'staff_count' => $totalStaff
        ];
    }

    /**
     * Get optimal booking times based on historical data
     */
    public function getOptimalBookingTimes(int $serviceId, int $daysToAnalyze = 30): array
    {
        $service = Service::find($serviceId);
        if (!$service) {
            return [];
        }

        // Analyze booking patterns for the service
        $bookingTimes = Booking::where('service_id', $serviceId)
            ->where('start_time', '>=', now()->subDays($daysToAnalyze))
            ->whereHas('status', function($q) {
                $q->where('slug', 'completed');
            })
            ->selectRaw('HOUR(start_time) as hour, COUNT(*) as booking_count')
            ->groupBy('hour')
            ->orderBy('booking_count', 'desc')
            ->get();

        return $bookingTimes->map(function($item) {
            return [
                'hour' => $item->hour,
                'time_slot' => sprintf('%02d:00 - %02d:00', $item->hour, $item->hour + 1),
                'booking_count' => $item->booking_count,
                'popularity_score' => $this->calculatePopularityScore($item->booking_count, $item->hour)
            ];
        })->toArray();
    }

    /**
     * Calculate popularity score for a time slot
     */
    private function calculatePopularityScore(int $bookingCount, int $hour): float
    {
        // Weight based on business hours (9-17 are prime, evening slots get bonus)
        $hourWeight = match (true) {
            $hour >= 9 && $hour <= 12 => 1.2, // Morning prime
            $hour >= 13 && $hour <= 17 => 1.0, // Afternoon standard
            $hour >= 18 && $hour <= 20 => 1.1, // Evening bonus
            default => 0.8 // Off-peak
        };

        return $bookingCount * $hourWeight;
    }

    /**
     * Get availability status based on percentage
     */
    private function getAvailabilityStatus(float $percentage): string
    {
        return match (true) {
            $percentage >= 75 => 'high',
            $percentage >= 50 => 'medium',
            $percentage >= 25 => 'low',
            default => 'full'
        };
    }

    /**
     * Calculate working days between two dates
     */
    private function getWorkingDaysBetween(Carbon $startDate, Carbon $endDate): int
    {
        $days = 0;
        $current = $startDate->copy();

        while ($current <= $endDate) {
            // Assuming Monday-Saturday are working days (adjust as needed)
            if ($current->dayOfWeek >= 1 && $current->dayOfWeek <= 6) {
                $days++;
            }
            $current->addDay();
        }

        return $days;
    }
}
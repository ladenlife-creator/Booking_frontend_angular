<?php

namespace App\Http\Controllers\V1\Admin\Tenant;

use App\Http\Controllers\Controller;
use App\Models\V1\Role\Role;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Tenant\TenantUser;
use App\Services\TenantManager;
use App\Repositories\Interfaces\BookingRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\StaffRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\LocationRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class TenantDashboardController extends Controller
{
    protected TenantManager $tenantManager;
    protected BookingRepositoryInterface $bookingRepository;
    protected UserRepositoryInterface $userRepository;
    protected StaffRepositoryInterface $staffRepository;
    protected ServiceRepositoryInterface $serviceRepository;
    protected LocationRepositoryInterface $locationRepository;

    public function __construct(
        TenantManager $tenantManager,
        BookingRepositoryInterface $bookingRepository,
        UserRepositoryInterface $userRepository,
        StaffRepositoryInterface $staffRepository,
        ServiceRepositoryInterface $serviceRepository,
        LocationRepositoryInterface $locationRepository
    ) {
        $this->tenantManager = $tenantManager;
        $this->bookingRepository = $bookingRepository;
        $this->userRepository = $userRepository;
        $this->staffRepository = $staffRepository;
        $this->serviceRepository = $serviceRepository;
        $this->locationRepository = $locationRepository;
    }

    /**
     * Get main dashboard data
     */
    public function index(Request $request): JsonResponse
    {
        try {
            Log::info('Attempting to load dashboard data');

            $user = Auth::user();
            if (!$user) {
                Log::error('User not authenticated');
                return response()->json([
                    'message' => 'User not authenticated',
                    'error' => 'Authentication required. Please log in again.'
                ], 401);
            }

            // Get tenant with better error handling
            $tenant = $this->getUserTenant($user);
            if (!$tenant) {
                Log::error('Tenant not found for user', ['user_id' => $user->id]);
                return response()->json([
                    'message' => 'Tenant not found',
                    'error' => 'No tenant associated with this user account.'
                ], 404);
            }

            $userRole = $this->getUserPrimaryRole($user);
            if (!$userRole) {
                Log::error('User role not found', ['user_id' => $user->id]);
                return response()->json([
                    'message' => 'User role not found',
                    'error' => 'User does not have an assigned role.'
                ], 403);
            }

            // Get dashboard data based on user role
            $dashboardData = [
                'tenant_info' => $this->getTenantInfo($user),
                'overview' => $this->getOverviewMetrics($user),
                'today_summary' => $this->getTodaySummary(),
                'recent_activity' => $this->getRecentActivity(),
                'quick_stats' => $this->getQuickStats(),
                'upcoming_bookings' => $this->getUpcomingBookings(),
                'notifications' => $this->getNotifications(),
                'user_context' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->identifier,
                        'role' => $userRole
                    ],
                    'tenant' => [
                        'id' => $tenant->id ?? null,
                        'name' => $tenant->name ?? null,
                        'business_type' => $tenant->business_type ?? null
                    ]
                ]
            ];

            // Add role-specific data
            if (in_array($userRole, ['admin', 'owner'])) {
                $dashboardData['admin_metrics'] = $this->getAdminMetrics();
                $dashboardData['performance_charts'] = $this->getPerformanceCharts();
                $dashboardData['staff_overview'] = $this->getStaffOverview();
            }

            if ($userRole === 'staff') {
                $staff = $user->staff;
                if ($staff) {
                    $dashboardData['staff_metrics'] = $this->getStaffMetrics($staff->id);
                    $dashboardData['my_schedule'] = $this->getStaffSchedule($staff->id);
                }
            }

            return response()->json([
                'data' => $dashboardData
            ]);
        } catch (\Exception $e) {
            Log::error('Dashboard data loading failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'line' => $e->getLine(),
                'file' => $e->getFile()
            ]);

            return response()->json([
                'message' => 'Failed to load dashboard',
                'error' => $e->getMessage(),
                'debug' => [
                    'line' => $e->getLine(),
                    'file' => basename($e->getFile())
                ]
            ], 500);
        }
    }

    /**
     * Get user tenant with better error handling
     */
    private function getUserTenant($user): ?Tenant
    {
        try {
            if ($user->role_id === 2) {
                return Tenant::where('owner_id', $user->id)->first();
            } else {
                $tenantUser = TenantUser::where('user_id', $user->id)->first();
                return $tenantUser ? Tenant::find($tenantUser->tenant_id) : null;
            }
        } catch (\Exception $e) {
            Log::error('Error getting user tenant', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Enhanced user role lookup with better error handling
     */
    private function getUserPrimaryRole($user): ?string
    {
        try {
            if (!$user || !$user->role_id) {
                return null;
            }

            $role = Role::find($user->role_id);
            return $role?->name;
        } catch (\Exception $e) {
            Log::error('Error getting user role', [
                'user_id' => $user->id ?? 'unknown',
                'role_id' => $user->role_id ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Get detailed statistics
     */
    public function getStats(Request $request): JsonResponse
    {
        try {
            $period = $request->input('period', 'month'); // day, week, month, quarter, year
            $startDate = $this->getStartDateForPeriod($period);
            $endDate = now();

            $stats = [
                'booking_stats' => $this->bookingRepository->getBookingStats($startDate, $endDate),
                'revenue_stats' => $this->getRevenueStats($startDate, $endDate),
                'customer_stats' => $this->getCustomerStats($startDate, $endDate),
                'staff_stats' => $this->getStaffStats($startDate, $endDate),
                'service_stats' => $this->getServiceStats($startDate, $endDate),
                'location_stats' => $this->getLocationStats($startDate, $endDate),
                'trends' => $this->getTrends($startDate, $endDate),
                'comparisons' => $this->getPeriodComparisons($period),
            ];

            return response()->json([
                'data' => $stats,
                'meta' => [
                    'period' => $period,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString()
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Stats loading failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'Failed to load statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get tenant information with better error handling
     */
    private function getTenantInfo($user): array
    {
        try {
            $tenant = $this->getUserTenant($user);

            if (!$tenant) {
                return [
                    'name' => null,
                    'business_type' => null,
                    'domain' => null,
                    'is_active' => false,
                    'subscription_status' => 'inactive',
                    'trial_days_remaining' => null,
                ];
            }

            return [
                'name' => $tenant->name,
                'business_type' => $tenant->business_type,
                'domain' => $tenant->domain,
                'is_active' => $tenant->is_active,
                'subscription_status' => $this->getTenantSubscriptionStatus($tenant),
                'trial_days_remaining' => $this->getTenantTrialDaysRemaining($tenant),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting tenant info', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);

            return [
                'name' => null,
                'business_type' => null,
                'domain' => null,
                'is_active' => false,
                'subscription_status' => 'error',
                'trial_days_remaining' => null,
            ];
        }
    }

    /**
     * Get tenant subscription status safely
     */
    private function getTenantSubscriptionStatus($tenant): string
    {
        try {
            if (method_exists($tenant, 'hasActiveSubscription') && $tenant->hasActiveSubscription()) {
                return 'active';
            }
            return 'trial';
        } catch (\Exception $e) {
            Log::warning('Error checking subscription status', ['error' => $e->getMessage()]);
            return 'unknown';
        }
    }

    /**
     * Get tenant trial days remaining safely
     */
    private function getTenantTrialDaysRemaining($tenant): ?int
    {
        try {
            if (method_exists($tenant, 'isOnTrial') && $tenant->isOnTrial() && $tenant->trial_ends_at) {
                return $tenant->trial_ends_at->diffInDays(now());
            }
            return null;
        } catch (\Exception $e) {
            Log::warning('Error checking trial days', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Get overview metrics with better error handling
     */
    private function getOverviewMetrics($user): array
    {
        try {
            $tenant = $this->getUserTenant($user);

            if (!$tenant) {
                return $this->getDefaultOverviewMetrics();
            }

            $today = now();
            $thisMonth = now()->startOfMonth();

            return [
                'total_bookings_today' => $this->safeRepositoryCall(function() {
                    return $this->bookingRepository->getTodaysBookings()->count();
                }, 0),
                'total_bookings_this_month' => $this->safeRepositoryCall(function() use ($thisMonth, $today) {
                    return $this->bookingRepository->getBookingsCountByDateRange($thisMonth, $today);
                }, 0),
                'total_revenue_this_month' => $this->safeRepositoryCall(function() use ($thisMonth, $today) {
                    return $this->bookingRepository->getTotalRevenue($thisMonth, $today);
                }, 0),
                'total_customers' => $this->safeRepositoryCall(function() use ($tenant) {
                    return $this->userRepository->getByTenant($tenant->id)->count();
                }, 0),
                'active_staff' => $this->safeRepositoryCall(function() {
                    return $this->staffRepository->getActive()->count();
                }, 0),
                'total_services' => $this->safeRepositoryCall(function() {
                    return $this->serviceRepository->getActive()->count();
                }, 0),
                'total_locations' => $this->safeRepositoryCall(function() {
                    return $this->locationRepository->getActive()->count();
                }, 0),
                'completion_rate' => $this->safeRepositoryCall(function() use ($thisMonth, $today) {
                    return $this->calculateCompletionRate($thisMonth, $today);
                }, 0),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting overview metrics', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);

            return $this->getDefaultOverviewMetrics();
        }
    }

    /**
     * Safe repository call wrapper
     */
    private function safeRepositoryCall(callable $callback, $default = null)
    {
        try {
            return $callback();
        } catch (\Exception $e) {
            Log::warning('Repository call failed', ['error' => $e->getMessage()]);
            return $default;
        }
    }

    /**
     * Get default overview metrics
     */
    private function getDefaultOverviewMetrics(): array
    {
        return [
            'total_bookings_today' => 0,
            'total_bookings_this_month' => 0,
            'total_revenue_this_month' => 0,
            'total_customers' => 0,
            'active_staff' => 0,
            'total_services' => 0,
            'total_locations' => 0,
            'completion_rate' => 0,
        ];
    }

    /**
     * Get today's summary with error handling
     */
    private function getTodaySummary(): array
    {
        try {
            $todayBookings = $this->bookingRepository->getTodaysBookings(['customer', 'staff.user', 'service', 'status']);

            $summary = [
                'total_bookings' => $todayBookings->count(),
                'confirmed_bookings' => $todayBookings->where('status.slug', 'confirmed')->count(),
                'completed_bookings' => $todayBookings->where('status.slug', 'completed')->count(),
                'cancelled_bookings' => $todayBookings->where('status.slug', 'cancelled')->count(),
                'revenue_today' => $todayBookings->where('status.slug', 'completed')->sum('price'),
                'staff_working_today' => $this->safeRepositoryCall(function() {
                    return $this->staffRepository->getWorkingToday()->count();
                }, 0),
                'next_booking' => $this->getNextBooking(),
                'capacity_utilization' => $this->calculateTodayCapacityUtilization(),
            ];

            return $summary;
        } catch (\Exception $e) {
            Log::error('Error getting today summary', ['error' => $e->getMessage()]);
            return [
                'total_bookings' => 0,
                'confirmed_bookings' => 0,
                'completed_bookings' => 0,
                'cancelled_bookings' => 0,
                'revenue_today' => 0,
                'staff_working_today' => 0,
                'next_booking' => null,
                'capacity_utilization' => 0,
            ];
        }
    }

    /**
     * Get recent activity with error handling
     */
    private function getRecentActivity(): array
    {
        try {
            $recentBookings = $this->bookingRepository->getAllWithFilters(
                ['start_date' => now()->subDays(7)->format('Y-m-d')],
                ['customer', 'staff.user', 'service', 'status'],
                10
            );

            $activities = [];

            foreach ($recentBookings->items() as $booking) {
                $activities[] = [
                    'type' => 'booking',
                    'action' => strtolower($booking->status->name ?? 'unknown'),
                    'description' => "Booking for {$booking->service->name} with {$booking->staff->user->name}",
                    'customer' => $booking->customer->name ?? 'Unknown',
                    'timestamp' => $booking->created_at,
                    'booking_id' => $booking->id
                ];
            }

            return array_slice($activities, 0, 10);
        } catch (\Exception $e) {
            Log::error('Error getting recent activity', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get quick stats with error handling
     */
    private function getQuickStats(): array
    {
        try {
            $thisWeek = now()->startOfWeek();
            $lastWeek = now()->subWeek()->startOfWeek();

            $thisWeekBookings = $this->safeRepositoryCall(function() use ($thisWeek) {
                return $this->bookingRepository->getBookingsCountByDateRange($thisWeek, now());
            }, 0);

            $lastWeekBookings = $this->safeRepositoryCall(function() use ($lastWeek) {
                return $this->bookingRepository->getBookingsCountByDateRange($lastWeek, $lastWeek->copy()->endOfWeek());
            }, 0);

            $thisWeekRevenue = $this->safeRepositoryCall(function() use ($thisWeek) {
                return $this->bookingRepository->getTotalRevenue($thisWeek, now());
            }, 0);

            $lastWeekRevenue = $this->safeRepositoryCall(function() use ($lastWeek) {
                return $this->bookingRepository->getTotalRevenue($lastWeek, $lastWeek->copy()->endOfWeek());
            }, 0);

            return [
                'bookings_this_week' => $thisWeekBookings,
                'bookings_change' => $this->calculatePercentageChange($lastWeekBookings, $thisWeekBookings),
                'revenue_this_week' => $thisWeekRevenue,
                'revenue_change' => $this->calculatePercentageChange($lastWeekRevenue, $thisWeekRevenue),
                'average_booking_value' => $thisWeekBookings > 0 ? $thisWeekRevenue / $thisWeekBookings : 0,
                'customer_satisfaction' => 4.5, // This would come from a rating system
            ];
        } catch (\Exception $e) {
            Log::error('Error getting quick stats', ['error' => $e->getMessage()]);
            return [
                'bookings_this_week' => 0,
                'bookings_change' => 0,
                'revenue_this_week' => 0,
                'revenue_change' => 0,
                'average_booking_value' => 0,
                'customer_satisfaction' => 0,
            ];
        }
    }

    /**
     * Get upcoming bookings with error handling
     */
    private function getUpcomingBookings(): array
    {
        try {
            $upcomingBookings = $this->bookingRepository->getUpcomingBookings(3, [
                'customer',
                'staff.user',
                'service',
                'location',
                'status'
            ]);

            return $upcomingBookings->take(5)->map(function ($booking) {
                return [
                    'id' => $booking->id,
                    'booking_number' => $booking->booking_number ?? null,
                    'customer_name' => $booking->customer->name ?? 'Unknown',
                    'staff_name' => $booking->staff->user->name ?? 'Unknown',
                    'service_name' => $booking->service->name ?? 'Unknown',
                    'location_name' => $booking->location->name ?? 'Unknown',
                    'start_time' => $booking->start_time,
                    'duration' => method_exists($booking, 'getFormattedDuration') ? $booking->getFormattedDuration() : 'N/A',
                    'status' => $booking->status->name ?? 'Unknown',
                    'status_color' => $booking->status->color_hex ?? '#000000',
                ];
            })->toArray();
        } catch (\Exception $e) {
            Log::error('Error getting upcoming bookings', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get notifications with error handling
     */
    private function getNotifications(): array
    {
        try {
            $notifications = [];

            // Check for overdue bookings
            $overdueBookings = $this->safeRepositoryCall(function() {
                return $this->bookingRepository->getOverdueBookings();
            }, collect());

            if ($overdueBookings && $overdueBookings->count() > 0) {
                $notifications[] = [
                    'type' => 'warning',
                    'title' => 'Overdue Bookings',
                    'message' => "{$overdueBookings->count()} booking(s) are overdue and need attention",
                    'action_url' => '/bookings?status=overdue'
                ];
            }

            // Check for low capacity utilization
            $capacityUtilization = $this->calculateTodayCapacityUtilization();
            if ($capacityUtilization < 50) {
                $notifications[] = [
                    'type' => 'info',
                    'title' => 'Low Capacity Utilization',
                    'message' => "Today's capacity utilization is {$capacityUtilization}%. Consider promotional activities.",
                    'action_url' => '/reports/capacity'
                ];
            }

            return array_slice($notifications, 0, 5);
        } catch (\Exception $e) {
            Log::error('Error getting notifications', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get admin-specific metrics with error handling
     */
    private function getAdminMetrics(): array
    {
        try {
            $thisMonth = now()->startOfMonth();

            return [
                'monthly_goals' => [
                    'bookings_target' => 500,
                    'bookings_current' => $this->safeRepositoryCall(function() use ($thisMonth) {
                        return $this->bookingRepository->getBookingsCountByDateRange($thisMonth, now());
                    }, 0),
                    'revenue_target' => 15000,
                    'revenue_current' => $this->safeRepositoryCall(function() use ($thisMonth) {
                        return $this->bookingRepository->getTotalRevenue($thisMonth, now());
                    }, 0),
                ],
                'staff_performance' => $this->safeRepositoryCall(function() {
                    return $this->getTopStaffPerformance();
                }, []),
                'service_popularity' => $this->safeRepositoryCall(function() {
                    return $this->getPopularServices();
                }, []),
                'customer_retention' => $this->safeRepositoryCall(function() {
                    return $this->getCustomerRetentionMetrics();
                }, []),
                'operational_efficiency' => $this->safeRepositoryCall(function() {
                    return $this->getOperationalEfficiency();
                }, []),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting admin metrics', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get performance charts data with error handling
     */
    private function getPerformanceCharts(): array
    {
        try {
            $last30Days = now()->subDays(30);

            return [
                'booking_trends' => $this->safeRepositoryCall(function() use ($last30Days) {
                    return $this->bookingRepository->getBookingTrends($last30Days, now(), 'day');
                }, []),
                'revenue_trends' => $this->safeRepositoryCall(function() use ($last30Days) {
                    return $this->getRevenueTrends($last30Days, now());
                }, []),
                'service_breakdown' => $this->safeRepositoryCall(function() use ($last30Days) {
                    return $this->getServiceBreakdown($last30Days, now());
                }, []),
                'hourly_distribution' => $this->safeRepositoryCall(function() {
                    return $this->getHourlyBookingDistribution();
                }, []),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting performance charts', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get staff overview with error handling
     */
    private function getStaffOverview(): array
    {
        try {
            return [
                'total_staff' => $this->safeRepositoryCall(function() {
                    return $this->staffRepository->getActive()->count();
                }, 0),
                'staff_working_today' => $this->safeRepositoryCall(function() {
                    return $this->staffRepository->getWorkingToday()->count();
                }, 0),
                'top_performers' => $this->safeRepositoryCall(function() {
                    return $this->staffRepository->getTopPerformers(5, 'revenue');
                }, []),
                'utilization_rates' => $this->safeRepositoryCall(function() {
                    return $this->getStaffUtilizationRates();
                }, []),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting staff overview', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get staff-specific metrics with error handling
     */
    private function getStaffMetrics(int $staffId): array
    {
        try {
            $thisMonth = now()->startOfMonth();

            return [
                'monthly_bookings' => $this->safeRepositoryCall(function() use ($staffId, $thisMonth) {
                    return $this->staffRepository->getRevenueData($staffId, $thisMonth->format('Y-m-d'), now()->format('Y-m-d'));
                }, []),
                'utilization' => $this->safeRepositoryCall(function() use ($staffId, $thisMonth) {
                    return $this->staffRepository->getUtilizationData($staffId, $thisMonth->format('Y-m-d'), now()->format('Y-m-d'));
                }, []),
                'customer_ratings' => $this->safeRepositoryCall(function() use ($staffId) {
                    return $this->staffRepository->getCustomerSatisfactionData($staffId);
                }, []),
                'commission_earned' => $this->safeRepositoryCall(function() use ($staffId, $thisMonth) {
                    return $this->staffRepository->getCommissionData($staffId, $thisMonth->format('Y-m-d'), now()->format('Y-m-d'));
                }, []),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting staff metrics', ['staff_id' => $staffId, 'error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get staff schedule for today with error handling
     */
    private function getStaffSchedule(int $staffId): array
    {
        try {
            $today = now()->format('Y-m-d');

            return [
                'today_bookings' => $this->safeRepositoryCall(function() use ($staffId, $today) {
                    return $this->bookingRepository->getStaffBookingsForDate($staffId, $today, ['customer', 'service']);
                }, []),
                'working_hours' => $this->getStaffWorkingHours($staffId, $today),
                'breaks' => $this->getStaffBreaks($staffId, $today),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting staff schedule', ['staff_id' => $staffId, 'error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get staff working hours for a specific date
     */
    private function getStaffWorkingHours(int $staffId, string $date): array
    {
        try {
            $staff = $this->staffRepository->find($staffId);

            if (!$staff) {
                return [];
            }

            // Get default working hours from staff settings
            $defaultHours = [
                'start_time' => $staff->default_start_time ?? '09:00',
                'end_time' => $staff->default_end_time ?? '18:00',
                'break_start' => $staff->default_break_start ?? '12:00',
                'break_end' => $staff->default_break_end ?? '13:00'
            ];

            // Get any custom hours for this specific date
            $customHours = method_exists($staff, 'workingHours') ?
                $staff->workingHours()->where('date', $date)->first() : null;

            if ($customHours) {
                return [
                    'start_time' => $customHours->start_time,
                    'end_time' => $customHours->end_time,
                    'break_start' => $customHours->break_start,
                    'break_end' => $customHours->break_end,
                    'is_custom' => true
                ];
            }

            return [
                'start_time' => $defaultHours['start_time'],
                'end_time' => $defaultHours['end_time'],
                'break_start' => $defaultHours['break_start'],
                'break_end' => $defaultHours['break_end'],
                'is_custom' => false
            ];
        } catch (\Exception $e) {
            Log::error('Error getting staff working hours', ['staff_id' => $staffId, 'error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get staff breaks for a specific date
     */
    private function getStaffBreaks(int $staffId, string $date): array
    {
        try {
            $staff = $this->staffRepository->find($staffId);

            if (!$staff || !method_exists($staff, 'breaks')) {
                return [];
            }

            // Get breaks for this specific date
            $breaks = $staff->breaks()->where('date', $date)->get();

            return $breaks->map(function ($break) {
                return [
                    'start_time' => $break->start_time,
                    'end_time' => $break->end_time,
                    'type' => $break->type,
                    'notes' => $break->notes
                ];
            })->toArray();
        } catch (\Exception $e) {
            Log::error('Error getting staff breaks', ['staff_id' => $staffId, 'error' => $e->getMessage()]);
            return [];
        }
    }

    // Helper methods
    private function getStartDateForPeriod(string $period): Carbon
    {
        return match ($period) {
            'day' => now()->startOfDay(),
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            'quarter' => now()->startOfQuarter(),
            'year' => now()->startOfYear(),
            default => now()->startOfMonth()
        };
    }

    private function calculatePercentageChange($oldValue, $newValue): float
    {
        if ($oldValue == 0) {
            return $newValue > 0 ? 100 : 0;
        }

        return (($newValue - $oldValue) / $oldValue) * 100;
    }

    private function calculateCompletionRate(Carbon $startDate, Carbon $endDate): float
    {
        try {
            $totalBookings = $this->bookingRepository->getBookingsCountByDateRange($startDate, $endDate);
            $completedBookings = $this->bookingRepository->getCompletedBookingsCount($startDate, $endDate);

            return $totalBookings > 0 ? ($completedBookings / $totalBookings) * 100 : 0;
        } catch (\Exception $e) {
            Log::error('Error calculating completion rate', ['error' => $e->getMessage()]);
            return 0;
        }
    }

    private function calculateTodayCapacityUtilization(): float
    {
        try {
            $totalCapacity = $this->staffRepository->getActive()->count() * 8; // 8 slots per staff
            $todayBookings = $this->bookingRepository->getTodaysBookings()->count();

            return $totalCapacity > 0 ? ($todayBookings / $totalCapacity) * 100 : 0;
        } catch (\Exception $e) {
            Log::error('Error calculating capacity utilization', ['error' => $e->getMessage()]);
            return 0;
        }
    }

    private function getNextBooking(): ?array
    {
        try {
            $nextBooking = $this->bookingRepository->getUpcomingBookings(1, ['customer', 'staff.user', 'service'])->first();

            if (!$nextBooking) {
                return null;
            }

            return [
                'id' => $nextBooking->id,
                'customer_name' => $nextBooking->customer->name ?? 'Unknown',
                'staff_name' => $nextBooking->staff->user->name ?? 'Unknown',
                'service_name' => $nextBooking->service->name ?? 'Unknown',
                'start_time' => $nextBooking->start_time,
                'time_until' => $nextBooking->start_time->diffForHumans(),
            ];
        } catch (\Exception $e) {
            Log::error('Error getting next booking', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Get staff dashboard data
     */
    public function getStaffDashboard(): JsonResponse
    {
        try {
            $user = Auth::user();

            if (!$user || !method_exists($user, 'isStaff') || !$user->isStaff()) {
                return response()->json([
                    'message' => 'User is not a staff member'
                ], 403);
            }

            $staff = $user->staff;
            if (!$staff) {
                return response()->json([
                    'message' => 'Staff profile not found'
                ], 404);
            }

            $dashboardData = [
                'staff_info' => [
                    'id' => $staff->id,
                    'name' => $user->name,
                    'email' => $user->identifier,
                    'role' => $user->getRole()?->name ?? 'professional'
                ],
                'today_summary' => $this->getTodaySummary(),
                'my_schedule' => $this->getStaffSchedule($staff->id),
                'my_metrics' => $this->getStaffMetrics($staff->id),
                'upcoming_bookings' => $this->getUpcomingBookings(),
                'recent_activity' => $this->getRecentActivity(),
                'notifications' => $this->getNotifications()
            ];

            return response()->json([
                'data' => $dashboardData
            ]);
        } catch (\Exception $e) {
            Log::error('Staff dashboard loading failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'Failed to load staff dashboard',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // Placeholder methods for missing functionality (you'll need to implement these)
    private function getRevenueStats($startDate, $endDate) { return []; }
    private function getCustomerStats($startDate, $endDate) { return []; }
    private function getStaffStats($startDate, $endDate) { return []; }
    private function getServiceStats($startDate, $endDate) { return []; }
    private function getLocationStats($startDate, $endDate) { return []; }
    private function getTrends($startDate, $endDate) { return []; }
    private function getPeriodComparisons($period) { return []; }
    private function getTopStaffPerformance() { return []; }
    private function getPopularServices() { return []; }
    private function getCustomerRetentionMetrics() { return []; }
    private function getOperationalEfficiency() { return []; }
    private function getRevenueTrends($startDate, $endDate) { return []; }
    private function getServiceBreakdown($startDate, $endDate) { return []; }
    private function getHourlyBookingDistribution() { return []; }
    private function getStaffUtilizationRates() { return []; }
}
<?php

namespace App\Http\Controllers\V1\Admin\Central;

use App\Http\Controllers\Controller;
use App\Repositories\Interfaces\TenantRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\BookingRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class AdminDasboardController extends Controller
{
    protected TenantRepositoryInterface $tenantRepository;
    protected UserRepositoryInterface $userRepository;
    protected BookingRepositoryInterface $bookingRepository;

    public function __construct(
        TenantRepositoryInterface $tenantRepository,
        UserRepositoryInterface $userRepository,
        BookingRepositoryInterface $bookingRepository
    ) {
        $this->tenantRepository = $tenantRepository;
        $this->userRepository = $userRepository;
        $this->bookingRepository = $bookingRepository;
    }

    /**
     * Get Super Admin dashboard data
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();

            $dashboardData = [
                'system_overview' => $this->getSystemOverview(),
                'tenant_metrics' => $this->getTenantMetrics(),
                'user_metrics' => $this->getUserMetrics(),
                'revenue_overview' => $this->getRevenueOverview(),
                'growth_trends' => $this->getGrowthTrends(),
                'top_tenants' => $this->getTopTenants(),
                'recent_activity' => $this->getRecentSystemActivity(),
                'system_health' => $this->getSystemHealth(),
                'alerts' => $this->getSystemAlerts(),
                'user_context' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'idenfifier' => $user->identifier,
                        'role' => 'super_admin'
                    ]
                ]
            ];

            return response()->json([
                'data' => $dashboardData
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to load admin dashboard',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get detailed system statistics
     */
    public function getStats(Request $request): JsonResponse
    {
        try {
            $period = $request->input('period', 'month');
            $startDate = $this->getStartDateForPeriod($period);
            $endDate = now();

            $stats = [
                'tenant_analytics' => $this->getTenantAnalytics($startDate, $endDate),
                'user_analytics' => $this->getUserAnalytics($startDate, $endDate),
                'booking_analytics' => $this->getBookingAnalytics($startDate, $endDate),
                'revenue_analytics' => $this->getRevenueAnalytics($startDate, $endDate),
                'growth_metrics' => $this->getGrowthMetrics($startDate, $endDate),
                'performance_metrics' => $this->getPerformanceMetrics($startDate, $endDate),
                'business_type_breakdown' => $this->getBusinessTypeBreakdown(),
                'geographic_distribution' => $this->getGeographicDistribution(),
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
            return response()->json([
                'message' => 'Failed to load system statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get system overview metrics
     */
    private function getSystemOverview(): array
    {
        return Cache::remember('admin_dashboard_overview', 300, function () {
            $today = now();
            $thisMonth = now()->startOfMonth();

            return [
                'total_tenants' => DB::table('tenants')->where('is_active', true)->count(),
                'active_tenants' => $this->getActiveTenants(),
                'total_users' => DB::table('users')->where('is_active', true)->count(),
                'new_tenants_this_month' => $this->getNewTenantsCount($thisMonth, $today),
                'new_users_this_month' => $this->getNewUsersCount($thisMonth, $today),
                'total_bookings_today' => $this->getTotalBookingsToday(),
                'system_revenue_this_month' => $this->getSystemRevenueThisMonth(),
                'system_uptime' => $this->getSystemUptime(),
            ];
        });
    }

    /**
     * Get tenant metrics
     */
    private function getTenantMetrics(): array
    {
        return Cache::remember('admin_dashboard_tenant_metrics', 300, function () {
            return [
                'total_tenants' => DB::table('tenants')->where('is_active', true)->count(),
                'active_tenants' => $this->getActiveTenants(),
                'trial_tenants' => $this->getTrialTenants(),
                'paid_tenants' => $this->getPaidTenants(),
                'business_type_distribution' => $this->getBusinessTypeDistribution(),
                'tenant_health_score' => $this->calculateTenantHealthScore(),
                'churn_rate' => $this->calculateChurnRate(),
                'growth_rate' => $this->calculateGrowthRate(),
            ];
        });
    }

    /**
     * Get user metrics
     */
    private function getUserMetrics(): array
    {
        return Cache::remember('admin_dashboard_user_metrics', 300, function () {
            $thisMonth = now()->startOfMonth();

            return [
                'total_users' => DB::table('users')->where('is_active', true)->count(),
                'new_users_this_month' => $this->getNewUsersCount($thisMonth, now()),
                'active_users_last_30_days' => $this->getActiveUsersLast30Days(),
                'multi_tenant_users' => $this->getMultiTenantUsersCount(),
                'user_growth_rate' => $this->calculateUserGrowthRate(),
                'user_engagement_score' => $this->calculateUserEngagementScore(),
            ];
        });
    }

    /**
     * Get revenue overview
     */
    private function getRevenueOverview(): array
    {
        $thisMonth = now()->startOfMonth();
        $lastMonth = now()->subMonth()->startOfMonth();

        $thisMonthRevenue = $this->getSystemRevenueForPeriod($thisMonth, now());
        $lastMonthRevenue = $this->getSystemRevenueForPeriod($lastMonth, $lastMonth->copy()->endOfMonth());

        return [
            'total_revenue_this_month' => $thisMonthRevenue,
            'revenue_growth' => $this->calculatePercentageChange($lastMonthRevenue, $thisMonthRevenue),
            'average_revenue_per_tenant' => $this->getAverageRevenuePerTenant(),
            'mrr' => $this->getMonthlyRecurringRevenue(),
            'arr' => $this->getAnnualRecurringRevenue(),
            'ltv' => $this->getLifetimeValue(),
        ];
    }

    /**
     * Get growth trends
     */
    private function getGrowthTrends(): array
    {
        return Cache::remember('admin_dashboard_growth_trends', 900, function () {
            $last12Months = now()->subMonths(12);

            return [
                'tenant_growth' => $this->getTenantGrowthTrend($last12Months, now()),
                'user_growth' => $this->getUserGrowthTrend($last12Months, now()),
                'booking_growth' => $this->getBookingGrowthTrend($last12Months, now()),
                'revenue_growth' => $this->getRevenueGrowthTrend($last12Months, now()),
            ];
        });
    }

    /**
     * Get top performing tenants
     */
    private function getTopTenants(): array
    {
        return [
            'by_revenue' => $this->getTopTenantsByRevenue(10),
            'by_bookings' => $this->getTopTenantsByBookings(10),
            'by_growth' => $this->getTopTenantsByGrowth(10),
            'by_users' => $this->getTopTenantsByUsers(10),
        ];
    }

    /**
     * Get recent system activity
     */
    private function getRecentSystemActivity(): array
    {
        $activities = [];

        // Recent tenant registrations
        $recentTenants = DB::table('tenants')
            ->where('created_at', '>=', now()->subDays(7))
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get(['name', 'business_type', 'created_at']);

        foreach ($recentTenants as $tenant) {
            $activities[] = [
                'type' => 'tenant_created',
                'description' => "New tenant '{$tenant->name}' registered",
                'tenant_name' => $tenant->name,
                'business_type' => $tenant->business_type,
                'timestamp' => Carbon::parse($tenant->created_at),
            ];
        }

        // Recent user registrations
        $recentUsers = DB::table('users')
            ->where('created_at', '>=', now()->subDays(7))
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get(['name', 'identifier', 'created_at']);

        foreach ($recentUsers as $user) {
            $activities[] = [
                'type' => 'user_created',
                'description' => "New user '{$user->name}' registered",
                'user_name' => $user->name,
                'user_email' => $user->identifier,
                'timestamp' => Carbon::parse($user->created_at),
            ];
        }

        // Sort by timestamp and return latest 10
        return collect($activities)
            ->sortByDesc('timestamp')
            ->take(10)
            ->values()
            ->toArray();
    }

    /**
     * Get system health metrics
     */
    private function getSystemHealth(): array
    {
        return [
            'database_status' => $this->checkDatabaseHealth(),
            'cache_status' => $this->checkCacheHealth(),
            'queue_status' => $this->checkQueueHealth(),
            'storage_usage' => $this->getStorageUsage(),
            'memory_usage' => $this->getMemoryUsage(),
            'response_time' => $this->getAverageResponseTime(),
            'error_rate' => $this->getErrorRate(),
            'uptime_percentage' => 99.9, // This would come from monitoring service
        ];
    }

    /**
     * Get system alerts
     */
    private function getSystemAlerts(): array
    {
        $alerts = [];

        // Check for tenants with issues
        $tenantsWithIssues = $this->getTenantsWithIssues();
        if ($tenantsWithIssues > 0) {
            $alerts[] = [
                'type' => 'warning',
                'title' => 'Tenants with Issues',
                'message' => "{$tenantsWithIssues} tenant(s) require attention",
                'action_url' => '/admin/tenants?filter=issues'
            ];
        }

        // Check for high error rates
        $errorRate = $this->getErrorRate();
        if ($errorRate > 5) {
            $alerts[] = [
                'type' => 'error',
                'title' => 'High Error Rate',
                'message' => "System error rate is {$errorRate}%, which is above the threshold",
                'action_url' => '/admin/logs'
            ];
        }

        // Check for low performance
        $responseTime = $this->getAverageResponseTime();
        if ($responseTime > 1000) {
            $alerts[] = [
                'type' => 'warning',
                'title' => 'Slow Response Time',
                'message' => "Average response time is {$responseTime}ms, consider optimization",
                'action_url' => '/admin/performance'
            ];
        }

        // Check for tenants approaching trial expiration
        $expiringTrials = $this->getExpiringTrialTenants();
        if ($expiringTrials > 0) {
            $alerts[] = [
                'type' => 'info',
                'title' => 'Trials Expiring Soon',
                'message' => "{$expiringTrials} tenant trial(s) expire within 7 days",
                'action_url' => '/admin/tenants?filter=expiring_trials'
            ];
        }

        return $alerts;
    }

    // Helper methods for calculations

    private function getStartDateForPeriod(string $period): Carbon
    {
        return match($period) {
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            'quarter' => now()->startOfQuarter(),
            'year' => now()->startOfYear(),
            default => now()->startOfMonth()
        };
    }

    private function getActiveTenants(): int
    {
        return DB::table('tenants')
            ->where('is_active', true)
            ->where(function($q) {
                $q->whereNull('trial_ends_at')
                  ->orWhere('trial_ends_at', '>', now())
                  ->orWhere('subscription_ends_at', '>', now());
            })
            ->count();
    }

    private function getTrialTenants(): int
    {
        return DB::table('tenants')
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '>', now())
            ->whereNull('subscription_ends_at')
            ->count();
    }

    private function getPaidTenants(): int
    {
        return DB::table('tenants')
            ->whereNotNull('subscription_ends_at')
            ->where('subscription_ends_at', '>', now())
            ->count();
    }

    private function getNewTenantsCount(Carbon $startDate, Carbon $endDate): int
    {
        return DB::table('tenants')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();
    }

    private function getNewUsersCount(Carbon $startDate, Carbon $endDate): int
    {
        return DB::table('users')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();
    }

    private function getTotalBookingsToday(): int
    {
        return DB::table('bookings')
            ->whereDate('created_at', today())
            ->count();
    }

    private function getSystemRevenueForPeriod(Carbon $startDate, Carbon $endDate): float
    {
        return DB::table('bookings')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('booking_statuses.slug', 'completed')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->sum('bookings.price');
    }

    private function getActiveUsersLast30Days(): int
    {
        return DB::table('users')
            ->where('last_login_at', '>=', now()->subDays(30))
            ->count();
    }

    private function getMultiTenantUsersCount(): int
    {
        return DB::table('tenant_users')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();
    }

    private function getBusinessTypeDistribution(): array
    {
        return DB::table('tenants')
            ->select('business_type', DB::raw('COUNT(*) as count'))
            ->where('is_active', true)
            ->groupBy('business_type')
            ->orderBy('count', 'desc')
            ->get()
            ->toArray();
    }

    private function calculatePercentageChange(float $oldValue, float $newValue): float
    {
        if ($oldValue == 0) {
            return $newValue > 0 ? 100 : 0;
        }
        return (($newValue - $oldValue) / $oldValue) * 100;
    }

    private function getTopTenantsByRevenue(int $limit): array
    {
        return DB::table('tenants')
            ->select('tenants.name', 'tenants.domain', 'tenants.business_type',
                    DB::raw('COALESCE(SUM(bookings.price), 0) as total_revenue'))
            ->leftJoin('bookings', 'tenants.id', '=', 'bookings.tenant_id')
            ->leftJoin('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('tenants.is_active', true)
            ->where(function($q) {
                $q->whereNull('booking_statuses.slug')
                  ->orWhere('booking_statuses.slug', 'completed');
            })
            ->groupBy('tenants.id', 'tenants.name', 'tenants.domain', 'tenants.business_type')
            ->orderBy('total_revenue', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    private function getTopTenantsByBookings(int $limit): array
    {
        return DB::table('tenants')
            ->select('tenants.name', 'tenants.domain', 'tenants.business_type',
                    DB::raw('COALESCE(COUNT(bookings.id), 0) as total_bookings'))
            ->leftJoin('bookings', 'tenants.id', '=', 'bookings.tenant_id')
            ->where('tenants.is_active', true)
            ->groupBy('tenants.id', 'tenants.name', 'tenants.domain', 'tenants.business_type')
            ->orderBy('total_bookings', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    private function getSystemUptime(): float
    {
        // This would typically come from a monitoring service
        return 99.9;
    }

    private function calculateTenantHealthScore(): float
    {
        // Average health score based on activity, revenue, user growth
        return 85.5; // Placeholder
    }

    private function calculateChurnRate(): float
    {
        $totalTenants = DB::table('tenants')->count();
        $churnedTenants = DB::table('tenants')
            ->where('is_active', false)
            ->whereMonth('updated_at', now()->month)
            ->count();

        return $totalTenants > 0 ? ($churnedTenants / $totalTenants) * 100 : 0;
    }

    private function calculateGrowthRate(): float
    {
        $thisMonth = $this->getNewTenantsCount(now()->startOfMonth(), now());
        $lastMonth = $this->getNewTenantsCount(
            now()->subMonth()->startOfMonth(),
            now()->subMonth()->endOfMonth()
        );

        return $this->calculatePercentageChange($lastMonth, $thisMonth);
    }

    private function calculateUserGrowthRate(): float
    {
        $thisMonth = $this->getNewUsersCount(now()->startOfMonth(), now());
        $lastMonth = $this->getNewUsersCount(
            now()->subMonth()->startOfMonth(),
            now()->subMonth()->endOfMonth()
        );

        return $this->calculatePercentageChange($lastMonth, $thisMonth);
    }

    private function calculateUserEngagementScore(): float
    {
        $totalUsers = DB::table('users')->where('is_active', true)->count();
        $activeUsers = $this->getActiveUsersLast30Days();

        return $totalUsers > 0 ? ($activeUsers / $totalUsers) * 100 : 0;
    }

    private function getAverageRevenuePerTenant(): float
    {
        $totalRevenue = $this->getSystemRevenueThisMonth();
        $activeTenants = $this->getActiveTenants();

        return $activeTenants > 0 ? $totalRevenue / $activeTenants : 0;
    }

    private function getMonthlyRecurringRevenue(): float
    {
        // This would calculate actual subscription revenue
        return $this->getSystemRevenueThisMonth(); // Simplified
    }

    private function getAnnualRecurringRevenue(): float
    {
        return $this->getMonthlyRecurringRevenue() * 12;
    }

    private function getLifetimeValue(): float
    {
        // Average lifetime value per tenant
        return 2500.00; // Placeholder - would be calculated based on actual data
    }

    private function getTenantGrowthTrend(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('tenants')
            ->select(DB::raw('DATE_FORMAT(created_at, "%Y-%m") as month'),
                    DB::raw('COUNT(*) as count'))
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->toArray();
    }

    private function getUserGrowthTrend(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('users')
            ->select(DB::raw('DATE_FORMAT(created_at, "%Y-%m") as month'),
                    DB::raw('COUNT(*) as count'))
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->toArray();
    }

    private function getBookingGrowthTrend(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->select(DB::raw('DATE_FORMAT(created_at, "%Y-%m") as month'),
                    DB::raw('COUNT(*) as count'))
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->toArray();
    }

    private function getRevenueGrowthTrend(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->select(DB::raw('DATE_FORMAT(bookings.start_time, "%Y-%m") as month'),
                    DB::raw('SUM(bookings.price) as revenue'))
            ->where('booking_statuses.slug', 'completed')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->toArray();
    }

    // System health check methods
    private function checkDatabaseHealth(): string
    {
        try {
            DB::connection()->getPdo();
            return 'healthy';
        } catch (\Exception $e) {
            return 'unhealthy';
        }
    }

    private function checkCacheHealth(): string
    {
        try {
            Cache::put('health_check', true, 60);
            return Cache::get('health_check') ? 'healthy' : 'unhealthy';
        } catch (\Exception $e) {
            return 'unhealthy';
        }
    }

    private function getMemoryUsage(): array
    {
        return [
            'used' => memory_get_usage(true),
            'peak' => memory_get_peak_usage(true),
            'limit' => ini_get('memory_limit')
        ];
    }
    private function getExpiringTrialTenants(): int
    {
        return DB::table('tenants')
            ->whereNotNull('trial_ends_at')
            ->whereBetween('trial_ends_at', [now(), now()->addDays(7)])
            ->count();
    }

    // Additional analytics methods would be implemented here...
    private function getTenantAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        return [
            'new_tenants' => $this->getNewTenantsCount($startDate, $endDate),
            'churned_tenants' => $this->getChurnedTenantsCount($startDate, $endDate),
            'trial_conversions' => $this->getTrialConversions($startDate, $endDate),
            'average_onboarding_time' => $this->getAverageOnboardingTime($startDate, $endDate),
        ];
    }

    private function getBookingAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        return [
            'total_bookings' => $this->bookingRepository->getBookingsCountByDateRange($startDate, $endDate),
            'completed_bookings' => $this->bookingRepository->getCompletedBookingsCount($startDate, $endDate),
            'cancelled_bookings' => $this->bookingRepository->getCancelledBookingsCount($startDate, $endDate),
            'average_booking_value' => $this->bookingRepository->getAverageBookingValue($startDate, $endDate),
        ];
    }

    private function getGrowthMetrics(Carbon $startDate, Carbon $endDate): array
    {
        return [
            'tenant_growth_rate' => $this->calculateGrowthRate(),
            'user_growth_rate' => $this->calculateUserGrowthRate(),
            'revenue_growth_rate' => $this->calculateRevenueGrowthRate($startDate, $endDate),
        ];
    }

    private function getPerformanceMetrics(Carbon $startDate, Carbon $endDate): array
    {
        return [
            'average_response_time' => $this->getAverageResponseTime(),
            'error_rate' => $this->getErrorRate(),
            'uptime_percentage' => $this->getSystemUptime(),
            'database_query_time' => $this->getAverageQueryTime(),
        ];
    }

    private function getBusinessTypeBreakdown(): array
    {
        return $this->getBusinessTypeDistribution();
    }

    private function getGeographicDistribution(): array
    {
        return DB::table('locations')
            ->join('tenants', 'locations.tenant_id', '=', 'tenants.id')
            ->select('locations.state', 'locations.country',
                    DB::raw('COUNT(DISTINCT tenants.id) as tenant_count'))
            ->where('tenants.is_active', true)
            ->groupBy('locations.state', 'locations.country')
            ->orderBy('tenant_count', 'desc')
            ->get()
            ->toArray();
    }

    // Additional helper methods for comprehensive analytics...
    private function getChurnedTenantsCount(Carbon $startDate, Carbon $endDate): int
    {
        return DB::table('tenants')
            ->where('is_active', false)
            ->whereBetween('updated_at', [$startDate, $endDate])
            ->count();
    }

    private function getTrialConversions(Carbon $startDate, Carbon $endDate): array
    {
        $trials = DB::table('tenants')
            ->whereNotNull('trial_ends_at')
            ->whereBetween('trial_ends_at', [$startDate, $endDate])
            ->count();

        $conversions = DB::table('tenants')
            ->whereNotNull('trial_ends_at')
            ->whereNotNull('subscription_ends_at')
            ->whereBetween('trial_ends_at', [$startDate, $endDate])
            ->count();

        return [
            'trials_expired' => $trials,
            'conversions' => $conversions,
            'conversion_rate' => $trials > 0 ? ($conversions / $trials) * 100 : 0
        ];
    }

    private function getSystemRevenueThisMonth(): float
    {
        return DB::table('bookings')
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->where('booking_statuses.slug', 'completed')
            ->whereMonth('bookings.start_time', now()->month)
            ->whereYear('bookings.start_time', now()->year)
            ->sum('bookings.price');
    }


    private function getTopTenantsByGrowth(int $limit): array
    {
        $thisMonth = now()->startOfMonth();
        $lastMonth = now()->subMonth()->startOfMonth();

        return DB::table('tenants')
            ->leftJoin('bookings as this_month', function($join) use ($thisMonth) {
                $join->on('tenants.id', '=', 'this_month.tenant_id')
                     ->where('this_month.created_at', '>=', $thisMonth);
            })
            ->leftJoin('bookings as last_month', function($join) use ($lastMonth, $thisMonth) {
                $join->on('tenants.id', '=', 'last_month.tenant_id')
                     ->whereBetween('last_month.created_at', [$lastMonth, $thisMonth->copy()->subSecond()]);
            })
            ->select(
                'tenants.name',
                'tenants.business_type',
                DB::raw('COUNT(this_month.id) as this_month_bookings'),
                DB::raw('COUNT(last_month.id) as last_month_bookings')
            )
            ->where('tenants.is_active', true)
            ->groupBy('tenants.id', 'tenants.name', 'tenants.business_type')
            ->havingRaw('COUNT(last_month.id) > 0')
            ->orderByRaw('(COUNT(this_month.id) - COUNT(last_month.id)) / COUNT(last_month.id) DESC')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    private function getTopTenantsByUsers(int $limit): array
    {
        return DB::table('tenants')
            ->join('tenant_users', 'tenants.id', '=', 'tenant_users.tenant_id')
            ->select('tenants.name', 'tenants.business_type', DB::raw('COUNT(tenant_users.user_id) as user_count'))
            ->where('tenants.is_active', true)
            ->where('tenant_users.is_active', true)
            ->groupBy('tenants.id', 'tenants.name', 'tenants.business_type')
            ->orderBy('user_count', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();
    }


    private function checkQueueHealth(): string
    {
        try {
            // This would depend on your queue driver
            return 'healthy';
        } catch (\Exception $e) {
            return 'unhealthy';
        }
    }

    private function getStorageUsage(): array
    {
        $total = disk_total_space(storage_path());
        $free = disk_free_space(storage_path());
        $used = $total - $free;

        return [
            'total' => $total,
            'used' => $used,
            'free' => $free,
            'percentage' => $total > 0 ? round(($used / $total) * 100, 2) : 0
        ];
    }


    private function getAverageResponseTime(): float
    {
        // This would come from your monitoring/logging system
        return 250; // milliseconds
    }

    private function getErrorRate(): float
    {
        // This would come from your logging system
        return 0.5; // percentage
    }

    private function getTenantsWithIssues(): int
    {
        // Check for various issues
        return DB::table('tenants')
            ->where('is_active', true)
            ->where(function($query) {
                $query->where('trial_ends_at', '<', now())
                      ->whereNull('subscription_ends_at')
                      ->orWhere('subscription_ends_at', '<', now());
            })
            ->count();
    }

    private function getUserAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        return [
            'new_users' => $this->getNewUsersCount($startDate, $endDate),
            'active_users' => $this->getActiveUsersCount($startDate->diffInDays($endDate)),
            'user_retention_rate' => $this->getUserRetentionRate($startDate, $endDate),
            'average_sessions_per_user' => $this->getAverageSessionsPerUser($startDate, $endDate),
        ];
    }

    private function getRevenueAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        return [
            'total_revenue' => $this->getSystemRevenueForPeriod($startDate, $endDate),
            'revenue_per_tenant' => $this->getRevenuePerTenant($startDate, $endDate),
            'revenue_by_business_type' => $this->getRevenueByBusinessType($startDate, $endDate),
            'revenue_growth_rate' => $this->getRevenueGrowthRate($startDate, $endDate),
        ];
    }
}

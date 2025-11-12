<?php
namespace App\Http\Controllers\V1\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\TenantManager;
use App\Models\V1\Booking\Booking;
use App\Models\V1\Customer\Customer;
use App\Models\V1\Staff\Staff;
use App\Models\V1\Service\Service;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DashboardController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Get dashboard overview data
     */
    public function index(): JsonResponse
    {
        try {

            $tenantId = $this->tenantManager->getTenantId();

            $dashboardData = Cache::remember(
                "dashboard_data_{$tenantId}",
                now()->addMinutes(5),
                function () use ($tenantId) {
                    $today = Carbon::today();
                    $thisMonth = Carbon::now()->startOfMonth();

                    return [
                        'today' => [
                            'bookings' => Booking::whereDate('start_time', $today)->count(),
                            'confirmed_bookings' => Booking::whereDate('start_time', $today)
                                ->confirmed()->count(),
                            'revenue' => Booking::whereDate('start_time', $today)
                                ->completed()->sum('price'),
                            'new_customers' => Customer::whereDate('created_at', $today)->count(),
                        ],
                        'this_month' => [
                            'bookings' => Booking::where('start_time', '>=', $thisMonth)->count(),
                            'revenue' => Booking::where('start_time', '>=', $thisMonth)
                                ->completed()->sum('price'),
                            'new_customers' => Customer::where('created_at', '>=', $thisMonth)->count(),
                        ],
                        'upcoming_bookings' => Booking::with(['customer', 'service', 'staff'])
                            ->where('start_time', '>', now())
                            ->where('start_time', '<=', now()->addHours(24))
                            ->confirmed()
                            ->orderBy('start_time')
                            ->limit(10)
                            ->get(),
                        'recent_customers' => Customer::with(['bookings' => function($q) {
                            $q->latest()->limit(1);
                        }])
                            ->latest()
                            ->limit(5)
                            ->get(),
                        'staff_summary' => Staff::active()
                            ->withCount(['bookings' => function($q) {
                                $q->whereDate('start_time', Carbon::today());
                            }])
                            ->get(),
                    ];
                }
            );

            return response()->json([
                'message' => 'Dashboard data retrieved successfully',
                'data' => $dashboardData
            ]);

        } catch (\Exception $e) {
            Log::error('Dashboard data retrieval failed', [
                'tenant_id' => $this->tenantManager->getTenantId(),
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'Failed to retrieve dashboard data',
                'code' => 'DASHBOARD_ERROR'
            ], 500);
        }
    }

    /**
     * Get detailed statistics
     */
    public function getStats(Request $request): JsonResponse
    {
        try {
            $period = $request->input('period', '7d'); // 7d, 30d, 90d, 1y
            $tenantId = $this->tenantManager->getTenantId();

            $stats = Cache::remember(
                "dashboard_stats_{$tenantId}_{$period}",
                now()->addMinutes(10),
                function () use ($period) {
                    $startDate = match($period) {
                        '7d' => Carbon::now()->subDays(7),
                        '30d' => Carbon::now()->subDays(30),
                        '90d' => Carbon::now()->subDays(90),
                        '1y' => Carbon::now()->subYear(),
                        default => Carbon::now()->subDays(7)
                    };

                    return [
                        'booking_trends' => Booking::selectRaw('DATE(start_time) as date, COUNT(*) as count')
                            ->where('start_time', '>=', $startDate)
                            ->groupBy('date')
                            ->orderBy('date')
                            ->get(),
                        'revenue_trends' => Booking::selectRaw('DATE(start_time) as date, SUM(price) as revenue')
                            ->where('start_time', '>=', $startDate)
                            ->completed()
                            ->groupBy('date')
                            ->orderBy('date')
                            ->get(),
                        'service_popularity' => Service::withCount(['bookings' => function($q) use ($startDate) {
                            $q->where('start_time', '>=', $startDate);
                        }])
                            ->orderBy('bookings_count', 'desc')
                            ->limit(10)
                            ->get(),
                        'staff_performance' => Staff::withCount(['bookings' => function($q) use ($startDate) {
                            $q->where('start_time', '>=', $startDate)->completed();
                        }])
                            ->with(['bookings' => function($q) use ($startDate) {
                                $q->where('start_time', '>=', $startDate)->completed();
                            }])
                            ->get()
                            ->map(function($staff) {
                                return [
                                    'id' => $staff->id,
                                    'name' => $staff->name,
                                    'bookings_count' => $staff->bookings_count,
                                    'total_revenue' => $staff->bookings->sum('price'),
                                    'average_rating' => $staff->average_rating ?? 0,
                                ];
                            }),
                    ];
                }
            );

            return response()->json([
                'message' => 'Statistics retrieved successfully',
                'data' => $stats,
                'meta' => [
                    'period' => $period,
                    'generated_at' => now()
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Dashboard stats retrieval failed', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'Failed to retrieve statistics',
                'code' => 'STATS_ERROR'
            ], 500);
        }
    }
}
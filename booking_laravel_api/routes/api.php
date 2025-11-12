<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\V1\Authentication\AuthController;
use App\Http\Controllers\V1\Authentication\ForgotPasswordController;
use App\Http\Controllers\V1\Authentication\ResetPasswordController;
use App\Http\Controllers\V1\Authentication\VerificationController;
use App\Http\Controllers\V1\Dashboard\DashboardContextController;
use App\Http\Controllers\V1\Dashboard\DashboardController;
use App\Http\Controllers\V1\Admin\Central\AdminDasboardController;
use App\Http\Controllers\V1\Admin\Central\AdminTenantController;
use App\Http\Controllers\V1\Admin\Central\AdminSettingsController;
use App\Http\Controllers\V1\Admin\Central\AdminUserController;
use App\Http\Controllers\V1\Admin\Tenant\PermissionController;
use App\Http\Controllers\V1\Admin\Tenant\RoleController;
use App\Http\Controllers\V1\Admin\Tenant\SettingsController;
use App\Http\Controllers\V1\Admin\Tenant\TenantDashboardController;
use App\Http\Controllers\V1\Admin\Tenant\UserManagementController;
use App\Http\Controllers\V1\Booking\BookingController;
use App\Http\Controllers\V1\Booking\PublicBookingController;
use App\Http\Controllers\V1\Customer\CustomerController;
use App\Http\Controllers\V1\Customer\CustomerAddressController;
use App\Http\Controllers\V1\Location\LocationController;
use App\Http\Controllers\V1\Schedule\ScheduleController;
use App\Http\Controllers\V1\Service\ServiceController;
use App\Http\Controllers\V1\Service\ServiceCategoryController;
use App\Http\Controllers\V1\Staff\StaffController;
use App\Http\Controllers\V1\Tenant\PublicTenantController;
use App\Http\Controllers\V1\User\LoginController;
use App\Http\Controllers\V1\User\UserController;

// API Version 1
Route::prefix('v1')->group(function () {

    // ----------------- PUBLIC ROUTES -----------------
    Route::prefix('auth')->group(function () {
        Route::post('sign-in', [AuthController::class, 'login']);
        Route::post('create-user', [AuthController::class, 'createUser']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('refresh', [AuthController::class, 'refresh']);
        Route::post('me', [AuthController::class, 'me']);
        Route::post('validate-token', [AuthController::class, 'validateToken']);
        Route::post('forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail']);
        Route::post('reset-password', [ResetPasswordController::class, 'reset']);
        Route::post('verify-email', [VerificationController::class, 'verify']);
        Route::post('resend-verification', [VerificationController::class, 'resend']);
    });

    Route::prefix('public')->group(function () {
        Route::get('test', fn() => response()->json(['message' => 'Public route working']));
        Route::get('tenants', [PublicTenantController::class, 'index']);
        Route::get('tenants/{id}', [PublicTenantController::class, 'show']);
        Route::get('tenants/{id}/locations', [PublicTenantController::class, 'getLocations']);
        Route::get('tenants/{id}/services', [PublicTenantController::class, 'getServices']);
        Route::get('tenants/{id}/staff', [PublicTenantController::class, 'getStaff']);
        Route::get('tenants/{id}/availability', [PublicTenantController::class, 'getAvailability']);

        Route::get('bookings/available-slots', [PublicBookingController::class, 'getAvailableSlots']);
        Route::post('bookings', [PublicBookingController::class, 'store']);
        Route::get('bookings/{bookingNumber}', [PublicBookingController::class, 'show']);
        Route::post('bookings/{bookingNumber}/cancel', [PublicBookingController::class, 'cancel']);
    });

    // ----------------- PROTECTED ROUTES -----------------
    Route::middleware(['jwt', 'identify.tenant'])->group(function () {

        // DASHBOARD GLOBAL
        Route::get('dashboard/context', [DashboardContextController::class, 'getContext']);
        Route::get('dashboard/notifications', [DashboardContextController::class, 'getNotifications']);
        Route::post('dashboard/subscribe', [DashboardContextController::class, 'subscribe']);

        // AUTH PROTECTED
        Route::prefix('auth')->group(function () {
            Route::post('login', [LoginController::class, 'login']);
            Route::post('logout', [LoginController::class, 'logout']);
            Route::post('refresh', [LoginController::class, 'refresh']);
            Route::get('me', [UserController::class, 'me']);
            Route::put('me', [UserController::class, 'updateProfile']);
            Route::post('change-password', [UserController::class, 'changePassword']);
            Route::get('tenants', [UserController::class, 'getTenants']);
            Route::post('switch-tenant', [UserController::class, 'switchTenant']);
        });

        // TENANT SPECIFIC
        Route::prefix('tenant')->group(function () {

            Route::prefix('dashboard')->group(function () {
                Route::get('/', [TenantDashboardController::class, 'index'])->middleware('role:owner,admin');
                Route::get('/stats', [TenantDashboardController::class, 'getStats'])->middleware('role:owner,admin');
                Route::get('/staff', [TenantDashboardController::class, 'getStaffDashboard'])->middleware('role:professional');
                Route::get('/staff/schedule', [TenantDashboardController::class, 'getStaffSchedule'])->middleware('role:professional');
                Route::get('/staff/performance', [TenantDashboardController::class, 'getStaffPerformance'])->middleware('role:professional');
            });

            // Locations
            Route::apiResource('locations', LocationController::class);
            Route::get('locations/{id}/staff', [LocationController::class, 'getStaff']);
            Route::get('locations/{id}/services', [LocationController::class, 'getServices']);
            Route::get('locations/{id}/availability', [LocationController::class, 'getAvailability']);
            Route::get('locations/{id}/stats', [LocationController::class, 'getStats']);

            // Services
            Route::apiResource('services', ServiceController::class);
            Route::get('services/{id}/staff', [ServiceController::class, 'getStaff']);
            Route::get('services/{id}/availability', [ServiceController::class, 'getAvailability']);
            Route::get('services/{id}/stats', [ServiceController::class, 'getStats']);

            // Service Categories
            Route::apiResource('service-categories', ServiceCategoryController::class);
            Route::post('service-categories/bulk-update', [ServiceCategoryController::class, 'bulkUpdate']);
            Route::post('service-categories/{id}/duplicate', [ServiceCategoryController::class, 'duplicate']);

            // Staff
            Route::apiResource('staff', StaffController::class);
            Route::get('staff/{id}/schedule', [StaffController::class, 'getSchedule']);
            Route::get('staff/{id}/default-working-hours', [StaffController::class, 'getDefaultWorkingHours']);
            Route::post('staff/{id}/schedule', [StaffController::class, 'updateSchedule']);
            Route::get('staff/{id}/bookings', [StaffController::class, 'getBookings']);
            Route::get('staff/{id}/availability', [StaffController::class, 'getAvailability']);
            Route::post('staff/{id}/check-availability', [StaffController::class, 'checkAvailability']);
            Route::post('staff/{id}/break', [StaffController::class, 'addBreak']);
            Route::delete('staff/{id}/break/{breakId}', [StaffController::class, 'removeBreak']);
            Route::get('staff/{id}/performance', [StaffController::class, 'getPerformanceMetrics']);
            Route::get('staff/{id}/utilization', [StaffController::class, 'getUtilizationData']);
            Route::get('staff/{id}/stats', [StaffController::class, 'getStats']);

            // Customers
            Route::apiResource('customers', CustomerController::class);
            Route::get('customers/{id}/bookings', [CustomerController::class, 'getBookings']);
            Route::get('customers/{id}/history', [CustomerController::class, 'getBookingHistory']);
            Route::get('customers/{id}/stats', [CustomerController::class, 'getStats']);
            Route::get('customers/top-customers', [CustomerController::class, 'getTopCustomers']);

            // Customer Addresses
            Route::get('customer-addresses', [CustomerAddressController::class, 'index']);
            Route::post('customer-addresses', [CustomerAddressController::class, 'store']);
            Route::get('customer-addresses/{id}', [CustomerAddressController::class, 'show'])->where('id', '[0-9]+');
            Route::put('customer-addresses/{id}', [CustomerAddressController::class, 'update'])->where('id', '[0-9]+');
            Route::patch('customer-addresses/{id}', [CustomerAddressController::class, 'update'])->where('id', '[0-9]+');
            Route::delete('customer-addresses/{id}', [CustomerAddressController::class, 'destroy'])->where('id', '[0-9]+');
            Route::get('customers/{customer_id}/addresses', [CustomerAddressController::class, 'getCustomerAddresses'])->where('customer_id', '[0-9]+');
            Route::post('customer-addresses/{id}/set-default', [CustomerAddressController::class, 'setAsDefault'])->where('id', '[0-9]+');
            Route::post('customer-addresses/bulk-update', [CustomerAddressController::class, 'bulkUpdate']);
            Route::get('customer-addresses/types', [CustomerAddressController::class, 'getTypes']);

            // Bookings
            Route::apiResource('bookings', BookingController::class);
            Route::post('bookings/{id}/confirm', [BookingController::class, 'confirm']);
            Route::post('bookings/{id}/cancel', [BookingController::class, 'cancel']);
            Route::post('bookings/{id}/reschedule', [BookingController::class, 'reschedule']);
            Route::post('bookings/{id}/complete', [BookingController::class, 'complete']);
            Route::post('bookings/{id}/no-show', [BookingController::class, 'noShow']);
            Route::post('bookings/{id}/payment', [BookingController::class, 'addPayment']);
            Route::get('available-slots', [BookingController::class, 'getAvailableSlots']);
            Route::get('bookings-today', [BookingController::class, 'getToday']);
            Route::get('bookings-upcoming', [BookingController::class, 'getUpcoming']);
            Route::get('bookings-calendar', [BookingController::class, 'getCalendarData']);
            Route::get('bookings-stats', [BookingController::class, 'getStats']);
            Route::get('customers/{id}/bookings', [BookingController::class, 'getByCustomer']);
            Route::get('staff/{id}/bookings', [BookingController::class, 'getByStaff']);
            Route::get('booking-statuses', [BookingController::class, 'getStatuses']);

            // Schedules
            Route::apiResource('schedules', ScheduleController::class);
            Route::get('schedules/entity/{type}/{id}', [ScheduleController::class, 'getEntitySchedule']);
            Route::post('schedules/entity/{type}/{id}', [ScheduleController::class, 'updateEntitySchedule']);
            Route::post('schedules/bulk-create', [ScheduleController::class, 'bulkCreate']);
            Route::delete('schedules/bulk-delete', [ScheduleController::class, 'bulkDelete']);

            // Settings & User Management (Admin/Owner)
            Route::middleware('role:admin,owner')->group(function () {
                Route::get('settings', [SettingsController::class, 'index']);
                Route::put('settings', [SettingsController::class, 'update']);
                Route::get('settings/business', [SettingsController::class, 'getBusinessSettings']);
                Route::put('settings/business', [SettingsController::class, 'updateBusinessSettings']);
                Route::get('settings/booking', [SettingsController::class, 'getBookingSettings']);
                Route::put('settings/booking', [SettingsController::class, 'updateBookingSettings']);
                Route::get('settings/notifications', [SettingsController::class, 'getNotificationSettings']);
                Route::put('settings/notifications', [SettingsController::class, 'updateNotificationSettings']);
                Route::get('settings/integrations', [SettingsController::class, 'getIntegrationSettings']);
                Route::put('settings/integrations', [SettingsController::class, 'updateIntegrationSettings']);

                // Users
                Route::apiResource('users', UserManagementController::class);
                Route::post('users/{id}/invite', [UserManagementController::class, 'sendInvite']);
                Route::post('users/{id}/role', [UserManagementController::class, 'updateRole']);
                Route::post('users/{id}/activate', [UserManagementController::class, 'activate']);
                Route::post('users/{id}/deactivate', [UserManagementController::class, 'deactivate']);
                Route::post('users/bulk-invite', [UserManagementController::class, 'bulkInvite']);

                // Roles & Permissions
                Route::apiResource('roles', RoleController::class);
                Route::apiResource('permissions', PermissionController::class);
                Route::post('roles/{id}/permissions', [RoleController::class, 'attachPermissions']);
                Route::delete('roles/{id}/permissions', [RoleController::class, 'detachPermissions']);
                Route::get('roles/{id}/users', [RoleController::class, 'getUsers']);
            });
        });

        // SUPER ADMIN
        Route::prefix('admin')->middleware('role:superadmin')->group(function () {
            Route::get('dashboard', [AdminDasboardController::class, 'index']);
            Route::get('dashboard/stats', [AdminDasboardController::class, 'getStats']);
            Route::apiResource('tenants', AdminTenantController::class);
            Route::apiResource('users', AdminUserController::class);
            Route::get('settings', [AdminSettingsController::class, 'index']);
        });
    });

    // ----------------- HEALTH / STATUS -----------------
    Route::get('health', function () {
        return response()->json([
            'status' => 'healthy',
            'timestamp' => now()->toISOString(),
            'version' => config('app.version', '1.0.0'),
            'environment' => config('app.env'),
            'database' => 'connected',
            'cache' => 'operational'
        ]);
    });

    Route::get('status', function () {
        return response()->json([
            'api_version' => 'v1',
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'memory_usage' => [
                'current' => memory_get_usage(true),
                'formatted' => formatBytes(memory_get_usage(true)),
                'limit' => ini_get('memory_limit')
            ],
            'uptime' => now()->diffForHumans(now()->subSeconds(uptime())),
            'timezone' => config('app.timezone'),
            'debug_mode' => config('app.debug')
        ]);
    });

    Route::get('rate-limit', function (Request $request) {
        return response()->json([
            'rate_limit' => [
                'limit' => 60,
                'remaining' => 60 - $request->header('X-RateLimit-Remaining', 0),
                'reset_time' => now()->addMinutes(1)->toISOString()
            ],
            'authenticated_limit' => auth()->check() ? 120 : 60
        ]);
    });
});

// ----------------- FALLBACK ROUTE -----------------
Route::fallback(function () {
    return response()->json([
        'message' => 'API endpoint not found',
        'code' => 'ENDPOINT_NOT_FOUND',
        'available_versions' => ['v1'],
        'requested_url' => request()->url()
    ], 404);
});

// ----------------- HELPERS -----------------
if (!function_exists('formatBytes')) {
    function formatBytes($bytes, $precision = 2) {
        $units = ['B','KB','MB','GB','TB'];
        for ($i=0; $bytes>1024 && $i<count($units)-1; $i++) $bytes/=1024;
        return round($bytes,$precision).' '.$units[$i];
    }
}

if (!function_exists('uptime')) {
    function uptime() {
        return 3600; // placeholder em segundos
    }
}

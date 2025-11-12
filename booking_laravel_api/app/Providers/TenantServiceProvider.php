<?php

namespace App\Providers;

use App\Models\V1\Staff\Staff;
use Illuminate\Support\ServiceProvider;
use App\Services\TenantManager;
use App\Services\BookingService;
use App\Services\AvailabilityService;
use Illuminate\Support\Facades\Blade;

class TenantServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Register TenantManager as singleton
        $this->app->singleton(TenantManager::class, function ($app) {
            return new TenantManager();
        });

        // Register alias for TenantManager
        $this->app->alias(TenantManager::class, 'tenant.manager');

        // Register BookingService
        $this->app->bind(BookingService::class, function ($app) {
            return new BookingService(
                $app->make(\App\Repositories\Interfaces\BookingRepositoryInterface::class),
                $app->make(AvailabilityService::class),
                $app->make(TenantManager::class)
            );
        });

        // Register AvailabilityService
        $this->app->bind(AvailabilityService::class, function ($app) {
            return new AvailabilityService(
                $app->make(\App\Repositories\Interfaces\BookingRepositoryInterface::class)
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Load tenant configuration
        $this->mergeConfigFrom(
            config_path('tenancy.php'), 'tenancy'
        );

        // Register tenant context in views
        view()->composer('*', function ($view) {
            $tenantManager = app(TenantManager::class);
            $view->with('currentTenant', $tenantManager->getTenant());
        });

        // Register custom validation rules
        $this->registerValidationRules();

        // Register custom blade directives
        $this->registerBladeDirectives();
    }

    /**
     * Register custom validation rules
     */
    protected function registerValidationRules(): void
    {
        // Validate tenant access
        validator()->extend('tenant_access', function ($attribute, $value, $parameters, $validator) {
            $tenantManager = app(TenantManager::class);
            $user = $tenantManager->getCurrentUser();

            if (!$user) {
                return false;
            }

            return $user->hasAccessToTenant($value);
        });

        // Validate staff can provide service
        validator()->extend('staff_provides_service', function ($attribute, $value, $parameters, $validator) {
            if (empty($parameters[0])) {
                return false;
            }

            $staff = Staff::find($value);
            $serviceId = $parameters[0];

            return $staff && $staff->canProvideService($serviceId);
        });

        // Validate staff works at location
        validator()->extend('staff_at_location', function ($attribute, $value, $parameters, $validator) {
            if (empty($parameters[0])) {
                return false;
            }

            $staff = Staff::find($value);
            $locationId = $parameters[0];

            return $staff && $staff->isAvailableAtLocation($locationId);
        });

        // Validate booking time is in business hours
        validator()->extend('business_hours', function ($attribute, $value, $parameters, $validator) {
            if (empty($parameters[0]) || empty($parameters[1])) {
                return false;
            }

            $staffId = $parameters[0];
            $duration = $parameters[1];

            $staff = Staff::find($staffId);
            if (!$staff) {
                return false;
            }

            $dateTime = \Carbon\Carbon::parse($value);
            return $staff->isAvailableAt($dateTime, $duration);
        });
    }

    /**
     * Register custom Blade directives
     */
    protected function registerBladeDirectives(): void
    {
        // @tenant directive - check if current tenant matches
       Blade::directive('tenant', function ($expression) {
            return "<?php if(app('tenant.manager')->getTenant() && app('tenant.manager')->getTenant()->domain === {$expression}): ?>";
        });

       Blade::directive('endtenant', function () {
            return '<?php endif; ?>';
        });

        // @role directive - check user role in current tenant
       Blade::directive('role', function ($expression) {
            return "<?php if(app('tenant.manager')->getUserRoleInCurrentTenant() === {$expression}): ?>";
        });

       Blade::directive('endrole', function () {
            return '<?php endif; ?>';
        });

        // @permission directive - check user permission in current tenant
       Blade::directive('permission', function ($expression) {
            return "<?php if(app('tenant.manager')->userHasPermission({$expression})): ?>";
        });

       Blade::directive('endpermission', function () {
            return '<?php endif; ?>';
        });

        // @businesstype directive - check tenant business type
       Blade::directive('businesstype', function ($expression) {
            return "<?php if(app('tenant.manager')->getTenant() && app('tenant.manager')->getTenant()->business_type === {$expression}): ?>";
        });

       Blade::directive('endbusinesstype', function () {
            return '<?php endif; ?>';
        });
    }
}
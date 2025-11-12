<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Booking Repository
        $this->app->bind(
            \App\Repositories\Interfaces\BookingRepositoryInterface::class,
            \App\Repositories\BookingRepository::class
        );

        // Location Repository
        $this->app->bind(
            \App\Repositories\Interfaces\LocationRepositoryInterface::class,
            \App\Repositories\LocationRepository::class
        );

        // Service Repository
        $this->app->bind(
            \App\Repositories\Interfaces\ServiceRepositoryInterface::class,
            \App\Repositories\ServiceRepository::class
        );

        // Staff Repository
        $this->app->bind(
            \App\Repositories\Interfaces\StaffRepositoryInterface::class,
            \App\Repositories\StaffRepository::class
        );

        // User Repository
        $this->app->bind(
            \App\Repositories\Interfaces\UserRepositoryInterface::class,
            \App\Repositories\UserRepository::class
        );

        // Tenant Repository
        $this->app->bind(
            \App\Repositories\Interfaces\TenantRepositoryInterface::class,
            \App\Repositories\TenantRepository::class
        );

        // Schedule Repository
        $this->app->bind(
            \App\Repositories\Interfaces\ScheduleRepositoryInterface::class,
            \App\Repositories\ScheduleRepository::class
        );

        // Service Category Repository
        $this->app->bind(
            \App\Repositories\Interfaces\ServiceCategoryRepositoryInterface::class,
            \App\Repositories\ServiceCategoryRepository::class
        );
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
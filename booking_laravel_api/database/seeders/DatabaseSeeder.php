<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Contracts\Role;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);
        $this->call(UserSeeder::class);
        $this->call(TenantSeeder::class);
        $this->call(SystemSettingsSeeder::class);
        $this->call(BookingStatusSeeder::class);
        $this->call(LocationSeeder::class);
        $this->call(ServiceSeeder::class);
        $this->call(StaffSeeder::class);
        $this->call(CustomerSeeder::class);
        $this->call(WorkingHoursSeeder::class);
        $this->call(StaffBreakSeeder::class);
        $this->call(ScheduleSeeder::class);
        $this->call(BookingSeeder::class);
        $this->call(ReviewSeeder::class);
    }
}

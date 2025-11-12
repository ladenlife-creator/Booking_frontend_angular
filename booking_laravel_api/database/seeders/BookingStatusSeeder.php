<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\V1\Booking\BookingStatus;

class BookingStatusSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $statuses = [
            [
                'name' => 'Pending',
                'slug' => 'pending',
                'description' => 'Booking is pending confirmation',
                'color_hex' => '#fbbf24',
                'is_final' => false,
                'sort_order' => 1
            ],
            [
                'name' => 'Confirmed',
                'slug' => 'confirmed',
                'description' => 'Booking has been confirmed',
                'color_hex' => '#34d399',
                'is_final' => false,
                'sort_order' => 2
            ],
            [
                'name' => 'In Progress',
                'slug' => 'in_progress',
                'description' => 'Service is currently in progress',
                'color_hex' => '#60a5fa',
                'is_final' => false,
                'sort_order' => 3
            ],
            [
                'name' => 'Completed',
                'slug' => 'completed',
                'description' => 'Service has been completed successfully',
                'color_hex' => '#10b981',
                'is_final' => true,
                'sort_order' => 4
            ],
            [
                'name' => 'Cancelled',
                'slug' => 'cancelled',
                'description' => 'Booking has been cancelled',
                'color_hex' => '#ef4444',
                'is_final' => true,
                'sort_order' => 5
            ],
            [
                'name' => 'No Show',
                'slug' => 'no_show',
                'description' => 'Customer did not show up for the appointment',
                'color_hex' => '#8b5cf6',
                'is_final' => true,
                'sort_order' => 6
            ]
        ];

        foreach ($statuses as $status) {
            BookingStatus::updateOrCreate(
                ['slug' => $status['slug']],
                $status
            );
        }
    }
}
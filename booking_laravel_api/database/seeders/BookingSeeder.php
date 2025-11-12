<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Booking\Booking;

class BookingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Booking::create([
            'tenant_id' => 1,
            'customer_id' => 1,
            'staff_id' => 1,
            'service_id' => 1,
            'location_id' => 1,
            'booking_number' => 'BK' . str_pad(1, 6, '0', STR_PAD_LEFT),
            'start_time' => '2024-12-01 09:00:00',
            'end_time' => '2024-12-01 10:00:00',
            'duration' => 60,
            'price' => 500.00,
            'deposit_paid' => 100.00,
            'total_paid' => 0.00,
            'customer_notes' => 'Preferência por manhã',
            'staff_notes' => 'Primeira consulta do paciente',
            'rating' => null,
            'booking_status_id' => 1,
            'metadata' => json_encode([
                'source' => 'web',
                'requires_confirmation' => false,
                'allows_cancellation' => true
            ]),
        ]);
    }
}
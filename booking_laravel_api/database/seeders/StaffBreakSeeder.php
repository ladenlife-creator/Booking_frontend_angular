<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Staff\StaffBreak;

class StaffBreakSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        StaffBreak::create([
            'staff_id' => 1,
            'date' => '2024-12-01',
            'start_time' => '12:00:00',
            'end_time' => '13:00:00',
            'type' => 'lunch',
            'notes' => 'Pausa para almoço',
            'breakable_type' => 'App\Models\V1\Location\Location',
            'breakable_id' => 1,
        ]);
    }
}
<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Schedule\Schedule;

class ScheduleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Schedule::create([
            'tenant_id' => 1,
            'schedulable_type' => 'App\Models\V1\Staff\Staff',
            'schedulable_id' => 1,
            'type' => 'regular',
            'day_of_week' => 1, // Segunda-feira
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'is_available' => true,
            'notes' => 'Horário disponível para consulta médica',
            'effective_from' => '2024-12-01',
            'effective_until' => null,
        ]);
    }
}
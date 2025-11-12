<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Review\Review;

class ReviewSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Review::create([
            'tenant_id' => 1,
            'staff_id' => 1,
            'user_id' => 1,
            'rating' => 5,
            'comment' => 'O Dr. João foi muito atencioso e profissional. Recomendo!',
            'is_verified' => true,
            'is_public' => true,
            'response' => 'Obrigado pelo feedback positivo! Foi um prazer atendê-la.',
            'response_date' => now(),
        ]);
    }
}
<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Customer\Customer;

class CustomerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Customer::create([
            'user_id' => null,
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'email' => 'maria.santos@email.com',
            'phone' => '+258 84 987 654',
            'secondary_phone' => '+258 21 123 456',
            'date_of_birth' => '1985-03-15',
            'gender' => 'female',
            'email_verified_at' => now(),
            'is_global' => true,
        ]);

        // Adicionar 10 novos clientes
        $customers = [
            [
                'user_id' => null,
                'first_name' => 'João',
                'last_name' => 'Fernandes',
                'email' => 'joao.fernandes@email.com',
                'phone' => '+258 82 456 789',
                'secondary_phone' => '+258 21 234 567',
                'date_of_birth' => '1990-07-22',
                'gender' => 'male',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Ana',
                'last_name' => 'Costa',
                'email' => 'ana.costa@email.com',
                'phone' => '+258 84 321 654',
                'secondary_phone' => '+258 21 345 678',
                'date_of_birth' => '1988-11-05',
                'gender' => 'female',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Carlos',
                'last_name' => 'Machado',
                'email' => 'carlos.machado@email.com',
                'phone' => '+258 83 789 123',
                'secondary_phone' => '+258 21 456 789',
                'date_of_birth' => '1992-02-14',
                'gender' => 'male',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Sofia',
                'last_name' => 'Oliveira',
                'email' => 'sofia.oliveira@email.com',
                'phone' => '+258 85 654 321',
                'secondary_phone' => '+258 21 567 890',
                'date_of_birth' => '1995-09-30',
                'gender' => 'female',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Miguel',
                'last_name' => 'Rodrigues',
                'email' => 'miguel.rodrigues@email.com',
                'phone' => '+258 86 147 258',
                'secondary_phone' => '+258 21 678 901',
                'date_of_birth' => '1987-04-18',
                'gender' => 'male',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Beatriz',
                'last_name' => 'Silva',
                'email' => 'beatriz.silva@email.com',
                'phone' => '+258 87 258 369',
                'secondary_phone' => '+258 21 789 012',
                'date_of_birth' => '1993-12-25',
                'gender' => 'female',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Pedro',
                'last_name' => 'Almeida',
                'email' => 'pedro.almeida@email.com',
                'phone' => '+258 88 369 741',
                'secondary_phone' => '+258 21 890 123',
                'date_of_birth' => '1991-06-08',
                'gender' => 'male',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Inês',
                'last_name' => 'Pereira',
                'email' => 'ines.pereira@email.com',
                'phone' => '+258 89 741 852',
                'secondary_phone' => '+258 21 901 234',
                'date_of_birth' => '1989-01-20',
                'gender' => 'female',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Ricardo',
                'last_name' => 'Martins',
                'email' => 'ricardo.martins@email.com',
                'phone' => '+258 82 852 963',
                'secondary_phone' => '+258 21 012 345',
                'date_of_birth' => '1994-08-12',
                'gender' => 'male',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
            [
                'user_id' => null,
                'first_name' => 'Catarina',
                'last_name' => 'Ferreira',
                'email' => 'catarina.ferreira@email.com',
                'phone' => '+258 84 963 147',
                'secondary_phone' => '+258 21 123 456',
                'date_of_birth' => '1996-05-03',
                'gender' => 'female',
                'email_verified_at' => now(),
                'is_global' => true,
            ],
        ];

        foreach ($customers as $customer) {
            Customer::create($customer);
        }
    }
}
<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Location\Location;

class LocationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Location::create([
            'tenant_id' => 1,
            'name' => 'Sede Principal',
            'address' => 'Av. 25 de Setembro, 1234',
            'city' => 'Maputo',
            'state' => 'Maputo',
            'postal_code' => '1100',
            'country' => 'MZ',
            'phone' => '+258 21 123 456',
            'email' => 'sede@empresa.co.mz',
            'description' => 'Localização principal da empresa com todos os serviços disponíveis',
            'is_active' => true,
            'latitude' => -25.969248,
            'longitude' => 32.573924,
            'amenities' => json_encode(['WiFi', 'Estacionamento', 'Ar Condicionado']),
            'images' => json_encode(['https://example.com/location1.jpg']),
            'max_capacity' => 50,
        ]);
    }
}
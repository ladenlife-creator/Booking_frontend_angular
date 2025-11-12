<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Service\Service;

class ServiceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $services = [
            [
                'tenant_id' => 1,
                'name' => 'Elétrica',
                'description' => 'Instalação e reparação elétrica residencial e comercial, incluindo painéis e circuitos',
                'duration' => 120,
                'price' => 250.00,
                'deposit_amount' => 75.00,
                'buffer_time_before' => 15,
                'buffer_time_after' => 15,
                'requires_consultation' => false,
                'is_active' => true,
                'sort_order' => 1,
                'prerequisites' => json_encode([]),
                'images' => json_encode(['https://example.com/eletrica.jpg']),
            ],
            [
                'tenant_id' => 1,
                'name' => 'Canalização',
                'description' => 'Reparação e instalação de sistemas de canalização, incluindo torneiras, canos e esgotos',
                'duration' => 90,
                'price' => 200.00,
                'deposit_amount' => 50.00,
                'buffer_time_before' => 10,
                'buffer_time_after' => 10,
                'requires_consultation' => false,
                'is_active' => true,
                'sort_order' => 2,
                'prerequisites' => json_encode([]),
                'images' => json_encode(['https://example.com/canalizacao.jpg']),
            ],
            [
                'tenant_id' => 1,
                'name' => 'Solar',
                'description' => 'Instalação e manutenção de sistemas de energia solar, painéis solares e inversores',
                'duration' => 240,
                'price' => 500.00,
                'deposit_amount' => 150.00,
                'buffer_time_before' => 30,
                'buffer_time_after' => 30,
                'requires_consultation' => true,
                'is_active' => true,
                'sort_order' => 3,
                'prerequisites' => json_encode(['Acesso ao telhado', 'Documentação do imóvel']),
                'images' => json_encode(['https://example.com/solar.jpg']),
            ],
            [
                'tenant_id' => 1,
                'name' => 'Eletrónica',
                'description' => 'Reparação de aparelhos eletrónicos, incluindo televisões, computadores e dispositivos móveis',
                'duration' => 60,
                'price' => 150.00,
                'deposit_amount' => 40.00,
                'buffer_time_before' => 10,
                'buffer_time_after' => 10,
                'requires_consultation' => false,
                'is_active' => true,
                'sort_order' => 4,
                'prerequisites' => json_encode([]),
                'images' => json_encode(['https://example.com/eletronica.jpg']),
            ],
            [
                'tenant_id' => 1,
                'name' => 'Ar Condicionado',
                'description' => 'Instalação, manutenção e reparação de sistemas de ar condicionado e climatização',
                'duration' => 90,
                'price' => 300.00,
                'deposit_amount' => 100.00,
                'buffer_time_before' => 15,
                'buffer_time_after' => 15,
                'requires_consultation' => false,
                'is_active' => true,
                'sort_order' => 5,
                'prerequisites' => json_encode([]),
                'images' => json_encode(['https://example.com/ar-condicionado.jpg']),
            ],
            [
                'tenant_id' => 1,
                'name' => 'Eletrodomésticos',
                'description' => 'Reparação e manutenção de eletrodomésticos, incluindo frigoríficos, máquinas de lavar e fornos',
                'duration' => 90,
                'price' => 180.00,
                'deposit_amount' => 50.00,
                'buffer_time_before' => 10,
                'buffer_time_after' => 10,
                'requires_consultation' => false,
                'is_active' => true,
                'sort_order' => 6,
                'prerequisites' => json_encode([]),
                'images' => json_encode(['https://example.com/eletrodomesticos.jpg']),
            ],
            [
                'tenant_id' => 1,
                'name' => 'Carpintaria',
                'description' => 'Serviços de carpintaria, incluindo móveis, portas, janelas e trabalhos em madeira',
                'duration' => 120,
                'price' => 220.00,
                'deposit_amount' => 60.00,
                'buffer_time_before' => 15,
                'buffer_time_after' => 15,
                'requires_consultation' => false,
                'is_active' => true,
                'sort_order' => 7,
                'prerequisites' => json_encode([]),
                'images' => json_encode(['https://example.com/carpintaria.jpg']),
            ],
            [
                'tenant_id' => 1,
                'name' => 'Pintura',
                'description' => 'Serviços de pintura residencial e comercial, incluindo interiores e exteriores',
                'duration' => 180,
                'price' => 160.00,
                'deposit_amount' => 40.00,
                'buffer_time_before' => 10,
                'buffer_time_after' => 10,
                'requires_consultation' => false,
                'is_active' => true,
                'sort_order' => 8,
                'prerequisites' => json_encode([]),
                'images' => json_encode(['https://example.com/pintura.jpg']),
            ],
        ];

        foreach ($services as $service) {
            // Check if service already exists to avoid duplicates
            $existingService = Service::where('tenant_id', $service['tenant_id'])
                ->where('name', $service['name'])
                ->first();
            
            if (!$existingService) {
                Service::create($service);
            }
        }
    }
}
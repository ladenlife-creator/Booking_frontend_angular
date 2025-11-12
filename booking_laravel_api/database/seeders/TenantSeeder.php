<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\User\User;
use Illuminate\Support\Facades\DB;

class TenantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Limpar tenants existentes (exceto o primeiro)
        Tenant::where('id', '>', 1)->delete();

        // Pegar o primeiro usuário como owner
        $owner = User::first();
        if (!$owner) {
            $this->command->error('No users found. Please run UserSeeder first.');
            return;
        }

        // Criar salões de teste
        $salons = [
            [
                'name' => 'Beau Salons - Downtown',
                'domain' => 'beau-downtown',
                'business_type' => 'salon',
                'description' => 'Modern downtown location with elegant styling stations and a relaxing atmosphere',
                'phone' => '(555) 123-4567',
                'email' => 'info@beausalons.com',
                'website' => 'https://beausalons.com',
                'is_active' => true,
                'logo_url' => 'https://images.unsplash.com/photo-1560066984-138dadb4c035?w=800&h=400&fit=crop&crop=center',
                'owner_id' => $owner->id,
                'settings' => json_encode([
                    'address' => '123 Main Street',
                    'city' => 'New York',
                    'state' => 'NY',
                    'postal_code' => '10001',
                    'country' => 'US',
                    'timezone' => 'America/New_York',
                    'currency' => 'USD'
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Chic Cuts',
                'domain' => 'chic-cuts',
                'business_type' => 'salon',
                'description' => 'Trendy salon with experienced stylists and a cozy vibe',
                'phone' => '(555) 987-6543',
                'email' => 'hello@chiccuts.com',
                'website' => 'https://chiccuts.com',
                'is_active' => true,
                'logo_url' => 'https://images.unsplash.com/photo-1521590832167-7bcbfaa6381f?w=800&h=400&fit=crop&crop=center',
                'owner_id' => $owner->id,
                'settings' => json_encode([
                    'address' => '456 Oak Avenue',
                    'city' => 'Los Angeles',
                    'state' => 'CA',
                    'postal_code' => '90210',
                    'country' => 'US',
                    'timezone' => 'America/Los_Angeles',
                    'currency' => 'USD'
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Urban Style Studio',
                'domain' => 'urban-style',
                'business_type' => 'salon',
                'description' => 'Creative urban studio specializing in modern haircuts and color',
                'phone' => '(555) 555-1212',
                'email' => 'contact@urbanstyle.com',
                'website' => 'https://urbanstyle.com',
                'is_active' => true,
                'logo_url' => 'https://images.unsplash.com/photo-1562322140-8baeececf3df?w=800&h=400&fit=crop&crop=center',
                'owner_id' => $owner->id,
                'settings' => json_encode([
                    'address' => '789 Pine Road',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'postal_code' => '60601',
                    'country' => 'US',
                    'timezone' => 'America/Chicago',
                    'currency' => 'USD'
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Salão Elegance',
                'domain' => 'salon-elegance',
                'business_type' => 'salon',
                'description' => 'Salão de beleza premium com serviços especializados',
                'phone' => '(11) 99999-9999',
                'email' => 'contato@salonelegance.com.br',
                'website' => 'https://salonelegance.com.br',
                'is_active' => true,
                'logo_url' => 'https://images.unsplash.com/photo-1560066984-138dadb4c035?w=800&h=400&fit=crop&crop=center',
                'owner_id' => $owner->id,
                'settings' => json_encode([
                    'address' => 'Rua das Flores, 123',
                    'city' => 'São Paulo',
                    'state' => 'SP',
                    'postal_code' => '01234-567',
                    'country' => 'BR',
                    'timezone' => 'America/Sao_Paulo',
                    'currency' => 'BRL'
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Barbearia Clássica',
                'domain' => 'barbearia-classica',
                'business_type' => 'other',
                'description' => 'Barbearia tradicional com ambiente masculino e serviços especializados',
                'phone' => '(11) 88888-8888',
                'email' => 'contato@barbeariaclassica.com.br',
                'website' => 'https://barbeariaclassica.com.br',
                'is_active' => true,
                'logo_url' => 'https://images.unsplash.com/photo-1503951914875-452162b0f3f1?w=800&h=400&fit=crop&crop=center',
                'owner_id' => $owner->id,
                'settings' => json_encode([
                    'address' => 'Av. Paulista, 1000',
                    'city' => 'São Paulo',
                    'state' => 'SP',
                    'postal_code' => '01310-100',
                    'country' => 'BR',
                    'timezone' => 'America/Sao_Paulo',
                    'currency' => 'BRL'
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        ];

        foreach ($salons as $salon) {
            Tenant::create($salon);
        }

        $this->command->info('Tenants seeded successfully!');
        $this->command->info('Created ' . count($salons) . ' salons');
    }
} 
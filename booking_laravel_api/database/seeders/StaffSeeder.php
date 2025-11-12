<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\V1\Staff\Staff;
use App\Models\V1\User\User;
use Illuminate\Support\Facades\Hash;

class StaffSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Array de funcionários com especialidades relacionadas aos serviços
        $staffMembers = [
            [
                'name' => 'Carlos Eletricista',
                'email' => 'carlos.eletricista@drill4job.com',
                'employee_id' => 'EMP002',
                'title' => 'Técnico Elétrico Certificado',
                'bio' => 'Especialista em instalações elétricas residenciais e comerciais com 8 anos de experiência',
                'specialties' => ['Instalação Elétrica', 'Reparação de Painéis', 'Circuitos Elétricos'],
                'certifications' => ['Certificado Técnico Elétrico', 'NR-10'],
                'hourly_rate' => 250.00,
                'commission_rate' => 15.00,
                'hire_date' => '2023-03-10',
                'color_hex' => '#FFD700',
            ],
            [
                'name' => 'Miguel Canalizador',
                'email' => 'miguel.canalizador@drill4job.com',
                'employee_id' => 'EMP003',
                'title' => 'Canalizador Profissional',
                'bio' => 'Especialista em reparação e instalação de sistemas de canalização há 12 anos',
                'specialties' => ['Reparação de Torneiras', 'Instalação de Canos', 'Sistemas de Esgoto'],
                'certifications' => ['Certificado de Canalizador', 'Curso de Hidráulica'],
                'hourly_rate' => 200.00,
                'commission_rate' => 12.00,
                'hire_date' => '2022-05-20',
                'color_hex' => '#4A90E2',
            ],
            [
                'name' => 'Ana Solar',
                'email' => 'ana.solar@drill4job.com',
                'employee_id' => 'EMP004',
                'title' => 'Instaladora de Sistemas Solares',
                'bio' => 'Engenheira especializada em energia solar com 6 anos de experiência em instalações fotovoltaicas',
                'specialties' => ['Painéis Solares', 'Inversores', 'Sistemas Fotovoltaicos'],
                'certifications' => ['Engenharia Elétrica', 'Certificação em Energia Solar'],
                'hourly_rate' => 500.00,
                'commission_rate' => 20.00,
                'hire_date' => '2023-01-15',
                'color_hex' => '#FFA500',
            ],
            [
                'name' => 'Pedro Eletrónico',
                'email' => 'pedro.eletronico@drill4job.com',
                'employee_id' => 'EMP005',
                'title' => 'Técnico em Eletrónica',
                'bio' => 'Especialista em reparação de aparelhos eletrónicos com 10 anos de experiência',
                'specialties' => ['Reparação de TVs', 'Computadores', 'Dispositivos Móveis'],
                'certifications' => ['Técnico em Eletrónica', 'Certificação em Reparação de Smartphones'],
                'hourly_rate' => 150.00,
                'commission_rate' => 10.00,
                'hire_date' => '2022-08-12',
                'color_hex' => '#9B59B6',
            ],
            [
                'name' => 'Sofia Ar Condicionado',
                'email' => 'sofia.arcondicionado@drill4job.com',
                'employee_id' => 'EMP006',
                'title' => 'Técnica em Climatização',
                'bio' => 'Especialista em instalação e manutenção de sistemas de ar condicionado há 7 anos',
                'specialties' => ['Instalação de AC', 'Manutenção Preventiva', 'Reparação de Sistemas'],
                'certifications' => ['Técnico em Refrigeração', 'Certificação em Climatização'],
                'hourly_rate' => 300.00,
                'commission_rate' => 18.00,
                'hire_date' => '2023-06-01',
                'color_hex' => '#3498DB',
            ],
            [
                'name' => 'José Eletrodomésticos',
                'email' => 'jose.eletrodomesticos@drill4job.com',
                'employee_id' => 'EMP007',
                'title' => 'Técnico em Eletrodomésticos',
                'bio' => 'Especialista em reparação de eletrodomésticos com 15 anos de experiência',
                'specialties' => ['Frigoríficos', 'Máquinas de Lavar', 'Fornos e Fogões'],
                'certifications' => ['Técnico em Eletrodomésticos', 'Certificação de Marcas'],
                'hourly_rate' => 180.00,
                'commission_rate' => 12.00,
                'hire_date' => '2021-02-14',
                'color_hex' => '#E74C3C',
            ],
            [
                'name' => 'Maria Carpinteira',
                'email' => 'maria.carpinteira@drill4job.com',
                'employee_id' => 'EMP008',
                'title' => 'Carpinteira Profissional',
                'bio' => 'Carpinteira especializada em móveis e trabalhos em madeira há 9 anos',
                'specialties' => ['Móveis Personalizados', 'Portas e Janelas', 'Trabalhos em Madeira'],
                'certifications' => ['Curso de Carpintaria', 'Certificação em Marcenaria'],
                'hourly_rate' => 220.00,
                'commission_rate' => 15.00,
                'hire_date' => '2022-11-05',
                'color_hex' => '#8B4513',
            ],
            [
                'name' => 'Ricardo Pintor',
                'email' => 'ricardo.pintor@drill4job.com',
                'employee_id' => 'EMP009',
                'title' => 'Pintor Profissional',
                'bio' => 'Pintor experiente em trabalhos residenciais e comerciais há 11 anos',
                'specialties' => ['Pintura Interior', 'Pintura Exterior', 'Texturas e Acabamentos'],
                'certifications' => ['Curso de Pintura Profissional', 'Certificação em Acabamentos'],
                'hourly_rate' => 160.00,
                'commission_rate' => 10.00,
                'hire_date' => '2022-04-18',
                'color_hex' => '#FF6B6B',
            ],
            [
                'name' => 'Dr. Maria Santos',
                'email' => 'maria.santos@drill4job.com',
                'employee_id' => 'EMP010',
                'title' => 'Médica Geral',
                'bio' => 'Médica com 12 anos de experiência em medicina geral e consultas de rotina',
                'specialties' => ['Medicina Geral', 'Consultas de Rotina', 'Prevenção'],
                'certifications' => ['CRM 67890', 'Especialização em Medicina Geral'],
                'hourly_rate' => 500.00,
                'commission_rate' => 10.00,
                'hire_date' => '2023-09-01',
                'color_hex' => '#2ECC71',
            ],
            [
                'name' => 'Luís Técnico Geral',
                'email' => 'luis.tecnico@drill4job.com',
                'employee_id' => 'EMP011',
                'title' => 'Técnico Multifuncional',
                'bio' => 'Técnico versátil com experiência em múltiplas áreas de reparação doméstica há 8 anos',
                'specialties' => ['Reparações Gerais', 'Manutenção Preventiva', 'Instalações'],
                'certifications' => ['Técnico Geral', 'Certificação em Múltiplas Áreas'],
                'hourly_rate' => 200.00,
                'commission_rate' => 14.00,
                'hire_date' => '2023-07-15',
                'color_hex' => '#95A5A6',
            ],
        ];

        foreach ($staffMembers as $staffData) {
            // Criar ou buscar usuário
            $user = User::firstOrCreate(
                ['identifier' => $staffData['email']],
                [
                    'name' => $staffData['name'],
                    'identifier_type' => 'email',
                    'password' => Hash::make('password123'),
                    'role_id' => 2, // Assumindo que role_id 2 é para staff
                ]
            );

            // Verificar se o funcionário já existe
            $existingStaff = Staff::where('tenant_id', 1)
                ->where('employee_id', $staffData['employee_id'])
                ->first();

            if (!$existingStaff) {
                $staff = Staff::create([
                    'tenant_id' => 1,
                    'user_id' => $user->id,
                    'employee_id' => $staffData['employee_id'],
                    'title' => $staffData['title'],
                    'bio' => $staffData['bio'],
                    'specialties' => json_encode($staffData['specialties']),
                    'certifications' => json_encode($staffData['certifications']),
                    'hourly_rate' => $staffData['hourly_rate'],
                    'commission_rate' => $staffData['commission_rate'],
                    'hire_date' => $staffData['hire_date'],
                    'availability_preferences' => json_encode(['Segunda a Sexta', '08:00-18:00']),
                    'accepts_walk_ins' => true,
                    'max_bookings_per_day' => 15,
                    'color_hex' => $staffData['color_hex'],
                    'is_active' => true,
                ]);

                // Associar funcionário aos serviços correspondentes
                $this->associateStaffToServices($staff, $staffData['name']);
            } else {
                // Se o funcionário já existe, associar aos serviços se ainda não estiver associado
                if ($existingStaff->services()->count() === 0) {
                    $this->associateStaffToServices($existingStaff, $staffData['name']);
                }
            }
        }
    }

    /**
     * Associar funcionário aos serviços baseado no nome
     */
    private function associateStaffToServices($staff, $staffName): void
    {
        $serviceMap = [
            'Carlos Eletricista' => ['Elétrica'],
            'Miguel Canalizador' => ['Canalização'],
            'Ana Solar' => ['Solar'],
            'Pedro Eletrónico' => ['Eletrónica'],
            'Sofia Ar Condicionado' => ['Ar Condicionado'],
            'José Eletrodomésticos' => ['Eletrodomésticos'],
            'Maria Carpinteira' => ['Carpintaria'],
            'Ricardo Pintor' => ['Pintura'],
            'Dr. Maria Santos' => [], // Serviço médico não está nos serviços disponíveis
            'Luís Técnico Geral' => ['Elétrica', 'Canalização', 'Eletrónica', 'Eletrodomésticos'],
        ];

        $serviceNames = $serviceMap[$staffName] ?? [];
        
        if (!empty($serviceNames)) {
            $services = \App\Models\V1\Service\Service::where('tenant_id', 1)
                ->whereIn('name', $serviceNames)
                ->pluck('id')
                ->toArray();
            
            if (!empty($services)) {
                $staff->services()->sync($services);
            }
        }
    }
}
<?php

namespace Database\Seeders;

use App\Models\V1\User\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userData = [
            'name' => 'Leeva Digital',
            'identifier' => 'admin@admin.com',
            'identifier_type' => 'email',
            'password' => bcrypt('L33V@dig1'), // Criptografar a senha
            'role_id' => 1,
        ];

        // Verificar se o usuário já existe
        $user = User::where('identifier', $userData['identifier'])->first();

        if (!$user) {
            $user = User::create($userData);
            $role = Role::where('name', 'superadmin')->first();

            if ($role) {
                $user->assignRole($role);
            }

            $this->command->info('Usuário Leeva Digital criado com sucesso!');
        } else {
            $this->command->info('Usuário Leeva Digital já existe.');
        }

    }
}

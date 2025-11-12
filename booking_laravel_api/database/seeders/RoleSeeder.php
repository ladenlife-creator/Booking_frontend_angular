<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Carbon\Carbon;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'create permissions',
            'edit permissions',
            'delete permissions',
            'view permissions',
            'create roles',
            'edit roles',
            'delete roles',
            'view roles',
            'create users',
            'edit users',
            'delete users',
            'view users',
            'create tenants',
            'edit tenants',
            'delete tenants',
            'view tenants',
            'associate permission with tenant',
            'associate role with tenant',
            'associate user with tenant',
        ];

        // Criar permissões se não existirem
        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(
                ['name' => $permissionName, 'guard_name' => 'api'],
                ['created_at' => Carbon::now(), 'updated_at' => Carbon::now()]
            );
        }

        $roles = [
            'superadmin',
            'owner',
            'admin',
            'professional',
            'customer',
        ];

        foreach ($roles as $roleName) {
            $role = Role::firstOrCreate(
                ['name' => $roleName, 'guard_name' => 'api'],
                ['created_at' => Carbon::now(), 'updated_at' => Carbon::now()]
            );

            if ($roleName === 'superadmin') {
                // Pega todas as permissões e vincula ao superadmin
                $role->syncPermissions(Permission::all());
            }
        }
    }
}

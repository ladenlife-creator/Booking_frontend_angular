<?php

namespace App\Http\Controllers;

use App\Models\V1\Tenant\TenantRoleHasPermission;
use App\Models\V1\Tenant\TenantUser;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;

abstract class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;
    
    /**
     * Verifica se o usuário tem a permissão específica no contexto do tenant
     * 
     * @param int $tenantId ID do tenant
     * @param string $permissionName Nome da permissão
     * @return bool
     */
    protected function checkTenantPermission($tenantId, $permissionName)
    {
        $user = Auth::user();
        
        // Se o usuário for superadmin, concede todas as permissões
        if ($user->isSuperAdmin()) {
            return true;
        }
        
        // Obter o ID da permissão pelo nome
        $permission = Permission::where('name', $permissionName)->first();
        if (!$permission) {
            return false;
        }
        
        // Obter o role_id do usuário para o tenant específico
        $userRole = $user->roles()->first();
        if (!$userRole) {
            return false;
        }
        
        // Verificar se o usuário está associado ao tenant
        $tenantUser = TenantUser::where('user_id', $user->id)
                                ->where('tenant_id', $tenantId)
                                ->whereNull('deleted_at')
                                ->first();
        
        if (!$tenantUser && !$user->hasRole('owner')) {
            return false;
        }
        
        // Para owners, verificar se ele é owner deste tenant
        if ($user->hasRole('owner')) {
            $isTenantOwner = $user->ownedTenants()
                                ->where('id', $tenantId)
                                ->exists();
            if (!$isTenantOwner) {
                return false;
            }
        }
        
        // Verificar na tabela tenant_role_has_permissions
        $hasPermission = TenantRoleHasPermission::where('tenant_id', $tenantId)
                                              ->where('role_id', $userRole->id)
                                              ->where('permission_id', $permission->id)
                                              ->exists();
        
        return $hasPermission;
    }
    
    /**
     * Verifica se o usuário pertence a um tenant específico
     * 
     * @param int $tenantId ID do tenant
     * @return bool
     */
    protected function userBelongsToTenant($tenantId)
    {
        $user = Auth::user();
        
        // Superadmin pode acessar qualquer tenant
        if ($user->isSuperAdmin()) {
            return true;
        }
        
        // Verificar se é owner do tenant
        if ($user->hasRole('owner')) {
            return $user->ownedTenants()
                        ->where('id', $tenantId)
                        ->exists();
        }
        
        // Verificar se está associado ao tenant
        return TenantUser::where('user_id', $user->id)
                        ->where('tenant_id', $tenantId)
                        ->whereNull('deleted_at')
                        ->exists();
    }
    
    /**
     * Obter o tenant_id atual do usuário baseado no contexto
     * 
     * @param int|null $requestedTenantId ID do tenant solicitado (opcional)
     * @return int|null
     */
    protected function getCurrentTenantId($requestedTenantId = null)
    {
        $user = Auth::user();
        
        // Se o usuário for superadmin e não solicitou um tenant específico, retorna null
        if ($user->isSuperAdmin() && !$requestedTenantId) {
            return null;
        }
        
        // Se um tenant específico foi solicitado e o usuário tem acesso a ele
        if ($requestedTenantId && $this->userBelongsToTenant($requestedTenantId)) {
            return $requestedTenantId;
        }
        
        // Se o usuário for owner, busca o primeiro tenant que ele possui
        if ($user->hasRole('owner')) {
            $tenant = $user->ownedTenants()->first();
            return $tenant ? $tenant->id : null;
        }
        
        // Para outros usuários, busca o primeiro tenant associado
        $tenantUser = TenantUser::where('user_id', $user->id)
                              ->whereNull('deleted_at')
                              ->first();
        
        return $tenantUser ? $tenantUser->tenant_id : null;
    }
}
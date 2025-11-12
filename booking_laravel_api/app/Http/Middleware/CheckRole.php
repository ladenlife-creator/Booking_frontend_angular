<?php

namespace App\Http\Middleware;

use App\Models\V1\Role\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles): Response
    {

        if (!$request->user()) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $user = $request->user();
        $rolesSystem = Role::get()->all();
        $roleId = Role::where('id', $user->role_id)->get()->first();


        foreach ($roles as $role) {
            // Verifica se a role está no array $rolesSystem
            $roleExists = collect($rolesSystem)->contains('name', $role);

            // Verifica se o role_id do usuário corresponde ao roleId
            $roleIdMatches = $user->role_id === $roleId?->id;

            if ($roleExists || $roleIdMatches) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => 'Forbidden: Insufficient permissions',
            'debug' => [
                'user_role_id' => $user->role_id,
                'user_role_name' => $roleId?->name,
                'required' => $roles
            ]
        ], 403);
    }
}
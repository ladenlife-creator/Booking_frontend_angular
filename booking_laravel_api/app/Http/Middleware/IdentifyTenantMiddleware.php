<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;

class IdentifyTenantMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $this->addTenantContext($request);

        return $next($request);
    }

    /**
     * Adiciona contexto de tenant sem sobrescrever
     */
    private function addTenantContext(Request $request): void
    {
        // 1. Se já tem tenant_id no request, preserva e adiciona apenas contexto
        if ($request->has('tenant_id') && $request->input('tenant_id')) {
            $existingTenantId = $request->input('tenant_id');

            // Adiciona contexto sobre o tenant do request
            $request->attributes->set('tenant_context', [
                'source' => 'request_input',
                'tenant_id' => $existingTenantId,
                'preserved' => true
            ]);

            Log::debug('Tenant preserved from request', ['tenant_id' => $existingTenantId]);
            return;
        }

        // 2. Se não tem tenant_id, tenta resolver de outras fontes
        $resolvedTenant = $this->resolveTenantFromContext($request);

        if ($resolvedTenant) {
            // Adiciona como atributo (não modifica input original)
            $request->attributes->set('resolved_tenant_id', $resolvedTenant['tenant_id']);
            $request->attributes->set('tenant_context', $resolvedTenant);

            // Só adiciona ao input se realmente não existir
            $request->merge(['tenant_id' => $resolvedTenant['tenant_id']]);

            Log::debug('Tenant resolved by middleware', $resolvedTenant);
        } else {
            // Nenhum tenant encontrado
            $request->attributes->set('tenant_context', [
                'source' => 'none',
                'tenant_id' => null,
                'available_methods' => [
                    'request_body' => 'Include tenant_id in request',
                    'header' => 'Send X-Tenant-ID header',
                    'subdomain' => 'Use tenant.domain.com format',
                    'auth_user' => 'Authenticate with user that has tenant'
                ]
            ]);
        }
    }

    /**
     * Resolve tenant de várias fontes
     */
    private function resolveTenantFromContext(Request $request): ?array
    {
        // Ordem de prioridade:
        // 1. Header X-Tenant-ID
        // 2. Subdomain
        // 3. Route parameter
        // 4. User's tenant
        // 5. Session

        // 1. Header
        if ($tenantId = $request->header('X-Tenant-ID')) {
            return [
                'source' => 'header',
                'tenant_id' => (int) $tenantId,
                'method' => 'X-Tenant-ID header'
            ];
        }

        // 2. Subdomain
        if ($tenantId = $this->getTenantFromSubdomain($request)) {
            return [
                'source' => 'subdomain',
                'tenant_id' => $tenantId,
                'method' => 'subdomain extraction',
                'host' => $request->getHost()
            ];
        }

        // 3. Route parameter
        if ($tenantId = $request->route('tenant_id')) {
            return [
                'source' => 'route_parameter',
                'tenant_id' => (int) $tenantId,
                'method' => 'route parameter {tenant_id}'
            ];
        }

        // 4. Authenticated user
        if (auth()->check() && ($tenantId = auth()->user()->tenant_id)) {
            return [
                'source' => 'authenticated_user',
                'tenant_id' => (int) $tenantId,
                'method' => 'user default tenant',
                'user_id' => auth()->id()
            ];
        }

        // 5. Session
        if ($tenantId = session('tenant_id')) {
            return [
                'source' => 'session',
                'tenant_id' => (int) $tenantId,
                'method' => 'session storage'
            ];
        }

        return null;
    }

    /**
     * Extract tenant from subdomain
     */
    private function getTenantFromSubdomain(Request $request): ?int
    {
        $host = $request->getHost();

        // Skip development environments
        $skipHosts = [
            'localhost',
            '127.0.0.1',
            'api.localhost',
            '::1'
        ];

        if (in_array($host, $skipHosts) || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }

        $parts = explode('.', $host);

        if (count($parts) >= 3) {
            $subdomain = $parts[0];

            // Skip common non-tenant subdomains
            $skipSubdomains = ['www', 'api', 'admin', 'app', 'mail', 'ftp'];

            if (!in_array($subdomain, $skipSubdomains)) {
                // Se subdomain é numérico, é um tenant ID
                if (is_numeric($subdomain)) {
                    return (int) $subdomain;
                }

                // Se não, pode ser um slug de tenant - você pode implementar lookup
                return $this->getTenantIdBySlug($subdomain);
            }
        }

        return null;
    }

    /**
     * Get tenant ID by slug (implementar conforme sua lógica)
     */
    private function getTenantIdBySlug(string $slug): ?int
    {
        // Exemplo: buscar tenant por slug/domain
        // return Tenant::where('slug', $slug)->value('id');

        // Por enquanto, retorna null - você pode implementar depois
        return null;
    }
}

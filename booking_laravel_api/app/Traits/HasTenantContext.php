<?php

namespace App\Traits;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\TenantManager;

trait HasTenantContext
{
    /**
     * Get tenant ID from multiple sources with priority order
     */
    protected function getTenantId(Request $request): ?int
    {
        // ORDEM DE PRIORIDADE:
        // 1. tenant_id do request body/query
        // 2. X-Tenant-ID header
        // 3. Route parameter {tenant_id}
        // 4. Authenticated user's tenant_id
        // 5. Request attribute (definido por middleware)

        $tenantId = $request->input('tenant_id')
            ?? $request->header('X-Tenant-ID')
            ?? $request->route('tenant_id')
            ?? $request->attributes->get('tenant_id')
            ?? (auth()->check() ? auth()->user()->tenant_id : null);

        return $tenantId ? (int) $tenantId : null;
    }

    /**
     * Require tenant ID - throws exception if not found
     */
    protected function requireTenantId(Request $request): int
    {
        $tenantId = $this->getTenantId($request);

        if (!$tenantId) {
            abort(response()->json([
                'message' => 'Tenant ID is required',
                'code' => 'TENANT_REQUIRED',
                'help' => [
                    'methods' => [
                        'Include tenant_id in request body/query',
                        'Send X-Tenant-ID header',
                        'Ensure user is authenticated with tenant access'
                    ]
                ]
            ], 400));
        }

        return $tenantId;
    }

    /**
     * Validate that tenant exists and user has access
     */
    protected function validateTenantAccess(int $tenantId): bool
    {
        // Se tiver TenantManager disponível
        if (property_exists($this, 'tenantManager') && $this->tenantManager instanceof TenantManager) {
            $tenant = $this->tenantManager->getTenantById($tenantId);

            if (!$tenant) {
                abort(response()->json([
                    'message' => 'Tenant not found',
                    'code' => 'TENANT_NOT_FOUND'
                ], 404));
            }

            if (!$tenant->is_active) {
                abort(response()->json([
                    'message' => 'Tenant is not active',
                    'code' => 'TENANT_INACTIVE'
                ], 403));
            }
        }

        // Verificar se usuário tem acesso ao tenant
        if (auth()->check()) {
            $user = auth()->user();

            // Se user tem método hasAccessToTenant
            if (method_exists($user, 'hasAccessToTenant') && !$user->hasAccessToTenant($tenantId)) {
                abort(response()->json([
                    'message' => 'Access denied to this tenant',
                    'code' => 'TENANT_ACCESS_DENIED'
                ], 403));
            }
        }

        return true;
    }

    /**
     * Get tenant ID with validation
     */
    protected function getValidatedTenantId(Request $request): int
    {
        $tenantId = $this->requireTenantId($request);
        $this->validateTenantAccess($tenantId);

        return $tenantId;
    }

    /**
     * Set tenant context in TenantManager (se disponível)
     */
    protected function setTenantContext(int $tenantId): void
    {
        if (property_exists($this, 'tenantManager') && $this->tenantManager instanceof TenantManager) {
            $this->tenantManager->setTenant($tenantId);
        }
    }

    /**
     * Add tenant_id to validated data
     */
    protected function addTenantToData(array $data, Request $request): array
    {
        $tenantId = $this->getValidatedTenantId($request);
        $data['tenant_id'] = $tenantId;

        return $data;
    }

    /**
     * Create response with tenant context info (useful for debugging)
     */
    protected function responseWithTenantContext(array $data, Request $request, int $status = 200): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        return response()->json([
            'data' => $data,
            'tenant_context' => [
                'tenant_id' => $tenantId,
                'resolved_from' => $this->getTenantSource($request)
            ]
        ], $status);
    }

    /**
     * Get source of tenant ID (for debugging)
     */
    private function getTenantSource(Request $request): string
    {
        if ($request->has('tenant_id')) return 'request_body';
        if ($request->header('X-Tenant-ID')) return 'header';
        if ($request->route('tenant_id')) return 'route_parameter';
        if ($request->attributes->get('tenant_id')) return 'middleware';
        if (auth()->check() && auth()->user()->tenant_id) return 'authenticated_user';

        return 'unknown';
    }
}

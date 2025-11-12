<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Log;

class IdentifyTenant
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            // Try to get user from JWT token
            $user = null;
            try {
                $user = JWTAuth::parseToken()->authenticate();
                $this->tenantManager->setCurrentUser($user);
            } catch (\Exception $e) {
                // Continue without user context for public routes
                Log::debug('No valid JWT token found: ' . $e->getMessage());
            }

            // Priority 1: Explicit tenant ID from header
            if ($tenantId = $request->header('X-Tenant-ID')) {
                $this->setTenantById($tenantId, $user);
            }
            // Priority 2: Tenant ID from subdomain
            elseif ($tenantId = $this->getTenantFromSubdomain($request)) {
                $this->setTenantById($tenantId, $user);
            }
            // Priority 3: Tenant from custom domain
            elseif ($tenant = $this->getTenantFromDomain($request)) {
                $this->tenantManager->setTenant($tenant);
            }
            // Priority 4: User's default tenant
            elseif ($user) {
                $this->tenantManager->setTenantForUser($user);
            }

            // Validate tenant access if user is authenticated
            if ($user && $this->tenantManager->hasTenant()) {
                if (!$this->tenantManager->userHasAccessToCurrentTenant()) {
                    return response()->json([
                        'message' => 'Access denied to this tenant',
                        'code' => 'TENANT_ACCESS_DENIED'
                    ], 403);
                }
            }

        } catch (\Exception $e) {
            Log::warning('Tenant identification failed: ' . $e->getMessage());

            // For API routes, return error
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Tenant identification failed: ' . $e->getMessage(),
                    'code' => 'TENANT_IDENTIFICATION_FAILED'
                ], 400);
            }

            // For web routes, you might redirect or handle differently
            throw $e;
        }

        return $next($request);
    }

    /**
     * Set tenant by ID with user validation
     */
    protected function setTenantById($tenantId, $user = null): void
    {
        $this->tenantManager->setTenant($tenantId);

        // If user is provided, validate access
        if ($user && !$user->hasAccessToTenant($tenantId)) {
            throw new \Exception("User does not have access to tenant {$tenantId}");
        }
    }

    /**
     * Extract tenant ID from subdomain
     * Expects format: {tenant-slug}.domain.com
     */
    protected function getTenantFromSubdomain(Request $request): ?string
    {
        $host = $request->getHost();
        $parts = explode('.', $host);

        // Check if we have a subdomain and it's not 'www'
        if (count($parts) >= 3 && $parts[0] !== 'www') {
            $subdomain = $parts[0];

            // Look up tenant by subdomain (assuming subdomain matches tenant domain)
            try {
                $tenant = \App\Models\V1\Tenant\Tenant::where('domain', $subdomain)->first();
                return $tenant?->id;
            } catch (\Exception $e) {
                Log::warning("Failed to find tenant by subdomain {$subdomain}: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Get tenant from custom domain
     */
    protected function getTenantFromDomain(Request $request): ?int
    {
        $host = $request->getHost();

        try {
            $tenant = \App\Models\V1\Tenant\Tenant::where('domain', $host)->first();
            return $tenant?->id;
        } catch (\Exception $e) {
            Log::warning("Failed to find tenant by domain {$host}: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Check if the request is for a tenant-specific route
     */
    protected function isTenantRoute(Request $request): bool
    {
        return str_starts_with($request->path(), 'api/v1/tenant/') ||
               str_starts_with($request->path(), 'tenant/');
    }

    /**
     * Get tenant context information for debugging
     */
    protected function getTenantContextInfo(): array
    {
        return [
            'has_tenant' => $this->tenantManager->hasTenant(),
            'tenant_id' => $this->tenantManager->getTenantId(),
            'tenant_name' => $this->tenantManager->getTenant()?->name,
            'user_id' => $this->tenantManager->getCurrentUser()?->id,
            'user_role' => $this->tenantManager->getUserRoleInCurrentTenant(),
        ];
    }
}
<?php

namespace App\Models\V1\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use App\Models\V1\Tenant\Tenant;

trait Tenantable
{
    /**
     * Boot the trait
     */
    public static function bootTenantable()
    {
        // Apply global scope to automatically filter by tenant
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (app()->bound('tenant') && app('tenant')) {
                $builder->where($builder->getModel()->getTable() . '.tenant_id', app('tenant')->id);
            }
        });

        // Automatically set tenant_id when creating new records
        static::creating(function ($model) {
            if (app()->bound('tenant') && app('tenant') && empty($model->tenant_id)) {
                $model->tenant_id = app('tenant')->id;
            }
        });
    }

    /**
     * Get the tenant that owns this model
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Scope to filter by specific tenant
     */
    public function scopeForTenant(Builder $query, $tenantId): Builder
    {
        return $query->where('tenant_id', $tenantId);
    }

    /**
     * Scope to include global (non-tenant) records
     */
    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('tenant');
    }

    /**
     * Check if the model belongs to the current tenant
     */
    public function belongsToCurrentTenant(): bool
    {
        if (!app()->bound('tenant') || !app('tenant')) {
            return false;
        }

        return $this->tenant_id === app('tenant')->id;
    }

    /**
     * Check if the model belongs to a specific tenant
     */
    public function belongsToTenant($tenantId): bool
    {
        return $this->tenant_id == $tenantId;
    }

    /**
     * Get the tenant ID for this model
     */
    public function getTenantId()
    {
        return $this->tenant_id;
    }

    /**
     * Set the tenant ID for this model
     */
    public function setTenantId($tenantId)
    {
        $this->tenant_id = $tenantId;
        return $this;
    }
}
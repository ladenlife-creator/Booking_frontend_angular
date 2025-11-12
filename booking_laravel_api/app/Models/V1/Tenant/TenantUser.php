<?php

namespace App\Models\V1\Tenant;

use Illuminate\Database\Eloquent\Relations\Pivot;
use App\Models\V1\User\User;
use App\Models\V1\Role\Role;

class TenantUser extends Pivot
{
    protected $table = 'tenant_users';

    protected $fillable = [
        'user_id',
        'tenant_id',
        'role_id',
        'is_active',
        'joined_at',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'joined_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The tenant that belongs to this relationship
     */
    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * The user that belongs to this relationship
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The role assigned to the user in this tenant
     */
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Accessor to get role name
     */
    public function getRoleNameAttribute()
    {
        return $this->role ? $this->role->name : null;
    }

    /**
     * Accessor to get role slug
     */
    public function getRoleSlugAttribute()
    {
        return $this->role ? $this->role->slug : null;
    }

    /**
     * Scope for active relationships
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for inactive relationships
     */
    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    /**
     * Scope by role
     */
    public function scopeByRole($query, $roleSlug)
    {
        return $query->whereHas('role', function($q) use ($roleSlug) {
            $q->where('slug', $roleSlug);
        });
    }
}
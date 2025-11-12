<?php

namespace App\Models\V1\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TenantRoleHasPermission extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'role_id',
        'permission_id',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function role()
    {
        return $this->belongsTo(TenantRole::class, 'role_id');
    }

    public function permission()
    {
        return $this->belongsTo(TenantPermission::class, 'permission_id');
    }
}

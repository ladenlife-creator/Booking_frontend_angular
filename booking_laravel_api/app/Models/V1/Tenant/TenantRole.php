<?php

namespace App\Models\V1\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Models\Role;

class TenantRole extends Model
{
    use SoftDeletes;

    protected $fillable =[
        'tenant_id',
        'role_id'
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

}

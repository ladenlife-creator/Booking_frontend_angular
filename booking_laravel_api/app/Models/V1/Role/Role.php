<?php

namespace App\Models\V1\Role;

use App\Models\V1\Tenant\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'permissions'
    ];

    protected $casts = [
        'permissions' => 'array'
    ];

    public function users()
    {
        return $this->belongsToMany('App\Models\V1\User\User', 'tenant_users', 'role_id', 'user_id')
                    ->withPivot(['tenant_id', 'is_active', 'joined_at'])
                    ->withTimestamps();
    }




}

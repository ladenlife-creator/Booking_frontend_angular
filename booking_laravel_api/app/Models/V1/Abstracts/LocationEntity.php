<?php
namespace App\Models\V1\Abstracts;

use App\Models\V1\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

abstract class LocationEntity extends Model
{
    use Tenantable;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'status'
    ];

    abstract public function getFullAddress(): string;

    abstract public function getCoordinates(): ?array;

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
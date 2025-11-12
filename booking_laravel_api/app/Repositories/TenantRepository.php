<?php

namespace App\Repositories;

use App\Repositories\Interfaces\TenantRepositoryInterface;
use App\Models\V1\Tenant\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class TenantRepository implements TenantRepositoryInterface
{
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Tenant::query();

        if (!empty($relations)) {
            $query->with($relations);
        }

        if (isset($filters['search'])) {
            $query->where('name', 'like', "%{$filters['search']}%")
                  ->orWhere('domain', 'like', "%{$filters['search']}%");
        }

        if (isset($filters['business_type'])) {
            $query->where('business_type', $filters['business_type']);
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function find(int $id): ?Tenant
    {
        return Tenant::find($id);
    }

    public function findByDomain(string $domain): ?Tenant
    {
        return Tenant::where('domain', $domain)->first();
    }

    public function create(array $data): Tenant
    {
        return Tenant::create($data);
    }

    public function update(int $id, array $data): Tenant
    {
        $tenant = Tenant::findOrFail($id);
        $tenant->update($data);
        return $tenant->fresh();
    }

    public function delete(int $id): bool
    {
        return Tenant::destroy($id) > 0;
    }

    public function getActive(): Collection
    {
        return Tenant::active()->orderBy('name')->get();
    }

    public function getByBusinessType(string $businessType): Collection
    {
        return Tenant::where('business_type', $businessType)->active()->get();
    }
}

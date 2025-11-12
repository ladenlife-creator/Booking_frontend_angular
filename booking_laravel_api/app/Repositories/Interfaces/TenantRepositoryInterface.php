<?php

namespace App\Repositories\Interfaces;

use App\Models\V1\Tenant\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface TenantRepositoryInterface
{
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator;
    public function find(int $id): ?Tenant;
    public function findByDomain(string $domain): ?Tenant;
    public function create(array $data): Tenant;
    public function update(int $id, array $data): Tenant;
    public function delete(int $id): bool;
    public function getActive(): Collection;
    public function getByBusinessType(string $businessType): Collection;
}
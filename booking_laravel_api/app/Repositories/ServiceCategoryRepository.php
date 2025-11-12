<?php

namespace App\Repositories;

use App\Models\V1\Service\ServiceCategory;
use App\Repositories\Interfaces\ServiceCategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class ServiceCategoryRepository implements ServiceCategoryRepositoryInterface
{
    public function getAll(): Collection
    {
        return ServiceCategory::orderBy('sort_order')->orderBy('name')->get();
    }

    public function find(int $id): ?ServiceCategory
    {
        return ServiceCategory::find($id);
    }

    public function create(array $data): ServiceCategory
    {
        return ServiceCategory::create($data);
    }

    public function update(int $id, array $data): ServiceCategory
    {
        $category = ServiceCategory::findOrFail($id);
        $category->update($data);
        return $category->fresh();
    }

    public function delete(int $id): bool
    {
        return ServiceCategory::destroy($id) > 0;
    }

    public function getActive(): Collection
    {
        return ServiceCategory::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }
}

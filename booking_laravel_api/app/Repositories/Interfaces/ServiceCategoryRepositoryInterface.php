<?php
namespace App\Repositories\Interfaces;

use App\Models\V1\Service\ServiceCategory;
use Illuminate\Database\Eloquent\Collection;

interface ServiceCategoryRepositoryInterface
{
    public function getAll(): Collection;
    public function find(int $id): ?ServiceCategory;
    public function create(array $data): ServiceCategory;
    public function update(int $id, array $data): ServiceCategory;
    public function delete(int $id): bool;
    public function getActive(): Collection;
}
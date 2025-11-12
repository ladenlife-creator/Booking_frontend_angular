<?php
namespace App\Repositories\Interfaces;

use App\Models\V1\Schedule\Schedule;
use Illuminate\Database\Eloquent\Collection;

interface ScheduleRepositoryInterface
{
    public function find(int $id): ?Schedule;
    public function create(array $data): Schedule;
    public function update(int $id, array $data): Schedule;
    public function delete(int $id): bool;
    public function getByEntity(string $entityType, int $entityId): Collection;
    public function getRegularSchedules(string $entityType, int $entityId): Collection;
}
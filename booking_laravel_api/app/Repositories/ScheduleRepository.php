<?php
namespace App\Repositories;

use App\Repositories\Interfaces\ScheduleRepositoryInterface;
use App\Models\V1\Schedule\Schedule;
use Illuminate\Database\Eloquent\Collection;

class ScheduleRepository implements ScheduleRepositoryInterface
{
    public function find(int $id): ?Schedule
    {
        return Schedule::find($id);
    }

    public function create(array $data): Schedule
    {
        return Schedule::create($data);
    }

    public function update(int $id, array $data): Schedule
    {
        $schedule = Schedule::findOrFail($id);
        $schedule->update($data);
        return $schedule->fresh();
    }

    public function delete(int $id): bool
    {
        return Schedule::destroy($id) > 0;
    }

    public function getByEntity(string $entityType, int $entityId): Collection
    {
        return Schedule::where('schedulable_type', $entityType)
            ->where('schedulable_id', $entityId)
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();
    }

    public function getRegularSchedules(string $entityType, int $entityId): Collection
    {
        return Schedule::where('schedulable_type', $entityType)
            ->where('schedulable_id', $entityId)
            ->where('type', 'regular')
            ->where('is_available', true)
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();
    }
}
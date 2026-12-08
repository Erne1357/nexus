<?php

namespace App\Modules\Staffing\Listeners;

use App\Modules\Scheduling\Events\GroupsCreated;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\QueueRankings;

/**
 * Nacieron grupos (GroupsCreated) en una carga de un periodo y modalidad: encola el ranking de cada departamento que
 * imparte esos grupos (GD-01) en esa modalidad, con los grupos de todos sus campus (M1). Los grupos nuevos no tienen docente, así que no
 * cambian el ranking de nadie más.
 */
final class RerankOnGroupsCreated
{
    public function __construct(private readonly QueueRankings $queue) {}

    public function handle(GroupsCreated $event): void
    {
        $departmentIds = Group::query()->toBase()->whereIn('id', $event->groupIds)
            ->selectRaw(Group::TEACHING_DEPARTMENT.' as department_id')
            ->distinct()
            ->orderBy('department_id')
            ->pluck('department_id');

        foreach ($departmentIds as $departmentId) {
            $this->queue->forScope($event->termId, $event->modalityId, $departmentId);
        }
    }
}

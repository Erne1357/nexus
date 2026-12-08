<?php

namespace App\Modules\Staffing\Listeners;

use App\Modules\Scheduling\Events\GroupTeachingDepartmentMoved;
use App\Modules\Staffing\Actions\Validation\FollowGroupTeachingDepartment;

/**
 * Un grupo cambió de departamento que lo imparte (GroupTeachingDepartmentMoved, GD-01): síncrono, dentro de la
 * transacción del cambio, pasa al departamento nuevo lo de la validación de la carga que seguía dirigido al de antes.
 */
final class FollowTeachingDepartmentOfGroup
{
    public function __construct(private readonly FollowGroupTeachingDepartment $follow) {}

    public function handle(GroupTeachingDepartmentMoved $event): void
    {
        $this->follow->handle($event->groupId, $event->fromDepartmentId, $event->toDepartmentId, $event->actorId);
    }
}

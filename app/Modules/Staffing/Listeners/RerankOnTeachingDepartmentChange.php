<?php

namespace App\Modules\Staffing\Listeners;

use App\Modules\Scheduling\Events\GroupTeachingDepartmentChanged;
use App\Modules\Staffing\Actions\QueueRankings;

/**
 * Cambió el departamento que imparte un grupo (GD-01): el grupo sale del ranking de un departamento y entra al del otro,
 * con sus candidatos. Encola el ranking de los dos alcances (periodo, modalidad y departamento).
 */
final class RerankOnTeachingDepartmentChange
{
    public function __construct(private readonly QueueRankings $queue) {}

    public function handle(GroupTeachingDepartmentChanged $event): void
    {
        $this->queue->forScope($event->termId, $event->modalityId, $event->fromDepartmentId);
        $this->queue->forScope($event->termId, $event->modalityId, $event->toDepartmentId);
    }
}

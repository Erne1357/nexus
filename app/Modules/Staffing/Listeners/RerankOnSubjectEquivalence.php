<?php

namespace App\Modules\Staffing\Listeners;

use App\Modules\Academic\Events\SubjectEquivalenceChanged;
use App\Modules\Staffing\Actions\QueueRankings;

/**
 * Cambió la equivalencia de un par de materias (EXP-03, EXP-04): la experiencia académica de los docentes en las dos
 * cambia, así que se encolan los rankings de los grupos de las dos en los periodos con carga abierta (QueueRankings),
 * como con un cambio del docente (RerankOnFacultyChange).
 */
final class RerankOnSubjectEquivalence
{
    public function __construct(private readonly QueueRankings $queue) {}

    public function handle(SubjectEquivalenceChanged $event): void
    {
        $this->queue->forSubjects($event->subjectIds);
    }
}

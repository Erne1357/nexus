<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Models\LoadObservation;

/**
 * VC-01: una materia de la carga de una carrera con sus grupos (con sus chips de horario, salón y docente, solo lectura: D2, confirmado el 17 de diciembre de 2026), sus lugares y la última
 * observación visible del coordinador sobre ella.
 */
final readonly class CareerLoadSubject
{
    /**
     * @param  list<array{group: Group, chips: list<array<string, mixed>>}>  $groups
     */
    public function __construct(
        public Subject $subject,
        public int $semester,
        public Department $department,
        public array $groups,
        public int $seats,
        public ?LoadObservation $observation,
    ) {}
}

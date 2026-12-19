<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Faculty\Models\Teacher;

/**
 * Una sección de «Carga actual» agrupada por docente: sus grupos a la vista, la suma de los créditos de sus materias y
 * las horas frente a grupo que le cuentan (PL-02, `Subject::teacher_hours`, el mismo número de «Carga por docente»).
 * `teacher` nulo es la sección «Sin docente».
 */
final readonly class CurrentLoadTeacher
{
    /**
     * @param  list<CurrentLoadGroup>  $groups
     */
    public function __construct(
        public ?Teacher $teacher,
        public array $groups,
        public int $credits,
        public int $hours,
    ) {}
}

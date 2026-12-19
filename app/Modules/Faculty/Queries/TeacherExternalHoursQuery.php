<?php

namespace App\Modules\Faculty\Queries;

use App\Modules\Core\Models\Term;
use App\Modules\Faculty\Models\TeacherExternalLoad;

/**
 * Las horas de cada docente en otra modalidad u otro departamento en un periodo (`teacher_external_loads`, S16): la suma
 * de sus filas vigentes. En una sola consulta, sin N+1. Quien no tiene horas no aparece.
 */
final class TeacherExternalHoursQuery
{
    /**
     * @param  list<string>  $teacherIds
     * @return array<string, int> horas por id de docente
     */
    public function forTerm(Term $term, array $teacherIds): array
    {
        if ($teacherIds === []) {
            return [];
        }

        return TeacherExternalLoad::query()
            ->where('term_id', $term->getKey())
            ->whereIn('teacher_id', $teacherIds)
            ->groupBy('teacher_id')
            ->selectRaw('teacher_id, sum(hours) as hours')
            ->toBase()
            ->pluck('hours', 'teacher_id')
            ->map(fn (mixed $hours): int => (int) $hours)
            ->all();
    }
}

<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mueve una materia de la retícula a un semestre y a una altura (D21, RE3, #278): lo que hace quien la arrastra. En una
 * transacción, la cambia de semestre con UpdatePlacement si el semestre cambia (queda al final) y luego la deja a la
 * altura pedida, contada de arriba abajo dentro de su sección (el tronco común o su especialidad). Una altura mayor que
 * las materias de su sección la deja al final de ella. No cambia a la materia de sección: eso es de UpdatePlacement con
 * `specialty_id`.
 *
 * Lee el orden que se ve del semestre (como ReorderPlacements: tronco común primero y luego cada especialidad por clave;
 * dentro de cada sección, la posición con las nulas al final y la clave de materia, sin las materias borradas del
 * catálogo), saca la materia, la inserta en su sección, recompone las secciones en su orden y llama a ReorderPlacements,
 * que no escribe si el orden no cambia. Quién puede lo decide quien la llama (`editGrid`, o la revisión de Planes).
 */
final class MovePlacement
{
    public function __construct(
        private readonly UpdatePlacement $updatePlacement,
        private readonly ReorderPlacements $reorder,
    ) {}

    /**
     * @throws ValidationException sobre `height` (menor que 1), `semester` o `placements`
     */
    public function handle(StudyPlanSubject $placement, int $semester, int $height, User $user): StudyPlanSubject
    {
        if ($height < 1) {
            throw ValidationException::withMessages(['height' => 'La altura debe ser 1 o más.']);
        }

        return DB::transaction(function () use ($placement, $semester, $height, $user): StudyPlanSubject {
            if ($placement->semester !== $semester) {
                $placement = $this->updatePlacement->handle($placement, ['semester' => $semester]);
            }

            $plan = $placement->studyPlan()->firstOrFail();
            $rows = StudyPlanSubject::query()
                ->join('subjects', 'subjects.id', '=', 'study_plan_subjects.subject_id')
                ->leftJoin('specialties', 'specialties.id', '=', 'study_plan_subjects.specialty_id')
                ->whereNull('subjects.deleted_at')
                ->where('study_plan_subjects.study_plan_id', $plan->getKey())
                ->where('study_plan_subjects.semester', $semester)
                ->orderByRaw('specialties.code asc nulls first')
                ->orderByRaw('study_plan_subjects.position asc nulls last')
                ->orderBy('subjects.code')
                ->toBase()
                ->get(['study_plan_subjects.id', 'study_plan_subjects.specialty_id']);

            $sections = [];

            foreach ($rows as $row) {
                $sections[$row->specialty_id ?? ''][] = $row->id;
            }

            $key = $placement->specialty_id ?? '';
            $others = array_values(array_diff($sections[$key] ?? [], [$placement->getKey()]));
            array_splice($others, max(0, min($height - 1, count($others))), 0, [$placement->getKey()]);
            $sections[$key] = $others;

            $this->reorder->handle($plan, $semester, array_merge(...array_values($sections)), $user);

            return $placement->refresh();
        });
    }
}

<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Rules\ClosingWaivedRules;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Scheduling\Validation\Violation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lo que hoy impediría pasar la carga de un departamento a asignación docente, para que la asignación deshabilite
 * «Pasar a asignación docente» con su motivo en lugar de dejar que el jefe choque con el veto (tarea 3.9). Hace la
 * misma cuenta que el veto de Scheduling (BlockStaffingWithHardConflicts, docs/proceso/proceso-propuesto.md): los grupos
 * del departamento con choques duros (sin los que el cierre tolera, ClosingWaivedRules), con el validador sobre la foto de ahora de la modalidad de la carga (una sola
 * validación con los grupos de todos sus campus; olvida la que tuviera, es scoped), y,
 * en una modalidad con bloques de tiempo, los grupos no cancelados sin sesiones (de todos los campus de la carga, M1). El
 * veto sigue siendo quien decide al
 * pasarla.
 */
final class StaffingBlockersQuery
{
    public function __construct(private readonly ScheduleValidator $validator) {}

    /**
     * @return array{conflicted: int, unscheduled: int} cuántos grupos tienen choques duros y cuántos no tienen horario
     */
    public function of(AcademicLoad $load): array
    {
        /** @var Department $department */
        $department = KeyLookup::findOrFail(Department::query()->withTrashed(), $load->department_id);

        $this->validator->forget();
        $waived = ClosingWaivedRules::rules();
        $hard = array_filter(
            $this->validator->validateLoad($load->term, $load->modality, $department)->violations(),
            fn (Violation $violation): bool => $violation->severity === ConflictSeverity::Hard && ! in_array($violation->rule, $waived, true),
        );

        return [
            'conflicted' => count(array_intersect(
                array_unique(array_filter(array_map(fn (Violation $violation): ?string => $violation->groupId, $hard))),
                $this->groups($load)->pluck('id')->all(),
            )),
            'unscheduled' => $load->modality->profile->usesTimeBlocks ? $this->unscheduled($load) : 0,
        ];
    }

    /**
     * Los grupos de la carga: los que imparte el departamento (GD-01) en su modalidad y periodo, de todos los campus
     * (M1); el mismo filtro que el veto.
     *
     * @return Builder<Group>
     */
    private function groups(AcademicLoad $load): Builder
    {
        return Group::query()
            ->where('term_id', $load->term_id)
            ->where('modality_id', $load->modality_id)
            ->taughtBy($load->department_id);
    }

    private function unscheduled(AcademicLoad $load): int
    {
        return $this->groups($load)
            ->where('status', '<>', GroupStatus::Cancelled->value)
            ->whereDoesntHave('sessions')
            ->count();
    }
}

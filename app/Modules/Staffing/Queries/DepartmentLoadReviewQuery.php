<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use Illuminate\Support\Collection;

/**
 * Lecturas de «Validar la carga» del jefe de departamento y del JPD (VC-03, tarea 1.94): envuelve «Carga actual»
 * (CurrentLoadQuery) y le suma las marcas de revisado, las observaciones de las coordinaciones (VC-02) y las
 * validaciones vigentes. Un número fijo de consultas sin importar cuántos grupos haya. Quién la ve lo decide
 * StaffingPermission::LoadValidationDepartment con el departamento.
 */
final class DepartmentLoadReviewQuery
{
    public function __construct(private readonly CurrentLoadQuery $currentLoad, private readonly LoadChangesQuery $changes) {}

    /**
     * Los departamentos activos cuya carga puede validar el usuario en la modalidad, por clave.
     *
     * @return Collection<int, Department>
     */
    public function departmentsFor(Actor $actor, string $modalityId): Collection
    {
        // El departamento se valida en todos sus campus (VC-S1): un nombramiento con campus cubre el objetivo con el suyo.
        $campuses = $actor->campuses()->modelKeys();

        return Department::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->filter(fn (Department $department): bool => $actor->allows(StaffingPermission::LoadValidationDepartment, Target::of(campus: $campuses, modality: $modalityId, unit: $department->getKey())))
            ->values();
    }

    public function board(string $termId, string $modalityId, string $departmentId, ?string $campusId = null): DepartmentLoadReview
    {
        $load = $this->currentLoad->board($termId, $modalityId, $departmentId, $campusId);

        $groupIds = [];
        $careers = [];

        foreach ($load->subjects as $subject) {
            foreach ($subject->groups as $row) {
                $groupIds[] = $row->group->getKey();

                if ($row->group->ownerCareer !== null) {
                    $careers[$row->group->owner_career_id] = $row->group->ownerCareer->code;
                }
            }
        }

        // Solo los grupos de la carga a la vista (no cancelados): la marca de uno cancelado no cuenta (VC-03).
        $marks = $groupIds === [] ? collect() : LoadGroupReview::query()
            ->whereIn('group_id', $groupIds)
            ->with('reviewer:id,name')
            ->get()
            ->keyBy('group_id');

        $observations = LoadObservation::query()->visible()
            ->where('term_id', $load->term->getKey())
            ->where('modality_id', $load->modality->getKey())
            ->where('department_id', $load->department->getKey())
            ->with([
                'career' => fn ($query) => $query->withTrashed()->select(['id', 'code', 'name']),
                'author:id,name',
                'resolver:id,name',
                'subject' => fn ($query) => $query->withTrashed(),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $careerValidations = [];

        if ($careers !== []) {
            $latest = LoadValidation::query()
                ->where('term_id', $load->term->getKey())
                ->where('modality_id', $load->modality->getKey())
                ->where('scope', LoadValidationScope::Career->value)
                ->whereIn('career_id', array_keys($careers))
                ->with('validator:id,name')
                ->orderByDesc('validated_at')
                ->orderByDesc('id')
                ->get()
                ->unique('career_id');

            foreach ($latest as $validation) {
                $careerValidations[$careers[$validation->career_id]] = $validation;
            }

            ksort($careerValidations);
        }

        $validation = LoadValidation::query()
            ->latestFor($load->term->getKey(), $load->modality->getKey(), LoadValidationScope::Department, $load->department->getKey())
            ->with('validator:id,name')
            ->first();

        $ownCareerCodes = Career::query()->where('department_id', $load->department->getKey())->pluck('code')->all();

        // VC-08: lo que cambió desde que se revisó cada grupo y desde la validación vigente.
        $groups = collect($load->subjects)->flatMap(fn (CurrentLoadSubject $subject): array => array_column($subject->groups, 'group'))->keyBy(fn ($group): string => (string) $group->getKey());
        $changes = $this->changes->sinceReviews($marks, $groups);
        $validationChanges = $validation === null ? null : $this->changes->sinceValidation($validation, $groups);

        return new DepartmentLoadReview($load, $marks->all(), $observations->all(), $careerValidations, $validation, $ownCareerCodes, $changes, $validationChanges);
    }
}

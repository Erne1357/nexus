<?php

namespace App\Modules\Academic\Queries;

use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * El enlace del nombre de una materia en la carga (LV-02): el catálogo de Materias buscado por su clave
 * (`academic.subjects?q=<clave>`), solo para quien lo puede abrir (SubjectPolicy `viewAny`) y ve esa materia en él: el
 * catálogo completo (`viewCatalog`) o, si solo marca el tipo de espacio, las materias de los departamentos donde lo
 * marca (`setSpaceIn`) que están en una retícula activa (SEL-19), como la página. Lo registra AcademicServiceProvider en
 * EntityLinks de Core.
 */
final class SubjectLinksQuery
{
    public function __construct(private readonly SubjectQuery $subjects) {}

    /**
     * @param  list<string>  $ids
     * @return array<string, string> la URL del catálogo buscado por la clave de cada materia que `$user` puede ver
     */
    public function urls(array $ids, User $user): array
    {
        $ids = array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id)));
        $gate = Gate::forUser($user);

        if ($ids === [] || ! $gate->allows('viewAny', Subject::class)) {
            return [];
        }

        $fullCatalog = $gate->allows('viewCatalog', Subject::class);
        $departments = [];

        return Subject::query()->whereIn('id', $ids)
            ->when(! $fullCatalog, fn (Builder $query) => $this->subjects->inActivePlans($query))
            ->get(['id', 'code', 'department_id'])
            ->filter(function (Subject $subject) use ($fullCatalog, $gate, &$departments): bool {
                if ($fullCatalog) {
                    return true;
                }

                $department = (string) $subject->department_id;

                return $departments[$department] ??= $subject->department_id !== null && $gate->allows('setSpaceIn', [Subject::class, $department]);
            })
            ->mapWithKeys(fn (Subject $subject): array => [$subject->id => route('academic.subjects', ['q' => $subject->code])])
            ->all();
    }
}

<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Las cargas que entran por omisión con la de un departamento (SEL-11): la suya y las de otros departamentos que imparten
 * (GD-01) grupos no cancelados de sus carreras en ese periodo y modalidad, en cualquier campus. La usan la selección al crearse
 * y la carga definitiva sin orden de selección (SEL-20).
 */
final class LoadsOfDepartmentQuery
{
    /**
     * @return Builder<AcademicLoad>
     */
    public function handle(Term $term, Modality $modality, Department $department): Builder
    {
        $feeders = Group::query()
            ->where('term_id', $term->getKey())
            ->where('modality_id', $modality->getKey())
            ->where('status', '!=', GroupStatus::Cancelled->value)
            ->whereIn('owner_career_id', Career::query()->where('department_id', $department->getKey())->select('id'))
            ->select(DB::raw(Group::TEACHING_DEPARTMENT));

        return AcademicLoad::query()
            ->where('term_id', $term->getKey())
            ->where('modality_id', $modality->getKey())
            ->where(fn ($query) => $query
                ->where('department_id', $department->getKey())
                ->orWhereIn('department_id', $feeders));
    }
}

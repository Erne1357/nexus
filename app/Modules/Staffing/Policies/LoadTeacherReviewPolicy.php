<?php

namespace App\Modules\Staffing\Policies;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;
use App\Modules\Staffing\Enums\StaffingPermission;

/**
 * VC-07: quién marca revisada, o le quita la marca, a la carga de un docente en «Carga por docente»: el permiso de validar
 * la carga del departamento (`staffing.load_validation.department`: jefe y JPD, VC-03), sobre el departamento del
 * tablero y en la modalidad de la página; sin permiso nuevo. Los campus del objetivo salen del perfil de quien pregunta
 * (VC-S1), como en LoadObservationPolicy::resolve.
 */
final class LoadTeacherReviewPolicy
{
    use AuthorizesActor;

    public function review(User $user, Department $department, Modality $modality): bool
    {
        $actor = $this->actor($user);

        return $actor->allows(StaffingPermission::LoadValidationDepartment, Target::of(
            campus: $actor->campuses()->modelKeys(),
            modality: $modality->getKey(),
            unit: $department->getKey(),
        ));
    }
}

<?php

namespace App\Modules\Staffing\Policies;

use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadObservation;

/**
 * VC-02: quién toca una observación de la carga. El coordinador de la carrera la edita o la retira (update); el jefe
 * del departamento de la materia y su JPD la atienden (resolve). El estado de la observación lo revisa la Action.
 * Los campus del objetivo salen de Actor::campuses() del perfil activo de quien pregunta (VC-S1): uno con campus
 * desactivado no cubre ninguno y se le niega.
 */
final class LoadObservationPolicy
{
    use AuthorizesActor;

    public function update(User $user, LoadObservation $observation): bool
    {
        $actor = $this->actor($user);

        // VC-S1: la carrera se valida en todos sus campus; un nombramiento con campus cubre el objetivo con el suyo.
        return $actor->allows(StaffingPermission::LoadValidationCareer, Target::of(
            campus: $actor->campuses()->modelKeys(),
            modality: $observation->modality_id,
            career: $observation->career_id,
        ));
    }

    public function resolve(User $user, LoadObservation $observation): bool
    {
        $actor = $this->actor($user);

        return $actor->allows(StaffingPermission::LoadValidationDepartment, Target::of(
            campus: $actor->campuses()->modelKeys(),
            modality: $observation->modality_id,
            unit: $observation->department_id,
        ));
    }
}

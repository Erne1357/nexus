<?php

namespace App\Modules\Academic\Policies;

use App\Modules\Academic\Enums\AcademicPermission;
use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;

/**
 * Quién ve y configura las equivalencias de materias para la experiencia académica (EXP-03, EXP-04; decisión del usuario
 * del 8 de diciembre de 2026: por ahora solo el admin, no el jefe). Las dos preguntan por
 * `academic.subject_equivalences.manage`, que de fábrica solo tiene el admin.
 */
final class SubjectEquivalencePolicy
{
    use AuthorizesActor;

    /** Abrir «Equivalencias de materias». */
    public function viewAny(User $user): bool
    {
        return $this->actor($user)->allowsAny(AcademicPermission::SubjectEquivalencesManage);
    }

    /** Declarar, vetar, aceptar o descartar una sugerencia y revocar. */
    public function manage(User $user): bool
    {
        return $this->actor($user)->allows(AcademicPermission::SubjectEquivalencesManage);
    }
}

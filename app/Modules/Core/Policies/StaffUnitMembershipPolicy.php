<?php

namespace App\Modules\Core\Policies;

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Models\User;
use App\Modules\Core\Policies\Concerns\AuthorizesActor;

/**
 * Quién ve y corrige la adscripción del personal (CO-13): la ve quien ve «Personas y puestos» (`core.assignment.view`:
 * el admin y, de solo lectura, el directivo) y la corrige quien nombra ahí (`core.assignment.appoint`, candado del
 * admin, CF-03). La jefa de una unidad no la cambia: solo nombra de entre su personal adscrito (CO-02).
 */
final class StaffUnitMembershipPolicy
{
    use AuthorizesActor;

    public function viewAny(User $user): bool
    {
        return $this->actor($user)->allowsAny(CorePermission::AssignmentView);
    }

    public function manage(User $user): bool
    {
        return $this->actor($user)->allowsAny(CorePermission::AssignmentAppoint);
    }
}

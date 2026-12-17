<?php

namespace App\Modules\Scheduling\Actions\Sessions;

/**
 * Lo que devuelve ReplaceGroupSchedule: si el horario del grupo cambió (sin cambios no escribe), si pidió algún préstamo
 * de salón (HC-10) y si alguno no se pudo pedir porque el préstamo vivo de otro grupo ya aparta el salón a esa hora (la
 * sesión queda con HC-10 «sin préstamo»).
 */
final readonly class GroupScheduleResult
{
    public function __construct(
        public bool $changed,
        public bool $loanRequested = false,
        public bool $loanBlocked = false,
    ) {}
}

<?php

namespace App\Modules\Scheduling\Rules;

use App\Modules\Scheduling\Models\Group;

/**
 * HC-10 con GD-01: de quién es un salón para un grupo. Es propio (no necesita préstamo) si no tiene dueño o si su
 * dueño es el departamento que imparte el grupo; si no, es de otro departamento y necesita un préstamo aceptado. La
 * usan el validador (RoomLoan), los préstamos (SyncSessionLoans), las sugerencias de salón y los salones de la
 * selección (SEL-01), para que el indicador y la Action digan lo mismo.
 */
final class RoomOwnership
{
    /**
     * El departamento cuyos salones son propios del grupo: el que lo imparte.
     */
    public static function ownerOf(Group $group): string
    {
        return $group->teachingDepartmentId();
    }

    /**
     * Si un salón con dueño `$roomDepartmentId` es propio de lo que imparte `$teachingDepartmentId`.
     */
    public static function isOwn(?string $roomDepartmentId, string $teachingDepartmentId): bool
    {
        return $roomDepartmentId === null || $roomDepartmentId === $teachingDepartmentId;
    }

    /**
     * Si el salón necesita préstamo para el grupo (HC-10).
     */
    public static function needsLoan(?string $roomDepartmentId, Group $group): bool
    {
        return ! self::isOwn($roomDepartmentId, self::ownerOf($group));
    }
}

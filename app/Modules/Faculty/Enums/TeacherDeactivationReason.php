<?php

namespace App\Modules\Faculty\Enums;

/**
 * Por qué un docente quedó inactivo en todo el Tec con DisableTeacher (CV19, tarea 1.95, confirmado el 2 de diciembre
 * de 2026): `deceased` («Fallecido») o `unknown` («Inhabilitado»: nadie sabe qué pasó). Se guarda en
 * `teachers.deactivation_reason`; es nulo en un docente activo y en uno dado de baja por otro camino (la baja de
 * Docentes, la última adscripción quitada). Reactivarlo lo borra.
 */
enum TeacherDeactivationReason: string
{
    case Deceased = 'deceased';
    case Unknown = 'unknown';

    /**
     * La palabra del estado en la ficha y en la revisión (supuesto por confirmar).
     */
    public function label(): string
    {
        return match ($this) {
            self::Deceased => 'Fallecido',
            self::Unknown => 'Inhabilitado',
        };
    }
}

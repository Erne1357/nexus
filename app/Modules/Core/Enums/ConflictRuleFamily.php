<?php

namespace App\Modules\Core\Enums;

/** Familia con que la pantalla «Reglas de la carga» agrupa los choques (R1). */
enum ConflictRuleFamily: string
{
    case Teachers = 'teachers';
    case Rooms = 'rooms';
    case Groups = 'groups';
    case Structure = 'structure';

    public function label(): string
    {
        return match ($this) {
            self::Teachers => 'Docentes',
            self::Rooms => 'Salones',
            self::Groups => 'Grupos y alumno tipo',
            self::Structure => 'Estructura de la carga',
        };
    }
}

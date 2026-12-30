<?php

namespace App\Modules\CatalogValidation\Enums;

/**
 * Por qué el jefe pide la baja de un docente (CV26). Con «Otro» el comentario es obligatorio.
 */
enum TeacherRequestReason: string
{
    case Retirement = 'retirement';
    case Resignation = 'resignation';
    case DepartmentChange = 'department_change';
    case NoLongerWorks = 'no_longer_works';
    case Deceased = 'deceased';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Retirement => 'Jubilación',
            self::Resignation => 'Renuncia',
            self::DepartmentChange => 'Cambio de departamento',
            self::NoLongerWorks => 'Ya no trabaja en el Tec',
            self::Deceased => 'Falleció',
            self::Other => 'Otro',
        };
    }
}

<?php

namespace App\Modules\Staffing\Enums;

use App\Modules\Scheduling\Rules\TeacherHourLimit;

/**
 * PL-04: el estado de las horas extra de un docente en un periodo. «Por autorizar» es el de omisión y el de una decisión
 * que se reabrió porque subieron las horas; «jefatura» es el de quien no puede tener honorarios (jefe de departamento,
 * subdirección o dirección): sus horas extra van directo al oficio de conformidad (pendiente) y nadie las autoriza.
 * «Oficio» (A2) es el de un docente de plaza de carrera que pasa su banda: no pasa a honorarios, requiere oficio de conformidad.
 */
enum ExtraHoursState: string
{
    case Pending = 'pending';
    case Authorized = 'authorized';
    case Unauthorized = 'unauthorized';
    case Jefatura = 'jefatura';
    case Oficio = 'oficio';

    /** «2 h extra · honorarios por autorizar (jefe de depto)» y compañía. */
    public function describe(int $extra): string
    {
        return TeacherHourLimit::extraLabel($extra, $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Authorized => 'success',
            self::Unauthorized, self::Jefatura, self::Oficio => 'draft',
        };
    }

    /** El jefe puede decidir sobre estas horas (no es de jefatura). */
    public function isDecidable(): bool
    {
        return $this !== self::Jefatura && $this !== self::Oficio;
    }
}

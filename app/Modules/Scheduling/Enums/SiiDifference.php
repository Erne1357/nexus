<?php

namespace App\Modules\Scheduling\Enums;

/**
 * En qué se distingue un grupo de la carga de Nexus de su clase en la oferta del SII (tarea 1.233). Un grupo puede tener
 * varias; `Missing` y `Unscheduled` van solas, porque no hay clase con qué compararlo.
 */
enum SiiDifference: string
{
    case Missing = 'missing';
    case Schedule = 'schedule';
    case Room = 'room';
    case Careers = 'careers';
    case Capacity = 'capacity';
    case Teacher = 'teacher';
    case Unscheduled = 'unscheduled';
    case OnlyInSii = 'only_in_sii';

    public function label(): string
    {
        return match ($this) {
            self::Missing => 'No está en el SII',
            self::Schedule => 'Horario',
            self::Room => 'Salón',
            self::Careers => 'Carreras',
            self::Capacity => 'Cupo',
            self::Teacher => 'Docente',
            self::Unscheduled => 'Sin horario',
            self::OnlyInSii => 'Solo en el SII',
        };
    }
}

<?php

namespace App\Modules\Core\Guidelines;

use InvalidArgumentException;

/**
 * Vocabulario de departamentos del ITCJ (organigrama de marzo de 2026).
 */
final class GuidelineAreas
{
    public const array ALL = [
        'Dirección',
        'Subdirección Académica',
        'Subdirección de Planeación y Vinculación',
        'Subdirección de Servicios Administrativos',
        'División de Estudios Profesionales',
        'Departamentos Académicos',
        'Desarrollo Académico',
        'Servicios Escolares',
        'Recursos Humanos',
        'Vinculación',
        'Gestión Tecnológica y Vinculación',
        'Planeación',
        'Actividades Extraescolares',
        'Transparencia',
        'Sistemas y Computación',
        'Coordinaciones de carrera',
    ];

    /**
     * Parte un texto libre («Servicios Escolares / Vinculación») en departamentos del vocabulario.
     * «todos» se omite: el documento queda en «Dirección».
     *
     * @return list<string>
     */
    public static function normalize(string $free): array
    {
        $areas = [];

        foreach (explode(' / ', $free) as $part) {
            $part = trim($part);

            if ($part === '' || mb_strtolower($part) === 'todos') {
                continue;
            }

            if (! in_array($part, self::ALL, true)) {
                throw new InvalidArgumentException("Departamento fuera del vocabulario del ITCJ: {$part}");
            }

            $areas[] = $part;
        }

        return $areas === [] ? ['Dirección'] : array_values(array_unique($areas));
    }
}

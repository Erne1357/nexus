<?php

namespace App\Modules\Facilities\Enums;

/**
 * Forma geométrica de un elemento del mapa del campus, con su número de puntos permitido.
 */
enum MapShape: string
{
    case Polygon = 'polygon';
    case Line = 'line';
    case Point = 'point';
    case Segment = 'segment';

    /**
     * Mínimo de puntos (pares lat/lng) que admite la forma.
     */
    public function minPoints(): int
    {
        return match ($this) {
            self::Polygon => 3,
            self::Line => 2,
            self::Point => 1,
            self::Segment => 2,
        };
    }

    /**
     * Máximo de puntos (pares lat/lng) que admite la forma.
     */
    public function maxPoints(): int
    {
        return match ($this) {
            self::Polygon, self::Line => 60,
            self::Point => 1,
            self::Segment => 2,
        };
    }
}

<?php

namespace App\Modules\Facilities\Support;

/**
 * Lee y escribe pares «latitud, longitud» tecleados o copiados de Google Maps.
 */
final class MapCoordinate
{
    private const string NUMBER = '(-?\d+(?:\.\d+)?)';

    /**
     * Lee un par «latitud, longitud», con espacios o paréntesis alrededor.
     *
     * @return array{0: float, 1: float}|null [lat, lng], o null si el texto no se puede leer
     */
    public static function parse(string $text): ?array
    {
        $pattern = '/\A\s*(\()?\s*'.self::NUMBER.'\s*,\s*'.self::NUMBER.'\s*(?(1)\))\s*\z/';

        if (preg_match($pattern, $text, $matches) !== 1) {
            return null;
        }

        $lat = (float) $matches[2];
        $lng = (float) $matches[3];

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return null;
        }

        return [$lat, $lng];
    }

    /**
     * Escribe el par con 6 decimales, como se copia a Google Maps.
     */
    public static function format(float $lat, float $lng): string
    {
        return sprintf('%.6f, %.6f', $lat, $lng);
    }
}

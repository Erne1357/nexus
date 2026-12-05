<?php

namespace App\Modules\Facilities\Support;

/**
 * Lee y escribe pares «latitud, longitud» tecleados o copiados de Google Maps.
 */
final class MapCoordinate
{
    /** Con `[0-9]` y no `\d`: con la bandera `u`, `\d` también acepta dígitos de otros alfabetos, que PHP lee como 0. */
    private const string NUMBER = '(-?[0-9]+(?:\.[0-9]+)?)';

    /** Espacios, también el de no separación (U+00A0) que pegan las hojas de cálculo y algunas páginas. */
    private const string SPACE = '[\s\x{00A0}]*';

    /**
     * Lee un par «latitud, longitud», con espacios o paréntesis alrededor.
     *
     * @return array{0: float, 1: float}|null [lat, lng], o null si el texto no se puede leer
     */
    public static function parse(string $text): ?array
    {
        $pattern = '/\A'.self::SPACE.'(\()?'.self::SPACE.self::NUMBER.self::SPACE.','.self::SPACE.self::NUMBER.self::SPACE.'(?(1)\))'.self::SPACE.'\z/u';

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
     * Escribe el par con 6 decimales, como se copia a Google Maps. `%F`: el punto decimal no depende de la configuración regional.
     */
    public static function format(float $lat, float $lng): string
    {
        return sprintf('%.6F, %.6F', $lat, $lng);
    }
}

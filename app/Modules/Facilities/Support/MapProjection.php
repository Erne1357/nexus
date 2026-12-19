<?php

namespace App\Modules\Facilities\Support;

/**
 * Proyección plana del mapa del campus: latitud y longitud a metros desde el origen del Campus I, con x al este y z al
 * sur. Es la misma cuenta, en el mismo orden, que `proj` de `resources/js/ubicatec/data.js`: el mapa que arma el
 * servidor tiene que caer donde hoy lo dibuja el navegador.
 */
final class MapProjection
{
    public const float LAT0 = 31.719543;

    public const float LNG0 = -106.421424;

    /** Metros por grado de latitud. */
    public const float KZ = 110540.0;

    /**
     * @return array{0: float, 1: float} [x, z] en metros: x al este, z al sur
     */
    public function toMeters(float $lat, float $lng): array
    {
        return [($lng - self::LNG0) * $this->metersPerLongitudeDegree(), -($lat - self::LAT0) * self::KZ];
    }

    /**
     * @return array{0: float, 1: float} [lat, lng]
     */
    public function toLatLng(float $x, float $z): array
    {
        return [self::LAT0 - $z / self::KZ, self::LNG0 + $x / $this->metersPerLongitudeDegree()];
    }

    /**
     * Distancia en metros del punto al origen del campus.
     */
    public function metersFromOrigin(float $lat, float $lng): float
    {
        return hypot(...$this->toMeters($lat, $lng));
    }

    /**
     * El `KX` de `data.js`: metros por grado de longitud a la latitud del origen.
     */
    private function metersPerLongitudeDegree(): float
    {
        return 111320 * cos(self::LAT0 * M_PI / 180);
    }
}

<?php

namespace App\Modules\Facilities\Support;

/**
 * Geometría plana del mapa del campus. Todos los puntos son [x, z] en metros; un polígono es una lista de puntos sin
 * repetir el primero al final.
 *
 * `contains`, `convexHull` y `offset` son `inPoly`, `hull` y `offsetPoly` de `resources/js/ubicatec/app.js`; `centroid`
 * y `rotate` son `centroid` y el giro de `ROT_FIX` de `resources/js/ubicatec/data.js`. Se portaron operación por
 * operación y con el mismo orden de salida, para que el mapa que arma el servidor sea el que hoy dibuja el navegador.
 */
final class MapGeometry
{
    /**
     * Regla par-impar con un rayo horizontal; un punto sobre el borde puede caer de cualquier lado.
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     * @param  array{0: float, 1: float}  $point
     */
    public function contains(array $polygon, array $point): bool
    {
        [$x, $z] = $point;
        $count = count($polygon);
        $inside = false;

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $zi] = $polygon[$i];
            [$xj, $zj] = $polygon[$j];

            if (($zi > $z) !== ($zj > $z) && $x < ($xj - $xi) * ($z - $zi) / ($zj - $zi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /**
     * Si el segmento a1-a2 cruza al b1-b2 (un cruce propio: tocarse en un extremo no cuenta).
     *
     * @param  array{0: float, 1: float}  $a1
     * @param  array{0: float, 1: float}  $a2
     * @param  array{0: float, 1: float}  $b1
     * @param  array{0: float, 1: float}  $b2
     */
    public function segmentsCross(array $a1, array $a2, array $b1, array $b2): bool
    {
        $d1 = $this->cross($a1, $a2, $b1);
        $d2 = $this->cross($a1, $a2, $b2);
        $d3 = $this->cross($b1, $b2, $a1);
        $d4 = $this->cross($b1, $b2, $a2);

        return (($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0)) && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0));
    }

    /**
     * Si dos polígonos se encimen: una esquina de uno cae dentro del otro o dos lados se cruzan.
     *
     * @param  list<array{0: float, 1: float}>  $p
     * @param  list<array{0: float, 1: float}>  $q
     */
    public function polygonsOverlap(array $p, array $q): bool
    {
        foreach ($p as $point) {
            if ($this->contains($q, $point)) {
                return true;
            }
        }

        foreach ($q as $point) {
            if ($this->contains($p, $point)) {
                return true;
            }
        }

        for ($i = 0, $j = count($p) - 1; $i < count($p); $j = $i++) {
            for ($k = 0, $l = count($q) - 1; $k < count($q); $l = $k++) {
                if ($this->segmentsCross($p[$j], $p[$i], $q[$l], $q[$k])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 0 si el punto está dentro; si no, su distancia al borde más cercano.
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     * @param  array{0: float, 1: float}  $point
     */
    public function distanceOutside(array $polygon, array $point): float
    {
        return $this->contains($polygon, $point) ? 0.0 : $this->distanceToOutline($polygon, $point);
    }

    /**
     * Distancia al borde más cercano, esté dentro o fuera.
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     * @param  array{0: float, 1: float}  $point
     */
    public function distanceToOutline(array $polygon, array $point): float
    {
        $count = count($polygon);
        $nearest = INF;

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $nearest = min($nearest, $this->distanceToSegment($point, $polygon[$j], $polygon[$i]));
        }

        return $nearest;
    }

    /**
     * Área en metros cuadrados, siempre positiva sin importar el sentido del polígono.
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     */
    public function area(array $polygon): float
    {
        return abs($this->twiceSignedArea($polygon)) / 2;
    }

    /**
     * Centroide del área; si el polígono no tiene área (puntos en línea), el promedio de sus puntos.
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     * @return array{0: float, 1: float}
     */
    public function centroid(array $polygon): array
    {
        $count = count($polygon);
        $twiceArea = 0.0;
        $sumX = 0.0;
        $sumZ = 0.0;

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $cross = $polygon[$j][0] * $polygon[$i][1] - $polygon[$i][0] * $polygon[$j][1];
            $twiceArea += $cross;
            $sumX += ($polygon[$j][0] + $polygon[$i][0]) * $cross;
            $sumZ += ($polygon[$j][1] + $polygon[$i][1]) * $cross;
        }

        if (abs($twiceArea) < 1e-9) {
            return [array_sum(array_column($polygon, 0)) / $count, array_sum(array_column($polygon, 1)) / $count];
        }

        $area = $twiceArea * 0.5;

        return [$sumX / (6 * $area), $sumZ / (6 * $area)];
    }

    /**
     * Envolvente convexa (cadena monótona): empieza en el punto de menor x (y menor z si empatan) y sigue por la cadena
     * inferior y luego la superior, sin los puntos que quedan sobre un lado.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<array{0: float, 1: float}> los mismos puntos de entrada, sin copiar ni redondear
     */
    public function convexHull(array $points): array
    {
        usort($points, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        return [
            ...array_slice($this->hullChain($points), 0, -1),
            ...array_slice($this->hullChain(array_reverse($points)), 0, -1),
        ];
    }

    /**
     * Desplaza cada vértice sobre la bisectriz de sus dos lados: con distancia positiva el contorno se encoge y con
     * negativa crece, sin importar el sentido del polígono. En una esquina muy aguda el inglete se topa a 1/0.35 veces
     * la distancia.
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     * @return list<array{0: float, 1: float}> un punto por cada punto de entrada, en el mismo orden
     */
    public function offset(array $polygon, float $distance): array
    {
        $count = count($polygon);
        $sign = $this->twiceSignedArea($polygon) > 0 ? 1 : -1;

        return array_map(function (array $point, int $i) use ($polygon, $count, $sign, $distance): array {
            $previous = $polygon[($i - 1 + $count) % $count];
            $next = $polygon[($i + 1) % $count];
            $incoming = [$point[0] - $previous[0], $point[1] - $previous[1]];
            $outgoing = [$next[0] - $point[0], $next[1] - $point[1]];
            $incomingLength = hypot(...$incoming) ?: 1.0;
            $outgoingLength = hypot(...$outgoing) ?: 1.0;
            $incomingNormal = [$incoming[1] / $incomingLength * $sign, -$incoming[0] / $incomingLength * $sign];
            $outgoingNormal = [$outgoing[1] / $outgoingLength * $sign, -$outgoing[0] / $outgoingLength * $sign];
            $miter = [$incomingNormal[0] + $outgoingNormal[0], $incomingNormal[1] + $outgoingNormal[1]];
            $miterLength = hypot(...$miter) ?: 1.0;
            $miter = [$miter[0] / $miterLength, $miter[1] / $miterLength];
            $reach = min(3, 1 / max(0.35, $miter[0] * $incomingNormal[0] + $miter[1] * $incomingNormal[1]));

            return [$point[0] - $miter[0] * $distance * $reach, $point[1] - $miter[1] * $distance * $reach];
        }, $polygon, array_keys($polygon));
    }

    /**
     * Gira un punto alrededor de un centro. Con z al sur, los grados positivos llevan del este hacia el sur: en el mapa,
     * con el norte arriba, es el sentido de las manecillas del reloj.
     *
     * @param  array{0: float, 1: float}  $point
     * @param  array{0: float, 1: float}  $center
     * @return array{0: float, 1: float}
     */
    public function rotate(array $point, array $center, float $degrees): array
    {
        $angle = $degrees * M_PI / 180;
        $cos = cos($angle);
        $sin = sin($angle);
        [$x, $z] = [$point[0] - $center[0], $point[1] - $center[1]];

        return [$center[0] + $x * $cos - $z * $sin, $center[1] + $x * $sin + $z * $cos];
    }

    /**
     * El doble del área con signo, sumando cada punto con el siguiente (el orden en que suma `offsetPoly`).
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     */
    private function twiceSignedArea(array $polygon): float
    {
        $count = count($polygon);
        $twiceArea = 0.0;

        foreach ($polygon as $i => $point) {
            $next = $polygon[($i + 1) % $count];
            $twiceArea += $point[0] * $next[1] - $next[0] * $point[1];
        }

        return $twiceArea;
    }

    /**
     * Media envolvente: recorre los puntos ya ordenados y descarta los que no giran a la izquierda.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<array{0: float, 1: float}>
     */
    private function hullChain(array $points): array
    {
        $chain = [];

        foreach ($points as $point) {
            while (count($chain) >= 2 && $this->cross($chain[count($chain) - 2], $chain[count($chain) - 1], $point) <= 0) {
                array_pop($chain);
            }

            $chain[] = $point;
        }

        return $chain;
    }

    /**
     * Producto cruz de los vectores origen→a y origen→b.
     *
     * @param  array{0: float, 1: float}  $origin
     * @param  array{0: float, 1: float}  $a
     * @param  array{0: float, 1: float}  $b
     */
    private function cross(array $origin, array $a, array $b): float
    {
        return ($a[0] - $origin[0]) * ($b[1] - $origin[1]) - ($a[1] - $origin[1]) * ($b[0] - $origin[0]);
    }

    /**
     * @param  array{0: float, 1: float}  $point
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     */
    private function distanceToSegment(array $point, array $from, array $to): float
    {
        $dx = $to[0] - $from[0];
        $dz = $to[1] - $from[1];
        $lengthSquared = $dx * $dx + $dz * $dz;
        $along = $lengthSquared > 0
            ? max(0, min(1, (($point[0] - $from[0]) * $dx + ($point[1] - $from[1]) * $dz) / $lengthSquared))
            : 0;

        return hypot($point[0] - $from[0] - $along * $dx, $point[1] - $from[1] - $along * $dz);
    }
}

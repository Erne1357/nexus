<?php

namespace App\Modules\Academic\Console\Concerns;

/**
 * El curado de planes de la migración del SII (`planes.csv`): «carrera/retícula» del SII → clave del plan de Nexus.
 */
trait ReadsCuratedSiiPlans
{
    /**
     * @return array<string, string> vacío si no se encuentra el archivo
     */
    protected function curatedPlans(): array
    {
        $path = app_path('Modules/Imports/Sii/Curated/planes.csv');
        $stream = is_file($path) ? fopen($path, 'r') : false;

        if ($stream === false) {
            return [];
        }

        $header = fgetcsv($stream, escape: '') ?: [];
        $map = [];

        while (($values = fgetcsv($stream, escape: '')) !== false) {
            if ($values === [null] || count($values) < count($header)) {
                continue;
            }

            $row = array_combine($header, array_slice($values, 0, count($header)));
            $map[trim($row['sii_carrera']).'/'.trim($row['sii_reticula'])] = trim($row['plan']);
        }

        fclose($stream);

        return $map;
    }
}

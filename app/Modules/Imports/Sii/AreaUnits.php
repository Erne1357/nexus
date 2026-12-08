<?php

namespace App\Modules\Imports\Sii;

use InvalidArgumentException;

/**
 * A qué unidad de Nexus corresponde cada área del SII (`clave_area`), según `Curated/organigrama.csv` (CO-13): la columna
 * `unidad_nexus` si la trae (las áreas que cubre el organigrama del sitio y los laboratorios, que van a su departamento);
 * si no, el `codigo` de las que el paso del organigrama crea (`departamento` o `unidad`). Las demás (comités, «no es
 * unidad») no tienen unidad. Es organigrama público, no datos personales.
 */
final class AreaUnits
{
    public const string CURATED = __DIR__.'/Curated/organigrama.csv';

    /**
     * El código de unidad de Nexus por clave de área del SII; solo las que tienen.
     *
     * @return array<string, string>
     */
    public static function fromCsv(string $path = self::CURATED): array
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("No existe el organigrama curado {$path}.");
        }

        $stream = fopen($path, 'r');
        $header = fgetcsv($stream, escape: '');
        $codes = [];

        while (($values = fgetcsv($stream, escape: '')) !== false) {
            if ($values === [null]) {
                continue;
            }

            $row = array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), ''));
            $code = trim($row['unidad_nexus'] ?? '');

            if ($code === '' && in_array($row['destino'], ['departamento', 'unidad'], true)) {
                $code = trim($row['codigo']);
            }

            if ($code !== '') {
                $codes[trim($row['clave_sii'])] = $code;
            }
        }

        fclose($stream);

        return $codes;
    }
}

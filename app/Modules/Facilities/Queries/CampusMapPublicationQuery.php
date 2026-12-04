<?php

namespace App\Modules\Facilities\Queries;

use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\LegacyCampusMap;
use Illuminate\Support\Facades\Cache;

/**
 * La publicación del mapa del campus que lee el visor (1.105, MP-05): cuál es la vigente, su JSON por hash y su dirección.
 *
 * Mientras no haya publicaciones guardadas, la vigente es la que sale de los archivos actuales (LegacyCampusMap): se arma
 * una vez y se guarda en caché para siempre con la huella de esos archivos en la llave, así que un archivo que cambia
 * estrena llave. `$campusId` todavía no decide nada: los archivos actuales son de un solo campus.
 */
final class CampusMapPublicationQuery
{
    public function __construct(private readonly LegacyCampusMap $legacy, private readonly CampusMapPayload $payload) {}

    /**
     * La publicación vigente: la que sale de los archivos actuales. Null si no hay de dónde.
     *
     * @return array{hash: string, json: string}|null
     */
    public function current(?string $campusId = null): ?array
    {
        if (! $this->legacy->exists()) {
            return null;
        }

        return Cache::rememberForever('facilities:campus-map:legacy:'.$this->legacy->signature(), function (): array {
            $json = $this->payload->encode($this->payload->build($this->legacy->elements()));

            return ['hash' => $this->payload->hash($json), 'json' => $json];
        });
    }

    /**
     * El JSON de una publicación por su hash, o null.
     */
    public function find(string $hash): ?string
    {
        $current = $this->current();

        return $current !== null && $current['hash'] === $hash ? $current['json'] : null;
    }

    /**
     * Ruta relativa `/mapa/<hash>.json` de la vigente, o null.
     */
    public function url(?string $campusId = null): ?string
    {
        $current = $this->current($campusId);

        return $current === null ? null : route('facilities.map.publication', ['hash' => $current['hash']], false);
    }
}

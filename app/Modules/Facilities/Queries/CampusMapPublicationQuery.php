<?php

namespace App\Modules\Facilities\Queries;

use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\LegacyCampusMap;
use Illuminate\Support\Facades\Cache;

/**
 * La publicación del mapa del campus que lee el visor (1.105, MP-05): cuál es la vigente, su JSON por hash y su dirección.
 *
 * Mientras no haya publicaciones guardadas, la vigente es la que sale de los archivos actuales (LegacyCampusMap). Se arma
 * una vez y queda en caché para siempre en dos llaves: el hash, por la versión del armador y la huella de esos archivos (un
 * archivo o un armador que cambia estrena llave), y el JSON, por su hash (el mismo contenido nunca ocupa dos entradas). Así la dirección sale de leer
 * solo el hash: el Inicio no carga el JSON. `$campusId` todavía no decide nada: los archivos actuales son de un solo
 * campus.
 */
final class CampusMapPublicationQuery
{
    private const string HASH_KEY = 'facilities:campus-map:legacy:';

    private const string JSON_KEY = 'facilities:campus-map:pub:';

    public function __construct(private readonly LegacyCampusMap $legacy, private readonly CampusMapPayload $payload) {}

    /**
     * La publicación vigente: la que sale de los archivos actuales. Null si no hay de dónde.
     *
     * @return array{hash: string, json: string}|null
     */
    public function current(?string $campusId = null): ?array
    {
        $hash = $this->currentHash();

        if ($hash === null) {
            return null;
        }

        $json = Cache::get(self::JSON_KEY.$hash);

        return $json === null ? $this->rebuild() : ['hash' => $hash, 'json' => $json];
    }

    /**
     * El JSON de una publicación por su hash, o null. Una que ya no es la vigente se sigue entregando mientras esté en la
     * caché; la vigente se vuelve a armar si su JSON ya no está.
     */
    public function find(string $hash): ?string
    {
        $json = Cache::get(self::JSON_KEY.$hash);

        if ($json !== null || $hash !== $this->currentHash()) {
            return $json;
        }

        $current = $this->rebuild();

        return $current['hash'] === $hash ? $current['json'] : null;
    }

    /**
     * Ruta relativa `/mapa/<hash>.json` de la vigente, o null. Solo lee el hash, no el JSON.
     */
    public function url(?string $campusId = null): ?string
    {
        $hash = $this->currentHash();

        return $hash === null ? null : route('facilities.map.publication', ['hash' => $hash], false);
    }

    /**
     * La llave del hash: `facilities:campus-map:legacy:v<VERSION>:<huella>`.
     */
    private function hashKey(): string
    {
        return self::HASH_KEY.'v'.CampusMapPayload::VERSION.':'.$this->legacy->signature();
    }

    /**
     * El hash de la vigente, o null si no están los archivos actuales.
     */
    private function currentHash(): ?string
    {
        if (! $this->legacy->exists()) {
            return null;
        }

        return Cache::get($this->hashKey()) ?? $this->rebuild()['hash'];
    }

    /**
     * Arma la publicación de los archivos actuales y la deja en caché: primero el JSON y luego el hash, para que nunca
     * haya un hash sin su JSON.
     *
     * @return array{hash: string, json: string}
     */
    private function rebuild(): array
    {
        $json = $this->payload->encode($this->payload->build($this->legacy->elements()));
        $hash = $this->payload->hash($json);

        Cache::forever(self::JSON_KEY.$hash, $json);
        Cache::forever($this->hashKey(), $hash);

        return ['hash' => $hash, 'json' => $json];
    }
}

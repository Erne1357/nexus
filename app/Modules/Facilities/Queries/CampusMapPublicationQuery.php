<?php

namespace App\Modules\Facilities\Queries;

use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\LegacyCampusMap;
use Illuminate\Support\Facades\Cache;

/**
 * La publicación del mapa del campus que lee el visor (1.105, MP-05): cuál es la vigente, su JSON por hash y su dirección.
 *
 * La vigente de un campus es su publicación viva (`map_publications`, la que dejó PublishCampusMap o
 * ActivateMapPublication). Mientras el campus no tenga una, o si no se dice el campus, es la que sale de los archivos
 * actuales (LegacyCampusMap).
 *
 * En la caché el hash va aparte del JSON, así la dirección sale de leer solo un hash: el Inicio nunca carga el JSON.
 *
 * - `facilities:campus-map:live:<campus>`: el hash de la viva del campus, o `none` si no tiene (así un campus sin
 *   publicación no consulta la base en cada Inicio), 60 segundos. Quien publica o activa lo olvida después del commit
 *   (`liveKey()`); el plazo acota lo que dura un dato viejo si una lectura le gana a ese olvido.
 * - `facilities:campus-map:legacy:v<VERSION>:<huella>`: el hash de la de los archivos, para siempre (un archivo o un
 *   armador que cambia estrena llave).
 * - `facilities:campus-map:pub:<hash>`: el JSON, 30 días (el mismo contenido nunca ocupa dos entradas). Si ya no está,
 *   se rehace de su fila o de los archivos.
 */
final class CampusMapPublicationQuery
{
    private const string LIVE_KEY = 'facilities:campus-map:live:';

    private const string HASH_KEY = 'facilities:campus-map:legacy:';

    private const string JSON_KEY = 'facilities:campus-map:pub:';

    /** Lo que guarda la llave de la viva cuando el campus no tiene publicación; un hash son 16 caracteres hexadecimales. */
    private const string NO_LIVE = 'none';

    private const int LIVE_TTL_SECONDS = 60;

    private const int JSON_TTL_SECONDS = 2592000;

    public function __construct(private readonly LegacyCampusMap $legacy, private readonly CampusMapPayload $payload) {}

    /**
     * La llave de caché del hash de la publicación viva de un campus: quien cambia la viva la olvida después del commit.
     */
    public static function liveKey(string $campusId): string
    {
        return self::LIVE_KEY.$campusId;
    }

    /**
     * La publicación vigente: la viva del campus o, si no tiene o no se dice el campus, la de los archivos actuales.
     * Null si no hay de dónde.
     *
     * @return array{hash: string, json: string}|null
     */
    public function current(?string $campusId = null): ?array
    {
        $hash = $this->currentHash($campusId);
        $json = $hash === null ? null : $this->json($hash);

        return $json === null ? null : ['hash' => $hash, 'json' => $json];
    }

    /**
     * El JSON de una publicación por su hash, o null: el de la caché; si no, el de una publicación guardada (viva o no,
     * de cualquier campus); si no, el de los archivos actuales cuando el hash es el suyo.
     */
    public function find(string $hash): ?string
    {
        return $this->json($hash);
    }

    /**
     * Ruta relativa `/mapa/<hash>.json` de la vigente, o null. Solo lee el hash, no el JSON.
     */
    public function url(?string $campusId = null): ?string
    {
        $hash = $this->currentHash($campusId);

        return $hash === null ? null : route('facilities.map.publication', ['hash' => $hash], false);
    }

    /**
     * El hash de la vigente: el de la viva del campus o, si no, el de los archivos actuales.
     */
    private function currentHash(?string $campusId): ?string
    {
        return ($campusId === null ? null : $this->liveHash($campusId)) ?? $this->legacyHash();
    }

    /**
     * El hash de la publicación viva del campus, o null: el de la caché o, si no, el de su fila, sin leer el `payload`.
     * Que no haya viva también queda en caché.
     */
    private function liveHash(string $campusId): ?string
    {
        $hash = Cache::remember(
            self::liveKey($campusId),
            self::LIVE_TTL_SECONDS,
            fn (): string => MapPublication::query()->where('campus_id', $campusId)->where('is_live', true)->value('hash') ?? self::NO_LIVE,
        );

        return $hash === self::NO_LIVE ? null : $hash;
    }

    /**
     * La llave del hash de los archivos actuales: `facilities:campus-map:legacy:v<VERSION>:<huella>`.
     */
    private function hashKey(): string
    {
        return self::HASH_KEY.'v'.CampusMapPayload::VERSION.':'.$this->legacy->signature();
    }

    /**
     * El hash de la publicación de los archivos actuales, o null si no están.
     */
    private function legacyHash(): ?string
    {
        if (! $this->legacy->exists()) {
            return null;
        }

        return Cache::get($this->hashKey()) ?? $this->rebuild()['hash'];
    }

    /**
     * El JSON de un hash (ver `find()`); el que sale de la base queda en caché. Va aparte porque `current()` también
     * lo necesita y una Query no puede llamar a un método `find` (la prueba de arquitectura lo reserva a KeyLookup).
     */
    private function json(string $hash): ?string
    {
        $json = Cache::get(self::JSON_KEY.$hash);

        if ($json !== null) {
            return $json;
        }

        $json = MapPublication::query()->where('hash', $hash)->value('payload');

        if ($json !== null) {
            Cache::put(self::JSON_KEY.$hash, $json, self::JSON_TTL_SECONDS);

            return $json;
        }

        if ($hash !== $this->legacyHash()) {
            return null;
        }

        $legacy = $this->rebuild();

        return $legacy['hash'] === $hash ? $legacy['json'] : null;
    }

    /**
     * Arma la publicación de los archivos actuales y la deja en caché: el JSON, 30 días, y su hash, para siempre. El
     * hash puede quedarse sin su JSON cuando este vence; quien lo pide entonces lo vuelve a armar (`json()`).
     *
     * @return array{hash: string, json: string}
     */
    private function rebuild(): array
    {
        $json = $this->payload->encode($this->payload->build($this->legacy->elements()));
        $hash = $this->payload->hash($json);

        Cache::put(self::JSON_KEY.$hash, $json, self::JSON_TTL_SECONDS);
        Cache::forever($this->hashKey(), $hash);

        return ['hash' => $hash, 'json' => $json];
    }
}

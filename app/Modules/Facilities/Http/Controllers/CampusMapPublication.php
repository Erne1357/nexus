<?php

namespace App\Modules\Facilities\Http\Controllers;

use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use Illuminate\Http\Response;

/**
 * Sirve una publicación del mapa del campus por su hash (MP-05, ADR-0030), solo con sesión. El hash va en la dirección,
 * así que el contenido de una dirección nunca cambia: responde `private, max-age=31536000, immutable`. Un hash que no es
 * el de una publicación es 404.
 */
final class CampusMapPublication
{
    public function __invoke(string $hash, CampusMapPublicationQuery $publications): Response
    {
        $json = $publications->find($hash);
        abort_if($json === null, 404);

        return response($json, 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}

<?php

namespace App\Modules\Facilities\Http\Controllers;

use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapPhotos;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve la foto de un elemento del mapa, solo con sesión (todo el que ve el mapa puede verla, también la de un elemento
 * oculto). La versión va en la dirección: responde `private, max-age=31536000, immutable`. Un elemento borrado o
 * desconocido, o una versión que no existe, es 404.
 */
final class MapPhoto
{
    public function __invoke(MapElement $element, string $version, MapPhotos $photos): StreamedResponse
    {
        return $photos->response($element, $version) ?? abort(404);
    }
}

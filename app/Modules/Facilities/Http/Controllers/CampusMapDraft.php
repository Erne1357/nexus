<?php

namespace App\Modules\Facilities\Http\Controllers;

use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\CampusMapPayload;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Sirve el borrador del mapa con el `id` de cada elemento, para el visor del editor (MP-06). Es el mismo JSON de la
 * publicación, pero cambia con cada edición: nunca se guarda en el navegador. Sin mapa en la base es 404.
 */
final class CampusMapDraft
{
    public function __invoke(MapElementQuery $elements, CampusMapPayload $payload): Response
    {
        $campus = $elements->mapCampus();

        if ($campus === null) {
            Gate::authorize('viewAny', MapElement::class);
            abort(404);
        }

        Gate::authorize('create', [MapElement::class, $campus]);

        return response($payload->encode($payload->build($elements->draft($campus->id, withIds: true), withIds: true)), 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

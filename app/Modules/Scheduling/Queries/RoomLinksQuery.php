<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Queries\MapElementQuery;
use Illuminate\Support\Str;

/**
 * El enlace de la clave de un salón en la carga (LV-02): Inicio, el mapa del campus, con el salón abierto
 * (`/?lugar=s:<map_key>`, como el buscador del mapa). El mapa lo ve todo el que tiene sesión, así que no pregunta
 * permisos; solo enlaza el salón que está en el mapa: activo, con `map_key` y en el campus del mapa (CampusMapQuery no
 * pinta los inactivos). Los demás son texto.
 * Lo registra SchedulingServiceProvider en EntityLinks de Core.
 */
final class RoomLinksQuery
{
    public function __construct(private readonly MapElementQuery $map) {}

    /**
     * @param  list<string>  $ids
     * @return array<string, string> la URL del mapa con cada salón que está en él
     */
    public function urls(array $ids, User $user): array
    {
        $ids = array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id)));
        $campusId = $ids === [] ? null : $this->map->mapCampusId();

        if ($campusId === null) {
            return [];
        }

        return Room::query()->whereIn('id', $ids)->where('campus_id', $campusId)->where('is_active', true)->whereNotNull('map_key')->pluck('map_key', 'id')
            ->map(fn (string $key): string => route('home', ['lugar' => 's:'.$key]))
            ->all();
    }
}

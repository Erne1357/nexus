<?php

namespace App\Modules\Facilities\Queries;

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use Illuminate\Support\Str;

/**
 * Lecturas del borrador del mapa (`map_elements`), sin los borrados. Las dos que piden las reglas de captura
 * (MapElementRules): el terreno del campus y el contenedor de un elemento.
 */
final class MapElementQuery
{
    /**
     * El terreno activo del campus, contra el que se mide cada coordenada (MP-11); null si no se ha capturado o está oculto.
     */
    public function terrain(string $campusId): ?MapElement
    {
        return MapElement::query()
            ->where('campus_id', $campusId)
            ->where('kind', MapElementKind::Terrain)
            ->where('is_active', true)
            ->first();
    }

    /**
     * El elemento de tipo edificio de un edificio del catálogo, activo u oculto. El id puede llegar del navegador: uno
     * que no es uuid no existe (ADR-0014).
     */
    public function buildingElement(string $buildingId): ?MapElement
    {
        return Str::isUuid($buildingId)
            ? MapElement::query()->where('building_id', $buildingId)->where('kind', MapElementKind::Building)->first()
            : null;
    }

    /**
     * El contenedor contra el que se revisa un elemento: el de su edificio (espacios, entradas y la cancha o el
     * estacionamiento interior, MP-08) o su estacionamiento (filas de cajones, MP-10); null si no tiene.
     */
    public function containerOf(MapElement $element): ?MapElement
    {
        return match (true) {
            $element->kind === MapElementKind::StallRow => $element->parent()->first(),
            $element->kind !== MapElementKind::Building && $element->building_id !== null => $this->buildingElement($element->building_id),
            default => null,
        };
    }
}

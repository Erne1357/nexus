<?php

namespace App\Modules\Facilities\Queries;

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Rules\MapElementRules;
use App\Modules\Facilities\Support\MapElementData;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lecturas del borrador del mapa (`map_elements`), sin los borrados. Las dos que piden las reglas de captura
 * (MapElementRules): el terreno del campus y el contenedor de un elemento. Y las de publicar (MP-05, MP-12): el
 * borrador como datos, sus faltas y cuántos cambios lleva sin publicar.
 */
final class MapElementQuery
{
    public function __construct(private readonly MapElementRules $rules) {}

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

    /**
     * El borrador como datos, en orden de `position` e `id` (MP-05): los elementos activos, sin lo de adentro de un
     * edificio oculto ni las filas de un estacionamiento oculto. Un edificio ligado al catálogo lleva el nombre y la
     * clave del catálogo, y todo edificio lleva sus pisos (1 si no los tiene). `buildingKey` y `parentKey` son la
     * `key` del elemento del edificio y la del estacionamiento.
     *
     * @param  bool  $withIds  cada dato lleva el `id` de su elemento (el borrador que dibuja el editor)
     * @return Collection<int, MapElementData>
     */
    public function draft(string $campusId, bool $withIds = false): Collection
    {
        return collect($this->publishable($campusId))->map(function (array $pair) use ($withIds): MapElementData {
            [$element, $container] = $pair;
            $isBuilding = $element->kind === MapElementKind::Building;
            $isStallRow = $element->kind === MapElementKind::StallRow;
            $attributes = $element->attributes;

            return new MapElementData(
                kind: $element->kind,
                key: $element->key,
                name: $isBuilding ? ($element->building?->name ?? $element->name) : $element->name,
                buildingKey: $isStallRow ? null : $container?->key,
                floor: $element->floor,
                parentKey: $isStallRow ? $container?->key : null,
                points: $element->points,
                attributes: $isBuilding
                    ? [...$attributes, 'code' => $element->building?->code ?? $attributes['code'] ?? null, 'floors' => $attributes['floors'] ?? 1]
                    : $attributes,
                id: $withIds ? $element->id : null,
            );
        });
    }

    /**
     * Las faltas del borrador (MP-12): cada regla de MapElementRules que rompe un elemento de los que se publicarían
     * (los de `draft()`), contra el terreno del campus y su contenedor. Una entrada por campo que falla; vacío si se
     * puede publicar.
     *
     * @return list<array{element: MapElement, message: string}>
     */
    public function violations(string $campusId): array
    {
        $terrain = $this->terrain($campusId);
        $violations = [];

        foreach ($this->publishable($campusId) as [$element, $container]) {
            foreach ($this->rules->check($element->kind, $element->only(['points', 'floor', 'attributes']), $terrain, $container) as $message) {
                $violations[] = ['element' => $element, 'message' => $message];
            }
        }

        return $violations;
    }

    /**
     * Elementos del campus, también los ocultos, modificados después de que se creó la publicación viva; todos, si no
     * hay ninguna.
     */
    public function unpublishedCount(string $campusId): int
    {
        $publishedAt = MapPublication::query()->where('campus_id', $campusId)->where('is_live', true)->value('created_at');

        return MapElement::query()
            ->where('campus_id', $campusId)
            ->when($publishedAt !== null, fn ($query) => $query->where('updated_at', '>', $publishedAt))
            ->count();
    }

    /**
     * Los elementos que saldrían en una publicación, en orden de `position` e `id`, cada uno con su contenedor (el
     * elemento de su edificio o su estacionamiento; null si no lleva): los activos, menos lo de adentro de un edificio
     * y las filas de un estacionamiento cuyo elemento está oculto o no existe.
     *
     * @return list<array{0: MapElement, 1: ?MapElement}>
     */
    private function publishable(string $campusId): array
    {
        $active = MapElement::query()
            ->with('building:id,code,name')
            ->where('campus_id', $campusId)
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $byId = $active->keyBy('id');
        $buildings = $active->where('kind', MapElementKind::Building)->whereNotNull('building_id')->keyBy('building_id');
        $publishable = [];

        foreach ($active as $element) {
            $isStallRow = $element->kind === MapElementKind::StallRow;
            $isInBuilding = ! $isStallRow && $element->kind !== MapElementKind::Building && $element->building_id !== null;
            $container = match (true) {
                $isStallRow => $byId->get($element->parent_id),
                $isInBuilding => $buildings->get($element->building_id),
                default => null,
            };

            if ($container !== null || (! $isStallRow && ! $isInBuilding)) {
                $publishable[] = [$element, $container];
            }
        }

        return $publishable;
    }
}

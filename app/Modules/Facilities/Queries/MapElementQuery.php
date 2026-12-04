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
 * (MapElementRules): el terreno del campus y el contenedor de un elemento. Y las de publicar (MP-05, MP-12): lo que se
 * publicaría, como datos y con sus faltas, y cuántos cambios lleva el borrador sin publicar.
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
     * Los elementos que saldrían en una publicación (MP-05), en orden de `position` e `id`, cada uno con su contenedor
     * (el elemento de su edificio o su estacionamiento; null si no lleva): los activos, menos lo de adentro de un
     * edificio cuyo elemento está oculto o no existe y menos las filas de un estacionamiento que no se publica.
     *
     * Es una sola lectura del borrador. Quien publica saca de ella las faltas (`violationsOf`) y los datos
     * (`draftOf`): así no publica nada que no haya revisado, aunque alguien edite mientras tanto.
     *
     * @return list<array{0: MapElement, 1: ?MapElement}>
     */
    public function publishable(string $campusId): array
    {
        $active = MapElement::query()
            ->with('building:id,code,name')
            ->where('campus_id', $campusId)
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $buildings = $active->where('kind', MapElementKind::Building)->whereNotNull('building_id')->keyBy('building_id');
        $isInside = fn (MapElement $element): bool => $element->kind !== MapElementKind::Building && $element->building_id !== null;
        // Lo que no es fila de cajones se decide primero: una fila solo sale si su estacionamiento sale.
        $kept = $active
            ->filter(fn (MapElement $element): bool => $element->kind !== MapElementKind::StallRow && (! $isInside($element) || $buildings->has($element->building_id)))
            ->keyBy('id');
        $publishable = [];

        foreach ($active as $element) {
            $isStallRow = $element->kind === MapElementKind::StallRow;
            $container = match (true) {
                $isStallRow => $kept->get($element->parent_id),
                $isInside($element) => $buildings->get($element->building_id),
                default => null,
            };

            if ($isStallRow ? $container !== null : $kept->has($element->id)) {
                $publishable[] = [$element, $container];
            }
        }

        return $publishable;
    }

    /**
     * Lo que se publicaría, como datos y en el mismo orden. Un edificio ligado al catálogo lleva el nombre y la clave
     * del catálogo, y todo edificio lleva sus pisos (1 si no los tiene). `buildingKey` y `parentKey` son la `key` del
     * elemento del edificio y la del estacionamiento.
     *
     * @param  list<array{0: MapElement, 1: ?MapElement}>  $publishable  lo que entrega `publishable()`
     * @param  bool  $withIds  cada dato lleva el `id` de su elemento (el borrador que dibuja el editor)
     * @return Collection<int, MapElementData>
     */
    public function draftOf(array $publishable, bool $withIds = false): Collection
    {
        return collect($publishable)->map(function (array $pair) use ($withIds): MapElementData {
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
     * El borrador del campus como datos (`draftOf` sobre `publishable`), en orden de `position` e `id` (MP-05).
     *
     * @return Collection<int, MapElementData>
     */
    public function draft(string $campusId, bool $withIds = false): Collection
    {
        return $this->draftOf($this->publishable($campusId), $withIds);
    }

    /**
     * Las faltas de lo que se publicaría (MP-12): cada regla de MapElementRules que rompe un elemento, contra el
     * terreno (el que viene en el mismo conjunto) y su contenedor. Una entrada por campo que falla; vacío si se puede
     * publicar.
     *
     * @param  list<array{0: MapElement, 1: ?MapElement}>  $publishable  lo que entrega `publishable()`
     * @return list<array{element: MapElement, message: string}>
     */
    public function violationsOf(array $publishable): array
    {
        $terrain = array_find($publishable, fn (array $pair): bool => $pair[0]->kind === MapElementKind::Terrain)[0] ?? null;
        $violations = [];

        foreach ($publishable as [$element, $container]) {
            foreach ($this->rules->check($element->kind, $element->only(['points', 'floor', 'attributes']), $terrain, $container) as $message) {
                $violations[] = ['element' => $element, 'message' => $message];
            }
        }

        return $violations;
    }

    /**
     * Las faltas del borrador del campus (`violationsOf` sobre `publishable`, MP-12).
     *
     * @return list<array{element: MapElement, message: string}>
     */
    public function violations(string $campusId): array
    {
        return $this->violationsOf($this->publishable($campusId));
    }

    /**
     * Elementos del campus, también los ocultos, modificados después de la última vez que el borrador quedó igual a la
     * publicación viva (`synced_at`; sin ese dato, desde que se creó); todos, si no hay publicación viva.
     */
    public function unpublishedCount(string $campusId): int
    {
        $live = MapPublication::query()->where('campus_id', $campusId)->where('is_live', true)->first(['synced_at', 'created_at']);
        $since = $live?->synced_at ?? $live?->created_at;

        return MapElement::query()
            ->where('campus_id', $campusId)
            ->when($since !== null, fn ($query) => $query->where('updated_at', '>', $since))
            ->count();
    }
}

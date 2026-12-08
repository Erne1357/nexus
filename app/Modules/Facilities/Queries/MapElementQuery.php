<?php

namespace App\Modules\Facilities\Queries;

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Queries\TextSearch;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Rules\MapElementRules;
use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\MapElementData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lecturas del borrador del mapa (`map_elements`), sin los borrados. Las dos que piden las reglas de captura
 * (MapElementRules): el terreno del campus y el contenedor de un elemento. Y las de publicar (MP-05, MP-12): lo que se
 * publicaría, como datos y con sus faltas, y cuántos cambios lleva el borrador sin publicar.
 */
final class MapElementQuery
{
    public function __construct(private readonly MapElementRules $rules, private readonly CampusMapPayload $payload) {}

    /**
     * El campus que tiene mapa en la base (hoy uno solo), o null si todavía no se importa. Con elementos de dos campus
     * es el del más antiguo: sin orden, la fila que da la base cambia de una lectura a otra.
     */
    public function mapCampus(): ?Campus
    {
        return Campus::query()->whereIn('id', MapElement::query()->select('campus_id')->orderBy('id')->limit(1))->first();
    }

    /**
     * El id del campus del mapa: el de `mapCampus()` y, sin elementos en la base, el de los edificios con `map_key` (los
     * que sincroniza `facilities:sync-campus-map`); null si no hay ninguno. Dos lecturas de un solo renglón: lo llama
     * cada carga del Inicio.
     */
    public function mapCampusId(): ?string
    {
        return MapElement::query()->orderBy('id')->value('campus_id')
            ?? DB::table('buildings')->whereNotNull('map_key')->whereNull('deleted_at')->value('campus_id');
    }

    /**
     * El elemento del campus que se va a abrir o guardar, activo u oculto. El id llega del navegador: uno que no es
     * uuid, no existe o es de otro campus es null (ADR-0014).
     */
    public function find(string $campusId, string $id): ?MapElement
    {
        return KeyLookup::find(MapElement::query()->where('campus_id', $campusId), $id);
    }

    /**
     * La publicación guardada del campus con ese id, que llega del navegador (ADR-0014); null si ya se borró (se
     * conservan 20) o es de otro campus. `$columns` evita traer el JSON cuando solo se pregunta por ella.
     *
     * @param  list<string>  $columns
     */
    public function findPublication(string $campusId, string $id, array $columns = ['*']): ?MapPublication
    {
        return KeyLookup::find(MapPublication::query()->select($columns)->where('campus_id', $campusId), $id);
    }

    /**
     * Los edificios del catálogo que están en el mapa del campus (tienen su elemento, activo u oculto), por nombre, como
     * opciones de x-select: el filtro de la pestaña Espacios del editor y el edificio de un espacio nuevo.
     *
     * @return list<array{id: string, name: string}>
     */
    public function buildingOptions(string $campusId): array
    {
        return Building::query()
            ->whereIn('id', MapElement::query()->select('building_id')->where('campus_id', $campusId)->where('kind', MapElementKind::Building)->whereNotNull('building_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Building $building): array => ['id' => $building->id, 'name' => $building->name])
            ->all();
    }

    /**
     * El estacionamiento de afuera (sin edificio) del mapa del campus, activo u oculto: el único que lleva filas de
     * cajones. El id puede llegar del navegador: uno que no es uuid, de otro campus o de otro tipo no existe.
     */
    public function exteriorParking(string $campusId, string $id): ?MapElement
    {
        return KeyLookup::find(MapElement::query()->where('campus_id', $campusId)->where('kind', MapElementKind::Parking)->whereNull('building_id'), $id);
    }

    /**
     * Los estacionamientos de afuera del mapa del campus, en su orden, como opciones de x-select: el filtro de la pestaña
     * Estacionamientos del editor.
     *
     * @return list<array{id: string, name: string}>
     */
    public function parkingOptions(string $campusId): array
    {
        return MapElement::query()
            ->where('campus_id', $campusId)->where('kind', MapElementKind::Parking)->whereNull('building_id')
            ->orderBy('position')->orderBy('id')
            ->get()
            ->map(fn (MapElement $parking): array => ['id' => $parking->id, 'name' => $parking->listLabel.(! $parking->is_active ? ' (oculto)' : '')])
            ->all();
    }

    /**
     * La lista de una pestaña del editor: elementos de `$kinds`, con los ocultos si se piden y con el edificio y el salón
     * del catálogo, que son los que muestra su etiqueta. La búsqueda mira el nombre y la llave del
     * elemento y lo que el catálogo dice de él: el nombre y la clave de su edificio, en un edificio y en una entrada, y la
     * clave de su salón (un edificio renombrado en Edificios se encuentra por su nombre de hoy). `$inBuilding` separa los que van dentro de un edificio
     * (true) de los de afuera (false); `$buildingId`, `$floor` y `$parentId` acotan por edificio, piso y estacionamiento.
     *
     * @param  list<MapElementKind>  $kinds
     * @return LengthAwarePaginator<int, MapElement>
     */
    public function forList(string $campusId, array $kinds, string $search = '', bool $withHidden = true, ?string $buildingId = null, ?int $floor = null, ?string $parentId = null, ?bool $inBuilding = null): LengthAwarePaginator
    {
        return MapElement::query()
            ->with(['building:id,name', 'room:id,code'])
            ->where('campus_id', $campusId)
            ->whereIn('kind', $kinds)
            ->when(trim($search) !== '', fn ($query) => $query->where(fn ($query) => TextSearch::apply($query, ['name', 'key'], $search)
                // El edificio del catálogo cuenta donde la etiqueta lo muestra (su renglón y sus entradas), no en sus espacios.
                ->orWhere(fn ($query) => $query->whereIn('kind', [MapElementKind::Building, MapElementKind::Entrance])
                    ->whereHas('building', fn ($building) => TextSearch::apply($building, ['name', 'code'], $search)))
                ->orWhereHas('room', fn ($room) => TextSearch::apply($room, ['code'], $search))))
            ->when(! $withHidden, fn ($query) => $query->where('is_active', true))
            ->when($inBuilding !== null, fn ($query) => $inBuilding ? $query->whereNotNull('building_id') : $query->whereNull('building_id'))
            ->when($buildingId !== null, fn ($query) => $query->where('building_id', $buildingId))
            ->when($floor !== null, fn ($query) => $query->where('floor', $floor))
            ->when($parentId !== null, fn ($query) => $query->where('parent_id', $parentId))
            // El terreno del campus va primero en Áreas.
            ->orderByRaw('kind = ? desc', [MapElementKind::Terrain->value])
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(15);
    }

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
     * Lo que se publica de `publishable()`: sin los árboles que caen dentro de un edificio activo del mismo conjunto
     * (MP-15). El borrador del editor no pasa por aquí y sí los trae.
     *
     * @param  list<array{0: MapElement, 1: ?MapElement}>  $publishable  lo que entrega `publishable()`
     * @return list<array{0: MapElement, 1: ?MapElement}>
     */
    public function forPublication(array $publishable): array
    {
        $outlines = $this->rules->outlinesOf(array_filter(array_column($publishable, 0), fn (MapElement $element): bool => $element->kind === MapElementKind::Building));

        return array_values(array_filter($publishable, fn (array $pair): bool => $pair[0]->kind !== MapElementKind::Tree || ! $this->rules->isInsideBuilding($pair[0]->points[0], $outlines)));
    }

    /**
     * Cuántos árboles vivos tiene el campus (los que cuenta el tope de MP-15).
     */
    public function treeCount(string $campusId): int
    {
        return MapElement::query()->where('campus_id', $campusId)->where('kind', MapElementKind::Tree)->count();
    }

    /**
     * Cuántas filas de cajones vivas cuelgan de ese estacionamiento: las que se van con él al eliminarlo (MP-07).
     */
    public function stallRowCount(string $parkingId): int
    {
        return MapElement::query()->where('parent_id', $parkingId)->where('kind', MapElementKind::StallRow)->count();
    }

    /**
     * Los ids de los árboles activos del campus que el editor marca en rojo (MP-15), porque ya no están donde un árbol
     * puede ir: los que caen dentro de un edificio activo, que no se publican, y los que rompen su regla de captura
     * (quedaron fuera del terreno por más de su tolerancia), que impiden publicar (MP-12). Sin terreno no hay contra
     * qué medir y solo cuentan los primeros.
     *
     * @return list<string>
     */
    public function markedTrees(string $campusId): array
    {
        $outlines = $this->activeBuildingOutlines($campusId);
        $terrain = $this->terrain($campusId);

        return MapElement::query()->where('campus_id', $campusId)->where('kind', MapElementKind::Tree)->where('is_active', true)->orderBy('position')->orderBy('id')->get()
            ->filter(fn (MapElement $tree): bool => $this->rules->isInsideBuilding($tree->points[0], $outlines)
                || ($terrain !== null && $this->rules->check(MapElementKind::Tree, ['points' => $tree->points], $terrain) !== []))
            ->pluck('id')->all();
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
     * Si lo que se publicaría dejaría el punto de partida (el origen de las rutas y «Usted está aquí») en el origen del
     * mapa. Es donde lo deja CampusMapPayload cuando ningún estacionamiento activo de afuera lleva «principal» en su
     * nombre; se le pregunta a ella, que es la dueña de esa regla, para no escribirla dos veces. Una lectura del borrador.
     */
    public function startsAtOrigin(string $campusId): bool
    {
        // La publicación sale con [0, 0] en enteros solo si nadie le dio punto de partida: uno calculado va en decimales.
        return $this->payload->build($this->draftOf($this->forPublication($this->publishable($campusId))))['s'] === [0, 0];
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
        $outlines = $this->rules->outlinesOf(array_filter(array_column($publishable, 0), fn (MapElement $element): bool => $element->kind === MapElementKind::Building));

        foreach ($publishable as [$element, $container]) {
            foreach ($this->rules->check($element->kind, $element->only(['points', 'floor', 'attributes']), $terrain, $container, $outlines) as $message) {
                $violations[] = ['element' => $element, 'message' => $message];
            }
        }

        return $violations;
    }

    /**
     * Los contornos en metros de los edificios activos del campus (MP-14).
     *
     * @return list<list<array{0: float, 1: float}>>
     */
    public function activeBuildingOutlines(string $campusId): array
    {
        return $this->rules->outlinesOf(MapElement::query()->where('campus_id', $campusId)->where('kind', MapElementKind::Building)->where('is_active', true)->get());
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
     * Las publicaciones guardadas del campus (se conservan 20), de la más nueva a la más vieja, con quien publicó. Sin el
     * JSON: no hace falta para listarlas.
     *
     * @return Collection<int, MapPublication>
     */
    public function publications(string $campusId): Collection
    {
        return MapPublication::query()
            ->select(['id', 'campus_id', 'hash', 'published_by', 'is_live', 'synced_at', 'created_at', 'updated_at'])
            ->with('publisher:id,name')
            ->where('campus_id', $campusId)
            ->latest()
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Elementos del campus, también los ocultos y los eliminados (MP-07), modificados después de la última vez que el borrador quedó igual a la
     * publicación viva (`synced_at`; sin ese dato, desde que se creó); todos, si no hay publicación viva.
     */
    public function unpublishedCount(string $campusId): int
    {
        $live = MapPublication::query()->where('campus_id', $campusId)->where('is_live', true)->first(['synced_at', 'created_at']);
        $since = $live?->synced_at ?? $live?->created_at;

        return MapElement::withTrashed()
            ->where('campus_id', $campusId)
            ->when($since !== null, fn ($query) => $query->where('updated_at', '>', $since))
            ->when($since === null, fn ($query) => $query->whereNull('deleted_at'))
            ->count();
    }
}

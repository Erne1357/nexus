<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Facilities\Actions\CreateMapElement;
use App\Modules\Facilities\Actions\DeleteMapElement;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * La pestaña Árboles de la página del editor del mapa (MP-06, MP-15): un árbol se agrega tocando el suelo, se mueve
 * arrastrándolo y se quita con Supr; el visor manda `map-tree-placed`, `map-tree-moved` y `map-tree-removed` y aquí se
 * escribe por las Actions. Ninguna recarga el visor: cada una despacha `map-trees-changed` con
 * `{added?: {id, p}, moved?: {id, p}, removed?: id, refused?: {id?, message}}`, donde `p` son los metros [x, z] que el
 * visor dibuja (los mismos que CampusMapPayload). Una falta de las reglas es un aviso y `refused`, nunca una excepción.
 *
 * Usa de la página `authorizeEditing()` y el trait Toast. El formulario nunca se monta en esta pestaña.
 */
trait PlacesMapTrees
{
    /** El árbol elegido en el visor; el navegador no lo puede cambiar. */
    #[Locked]
    public ?string $selectedTreeId = null;

    /**
     * Los árboles activos que el visor dibuja en rojo: dentro de un edificio (no se publican) o fuera del terreno (impiden publicar).
     *
     * @var list<string>
     */
    #[Locked]
    public array $markedTreeIds = [];

    public function addTree(float $x, float $z, MapElementQuery $elements, CreateMapElement $create, MapProjection $projection): void
    {
        $campus = $elements->mapCampus();
        $this->authorizeEditing($campus);
        abort_if($campus === null, 404);

        $this->writeTree(function () use ($create, $campus, $x, $z, $projection, $elements): array {
            $tree = $create->handle($campus, MapElementKind::Tree, ['points' => [$this->latLng($x, $z, $projection)]]);
            $this->refreshMarkedTrees($elements);

            return ['added' => ['id' => $tree->id, 'p' => $this->metersOf($tree, $projection)]];
        });
    }

    public function moveTree(string $id, float $x, float $z, MapElementQuery $elements, UpdateMapElement $update, MapProjection $projection): void
    {
        $tree = $this->aliveTree($id, $elements);
        $this->authorize('update', $tree);

        $this->writeTree(function () use ($update, $tree, $x, $z, $projection, $elements): array {
            $update->handle($tree, ['points' => [$this->latLng($x, $z, $projection)]]);
            $this->refreshMarkedTrees($elements);

            return ['moved' => ['id' => $tree->id, 'p' => $this->metersOf($tree, $projection)]];
        }, $tree->id);
    }

    public function removeTree(string $id, MapElementQuery $elements, DeleteMapElement $delete): void
    {
        $tree = $this->aliveTree($id, $elements);
        $this->authorize('delete', $tree);

        $this->writeTree(function () use ($delete, $tree, $elements): array {
            $delete->handle($tree);
            $this->selectedTreeId = null;
            $this->refreshMarkedTrees($elements);

            return ['removed' => $tree->id];
        }, $tree->id);
    }

    /**
     * Deja en `markedTreeIds` los árboles que ya no están donde MP-15 los deja ir; el visor los pinta de rojo.
     */
    private function refreshMarkedTrees(MapElementQuery $elements): void
    {
        $campusId = $elements->mapCampus()?->id;
        $this->markedTreeIds = $campusId === null ? [] : $elements->markedTrees($campusId);
    }

    /**
     * Corre la escritura y despacha su resultado; una falta de las reglas es un aviso y `refused`.
     *
     * @param  callable(): array<string, mixed>  $write
     */
    private function writeTree(callable $write, ?string $id = null): void
    {
        try {
            $this->dispatch('map-trees-changed', ...$write());
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();
            $this->error($message);
            $this->dispatch('map-trees-changed', refused: array_filter(['id' => $id, 'message' => $message]));
        }
    }

    /**
     * Un árbol vivo del campus del mapa; cualquier otra cosa es 404.
     */
    private function aliveTree(string $id, MapElementQuery $elements): MapElement
    {
        $campus = $elements->mapCampus();
        $this->authorizeEditing($campus);
        $tree = $campus === null ? null : $elements->find($campus->id, $id);
        abort_unless($tree?->kind === MapElementKind::Tree, 404);

        return $tree;
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function latLng(float $x, float $z, MapProjection $projection): array
    {
        return MapCoordinate::parse(MapCoordinate::format(...$projection->toLatLng($x, $z)));
    }

    /**
     * Los metros que el visor dibuja: los de CampusMapPayload (a 2 decimales).
     *
     * @return array{0: float, 1: float}
     */
    private function metersOf(MapElement $tree, MapProjection $projection): array
    {
        return array_map(fn (float $meters): float => round($meters, 2), $projection->toMeters(...$tree->points[0]));
    }
}

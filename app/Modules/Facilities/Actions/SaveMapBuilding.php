<?php

namespace App\Modules\Facilities\Actions;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\BuildingQuery;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\BuildingRules;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda un edificio del mapa con su registro del catálogo, juntos o ninguno (MP-09): es lo que llama el formulario de
 * edificio del editor. Una sola transacción; cada falta de las Actions de adentro sale con su campo (`points`,
 * `attributes.<llave>`…), salvo las de la clave del catálogo, que se quedan en `code`, y «ya tiene elemento», que es
 * siempre «El edificio :code ya está en el mapa.» sobre `code`, también cuando la carrera la gana el índice único.
 *
 * - Alta (`$element` null): busca el edificio del campus por clave, también entre los borrados. Si ya tiene elemento,
 *   falla; si existe sin elemento, lo restaura si estaba borrado y le pone el nombre; si no existe, lo crea. Siempre sin
 *   `map_key`: la `key` del elemento la calcula CreateMapElement dentro del bloqueo del campus, y al final se escribe
 *   como `map_key` del edificio, aunque tuviera otra.
 * - Edición: cambia puntos y atributos del elemento y, solo si llegan, la clave y el nombre del edificio ligado; `key` y
 *   `map_key` no cambian. Sin `code` o sin `name` ese dato del catálogo se queda como esté (quien llama manda solo lo
 *   que cambió, para no regresar un cambio hecho en Edificios) y sin `name` tampoco se toca el `name` del elemento. La
 *   publicación toma nombre y clave del catálogo; con `name`, el del elemento queda igual para que no se desfasen.
 *
 * Quién puede lo decide quien la llama, antes: MapElementPolicy y, por lo que escribe en el catálogo, BuildingPolicy.
 */
final class SaveMapBuilding
{
    public function __construct(
        private readonly BuildingRules $rules,
        private readonly CreateBuilding $createBuilding,
        private readonly UpdateBuilding $updateBuilding,
        private readonly RestoreBuilding $restoreBuilding,
        private readonly CreateMapElement $createElement,
        private readonly UpdateMapElement $updateElement,
        private readonly MapElementQuery $elements,
        private readonly BuildingQuery $buildings,
    ) {}

    /**
     * @param  ?MapElement  $element  null es un alta
     * @param  array{code?: string, name?: string, points?: list<array{0: float, 1: float}>, attributes: array<string, mixed>}  $data  `code`, `name` y `points` son obligatorios en un alta; en una edición, sin alguno se deja el guardado
     * @param  ?CarbonInterface  $expected  en una edición, el `updated_at` del elemento que quien llama vio (UpdateMapElement)
     *
     * @throws ValidationException sobre `code`, `name`, `points`, `attributes.<llave>` o `updated_at`
     */
    public function handle(Campus $campus, ?MapElement $element, array $data, ?CarbonInterface $expected = null): MapElement
    {
        // En un alta la clave y el nombre que falten llegan vacíos a las reglas del catálogo, que dicen la falta.
        if ($element === null) {
            $data += ['code' => '', 'name' => ''];
        }

        // Una sola vez y con la regla del catálogo: edificio, elemento, `key` y `map_key` llevan el mismo nombre.
        if (array_key_exists('name', $data)) {
            $data['name'] = $this->rules->normalizeName($data['name']);
        }

        return DB::transaction(fn (): MapElement => $element === null ? $this->create($campus, $data) : $this->update($element, $data, $expected));
    }

    /**
     * @param  array{code: string, name: string, points: list<array{0: float, 1: float}>, attributes: array<string, mixed>}  $data
     */
    private function create(Campus $campus, array $data): MapElement
    {
        $code = $this->rules->normalizeCode($data['code']);
        $building = $this->buildings->byCode($campus->getKey(), $code);

        if ($building !== null && $this->elements->buildingElement($building->getKey()) !== null) {
            throw $this->onMap($code);
        }

        if ($building === null) {
            $building = $this->createBuilding->handle($campus, ['code' => $code, 'name' => $data['name']]);
        } else {
            $building = $this->updateBuilding->handle($this->restoreBuilding->handle($building), ['name' => $data['name']]);
        }

        try {
            $element = $this->createElement->handle($campus, MapElementKind::Building, [
                'name' => $data['name'],
                'building_id' => $building->getKey(),
                'points' => $data['points'],
                'attributes' => $data['attributes'],
            ]);
        } catch (ValidationException $exception) {
            throw array_key_exists('building_id', $exception->errors()) ? $this->onMap($code) : $exception;
        }

        // El building ya trae `map_key` viejo o vacío: el definitivo es la llave que el elemento recibió bajo el bloqueo.
        $this->updateBuilding->handle($building, ['map_key' => $element->key]);

        return $element->setRelation('building', $building);
    }

    /**
     * @param  array{code?: string, name?: string, points?: list<array{0: float, 1: float}>, attributes: array<string, mixed>}  $data
     */
    private function update(MapElement $element, array $data, ?CarbonInterface $expected): MapElement
    {
        $building = $element->building ?? throw ValidationException::withMessages(['code' => 'Este contorno no está ligado a un edificio del catálogo.']);

        $building = $this->updateBuilding->handle($building, Arr::only($data, ['code', 'name']));
        $before = $element->updated_at;
        $element = $this->updateElement->handle($element, Arr::only($data, ['name', 'points', 'attributes']), $expected);

        // Un cambio solo del catálogo no escribe el elemento: se toca para que otra sesión abierta lo note.
        if ($building->wasChanged() && $element->updated_at?->equalTo($before)) {
            $element->touch();
        }

        return $element->setRelation('building', $building);
    }

    private function onMap(string $code): ValidationException
    {
        return ValidationException::withMessages(['code' => "El edificio {$code} ya está en el mapa."]);
    }
}

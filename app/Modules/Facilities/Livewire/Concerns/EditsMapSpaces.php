<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Facilities\Actions\SaveMapSpace;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Queries\RoomQuery;
use App\Modules\Facilities\Rules\MapElementRules;
use App\Modules\Facilities\Rules\RoomRules;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * La pestaña Espacios del formulario del editor del mapa (`facilities::components.map-element-form`, MP-06): todo lo
 * que esa pestaña sabe está aquí, en `spacesTab()`, con la forma que el componente describe en su `tab()`.
 *
 * Un espacio va dentro de un edificio, en un piso (MP-08). El formulario tiene dos formas según el tipo: con salón del
 * catálogo (salón o laboratorio: clave, nombre opcional, tipo de salón, capacidad y departamento dueño) o sin él (solo
 * el nombre). Los dos se guardan juntos con SaveMapSpace (MP-09), y como eso también escribe el catálogo de Salones,
 * además de MapElementPolicy pide RoomPolicy.
 *
 * Manda solo lo que el admin cambió. De un salón ya ligado viaja cada dato cuyo texto ya no es el que se abrió: un
 * cambio hecho en Salones con el formulario abierto no se regresa. Cuando el salón se va a crear o a tomar del catálogo
 * (un alta, o un espacio que aún no tenía salón) viaja lo que el admin llenó: un nombre o un dueño vacíos no viajan, así
 * que el salón que se toma conserva los suyos. Un salón heredado sin salón del catálogo se guarda sin pedirlo mientras
 * no se le escriba una clave.
 *
 * Usa del componente `form`, `loaded`, `elementId`, `parentId`, `kind()`, `changed()`, `campus()` y `authorize()`.
 */
trait EditsMapSpaces
{
    /** El tipo de salón ya lo eligió el admin o viene del catálogo: cambiar el tipo del espacio no lo mueve. */
    #[Locked]
    public bool $roomTypeChosen = false;

    /** «Nombre» es hoy el del salón (forma con catálogo) y no el del espacio: al cruzar de una forma a la otra no se hereda. */
    #[Locked]
    public bool $nameOfRoom = false;

    /**
     * @return array<string, mixed> lo que describe `tab()` en el componente
     */
    private function spacesTab(): array
    {
        return [
            'view' => 'space',
            'photo' => true,
            'hideable' => fn (): bool => true,
            'fields' => ['building_id', 'floor', 'kind', 'name', 'room_code', 'room_type', 'capacity', 'department_id'],
            'attributes' => ['description', 'synonyms', 'sport'],
            'errors' => [
                'room.code' => 'form.room_code',
                'room.type' => 'form.room_type',
                'room.capacity' => 'form.capacity',
                'room.name' => 'form.name',
                'room.department_id' => 'form.department_id',
                // Las reglas del dueño (RoomRules) salen sin el prefijo del salón.
                'department_id' => 'form.department_id',
                // En una edición el edificio es de solo lectura y no pinta su error: va a las coordenadas.
                ...($this->elementId === null ? [] : ['building_id' => 'form.points']),
            ],
            'load' => $this->loadSpace(...),
            'updated' => $this->spaceFieldUpdated(...),
            'rules' => $this->spaceRules(...),
            'options' => $this->spaceOptions(...),
            'data' => $this->spaceData(...),
            'authorize' => $this->authorizeRoomCatalog(...),
            'save' => fn (mixed ...$arguments): MapElement => app(SaveMapSpace::class)->handle(...$arguments),
        ];
    }

    /**
     * Un alta abre con el edificio y el piso que la página tiene en sus filtros. Un espacio que ya existe, con lo suyo
     * y, si tiene salón del catálogo, con los datos del salón; en la forma con salón el nombre es el del salón.
     */
    private function loadSpace(?MapElement $element, ?int $floor): void
    {
        if ($element === null) {
            $this->form['building_id'] = $this->parentId;
            $this->form['floor'] = $floor;

            return;
        }

        $room = $element->room;
        $this->roomTypeChosen = $room !== null;
        $this->nameOfRoom = $element->kind->hasCatalogRoom();
        $this->form = [
            ...$this->form,
            'building_id' => $element->building_id,
            'floor' => $element->floor,
            'kind' => $element->kind->value,
            'name' => $element->kind->hasCatalogRoom() ? $room?->name : $element->name,
            'room_code' => $room?->code,
            'room_type' => $room?->type->value,
            'capacity' => $room?->capacity,
            'department_id' => $room?->department_id,
        ];
    }

    /**
     * Al elegir el tipo se propone el tipo de salón (Aula para un salón, Laboratorio para un laboratorio) mientras el
     * admin no haya elegido uno. Y si el tipo cruza entre las dos formas, «Nombre» deja de ser el de antes (el del
     * espacio en una, el del salón en la otra): queda vacío o, de vuelta en la forma con que se abrió, con el guardado,
     * para que ir y volver no borre nada.
     */
    private function spaceFieldUpdated(string $key): void
    {
        if ($key === 'room_type') {
            $this->roomTypeChosen = true;
        }

        if ($key === 'kind' && $this->spaceHasRoom() !== $this->nameOfRoom) {
            $this->nameOfRoom = ! $this->nameOfRoom;
            $opened = MapElementKind::tryFrom((string) ($this->loaded['kind'] ?? ''))?->hasCatalogRoom() ?? false;
            $this->form['name'] = $this->nameOfRoom === $opened ? $this->loaded['name'] ?? null : null;
        }

        if ($key === 'kind' && ! $this->roomTypeChosen) {
            $this->form['room_type'] = match (MapElementKind::tryFrom((string) $this->form['kind'])) {
                MapElementKind::Classroom => RoomType::Aula->value,
                MapElementKind::Laboratory => RoomType::Laboratorio->value,
                default => null,
            };
        }
    }

    /**
     * Si el tipo elegido lleva salón del catálogo: decide cuál de las dos formas se pinta y se valida.
     */
    private function spaceHasRoom(): bool
    {
        return MapElementKind::tryFrom((string) $this->form['kind'])?->hasCatalogRoom() ?? false;
    }

    /**
     * La forma de los campos. Los datos del salón se piden cuando el guardado lo va a crear, tomar o ya lo tiene; un
     * espacio heredado sin salón, mientras no cambie de tipo ni se le escriba una clave, no los pide.
     *
     * @return array<string, mixed>
     */
    private function spaceRules(): array
    {
        $rules = [
            'form.building_id' => ['required', 'string'],
            'form.floor' => ['required', 'integer'],
            'form.kind' => ['required', Rule::in(array_column(MapElementKind::insideBuilding(), 'value'))],
            'form.description' => ['nullable', 'string'],
            'form.synonyms' => ['nullable', 'string'],
            'form.sport' => ['nullable', Rule::in(array_keys(MapElementRules::SPORTS))],
        ];

        if (! $this->spaceHasRoom()) {
            return $rules + ['form.name' => ['required', 'string', 'max:255']];
        }

        $inherited = $this->elementId !== null && ($this->loaded['room_code'] ?? null) === null
            && $this->form['kind'] === ($this->loaded['kind'] ?? null) && blank($this->form['room_code']);
        $required = $inherited ? 'nullable' : 'required';

        // Los límites de la clave y el nombre son los del catálogo de Salones.
        return $rules + [
            'form.room_code' => [$required, 'string', 'max:20'],
            'form.name' => ['nullable', 'string', 'max:255'],
            'form.room_type' => [$required, Rule::in(array_column(RoomType::cases(), 'value'))],
            'form.capacity' => [$required, 'integer'],
            'form.department_id' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function spaceOptions(): array
    {
        $withRoom = $this->spaceHasRoom();
        $buildings = app(MapElementQuery::class)->buildingOptions($this->campus()->id);
        $rooms = app(RoomQuery::class);

        return [
            'buildingOptions' => $buildings,
            'buildingName' => Arr::first($buildings, fn (array $building): bool => $building['id'] === $this->form['building_id'])['name'] ?? '',
            'floorOptions' => [['id' => 1, 'name' => 'Piso 1'], ['id' => 2, 'name' => 'Piso 2']],
            'kindOptions' => array_map(fn (MapElementKind $kind): array => ['id' => $kind->value, 'name' => $kind->label()], MapElementKind::insideBuilding()),
            'withRoom' => $withRoom,
            'withSport' => $this->kind() === MapElementKind::Court,
            'sportOptions' => $this->sportOptions(),
            'roomTypeOptions' => $rooms->typeOptions(),
            // Los departamentos activos como «clave · nombre» y el dueño guardado aunque ya no lo esté; guardan el id, que es lo que lleva el salón.
            'ownerOptions' => $withRoom ? $rooms->ownerOptions($this->loaded['department_id'] ?? null) : [],
            'photoAlt' => 'Foto del espacio',
        ];
    }

    /**
     * Lo que viaja a SaveMapSpace, sin las coordenadas: el tipo y los textos siempre (la Action solo escribe lo que
     * cambia); el edificio y el piso en un alta, y después solo el piso si cambió; el nombre de un espacio sin salón si
     * cambió; y del salón, lo que dice el encabezado de este trait.
     *
     * @return array<string, mixed>
     */
    private function spaceData(?MapElement $element): array
    {
        $kind = $this->kind();
        $data = ['kind' => $kind, 'attributes' => Arr::only($this->form, ['description', 'synonyms', 'sport'])]
            + ($element === null ? Arr::only($this->form, ['building_id', 'floor']) : $this->changed(['floor']));

        if (! $kind->hasCatalogRoom()) {
            return $data + $this->changed(['name']);
        }

        $fields = ['room_code' => 'code', 'name' => 'name', 'room_type' => 'type', 'capacity' => 'capacity', 'department_id' => 'department_id'];
        $values = $element?->room_id !== null
            ? $this->changed(array_keys($fields))
            : array_filter(Arr::only($this->form, array_keys($fields)), filled(...));
        $room = [];

        foreach ($values as $field => $value) {
            $room[$fields[$field]] = $field === 'capacity' ? (int) $value : $value;
        }

        return $room === [] ? $data : $data + ['room' => $room];
    }

    /**
     * Guardar un salón o un laboratorio también escribe el catálogo de Salones, así que además pide su policy (MP-06,
     * MP-09): `create` sobre el campus si el guardado va a crear un salón, y `update` sobre el salón si lo va a tomar
     * del catálogo o le va a cambiar un dato. Lo que solo toca el mapa (un baño, una descripción) no pide nada del
     * catálogo.
     *
     * @param  array<string, mixed>  $data
     */
    private function authorizeRoomCatalog(?MapElement $element, array $data): void
    {
        /** @var MapElementKind $kind */
        $kind = $data['kind'];

        if (! $kind->hasCatalogRoom()) {
            return;
        }

        if ($element?->room_id !== null) {
            $room = $element->room;

            if ($room !== null && isset($data['room'])) {
                $this->authorize('update', $room);
            }

            return;
        }

        // Un espacio heredado sin salón que no lo pide: la Action no toca el catálogo.
        if ($element !== null && ! isset($data['room']) && $kind === $element->kind) {
            return;
        }

        try {
            $code = app(RoomRules::class)->normalizeCode((string) ($data['room']['code'] ?? ''));
        } catch (ValidationException) {
            // Sin una clave legible la Action no escribe nada y dice la falta en su campo.
            return;
        }

        $campus = $this->campus();
        $room = app(RoomQuery::class)->byCode($campus->id, $code);

        $room === null ? $this->authorize('create', [Room::class, $campus]) : $this->authorize('update', $room);
    }
}

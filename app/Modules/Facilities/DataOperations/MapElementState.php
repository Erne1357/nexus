<?php

namespace App\Modules\Facilities\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\CreateMapElement;
use App\Modules\Facilities\Actions\DeleteMapElement;
use App\Modules\Facilities\Actions\SaveMapBuilding;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\MapCoordinate;
use Closure;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * `facilities.map_element` (paquetes de datos, ADR-0042): que un elemento del borrador del mapa esté como dice el
 * archivo, para cargar un mapa dibujado fuera del editor (GeoJSON) sin tocarlo figura por figura.
 *
 * - Se busca por `clave` (la `key`) con el alcance de las llaves del mapa (`MapElementRules::freeKey`): un edificio, o
 *   un elemento sin edificio, por su tipo; lo demás dentro de su `edificio`. Un edificio sin `clave` se busca por la
 *   clave del catálogo (`edificio`).
 * - Si existe, le pone los puntos, y el nombre, el piso y los atributos que lleguen, y lo muestra si estaba oculto; si ya
 *   está así, «sin cambios». Un edificio pasa por SaveMapBuilding (renombrar también renombra el catálogo, MP-09); lo
 *   demás, por UpdateMapElement. Un salón o laboratorio conserva su nombre: es la clave de su salón.
 * - Si no existe, lo da de alta: un edificio con su registro del catálogo (SaveMapBuilding), lo demás con
 *   CreateMapElement y esa `clave`. Un salón o laboratorio nuevo pide su salón del catálogo: va por el editor.
 * - Con `borrar` lo elimina si su tipo se elimina y si no lo oculta (MP-07); si ya no está, «sin cambios».
 *
 * El edificio se busca al aplicar, así que puede ser uno que da de alta una operación anterior del mismo paquete. Los
 * puntos son pares «latitud, longitud» entre comillas (MapCoordinate). Las reglas del mapa (MP-08, MP-11…) son las de
 * las Actions: la que bloquea revierte el paquete. La bitácora queda a nombre de quien aplica.
 */
final class MapElementState implements DataOperation
{
    public function __construct(
        private readonly SaveMapBuilding $saveBuilding,
        private readonly CreateMapElement $create,
        private readonly UpdateMapElement $update,
        private readonly DeleteMapElement $delete,
        private readonly MapElementQuery $elements,
        private readonly CauserResolver $causers,
    ) {}

    public static function type(): string
    {
        return 'facilities.map_element';
    }

    public static function summary(): string
    {
        return 'Deja un elemento del mapa con sus puntos, nombre, piso y atributos; lo da de alta si falta, o lo elimina u oculta con «borrar».';
    }

    public static function rules(): array
    {
        return [
            'campus' => ['required', 'string'],
            'clave' => ['nullable', 'string', 'required_unless:clase,building'],
            'clase' => ['required', 'string', Rule::in(array_column(MapElementKind::cases(), 'value'))],
            'nombre' => ['nullable', 'string', 'max:255'],
            'edificio' => ['nullable', 'string'],
            'piso' => ['nullable', 'string', 'regex:/^-?\d{1,2}$/'],
            'puntos' => ['required_without:borrar', 'array', 'min:1'],
            'puntos.*' => ['string'],
            'atributos' => ['sometimes', 'array:sport,estimated,height'],
            'atributos.height' => ['sometimes', 'string'],
            'atributos.sport' => ['sometimes', 'string'],
            'atributos.estimated' => ['sometimes', 'boolean'],
            'borrar' => ['sometimes', 'accepted'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $campus = Campus::query()->where('code', $fields['campus'])->first()
            ?? throw new InvalidDataPackage("no existe el campus {$fields['campus']}");
        $points = array_map(
            fn (string $text): array => MapCoordinate::parse($text) ?? throw new InvalidDataPackage("«{$text}» no es un par «latitud, longitud»"),
            $fields['puntos'] ?? [],
        );
        $state = [
            'kind' => MapElementKind::from($fields['clase']),
            'key' => $fields['clave'] ?? null,
            'name' => $fields['nombre'] ?? null,
            'code' => $fields['edificio'] ?? null,
            'floor' => isset($fields['piso']) ? (int) $fields['piso'] : null,
            'points' => $points,
            // La altura llega como texto (el YAML la lleva entre comillas) y se guarda como número.
            'attributes' => array_map(fn (mixed $value): mixed => is_string($value) && is_numeric($value) ? (float) $value : $value, $fields['atributos'] ?? []),
            'delete' => isset($fields['borrar']),
        ];

        return new readonly class(fn (User $actor): OperationOutcome => $this->causers->withCauser($actor, fn (): OperationOutcome => $this->reach($campus, $state))) implements PreparedOperation
        {
            public function __construct(private Closure $apply) {}

            public function apply(User $actor): OperationOutcome
            {
                return ($this->apply)($actor);
            }
        };
    }

    /**
     * @param  array{kind: MapElementKind, key: ?string, name: ?string, code: ?string, floor: ?int, points: list<array{0: float, 1: float}>, attributes: array<string, mixed>, delete: bool}  $state
     */
    private function reach(Campus $campus, array $state): OperationOutcome
    {
        $kind = $state['kind'];
        $building = $state['code'] === null ? null : Building::query()->where('campus_id', $campus->getKey())->where('code', $state['code'])->first();

        if ($state['code'] !== null && $building === null && $kind !== MapElementKind::Building) {
            throw new InvalidDataPackage("no existe el edificio {$state['code']} en {$campus->code}");
        }

        $element = $this->find($campus, $kind, $building, $state['key']);
        $name = $state['key'] ?? $state['name'] ?? $state['code'];

        if ($element !== null && $element->kind !== $kind) {
            throw new InvalidDataPackage("«{$name}» es {$element->kind->label()}, no {$kind->label()}");
        }

        if ($state['delete']) {
            return $this->remove($element, $name);
        }

        return $element === null ? $this->add($campus, $building, $state) : $this->change($campus, $element, $state);
    }

    private function find(Campus $campus, MapElementKind $kind, ?Building $building, ?string $key): ?MapElement
    {
        if ($key === null) {
            return $building === null ? null : $this->elements->buildingElement($building->getKey());
        }

        return MapElement::query()
            ->where('campus_id', $campus->getKey())
            ->where('key', $key)
            ->when(
                $kind === MapElementKind::Building || $building === null,
                fn ($query) => $query->where('kind', $kind),
                fn ($query) => $query->where('building_id', $building->getKey()),
            )
            ->first();
    }

    private function remove(?MapElement $element, string $name): OperationOutcome
    {
        if ($element === null) {
            return OperationOutcome::unchanged("«{$name}» ya no está en el mapa");
        }

        if ($element->kind->deletable($element->building_id)) {
            $this->delete->handle($element);

            return OperationOutcome::changed("{$element->label} se elimina del mapa");
        }

        if (! $element->is_active) {
            return OperationOutcome::unchanged("{$element->label} ya está oculto");
        }

        $this->update->handle($element, ['is_active' => false]);

        return OperationOutcome::changed("{$element->label} se oculta del mapa");
    }

    /**
     * @param  array{kind: MapElementKind, key: ?string, name: ?string, code: ?string, floor: ?int, points: list<array{0: float, 1: float}>, attributes: array<string, mixed>, delete: bool}  $state
     */
    private function add(Campus $campus, ?Building $building, array $state): OperationOutcome
    {
        $kind = $state['kind'];

        if ($kind === MapElementKind::Building) {
            $element = $this->saveBuilding->handle($campus, null, ['code' => $state['code'] ?? '', 'name' => $state['name'] ?? '', 'points' => $state['points'], 'attributes' => $state['attributes']]);

            return OperationOutcome::changed("{$element->label} se da de alta en el mapa");
        }

        if ($kind->hasCatalogRoom()) {
            throw new InvalidDataPackage("«{$state['key']}» no está en el mapa: un salón o laboratorio nuevo se da de alta en el editor, con su salón del catálogo");
        }

        $element = $this->create->handle($campus, $kind, [
            'key' => $state['key'],
            'name' => $state['name'],
            'building_id' => $building?->getKey(),
            'floor' => $state['floor'],
            'points' => $state['points'],
            'attributes' => $state['attributes'],
        ]);

        return OperationOutcome::changed("{$element->label} se da de alta en el mapa");
    }

    /**
     * @param  array{kind: MapElementKind, key: ?string, name: ?string, code: ?string, floor: ?int, points: list<array{0: float, 1: float}>, attributes: array<string, mixed>, delete: bool}  $state
     */
    private function change(Campus $campus, MapElement $element, array $state): OperationOutcome
    {
        $changes = [];

        if ($state['points'] !== [] && $element->points != $state['points']) {
            $changes['points'] = $state['points'];
        }

        // Sin nombre propio, un edificio se llama como su catálogo y el terreno como su tipo: llegar con ese no es un cambio.
        $current = $element->name ?? match ($element->kind) {
            MapElementKind::Building => $element->building?->name,
            MapElementKind::Terrain => $element->kind->label(),
            default => null,
        };

        if ($state['name'] !== null && ! $element->kind->hasCatalogRoom() && $state['name'] !== $current) {
            $changes['name'] = $state['name'];
        }

        if ($state['floor'] !== null && $state['floor'] !== $element->floor) {
            $changes['floor'] = $state['floor'];
        }

        foreach ($state['attributes'] as $attribute => $value) {
            // `!=`: la base devuelve 1.0 como 1.
            if (($element->attributes[$attribute] ?? null) != $value) {
                $changes['attributes'][$attribute] = $value;
            }
        }

        if (! $element->is_active) {
            $changes['is_active'] = true;
        }

        if ($changes === []) {
            return OperationOutcome::unchanged("{$element->label} ya está así");
        }

        $label = $element->label;

        if ($element->kind === MapElementKind::Building) {
            $this->saveBuilding->handle($campus, $element, ['attributes' => [], ...array_diff_key($changes, ['floor' => true, 'is_active' => true])]);

            if (isset($changes['is_active'])) {
                $this->update->handle($element->refresh(), ['is_active' => true]);
            }
        } else {
            $this->update->handle($element, $changes);
        }

        return OperationOutcome::changed("{$label}: cambia ".implode(', ', array_map(fn (string $field): string => match ($field) {
            'points' => 'puntos', 'name' => 'nombre', 'floor' => 'piso', 'attributes' => 'atributos', default => 'se muestra',
        }, array_keys($changes))));
    }
}

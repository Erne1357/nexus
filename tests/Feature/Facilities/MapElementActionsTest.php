<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\CreateMapElement;
use App\Modules\Facilities\Actions\DeleteMapElement;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Events\MapElementCreated;
use App\Modules\Facilities\Events\MapElementDeleted;
use App\Modules\Facilities\Events\MapElementUpdated;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Queries\MapElementQuery;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| Actions del borrador del mapa: la única puerta por la que se escribe un elemento. Las reglas de cada tipo son las de
| MapElementRules (su prueba es MapElementRulesTest); aquí va lo que hacen las Actions alrededor: llave, posición,
| lugar según el tipo, contenedor del mismo campus, repetidos, bitácora y avisos.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create();
    $this->actingAs($this->admin = User::factory()->admin()->create());
    $this->office = fn (array $overrides = []): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Office, [
        'name' => 'Cubículo 1', 'building_id' => $this->building->building_id, 'floor' => 1,
        'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]), ...$overrides,
    ]);
});

it('da de alta un elemento activo, con su llave, su posición y su bitácora', function () {
    Event::fake([MapElementCreated::class]);
    $first = ($this->office)();
    $second = ($this->office)();

    expect($first->fresh())->key->toBe('Cubículo 1')->is_active->toBeTrue()->kind->toBe(MapElementKind::Office)
        ->and($second->key)->toBe('Cubículo 1#2')
        ->and($second->position)->toBe($first->position + 1)
        ->and(Activity::query()->where('subject_id', $first->id)->sole()->description)->toBe('Dio de alta en el mapa: Oficina Cubículo 1');
    Event::assertDispatched(MapElementCreated::class, 2);
});

it('MP-08: no da de alta un espacio fuera de su edificio ni sin edificio', function () {
    expect(fn () => ($this->office)(['points' => mapLatLng([[50, 2], [56, 2], [56, 10], [50, 10]])]))->toThrow(ValidationException::class, 'queda fuera del contorno del edificio')
        ->and(fn () => ($this->office)(['building_id' => null]))->toThrow(ValidationException::class)
        ->and(MapElement::query()->where('kind', MapElementKind::Office)->count())->toBe(0);
});

it('MP-07: ocultar y mostrar no borra el elemento y queda en la bitácora', function () {
    $office = ($this->office)();
    app(UpdateMapElement::class)->handle($office, ['is_active' => false]);
    app(UpdateMapElement::class)->handle($office, ['is_active' => true]);

    expect($office->fresh())->is_active->toBeTrue()->deleted_at->toBeNull()
        ->and(Activity::query()->where('subject_id', $office->id)->orderBy('id')->pluck('description')->all())
        ->toBe(['Dio de alta en el mapa: Oficina Cubículo 1', 'Ocultó del mapa: Oficina Cubículo 1', 'Mostró en el mapa: Oficina Cubículo 1']);
});

it('cambia el contorno de un edificio aunque deje espacios fuera, pero no le baja los pisos con espacios arriba', function () {
    $building = app(UpdateMapElement::class)->handle($this->building, ['attributes' => ['floors' => 2]]);
    ($this->office)(['floor' => 2]);
    app(UpdateMapElement::class)->handle($building, ['points' => mapLatLng([[100, 100], [140, 100], [140, 120], [100, 120]])]);

    expect(mapMetersOf($building->fresh())[0])->toBe([100.0, 100.0])
        ->and(fn () => app(UpdateMapElement::class)->handle($building, ['attributes' => ['floors' => 1]]))->toThrow(ValidationException::class, 'Hay espacios activos en el piso 2 de este edificio.');
});

it('no cambia el edificio de un espacio ni saca de salón a uno con catálogo', function () {
    $room = Room::factory()->for($this->campus)->for($this->building->building)->create();
    $classroom = app(CreateMapElement::class)->handle($this->campus, MapElementKind::Classroom, ['key' => '910', 'building_id' => $this->building->building_id, 'floor' => 1, 'room_id' => $room->id, 'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]])]);
    $other = MapElement::factory()->for($this->campus)->building()->create();

    app(UpdateMapElement::class)->handle($classroom, ['building_id' => $other->building_id, 'kind' => MapElementKind::Laboratory]);

    expect($classroom->fresh())->building_id->toBe($this->building->building_id)->kind->toBe(MapElementKind::Laboratory)
        ->and(fn () => app(UpdateMapElement::class)->handle($classroom, ['kind' => MapElementKind::Office]))->toThrow(ValidationException::class, 'Este espacio tiene un salón del catálogo. Ocúltalo y crea otro.');
});

it('una entrada deja de ser estimada cuando se le guardan coordenadas, y sin cambios no se escribe nada', function () {
    $door = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['attributes' => ['estimated' => true]]);
    app(UpdateMapElement::class)->handle($door, ['points' => mapLatLng([[20, 21]])]);
    $before = Activity::count();
    app(UpdateMapElement::class)->handle($door, ['points' => mapLatLng([[20, 21]])]);

    expect($door->fresh()->attributes['estimated'])->toBeFalse()->and(Activity::count())->toBe($before);
});

it('rechaza coordenadas que no son una lista de pares de números, al dar de alta y al editar', function () {
    $office = ($this->office)();

    foreach (['x', [[31.7]], [[31.7, -106.4, 0]], [[31.7, '-106.4']], [['lat' => 31.7, 'lng' => -106.4]], [31.7, -106.4]] as $points) {
        expect(fn () => ($this->office)(['points' => $points]))->toThrow(ValidationException::class, 'Las coordenadas no son válidas.')
            ->and(fn () => app(UpdateMapElement::class)->handle($office, ['points' => $points]))->toThrow(ValidationException::class, 'Las coordenadas no son válidas.');
    }
});

it('rechaza un edificio o un estacionamiento que no está en el mapa de este campus', function () {
    $foreignParking = MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->parking()->create();
    $unmapped = Building::factory()->create(['campus_id' => $this->campus->id]);
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $row = fn (string $parentId): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::StallRow, ['parent_id' => $parentId, 'points' => mapLatLng([[105, 5], [130, 5]]), 'attributes' => ['count' => 10]]);

    expect(fn () => ($this->office)(['building_id' => $unmapped->id]))->toThrow(ValidationException::class, 'El edificio no está en el mapa de este campus.');

    foreach ([$foreignParking->id, $this->building->id, fakeKey(404), 'no-es-uuid'] as $parentId) {
        expect(fn () => $row($parentId))->toThrow(ValidationException::class, 'El estacionamiento no está en el mapa de este campus.');
    }

    expect($row($parking->id)->fresh())->parent_id->toBe($parking->id)->key->toBe('stall_row-1');
});

it('MP-10: una fila no cuelga de un estacionamiento dentro de un edificio', function () {
    $inside = MapElement::factory()->for($this->campus)->parking()->create(['building_id' => $this->building->building_id, 'floor' => 1]);

    expect(fn () => app(CreateMapElement::class)->handle($this->campus, MapElementKind::StallRow, ['parent_id' => $inside->id, 'points' => mapLatLng([[105, 5], [130, 5]]), 'attributes' => ['count' => 10]]))
        ->toThrow(ValidationException::class, 'Una fila de cajones va en un estacionamiento de afuera.');
    expect(MapElement::query()->where('kind', MapElementKind::StallRow)->count())->toBe(0);
});

it('rechaza un edificio que no es del catálogo de este campus, en un espacio y en un elemento de tipo edificio', function () {
    $foreign = MapElement::factory()->for(Campus::factory()->create(['code' => 'C2']))->building()->create();
    $deleted = Building::factory()->create(['campus_id' => $this->campus->id]);
    $deleted->delete();
    $before = MapElement::query()->count();

    foreach ([$foreign->building_id, $deleted->id, fakeKey(404), 'no-es-uuid'] as $buildingId) {
        expect(fn () => ($this->office)(['building_id' => $buildingId]))->toThrow(ValidationException::class, 'El edificio no existe en este campus.')
            ->and(fn () => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Building, ['name' => 'Otro', 'building_id' => $buildingId, 'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]])]))->toThrow(ValidationException::class, 'El edificio no existe en este campus.');
    }

    expect(MapElement::query()->count())->toBe($before);
});

it('rechaza un salón que no es de este campus, al dar de alta y al editar', function () {
    $foreign = Room::factory()->create();
    $classroom = fn (?string $roomId): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Classroom, ['building_id' => $this->building->building_id, 'floor' => 1, 'room_id' => $roomId, 'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]])]);
    $unlinked = $classroom(null);
    $before = MapElement::query()->count();

    foreach ([$foreign->id, fakeKey(404), 'no-es-uuid'] as $roomId) {
        expect(fn () => $classroom($roomId))->toThrow(ValidationException::class, 'El salón no existe en este campus.')
            ->and(fn () => app(UpdateMapElement::class)->handle($unlinked, ['room_id' => $roomId]))->toThrow(ValidationException::class, 'El salón no existe en este campus.');
    }

    expect(MapElement::query()->count())->toBe($before)->and($unlinked->fresh()->room_id)->toBeNull();
});

it('no cambia el tipo de un elemento que no es un espacio, y el mismo tipo no es un cambio', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $before = Activity::count();

    expect(fn () => app(UpdateMapElement::class)->handle($walkway, ['kind' => MapElementKind::Green]))->toThrow(ValidationException::class, 'El tipo de este elemento no se puede cambiar.')
        ->and(app(UpdateMapElement::class)->handle($walkway, ['kind' => MapElementKind::Walkway])->fresh()->kind)->toBe(MapElementKind::Walkway)
        ->and(Activity::count())->toBe($before);
});

it('bloquea el campus antes de leer la posición y la llave libres', function () {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    ($this->office)();

    $first = fn (string $needle): ?int => array_find_key($queries, fn (string $sql): bool => str_contains($sql, $needle));

    expect($first('from "campuses"'))->not->toBeNull()
        // FOR NO KEY UPDATE: un alta a la vez por campus, sin detener a quien inserta una fila que apunta al campus.
        ->and($queries[$first('from "campuses"')])->toContain('for no key update')
        ->and($first('from "campuses"'))->toBeLessThan($first('max("position")'))->toBeLessThan($first(' like '));
});

it('exige edificio y piso a un espacio, edificio a una entrada y estacionamiento a una fila de cajones', function () {
    $create = fn (MapElementKind $kind, array $data): Closure => fn (): MapElement => app(CreateMapElement::class)->handle($this->campus, $kind, ['points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]), ...$data]);

    expect($create(MapElementKind::Office, ['floor' => 1]))->toThrow(ValidationException::class, 'Elige el edificio.')
        ->and($create(MapElementKind::Office, ['building_id' => $this->building->building_id]))->toThrow(ValidationException::class, 'Elige el piso.')
        ->and($create(MapElementKind::Entrance, ['points' => mapLatLng([[20, 0]])]))->toThrow(ValidationException::class, 'Elige el edificio.')
        ->and($create(MapElementKind::StallRow, ['points' => mapLatLng([[105, 5], [130, 5]]), 'attributes' => ['count' => 10]]))->toThrow(ValidationException::class, 'Elige el estacionamiento.')
        ->and($create(MapElementKind::Court, ['building_id' => $this->building->building_id]))->toThrow(ValidationException::class, 'Elige el piso.')
        ->and($create(MapElementKind::Court, ['floor' => 1]))->toThrow(ValidationException::class, 'Elige el edificio.')
        ->and($create(MapElementKind::Court, ['name' => 'Cancha'])()->fresh())->building_id->toBeNull()->floor->toBeNull();
});

it('un segundo terreno, un edificio repetido o un salón ya ligado son errores de validación', function () {
    $room = Room::factory()->for($this->campus)->for($this->building->building)->create();
    $create = fn (MapElementKind $kind, array $data): Closure => fn (): MapElement => app(CreateMapElement::class)->handle($this->campus, $kind, $data);
    $classroom = fn (?string $roomId): Closure => $create(MapElementKind::Classroom, ['building_id' => $this->building->building_id, 'floor' => 1, 'room_id' => $roomId, 'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]])]);
    $classroom($room->id)();

    expect($create(MapElementKind::Terrain, ['points' => $this->terrain->points]))->toThrow(ValidationException::class, 'Este campus ya tiene terreno.')
        ->and($create(MapElementKind::Building, ['building_id' => $this->building->building_id, 'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]])]))->toThrow(ValidationException::class, 'Ese edificio ya está en el mapa.')
        ->and($classroom($room->id))->toThrow(ValidationException::class, 'Ese salón ya está en el mapa.')
        ->and(fn () => app(UpdateMapElement::class)->handle($classroom(null)(), ['room_id' => $room->id]))->toThrow(ValidationException::class, 'Ese salón ya está en el mapa.');
});

it('si otra sesión gana la carrera, el índice único responde con el mismo error de validación', function () {
    // «Otra sesión» guarda el mismo elemento entre la revisión de la Action y su insert.
    MapElement::creating(fn (MapElement $element) => MapElement::query()->insert(Arr::except($element->getAttributes(), 'id')));
    $unmapped = Building::factory()->create(['campus_id' => $this->campus->id]);
    $room = Room::factory()->for($this->campus)->for($this->building->building)->create();
    $create = fn (Campus $campus, MapElementKind $kind, array $data): Closure => fn (): MapElement => app(CreateMapElement::class)->handle($campus, $kind, $data);

    expect($create(Campus::factory()->create(['code' => 'C2']), MapElementKind::Terrain, ['points' => $this->terrain->points]))->toThrow(ValidationException::class, 'Este campus ya tiene terreno.')
        ->and($create($this->campus, MapElementKind::Building, ['building_id' => $unmapped->id, 'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]])]))->toThrow(ValidationException::class, 'Ese edificio ya está en el mapa.')
        ->and($create($this->campus, MapElementKind::Classroom, ['building_id' => $this->building->building_id, 'floor' => 1, 'room_id' => $room->id, 'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]])]))->toThrow(ValidationException::class, 'Ese salón ya está en el mapa.')
        ->and(MapElement::query()->count())->toBe(2);
});

it('sin llave ni nombre numera la llave con el tipo, y la del terreno es terrain', function () {
    $walkway = fn (): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Walkway, ['points' => mapLatLng([[0, -5], [100, -5]]), 'attributes' => ['width' => 3]]);
    $terrain = app(CreateMapElement::class)->handle(Campus::factory()->create(['code' => 'C2']), MapElementKind::Terrain, ['name' => 'Suelo', 'points' => $this->terrain->points]);

    expect($walkway()->key)->toBe('walkway-1')
        ->and($walkway()->key)->toBe('walkway-2')
        ->and($terrain)->key->toBe('terrain')->name->toBe('Suelo');
});

it('dos edificios con el mismo nombre no comparten llave: la del segundo lleva #2', function () {
    $create = fn (array $meters): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Building, [
        'name' => 'Edificio Central',
        'building_id' => Building::factory()->create(['campus_id' => $this->campus->id, 'name' => 'Edificio Central'])->id,
        'points' => mapLatLng($meters),
    ]);

    expect($create([[200, 0], [240, 0], [240, 20], [200, 20]])->key)->toBe('Edificio Central')
        ->and($create([[200, 100], [240, 100], [240, 120], [200, 120]])->key)->toBe('Edificio Central#2');
});

it('una llave nunca lleva «|»: se cambia por «/», venga del nombre o de la llave', function () {
    expect(($this->office)(['name' => 'A|B'])->key)->toBe('A/B')
        ->and(($this->office)(['name' => 'Otro', 'key' => 'C|D|E'])->key)->toBe('C/D/E')
        ->and(($this->office)(['name' => 'A|B']))->key->toBe('A/B#2')->name->toBe('A|B');
});

it('el terreno del campus no se oculta', function () {
    expect(fn () => app(UpdateMapElement::class)->handle($this->terrain, ['is_active' => false]))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['is_active' => ['El terreno del campus no se oculta.']]);
        })
        ->and($this->terrain->fresh()->is_active)->toBeTrue();
});

it('mezcla los atributos con lo guardado, quita los que llegan en null y deja en la bitácora lo anterior y lo nuevo', function () {
    Event::fake([MapElementUpdated::class]);

    app(UpdateMapElement::class)->handle($this->building, ['name' => 'Edificio nuevo', 'attributes' => ['description' => 'Aulas', 'category' => null]]);

    expect($this->building->fresh())->name->toBe('Edificio nuevo')->attributes->toEqual(['floors' => 1, 'description' => 'Aulas'])
        ->and(Activity::query()->where('subject_id', $this->building->id)->sole())->description->toBe('Actualizó en el mapa: '.$this->building->building->name)   // un edificio se nombra con el nombre del catálogo, sin repetir «Edificio»
        ->and(Activity::query()->where('subject_id', $this->building->id)->sole()->attribute_changes->toArray()['old']['attributes'])->toEqual(['category' => 'Salones', 'floors' => 1]);
    Event::assertDispatched(MapElementUpdated::class, fn (MapElementUpdated $event): bool => $event->element->is($this->building) && $event->changed === ['name', 'attributes']);
});

it('oculta un espacio que quedó fuera de su edificio, pero no lo muestra ni lo edita mientras siga fuera', function () {
    $office = ($this->office)();
    app(UpdateMapElement::class)->handle($this->building, ['points' => mapLatLng([[100, 100], [140, 100], [140, 120], [100, 120]])]);

    expect(app(UpdateMapElement::class)->handle($office, ['is_active' => false])->fresh()->is_active)->toBeFalse()
        ->and(fn () => app(UpdateMapElement::class)->handle($office, ['is_active' => true]))->toThrow(ValidationException::class, 'queda fuera del contorno del edificio')
        ->and(fn () => app(UpdateMapElement::class)->handle($office, ['name' => 'Cubículo 2']))->toThrow(ValidationException::class, 'queda fuera del contorno del edificio')
        ->and($office->fresh())->is_active->toBeFalse()->name->toBe('Cubículo 1');
});

it('da de alta un edificio con sus atributos ya en su tipo', function () {
    $building = Building::factory()->for($this->campus)->create();
    $element = app(CreateMapElement::class)->handle($this->campus, MapElementKind::Building, [
        'name' => 'Edificio B', 'building_id' => $building->id, 'points' => mapLatLng([[50, 0], [90, 0], [90, 20], [50, 20]]),
        'attributes' => ['floors' => '2', 'height' => '7.5', 'category' => 'Salones', 'departments' => ['SC']],
    ]);

    expect($element->fresh()->attributes)->toEqual(['floors' => 2, 'height' => 7.5, 'category' => 'Salones', 'departments' => ['SC']]);
});

it('rechaza al dar de alta un edificio con departments como texto y no guarda nada', function () {
    $count = MapElement::query()->count();

    expect(fn () => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Building, [
        'name' => 'Edificio B', 'points' => mapLatLng([[50, 0], [90, 0], [90, 20], [50, 20]]), 'attributes' => ['departments' => 'SC'],
    ]))->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey('attributes.departments'));

    expect(MapElement::query()->count())->toBe($count);
});

it('quita la foto con null o con texto vacío y deja las demás llaves', function (?string $empty) {
    $this->building->update(['attributes' => ['floors' => 1, 'photo' => '/x.webp', 'code' => 'A']]);

    app(UpdateMapElement::class)->handle($this->building, ['attributes' => ['photo' => $empty]]);

    expect($this->building->fresh()->attributes)->toEqual(['floors' => 1, 'code' => 'A']);
})->with([null, '']);

it('un piso como texto entero se guarda como entero al dar de alta un espacio', function () {
    expect(($this->office)(['floor' => '1'])->fresh()->floor)->toBe(1);
});

it('no guarda sobre un cambio más nuevo: con un updated_at viejo falla sobre updated_at y no escribe', function () {
    $office = ($this->office)();
    $seen = $office->updated_at;
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($office, ['name' => 'De otra sesión']);

    expect(fn () => app(UpdateMapElement::class)->handle($office, ['name' => 'La mía'], $seen))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('updated_at')
            ->and($e->errors()['updated_at'][0])->toBe('Alguien más cambió este elemento. Ciérralo y vuelve a abrirlo.'))
        ->and($office->fresh()->name)->toBe('De otra sesión');

    $current = $office->fresh()->updated_at;
    expect(app(UpdateMapElement::class)->handle($office, ['name' => 'La mía'], $current)->name)->toBe('La mía');
});

it('MP-07: eliminar un andador lo saca del borrador y deja «Eliminó del mapa» en la bitácora', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    Event::fake([MapElementDeleted::class]);

    app(DeleteMapElement::class)->handle($walkway);

    expect(MapElement::withTrashed()->find($walkway->id)->trashed())->toBeTrue()
        ->and(Activity::query()->where('subject_id', $walkway->id)->where('event', 'deleted')->sole()->description)->toStartWith('Eliminó del mapa:')
        ->and(app(MapElementQuery::class)->draft($this->campus->id)->pluck('key'))->not->toContain($walkway->key);
    Event::assertDispatched(MapElementDeleted::class, 1);
});

it('MP-07: eliminar un estacionamiento elimina sus filas de cajones', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $rows = MapElement::factory()->for($this->campus)->stallRow($parking)->count(2)->create();

    expect(app(DeleteMapElement::class)->handle($parking))->toBe(3)
        ->and(MapElement::withTrashed()->whereIn('id', [$parking->id, ...$rows->pluck('id')])->whereNotNull('deleted_at')->count())->toBe(3);
});

it('MP-07: una entrada se elimina', function () {
    $entrance = MapElement::factory()->for($this->campus)->entrance($this->building)->create();

    app(DeleteMapElement::class)->handle($entrance);

    expect(MapElement::query()->find($entrance->id))->toBeNull()->and($entrance->fresh()->trashed())->toBeTrue();
});

it('MP-07: el terreno, un edificio y un espacio no se eliminan', function () {
    $space = MapElement::factory()->for($this->campus)->space($this->building, 1)->create();

    foreach ([$this->terrain, $this->building, $space] as $element) {
        expect(fn () => app(DeleteMapElement::class)->handle($element))->toThrow(ValidationException::class);
    }

    expect(MapElement::onlyTrashed()->count())->toBe(0);
});

it('MP-14: una jardinera no se da de alta ni se mueve encima de un edificio activo', function () {
    $create = fn (array $points): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Planter, ['points' => mapLatLng($points)]);
    $planter = $create([[100, 40], [104, 40], [104, 44], [100, 44]]);
    // Medio dentro del edificio, que va de [0, 0] a [40, 20].
    $over = [[30, 5], [50, 5], [50, 15], [30, 15]];
    $message = 'Una jardinera va dentro del terreno y sin encimarse con un edificio.';

    expect(fn () => $create($over))->toThrow(ValidationException::class, $message)
        ->and(fn () => app(UpdateMapElement::class)->handle($planter, ['points' => mapLatLng($over)]))->toThrow(ValidationException::class, $message)
        ->and(MapElement::query()->where('kind', MapElementKind::Planter)->count())->toBe(1);
});

it('MP-15: un árbol no se agrega ni se mueve dentro de un edificio', function () {
    $create = fn (float $x, float $z): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Tree, ['points' => mapLatLng([[$x, $z]])]);
    $tree = $create(60, 10);
    $before = $tree->points;
    $update = fn (array $point) => app(UpdateMapElement::class)->handle($tree, ['points' => mapLatLng([$point])]);

    expect($tree->key)->toBe('tree-1')
        ->and(fn () => $create(10, 10))->toThrow(ValidationException::class, 'Un árbol no va dentro de un edificio.')
        ->and(fn () => $update([10, 10]))->toThrow(ValidationException::class, 'Un árbol no va dentro de un edificio.')
        ->and($update([70, 10])->points)->not->toBe($before);

    $this->building->update(['is_active' => false]);

    expect($create(10, 10)->kind)->toBe(MapElementKind::Tree);
});

it('MP-15: el campus tiene a lo sumo 1,500 árboles', function () {
    $row = ['campus_id' => $this->campus->id, 'kind' => MapElementKind::Tree->value, 'points' => json_encode(mapLatLng([[60, 10]])), 'attributes' => '[]', 'is_active' => true, 'position' => 0];
    DB::table('map_elements')->insert(array_map(fn (int $n): array => [...$row, 'id' => (string) Str::uuid7(), 'key' => "tree-{$n}", 'created_at' => now(), 'updated_at' => now()], range(1, 1500)));
    $create = fn () => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Tree, ['points' => mapLatLng([[60, 10]])]);

    expect($create)->toThrow(ValidationException::class, 'El campus ya tiene 1,500 árboles.');

    // Los eliminados no cuentan.
    MapElement::query()->where('key', 'tree-1')->first()->delete();

    expect($create()->kind)->toBe(MapElementKind::Tree);
});

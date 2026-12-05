<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\SaveMapSpace;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Actions\UpdateRoom;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Events\RoomUpdated;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
| MP-08 y MP-09: el espacio del mapa y su salón del catálogo se guardan juntos o no se guarda nada.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create(['key' => 'Edificio Y']);
    $this->actingAs(User::factory()->admin()->create());
    $this->points = mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]);
    $this->classroom = fn (array $room = [], ?MapElement $element = null, ?CarbonInterface $expected = null): MapElement => app(SaveMapSpace::class)->handle($this->campus, $element, [
        'kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'points' => $this->points,
        'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35, ...$room],
    ], $expected);
    $this->errorsOf = function (Closure $call): array {
        try {
            $call();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    };
});

it('MP-09: un salón nuevo del mapa nace también en el catálogo de Salones', function () {
    $space = ($this->classroom)();

    expect($space)->key->toBe('910')->name->toBe('910')
        ->and($space->room)->code->toBe('910')->capacity->toBe(35)->map_key->toBe('Edificio Y|910')->building_id->toBe($this->building->building_id)
        ->and($space->room->type)->toBe(RoomType::Aula);
});

it('MP-09: liga un salón del catálogo que no estaba en el mapa y rechaza uno que ya está', function () {
    $room = Room::factory()->for($this->campus)->for(Building::factory()->for($this->campus)->create(), 'building')->create(['code' => '910', 'map_key' => null]);
    $space = ($this->classroom)();

    expect($space->room_id)->toBe($room->id)->and($room->fresh())->map_key->toBe('Edificio Y|910')->building_id->toBe($this->building->building_id)
        ->and(fn () => ($this->classroom)())->toThrow(ValidationException::class, 'El salón 910 ya está en el mapa.');
});

it('MP-09: al tomar un salón del catálogo, un edificio de otro campus se rechaza en el edificio y el salón no se mueve', function () {
    $room = Room::factory()->for($this->campus)->for(Building::factory()->for($this->campus)->create(), 'building')->create(['code' => '910', 'map_key' => null]);
    $foreign = Building::factory()->for(Campus::factory()->create(['code' => 'C2']))->create();

    $errors = ($this->errorsOf)(fn () => app(SaveMapSpace::class)->handle($this->campus, null, [
        'kind' => MapElementKind::Classroom, 'building_id' => $foreign->id, 'floor' => 1, 'points' => $this->points,
        'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35],
    ]));

    expect($errors)->toHaveKey('building_id')->not->toHaveKey('room.code')
        ->and($room->fresh())->building_id->toBe($room->building_id)->campus_id->toBe($this->campus->id);
});

it('al editar cambia la clave y la capacidad del mismo salón sin tocar su map_key', function () {
    $space = ($this->classroom)();
    ($this->classroom)(['code' => '911', 'capacity' => 40, 'name' => 'Aula magna'], $space);

    expect($space->room->fresh())->code->toBe('911')->capacity->toBe(40)->name->toBe('Aula magna')->map_key->toBe('Edificio Y|910')
        ->and(Room::count())->toBe(1);
});

it('MP-09: una edición que manda solo la clave renombra el mismo salón y el nombre del espacio la sigue', function () {
    $space = ($this->classroom)(['name' => 'Aula uno']);

    app(SaveMapSpace::class)->handle($this->campus, $space, ['kind' => MapElementKind::Classroom, 'room' => ['code' => '911']]);

    expect($space->fresh())->name->toBe('911')->key->toBe('910')
        ->and($space->room()->first())->code->toBe('911')->name->toBe('Aula uno')->capacity->toBe(35)->map_key->toBe('Edificio Y|910')
        ->and(Room::count())->toBe(1);
});

it('MP-09: un salón ligado que pasa a laboratorio cambia de tipo en el mapa; el tipo de su salón y su map_key quedan igual', function () {
    $space = ($this->classroom)();
    Event::fake([RoomUpdated::class]);

    app(SaveMapSpace::class)->handle($this->campus, $space, ['kind' => MapElementKind::Laboratory]);

    expect($space->fresh())->kind->toBe(MapElementKind::Laboratory)->key->toBe('910')->name->toBe('910')
        ->and($space->room()->first())->type->toBe(RoomType::Aula)->map_key->toBe('Edificio Y|910');
    Event::assertNotDispatched(RoomUpdated::class);
});

it('MP-09: la clave de un salón borrado del catálogo no se toma ni se repite: se rechaza en room.code', function () {
    Room::factory()->for($this->campus)->for($this->building->building, 'building')->create(['code' => '910', 'map_key' => null])->delete();

    $errors = ($this->errorsOf)(fn () => ($this->classroom)());

    expect($errors)->toHaveKey('room.code')->and($errors['room.code'][0])->toContain('borrado')
        ->and(Room::count())->toBe(0)->and(MapElement::query()->where('kind', MapElementKind::Classroom)->count())->toBe(0);
});

it('un baño vive solo en el mapa y pide nombre', function () {
    $save = fn (?string $name): MapElement => app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Restroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'name' => $name, 'points' => $this->points]);

    expect($save('Baños'))->room_id->toBeNull()
        ->and(Room::count())->toBe(0)
        ->and(fn () => $save(''))->toThrow(ValidationException::class, 'El nombre no puede quedar vacío.');
});

it('MP-08: si el espacio se sale del edificio no queda un salón a medias', function () {
    $outside = mapLatLng([[50, 2], [56, 2], [56, 10], [50, 10]]);

    expect(fn () => app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'points' => $outside, 'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35]]))
        ->toThrow(ValidationException::class, 'queda fuera del contorno del edificio')
        ->and(Room::count())->toBe(0);
});

it('una oficina que pasa a ser salón recibe su salón del catálogo', function () {
    $office = app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Office, 'building_id' => $this->building->building_id, 'floor' => 1, 'name' => 'Cubículo 1', 'points' => $this->points]);
    $classroom = ($this->classroom)([], $office);

    expect($classroom->fresh())->kind->toBe(MapElementKind::Classroom)->key->toBe('Cubículo 1')->name->toBe('910')
        ->and($classroom->room->map_key)->toBe('Edificio Y|Cubículo 1');
});

it('MP-09: una edición con un updated_at viejo se rechaza y no cambia ni el salón ni el elemento', function () {
    $space = ($this->classroom)();
    $seen = $space->fresh()->updated_at;
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($space, ['attributes' => ['description' => 'De otra sesión']]);

    $errors = ($this->errorsOf)(fn () => ($this->classroom)(['capacity' => 50], $space, $seen));

    expect($errors)->toHaveKey('updated_at')
        ->and($space->room()->first()->capacity)->toBe(35)
        ->and($space->fresh()->attributes)->toEqual(['description' => 'De otra sesión']);
});

it('una edición que manda solo la capacidad deja lo demás igual y mueve el updated_at del elemento', function () {
    $space = ($this->classroom)(['name' => 'Aula uno']);
    $before = $space->fresh();
    $this->travel(1)->minutes();

    app(SaveMapSpace::class)->handle($this->campus, $space, ['kind' => MapElementKind::Classroom, 'room' => ['capacity' => 40]], $before->updated_at);

    expect($space->room()->first())->capacity->toBe(40)->code->toBe('910')->name->toBe('Aula uno')->type->toBe(RoomType::Aula)
        ->and($space->fresh())->points->toBe($before->points)->name->toBe('910')
        ->and($space->fresh()->updated_at->gt($before->updated_at))->toBeTrue();
});

it('una edición que manda solo una descripción no toca el salón', function () {
    $space = ($this->classroom)();
    $room = $space->room()->first();
    $this->travel(1)->minutes();

    app(SaveMapSpace::class)->handle($this->campus, $space, ['kind' => MapElementKind::Classroom, 'attributes' => ['description' => 'Con proyector']]);

    expect($space->fresh()->attributes['description'])->toBe('Con proyector')
        ->and($space->room()->first()->updated_at->equalTo($room->updated_at))->toBeTrue();
});

it('MP-09: una edición del espacio no regresa a su edificio el salón que Salones movió a otro', function () {
    $space = ($this->classroom)();
    $elsewhere = Building::factory()->for($this->campus)->create();
    app(UpdateRoom::class)->handle($space->room()->first(), ['building_id' => $elsewhere->id]);
    Event::fake([RoomUpdated::class]);

    app(SaveMapSpace::class)->handle($this->campus, $space, ['kind' => MapElementKind::Classroom, 'attributes' => ['description' => 'Con proyector']]);

    expect($space->room()->first()->building_id)->toBe($elsewhere->id)
        ->and($space->fresh()->attributes['description'])->toBe('Con proyector');
    Event::assertNotDispatched(RoomUpdated::class);
});

it('MP-09: un segundo espacio del edificio con la misma clave de salón se rechaza en room.code y no crea otro salón', function () {
    ($this->classroom)();

    $errors = ($this->errorsOf)(fn () => ($this->classroom)());

    expect($errors)->toHaveKey('room.code')->and($errors['room.code'][0])->toBe('El salón 910 ya está en el mapa.')
        ->and(Room::count())->toBe(1);
});

it('MP-09: una llave repetida en el edificio recibe #2 y queda en el map_key de su salón', function () {
    app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Office, 'building_id' => $this->building->building_id, 'floor' => 1, 'name' => '910', 'points' => mapLatLng([[2, 12], [8, 12], [8, 20], [2, 20]])]);

    $space = ($this->classroom)();

    expect($space->key)->toBe('910#2')->and($space->room->map_key)->toBe('Edificio Y|910#2');
});

it('MP-09: un espacio con salón borrado del catálogo no se edita', function () {
    $space = ($this->classroom)();
    $space->room()->first()->delete();

    $errors = ($this->errorsOf)(fn () => ($this->classroom)(['capacity' => 40], $space));

    expect($errors)->toHaveKey('room.code')->and($errors['room.code'][0])->toContain('ya no existe');
});

it('MP-09: si otro salón del catálogo, aunque esté borrado, ya ocupa el lugar del espacio en el mapa, se rechaza en room.code y lo dice', function () {
    Room::factory()->for($this->campus)->for($this->building->building, 'building')->create(['code' => '900', 'map_key' => 'Edificio Y|X1'])->delete();
    $legacy = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'key' => 'X1', 'points' => $this->points]);

    $errors = ($this->errorsOf)(fn () => ($this->classroom)(['code' => '920'], $legacy));

    expect($errors)->toHaveKey('room.code')->not->toHaveKey('code')
        ->and($errors['room.code'][0])->toContain('900')->toContain('ya ocupa este lugar del mapa')
        ->and(Room::query()->where('code', '920')->exists())->toBeFalse()
        ->and($legacy->fresh()->room_id)->toBeNull();
});

it('los datos de salón mandados con un baño se ignoran', function () {
    $restroom = app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Restroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'name' => 'Baños', 'points' => $this->points, 'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35]]);

    expect($restroom->room_id)->toBeNull()->and(Room::count())->toBe(0);
});

it('MP-08: un piso que el edificio no tiene no deja un salón a medias y se reporta en floor', function () {
    $errors = ($this->errorsOf)(fn () => app(SaveMapSpace::class)->handle($this->campus, null, [
        'kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 9, 'points' => $this->points,
        'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35],
    ]));

    expect($errors)->toHaveKey('floor')->and(Room::count())->toBe(0)->and(MapElement::query()->where('kind', MapElementKind::Classroom)->count())->toBe(0);
});

it('MP-09: los errores del salón salen en room.type y room.capacity', function () {
    expect(($this->errorsOf)(fn () => ($this->classroom)(['type' => 'x'])))->toHaveKey('room.type')
        ->and(($this->errorsOf)(fn () => ($this->classroom)(['capacity' => 0])))->toHaveKey('room.capacity')
        ->and(Room::count())->toBe(0);
});

it('MP-09: el departamento dueño se asigna en el alta y al editar solo cuando llega', function () {
    $sis = Department::factory()->create(['code' => 'SIS']);
    $space = ($this->classroom)(['department_id' => $sis->id]);
    $ele = Department::factory()->create(['code' => 'ELE']);

    expect($space->room->department_id)->toBe($sis->id);

    ($this->classroom)(['capacity' => 36], $space);
    expect($space->room()->first()->department_id)->toBe($sis->id);

    ($this->classroom)(['department_id' => $ele->id], $space);
    expect($space->room()->first()->department_id)->toBe($ele->id);
});

it('MP-08: si el espacio se rechaza, el salón tomado del catálogo queda exactamente como estaba', function (array $overrides) {
    $sis = Department::factory()->create(['code' => 'SIS']);
    $other = Building::factory()->for($this->campus)->create();
    $room = Room::factory()->for($this->campus)->for($other, 'building')->create(['code' => '910', 'name' => 'Aula vieja', 'type' => 'aula', 'capacity' => 20, 'department_id' => $sis->id, 'map_key' => 'Otro|910']);
    $before = $room->fresh()->only(['building_id', 'map_key', 'name', 'type', 'capacity', 'department_id']);
    Event::fake([RoomUpdated::class]);

    $call = fn () => app(SaveMapSpace::class)->handle($this->campus, null, [
        'kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'points' => $this->points, ...$overrides,
        'room' => ['code' => '910', 'name' => 'Aula nueva', 'type' => 'laboratorio', 'capacity' => 50, 'department_id' => null],
    ]);

    expect(($this->errorsOf)($call))->not->toBeEmpty()
        ->and($room->fresh()->only(array_keys($before)))->toEqual($before)
        ->and(MapElement::query()->where('room_id', $room->id)->exists())->toBeFalse();
    Event::assertNotDispatched(RoomUpdated::class);
})->with([
    'puntos fuera del edificio' => [['points' => mapLatLng([[50, 2], [56, 2], [56, 10], [50, 10]])]],
    'piso que el edificio no tiene' => [['floor' => 9]],
]);

it('al tomar un salón del catálogo no borra su nombre ni su dueño cuando no llegan', function () {
    $sis = Department::factory()->create(['code' => 'SIS']);
    $room = Room::factory()->for($this->campus)->for(Building::factory()->for($this->campus)->create(), 'building')->create(['code' => '910', 'name' => 'Aula vieja', 'department_id' => $sis->id]);

    app(SaveMapSpace::class)->handle($this->campus, null, [
        'kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'points' => $this->points,
        'room' => ['code' => '910', 'name' => null, 'department_id' => null],
    ]);

    expect($room->fresh())->name->toBe('Aula vieja')->department_id->toBe($sis->id);
});

it('una edición solo de la descripción de un espacio heredado sin salón no pide salón', function () {
    $legacy = MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'key' => 'X1', 'points' => $this->points]);

    app(SaveMapSpace::class)->handle($this->campus, $legacy, ['kind' => MapElementKind::Classroom, 'attributes' => ['description' => 'Heredado']]);

    expect($legacy->fresh())->room_id->toBeNull()->and($legacy->fresh()->attributes['description'])->toBe('Heredado')
        ->and(Room::count())->toBe(0);
});

it('un salón no se convierte en oficina y su salón queda como estaba', function () {
    $space = ($this->classroom)();
    $room = $space->room()->first()->only(['code', 'building_id', 'map_key', 'name', 'type', 'capacity', 'department_id']);

    $errors = ($this->errorsOf)(fn () => app(SaveMapSpace::class)->handle($this->campus, $space, ['kind' => MapElementKind::Office, 'name' => 'Cubículo']));

    expect($errors)->not->toBeEmpty()->and($space->room()->first()->only(array_keys($room)))->toEqual($room)
        ->and($space->fresh())->kind->toBe(MapElementKind::Classroom);
});

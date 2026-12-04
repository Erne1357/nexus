<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\ImportCampusMap;
use App\Modules\Facilities\Actions\SyncCampusMap;
use App\Modules\Facilities\Actions\UpdateBuilding;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Actions\UpdateRoom;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Events\RoomCreated;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

/*
| SyncCampusMap (1.24.2): normaliza edificios, salones y departamentos con el mapa del Campus I. Decisiones del usuario
| del 20 de noviembre de 2026: D1 (Campus II por letra), D2 (salones del mapa se crean, los del SII sin lugar se dejan),
| D3 (departamentos: contacto del mapa, clave y nombre del SII).
*/

function miniMap(): array
{
    return [
        'buildings' => [
            ['map_key' => 'Edificio Sistemas', 'code' => 'SC', 'name' => 'Edificio Sistemas'],
            ['map_key' => 'Ciencias basicas', 'code' => 'CB', 'name' => 'Ciencias Básicas'],
            ['map_key' => 'Edificio Guillot', 'code' => 'G', 'name' => 'Edificio Guillot'],
        ],
        'rooms' => [
            ['map_key' => 'Edificio Sistemas|701', 'building' => 'SC', 'code' => '701', 'name' => null, 'type' => 'aula'],
            ['map_key' => 'Edificio Sistemas|710', 'building' => 'SC', 'code' => '710', 'name' => null, 'type' => 'aula'],
            ['map_key' => 'Ciencias basicas|Laboratorio de ciencias básicas', 'building' => 'CB', 'code' => 'CB-LCB', 'name' => 'Laboratorio de ciencias básicas', 'type' => 'laboratorio'],
            ['map_key' => 'Edificio Guillot|Laboratorio de Alta Tecnología (LAT)', 'building' => 'G', 'code' => 'G-LATL', 'name' => 'Laboratorio de Alta Tecnología (LAT)', 'type' => 'laboratorio'],
            ['map_key' => 'Edificio Guillot|Sala de Humanismo', 'building' => 'G', 'code' => 'G-SH', 'name' => 'Sala de Humanismo', 'type' => 'aula', 'active' => false],
            ['map_key' => 'Edificio Guillot|Sala de Titulación (X)', 'building' => 'G', 'code' => 'G-ST', 'name' => 'Sala de Titulación (X)', 'type' => 'aula', 'active' => false],
        ],
        'aliases' => [
            'LABCB' => 'Ciencias basicas|Laboratorio de ciencias básicas',
            'LAT' => 'Edificio Guillot|Laboratorio de Alta Tecnología (LAT)',
        ],
        'departments' => [
            ['code' => '110600', 'map_key' => 'Edificio Sistemas|Departamento Sistemas', 'location' => 'Edificio Sistemas · Departamento Sistemas', 'phone' => '(656) 688-2500 Ext. 2461', 'email' => 'jefatura_syc@cdjuarez.tecnm.mx', 'website' => null],
        ],
    ];
}

beforeEach(function () {
    $this->c1 = Campus::factory()->create(['code' => 'C1']);
    $this->c2 = Campus::factory()->create(['code' => 'C2']);
    $this->sync = fn (bool $dry = false) => app(SyncCampusMap::class)->handle($dry, miniMap());
});

function oldBuilding(Campus $campus, string $code): Building
{
    return Building::factory()->create(['campus_id' => $campus->id, 'code' => $code, 'name' => $code]);
}

function oldRoom(Building $building, string $code, array $overrides = []): Room
{
    return Room::factory()->create(['building_id' => $building->id, 'code' => $code, ...$overrides]);
}

it('cruza por número: el salón del SII pasa al edificio del mapa y conserva tipo, capacidad y dueño', function () {
    $department = Department::factory()->create();
    $room = oldRoom(oldBuilding($this->c1, 'U'), '701', ['capacity' => 44, 'department_id' => $department->id]);

    ($this->sync)();

    $room->refresh();
    expect($room->building->code)->toBe('SC')->and($room->building->name)->toBe('Edificio Sistemas')
        ->and($room->map_key)->toBe('Edificio Sistemas|701')
        ->and($room->capacity)->toBe(44)->and($room->department_id)->toBe($department->id);
});

it('cruza por alias: LABCB recibe el nombre del mapa y conserva su clave del SII', function () {
    $room = oldRoom(oldBuilding($this->c1, 'CIENCIASBÁSICAS'), 'LABCB', ['type' => RoomType::Laboratorio]);

    $report = ($this->sync)();

    $room->refresh();
    expect($room->code)->toBe('LABCB')->and($room->name)->toBe('Laboratorio de ciencias básicas')
        ->and($room->building->code)->toBe('CB')->and($room->map_key)->toBe('Ciencias basicas|Laboratorio de ciencias básicas')
        ->and($report['rooms_moved'])->toBeGreaterThan(0)
        ->and(Room::query()->where('code', 'CB-LCB')->exists())->toBeFalse();
});

it('crea los espacios del mapa que no tienen salón, sin dueño y con la capacidad por omisión (supuesto por confirmar)', function () {
    ($this->sync)();

    $lab = Room::query()->where('code', 'G-LATL')->firstOrFail();
    $aula = Room::query()->where('code', '710')->firstOrFail();

    expect($lab->capacity)->toBe(20)->and($lab->type)->toBe(RoomType::Laboratorio)->and($lab->department_id)->toBeNull()
        ->and($aula->capacity)->toBe(30)->and($aula->type)->toBe(RoomType::Aula)->and($aula->building->code)->toBe('SC')
        ->and($aula->campus_id)->toBe($this->c1->id);
});

it('crea inactivos los espacios del mapa que no son para dar clase y activos los demás (supuesto por confirmar)', function () {
    ($this->sync)();

    expect(Room::query()->where('code', 'G-SH')->firstOrFail())->is_active->toBeFalse()->map_key->toBe('Edificio Guillot|Sala de Humanismo')
        ->and(Room::query()->where('code', 'G-ST')->value('is_active'))->toBeFalse()
        ->and(Room::query()->where('code', 'G-LATL')->value('is_active'))->toBeTrue();
});

it('un salón del SII que cruza con un espacio no docente conserva su estado activo', function () {
    $room = oldRoom(oldBuilding($this->c1, 'G'), 'G-SH');

    ($this->sync)();

    expect($room->fresh())->is_active->toBeTrue()->map_key->toBe('Edificio Guillot|Sala de Humanismo');
});

it('deja intacto el salón del SII que no tiene lugar en el mapa', function () {
    $department = Department::factory()->create();
    $room = oldRoom(oldBuilding($this->c1, 'O'), '501', ['capacity' => 33, 'department_id' => $department->id]);
    $before = $room->only(['building_id', 'capacity', 'department_id', 'name', 'is_active', 'map_key']);

    $report = ($this->sync)();

    expect($room->fresh()->only(['building_id', 'capacity', 'department_id', 'name', 'is_active', 'map_key']))->toBe($before)
        ->and($report['rooms_unmatched'])->toBe(['501'])
        ->and($room->building->fresh()->is_active)->toBeTrue();
});

it('desactiva, sin borrar, el edificio viejo que se quedó sin salones activos', function () {
    $empty = oldBuilding($this->c1, 'U');
    oldRoom($empty, '701');
    $stale = oldBuilding($this->c1, 'X');
    oldRoom($stale, 'OLD', ['is_active' => false]);

    $report = ($this->sync)();

    expect($empty->fresh())->is_active->toBeFalse()->deleted_at->toBeNull()
        ->and($stale->fresh()->is_active)->toBeFalse()
        ->and($report['buildings_deactivated'])->toBe(2);
});

it('reparte Campus II por la letra inicial del salón y deja los demás en CAMPUSII (supuesto por confirmar)', function () {
    $campusII = oldBuilding($this->c2, 'CAMPUSII');
    foreach (['A2', 'B9', 'B10', 'AUDA', 'X', '7'] as $code) {
        oldRoom($campusII, $code);
    }

    $report = ($this->sync)();

    $where = fn (string $code): string => Room::query()->where('code', $code)->firstOrFail()->building->code;
    expect($where('A2'))->toBe('A')->and($where('B9'))->toBe('B')->and($where('B10'))->toBe('B')
        ->and($where('AUDA'))->toBe('CAMPUSII')->and($where('X'))->toBe('CAMPUSII')->and($where('7'))->toBe('CAMPUSII')
        ->and(Building::query()->where('campus_id', $this->c2->id)->where('code', 'A')->value('name'))->toBe('Edificio A')
        ->and($report['c2_rooms_moved'])->toBe(3)->and($report['c2_buildings_created'])->toBe(2);
});

it('actualiza el contacto del departamento del mapa sin tocar su clave ni su nombre', function () {
    $department = Department::factory()->create(['code' => '110600', 'name' => 'Sistemas y Computación']);

    $report = ($this->sync)();

    $department->refresh();
    expect($department->name)->toBe('Sistemas y Computación')->and($department->code)->toBe('110600')
        ->and($department->location)->toBe('Edificio Sistemas · Departamento Sistemas')
        ->and($department->phone)->toBe('(656) 688-2500 Ext. 2461')->and($department->email)->toBe('jefatura_syc@cdjuarez.tecnm.mx')
        ->and($department->website)->toBeNull()->and($department->map_key)->toBe('Edificio Sistemas|Departamento Sistemas')
        ->and($report['departments_updated'])->toBe(1);
});

it('es idempotente: la segunda corrida no cambia nada', function () {
    Department::factory()->create(['code' => '110600']);
    oldRoom(oldBuilding($this->c1, 'U'), '701');
    oldRoom(oldBuilding($this->c1, 'CIENCIASBÁSICAS'), 'LABCB');
    oldRoom(oldBuilding($this->c2, 'CAMPUSII'), 'A2');
    ($this->sync)();
    $snapshot = fn (): array => [Building::withTrashed()->orderBy('campus_id')->orderBy('code')->get()->toArray(), Room::withTrashed()->orderBy('code')->get()->toArray(), Department::query()->get()->toArray()];
    $first = $snapshot();

    $report = ($this->sync)();

    expect($snapshot())->toEqual($first)
        ->and(array_filter($report, fn (mixed $value, string $key): bool => ! in_array($key, ['rooms_unmatched', 'conflicts'], true) && $value !== 0, ARRAY_FILTER_USE_BOTH))->toBe([]);
});

it('con --dry-run imprime el resumen y no escribe nada', function () {
    $room = oldRoom(oldBuilding($this->c1, 'U'), '701');
    $buildings = Building::count();

    $report = ($this->sync)(true);

    expect($report['rooms_moved'])->toBe(1)->and($report['buildings_created'])->toBe(3)
        ->and(Building::count())->toBe($buildings)->and($room->fresh()->map_key)->toBeNull()
        ->and(Room::query()->whereNotNull('map_key')->count())->toBe(0);

    $this->artisan('facilities:sync-campus-map', ['--dry-run' => true])->assertSuccessful();
    expect(Room::query()->whereNotNull('map_key')->count())->toBe(0);
});

it('el dataset versionado del mapa trae los 25 edificios del Campus I y los 6 departamentos', function () {
    $map = require SyncCampusMap::MAP_PATH;

    expect($map['buildings'])->toHaveCount(25)->and($map['departments'])->toHaveCount(6)
        ->and(collect($map['buildings'])->pluck('code'))->toHaveCount(25)->unique()->toHaveCount(25)
        ->and(collect($map['rooms'])->pluck('map_key')->unique())->toHaveCount(count($map['rooms']))
        ->and(collect($map['rooms'])->pluck('code')->unique())->toHaveCount(count($map['rooms']))
        ->and(array_values($map['aliases']))->each->toBeIn(collect($map['rooms'])->pluck('map_key')->all());
});

it('un salón borrado que cruza se deja borrado, no se crea otro con su clave y el sync sigue', function () {
    $byCode = oldRoom(oldBuilding($this->c1, 'U'), '701');
    $byCode->delete();
    $byKey = oldRoom(Building::query()->where('code', 'U')->firstOrFail(), '710', ['map_key' => 'Edificio Sistemas|710']);
    $byKey->delete();

    $report = ($this->sync)();

    expect(Room::withTrashed()->where('code', '701')->count())->toBe(1)->and($byCode->fresh())->deleted_at->not->toBeNull()
        ->and(Room::withTrashed()->where('code', '710')->count())->toBe(1)
        ->and($report['conflicts'])->toHaveCount(2)
        ->and(Room::query()->where('code', 'G-LATL')->exists())->toBeTrue();
});

it('un edificio borrado del mapa se restaura con su entrada en la bitácora', function () {
    $building = oldBuilding($this->c1, 'SC');
    $building->delete();

    $report = ($this->sync)();

    $building->refresh();
    expect($building->deleted_at)->toBeNull()->and($building->is_active)->toBeTrue()->and($building->map_key)->toBe('Edificio Sistemas')
        ->and($report['buildings_updated'])->toBeGreaterThan(0)
        ->and(Activity::query()->where('event', 'restored')->where('subject_id', $building->id)->count())->toBe(1);
});

it('un conflicto de clave se reporta y el sync sigue con lo demás', function () {
    $other = oldBuilding($this->c1, 'X');
    oldRoom($other, 'G-LATL', ['map_key' => 'Otro|punto']);
    Building::factory()->create(['campus_id' => $this->c1->id, 'code' => 'CB', 'name' => 'Ligado', 'map_key' => 'Otro edificio']);

    $report = ($this->sync)();

    expect($report['conflicts'])->toHaveCount(3)
        ->and(Building::query()->where('map_key', 'Otro edificio')->value('name'))->toBe('Ligado')
        ->and(Room::query()->where('code', '710')->exists())->toBeTrue();
});

it('en Campus II un edificio de letra borrado o inactivo se restaura y se activa antes de recibir salones', function () {
    $campusII = oldBuilding($this->c2, 'CAMPUSII');
    $a = oldBuilding($this->c2, 'A');
    $a->update(['is_active' => false]);
    $a->delete();
    oldRoom($campusII, 'A2');

    ($this->sync)();

    expect($a->fresh())->deleted_at->toBeNull()->is_active->toBeTrue()
        ->and(Room::query()->where('code', 'A2')->firstOrFail()->building_id)->toBe($a->id);
});

it('un salón de otro campus con la misma clave no se toca', function () {
    $foreign = oldRoom(oldBuilding($this->c2, 'CAMPUSII'), '701');

    ($this->sync)();

    expect($foreign->fresh())->building_id->toBe($foreign->building_id)->map_key->toBeNull()
        ->and(Room::query()->where('campus_id', $this->c1->id)->where('code', '701')->firstOrFail()->map_key)->toBe('Edificio Sistemas|701');
});

it('en un ensayo no salen los eventos de las Actions', function () {
    $created = 0;
    Event::listen(RoomCreated::class, function () use (&$created): void {
        $created++;
    });

    ($this->sync)(true);

    expect($created)->toBe(0)->and(Room::query()->count())->toBe(0);
});

/**
 * Un mapa mínimo en el editor: el terreno del campus (UpdateMapElement lo pide) y un edificio con su elemento.
 */
function editorBuilding(Campus $campus): MapElement
{
    MapElement::factory()->for($campus)->terrain()->create();

    return MapElement::factory()->for($campus)->building()->create();
}

/**
 * Un salón del catálogo con su elemento en el mapa del editor, ya en su lugar: en el edificio del elemento y con su `map_key`.
 */
function mappedClassroom(MapElement $building, string $key): MapElement
{
    $room = oldRoom($building->building, $key, ['map_key' => "{$building->key}|{$key}"]);

    return MapElement::factory()->space($building)->create(['kind' => MapElementKind::Classroom, 'key' => $key, 'room_id' => $room->id]);
}

it('MP-13: con solo el terreno en el editor sigue con el dataset: crea sus edificios y no desactiva ninguno', function () {
    MapElement::factory()->for($this->c1)->terrain()->create();

    $report = app(SyncCampusMap::class)->handle();

    expect($report)->not->toHaveKey('follows_editor')
        ->and($report['buildings_created'])->toBe(25)->and($report['buildings_deactivated'])->toBe(0)
        ->and(Building::query()->where('campus_id', $this->c1->id)->where('is_active', true)->count())->toBe(25);

    $this->artisan('facilities:sync-campus-map', ['--dry-run' => true])->doesntExpectOutputToContain('editor')->assertSuccessful();
});

it('MP-13: con un edificio en el mapa del editor, aunque esté oculto, ya sigue al editor', function () {
    $building = MapElement::factory()->for($this->c1)->building()->hidden()->create();

    $report = ($this->sync)();

    expect($report['follows_editor'])->toBeTrue()
        ->and($report['buildings_created'])->toBe(0)->and($report['rooms_created'])->toBe(0)
        ->and(Building::count())->toBe(1)->and($building->building->fresh()->is_active)->toBeTrue();

    $this->artisan('facilities:sync-campus-map', ['--dry-run' => true])
        ->expectsOutputToContain('El mapa ya se administra en el editor: se siguió el mapa, no el dataset.')
        ->expectsOutputToContain('Salones que soltaron un lugar del mapa que es de otro salón')
        ->assertSuccessful();
});

it('MP-13: un elemento ligado a otro salón le pasa su lugar: el anterior suelta la llave y el nuevo la recibe', function () {
    $building = editorBuilding($this->c1);
    $space = mappedClassroom($building, '101');
    $old = $space->room;
    $new = oldRoom(oldBuilding($this->c1, 'VIEJO'), 'NUEVO');
    app(UpdateMapElement::class)->handle($space, ['room_id' => $new->id]);

    $report = ($this->sync)();

    expect($new->fresh())->map_key->toBe("{$building->key}|101")->building_id->toBe($building->building_id)
        ->and($old->fresh()->map_key)->toBeNull()
        ->and($report['rooms_unlinked'])->toBe(1)->and($report['rooms_moved'])->toBe(1)->and($report['conflicts'])->toBe([]);

    $again = ($this->sync)();

    expect(array_filter($again, fn (mixed $value): bool => is_int($value) && $value !== 0))->toBe([])
        ->and($again['conflicts'])->toBe([])
        ->and($new->fresh()->map_key)->toBe("{$building->key}|101")->and($old->fresh()->map_key)->toBeNull();
});

it('MP-13: dos elementos que intercambian sus salones quedan bien en una sola corrida', function () {
    $building = editorBuilding($this->c1);
    [$one, $two] = [mappedClassroom($building, '101'), mappedClassroom($building, '102')];
    [$first, $second] = [$one->room, $two->room];
    app(UpdateMapElement::class)->handle($one, ['room_id' => null]);
    app(UpdateMapElement::class)->handle($two, ['room_id' => $first->id]);
    app(UpdateMapElement::class)->handle($one, ['room_id' => $second->id]);

    $report = ($this->sync)();

    expect($first->fresh()->map_key)->toBe("{$building->key}|102")
        ->and($second->fresh()->map_key)->toBe("{$building->key}|101")
        ->and($report['conflicts'])->toBe([]);
});

it('MP-13: si el lugar del salón lo tiene un salón borrado, no lo mueve y lo dice en conflicts', function () {
    $building = editorBuilding($this->c1);
    $space = mappedClassroom($building, '101');
    $deleted = $space->room;
    $new = oldRoom(oldBuilding($this->c1, 'VIEJO'), 'NUEVO');
    app(UpdateMapElement::class)->handle($space, ['room_id' => $new->id]);
    $deleted->delete();
    $before = $new->fresh()->only(['building_id', 'map_key']);

    $report = ($this->sync)();

    expect($new->fresh()->only(['building_id', 'map_key']))->toBe($before)
        ->and($deleted->fresh())->map_key->toBe("{$building->key}|101")->deleted_at->not->toBeNull()
        ->and($report['rooms_moved'])->toBe(0)->and($report['rooms_unlinked'])->toBe(0)
        ->and($report['conflicts'])->toBe(["Salón NUEVO: su lugar en el mapa ({$building->key}|101) lo tiene el salón borrado 101; no se movió."]);
});

it('MP-13: con el mapa en el editor no restaura un edificio borrado: el salón que regresaría a él va a conflicts', function () {
    $building = editorBuilding($this->c1);
    $room = mappedClassroom($building, '101')->room;
    $stray = oldBuilding($this->c1, 'VIEJO');
    app(UpdateRoom::class)->handle($room, ['building_id' => $stray->id]);
    $building->building->delete();

    $report = ($this->sync)();

    expect($room->fresh()->building_id)->toBe($stray->id)
        ->and($building->building->fresh()->trashed())->toBeTrue()
        ->and($report['conflicts'])->toBe(['Salón 101: El edificio no existe.']);
});

describe('MP-13: con el mapa en el editor', function () {
    beforeEach(function () {
        $this->campusOne = $this->c1;
        $this->actingAs(User::factory()->admin()->create());
        app(ImportCampusMap::class)->handle('C1');
    });

    it('no desactiva un edificio creado en el editor ni le regresa el nombre a uno renombrado', function () {
        $new = MapElement::factory()->for($this->campusOne)->building()->create();
        $renamed = Building::query()->where('campus_id', $this->campusOne->id)->firstWhere('code', 'Y');
        app(UpdateBuilding::class)->handle($renamed, ['name' => 'Mecatrónica']);

        $report = app(SyncCampusMap::class)->handle();

        expect($report['follows_editor'])->toBeTrue()
            ->and($new->building->fresh()->is_active)->toBeTrue()
            ->and($renamed->fresh()->name)->toBe('Mecatrónica')
            ->and($report['buildings_updated'])->toBe(0)->and($report['rooms_created'])->toBe(0);
    });

    it('regresa a su edificio y a su map_key el salón que una migración movió', function () {
        $room = Room::query()->firstWhere('map_key', 'Edificio Rivera Lara|105');
        $stray = Building::factory()->for($this->campusOne)->create(['code' => 'VIEJO']);
        app(UpdateRoom::class)->handle($room, ['building_id' => $stray->id, 'map_key' => null]);

        $report = app(SyncCampusMap::class)->handle();

        expect($room->fresh())->map_key->toBe('Edificio Rivera Lara|105')
            ->and($room->fresh()->building->code)->toBe('RL')
            ->and($report['rooms_moved'])->toBe(1)
            ->and($stray->fresh()->is_active)->toBeFalse();
    });

    it('un edificio con su elemento oculto sigue en el mapa y no se desactiva; uno sin elemento ni salones activos, sí', function () {
        $hidden = MapElement::factory()->for($this->campusOne)->building()->hidden()->create();
        $offMap = Building::factory()->for($this->campusOne)->create();

        $report = app(SyncCampusMap::class)->handle();

        expect($hidden->building->fresh()->is_active)->toBeTrue()
            ->and($offMap->fresh()->is_active)->toBeFalse()
            ->and($report['buildings_deactivated'])->toBe(1)->and($report['rooms_moved'])->toBe(0);
    });

    it('solo regresa los salones de elementos activos cuyo edificio tiene elemento; el salón borrado se deja borrado y va a conflicts', function () {
        $stray = Building::factory()->for($this->campusOne)->create();
        $ofHidden = Room::query()->firstWhere('map_key', 'Edificio Rivera Lara|105');
        app(UpdateMapElement::class)->handle(MapElement::query()->where('room_id', $ofHidden->id)->sole(), ['is_active' => false]);
        $orphan = Room::query()->firstWhere('code', 'Y-LI');
        MapElement::query()->where('kind', MapElementKind::Building)->where('building_id', $orphan->building_id)->sole()->delete();
        app(UpdateRoom::class)->handle($ofHidden, ['building_id' => $stray->id]);
        app(UpdateRoom::class)->handle($orphan, ['building_id' => $stray->id]);
        $deleted = Room::query()->firstWhere('map_key', 'Edificio Rivera Lara|106');
        $deleted->delete();

        $report = app(SyncCampusMap::class)->handle();

        expect($ofHidden->fresh()->building_id)->toBe($stray->id)
            ->and($orphan->fresh()->building_id)->toBe($stray->id)
            ->and($deleted->fresh()->trashed())->toBeTrue()
            ->and($report['rooms_moved'])->toBe(0)
            ->and($report['conflicts'])->toBe(['Salón 106: está borrado y cruza con Edificio Rivera Lara|106; se deja borrado.']);
    });

    it('en un ensayo reporta lo mismo que la corrida real y no escribe nada', function () {
        $room = Room::query()->firstWhere('map_key', 'Edificio Rivera Lara|105');
        $stray = Building::factory()->for($this->campusOne)->create();
        app(UpdateRoom::class)->handle($room, ['building_id' => $stray->id, 'map_key' => null]);
        $activity = Activity::count();

        $dry = app(SyncCampusMap::class)->handle(dryRun: true);

        expect($dry['follows_editor'])->toBeTrue()->and($dry['rooms_moved'])->toBe(1)->and($dry['buildings_deactivated'])->toBe(1)
            ->and($room->fresh())->building_id->toBe($stray->id)->map_key->toBeNull()
            ->and($stray->fresh()->is_active)->toBeTrue()
            ->and(Activity::count())->toBe($activity)
            ->and(app(SyncCampusMap::class)->handle())->toEqual($dry);
    });

    it('es idempotente: la segunda corrida no cambia nada', function () {
        $room = Room::query()->firstWhere('map_key', 'Edificio Rivera Lara|105');
        app(UpdateRoom::class)->handle($room, ['building_id' => Building::factory()->for($this->campusOne)->create()->id, 'map_key' => null]);
        app(SyncCampusMap::class)->handle();
        $snapshot = fn (): array => [Building::withTrashed()->orderBy('id')->get()->toArray(), Room::withTrashed()->orderBy('id')->get()->toArray(), Activity::count()];
        $first = $snapshot();

        $report = app(SyncCampusMap::class)->handle();

        expect($snapshot())->toEqual($first)
            ->and(array_filter($report, fn (mixed $value): bool => is_int($value) && $value !== 0))->toBe([]);
    });
});

<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\ImportCampusMap;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->actingAs(User::factory()->admin()->create());
    $this->import = fn (bool $dryRun = false): array => app(ImportCampusMap::class)->handle('C1', $dryRun);
});

it('MP-05: la carga inicial publica el mismo mapa que hoy sale de los archivos', function () {
    $report = ($this->import)();
    $live = json_decode(MapPublication::query()->where('is_live', true)->sole()->payload, true);
    // Por JSON, como lo recibe el visor: un -65.0 viaja como -65 y `toBe` distingue int de float.
    $legacy = json_decode(json_encode(app(CampusMapPayload::class)->build(app(LegacyCampusMap::class)->elements())), true);

    expect($report['created'])->toMatchArray(['terrain' => 1, 'building' => 25, 'walkway' => 384, 'entrance' => 44, 'green' => 5])
        ->and(array_sum($report['created']))->toBe(964)
        ->and($report['unlinked'])->toBe([])
        ->and($report['missing_buildings'])->toBe([])
        ->and($report['published'])->toBe(MapPublication::query()->where('is_live', true)->value('hash'))
        ->and($live['t'])->toBe($legacy['t'])->and($live['c'])->toBe($legacy['c'])->and($live['s'])->toBe($legacy['s'])
        ->and(array_column($live['b'], 'p', 'k'))->toBe(array_column($legacy['b'], 'p', 'k'))
        ->and(array_column($live['sp'], 'p'))->toBe(array_column($legacy['sp'], 'p'))
        ->and(array_column($live['sp'], 'k'))->toBe(array_column($legacy['sp'], 'k'))
        ->and($live['w'])->toBe($legacy['w'])->and($live['gr'])->toBe($legacy['gr'])
        ->and(array_column($live['d'], 'c'))->toBe(array_column($legacy['d'], 'c'));
});

it('MP-09: liga cada edificio y cada salón del mapa con su registro del catálogo', function () {
    ($this->import)();
    $classroom = MapElement::query()->where('kind', MapElementKind::Classroom)->where('key', '105')->sole();

    expect(MapElement::query()->where('kind', MapElementKind::Building)->whereNull('building_id')->count())->toBe(0)
        ->and($classroom->room->map_key)->toBe('Edificio Rivera Lara|105')
        ->and(MapElement::query()->whereIn('kind', [MapElementKind::Classroom, MapElementKind::Laboratory])->whereNull('room_id')->count())->toBe(0);
});

it('correrla otra vez no duplica ni vuelve a publicar', function () {
    ($this->import)();
    $elements = MapElement::count();
    $report = ($this->import)();

    expect(MapElement::count())->toBe($elements)
        ->and(array_sum($report['created']))->toBe(0)->and($report['skipped'])->toBe(964)
        ->and(MapPublication::count())->toBe(1);
});

it('con --dry-run dice lo que haría y no escribe nada', function () {
    $this->artisan('facilities:import-campus-map', ['--dry-run' => true])->expectsOutputToContain('Simulación')->assertSuccessful();

    expect(MapElement::count())->toBe(0)->and(MapPublication::count())->toBe(0)->and(Building::count())->toBe(0);
});

it('sin los archivos del mapa no importa nada y lo dice', function () {
    app()->instance(LegacyCampusMap::class, new LegacyCampusMap(app(MapProjection::class), app(MapGeometry::class), '/no/existe'));

    $this->artisan('facilities:import-campus-map')->expectsOutputToContain('No están los archivos del mapa en public/ubicatec/geo.')->assertFailed();

    expect(MapElement::count())->toBe(0)->and(Building::count())->toBe(0);
});

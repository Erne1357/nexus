<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\ImportCampusMap;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Actions\SyncCampusMap;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;

beforeEach(function () {
    $this->trees = count(json_decode(file_get_contents(public_path('ubicatec/geo/arboles.json')), true)['trees']);
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->actingAs(User::factory()->admin()->create());
    $this->import = fn (bool $dryRun = false): array => app(ImportCampusMap::class)->handle('C1', $dryRun);
});

it('MP-05: la carga inicial publica el mismo mapa que hoy sale de los archivos', function () {
    $report = ($this->import)();
    $live = json_decode(MapPublication::query()->where('is_live', true)->sole()->payload, true);
    // Por JSON, como lo recibe el visor: un -65.0 viaja como -65 y `toBe` distingue int de float.
    $payload = app(CampusMapPayload::class);
    $legacyJson = $payload->encode($payload->build(app(LegacyCampusMap::class)->elements()));
    $legacy = json_decode($legacyJson, true);

    expect($report['created'])->toMatchArray(['terrain' => 1, 'building' => 25, 'walkway' => 384, 'entrance' => 44, 'green' => 5, 'tree' => $this->trees])
        ->and(array_sum($report['created']))->toBe(964 + $this->trees)
        ->and($report['unlinked'])->toBe([])
        ->and($report['missing_buildings'])->toBe([])->and($report['omitted'])->toBe(0)
        ->and($report['published'])->toBe(MapPublication::query()->where('is_live', true)->value('hash'))
        // La publicación guardada es, byte por byte, la que sale de los archivos.
        ->and($report['published'])->toBe($payload->hash($legacyJson))
        ->and($live['t'])->toBe($legacy['t'])->and($live['c'])->toBe($legacy['c'])->and($live['s'])->toBe($legacy['s'])
        ->and(array_column($live['b'], 'p', 'k'))->toBe(array_column($legacy['b'], 'p', 'k'))
        ->and(array_column($live['sp'], 'p'))->toBe(array_column($legacy['sp'], 'p'))
        ->and(array_column($live['sp'], 'k'))->toBe(array_column($legacy['sp'], 'k'))
        ->and($live['w'])->toBe($legacy['w'])->and($live['gr'])->toBe($legacy['gr'])
        ->and(array_column($live['d'], 'c'))->toBe(array_column($legacy['d'], 'c'))
        ->and($live['tr'])->toBe($legacy['tr'])->and($live['tr'])->toHaveCount($this->trees);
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
        ->and(array_sum($report['created']))->toBe(0)->and($report['skipped'])->toBe(964 + $this->trees)
        ->and(MapPublication::count())->toBe(1);
});

it('MP-05: correrla otra vez no publica el borrador que el admin no ha publicado', function () {
    $published = ($this->import)()['published'];
    $this->travel(1)->minutes();
    $building = MapElement::query()->where('kind', MapElementKind::Building)->orderBy('position')->firstOrFail();
    app(UpdateMapElement::class)->handle($building, ['attributes' => ['description' => 'En remodelación']]);
    $this->travel(1)->minutes();

    $report = ($this->import)();

    expect(array_sum($report['created']))->toBe(0)
        ->and($report['published'])->toBe($published)
        ->and(MapPublication::query()->where('is_live', true)->sole()->hash)->toBe($published)
        ->and(MapPublication::count())->toBe(1)
        ->and(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBeGreaterThan(0);
});

it('MP-12: un borrador que rompe una regla detiene la carga con un error limpio, también en la simulación', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create(['attributes' => ['width' => 30]]);
    $message = "El mapa no se puede publicar: Andador {$walkway->key}: El ancho del andador va de 0.5 a 20 m. No se importó nada.";

    expect(fn () => ($this->import)(true))->toThrow(RuntimeException::class, $message);

    $this->artisan('facilities:import-campus-map')->expectsOutputToContain($message)->assertFailed();

    expect(MapElement::count())->toBe(1)->and(MapPublication::count())->toBe(0)->and(Building::count())->toBe(0);
});

it('con --dry-run dice lo que haría, con la etiqueta de cada tipo y la normalización del catálogo, y no escribe nada', function () {
    $this->artisan('facilities:import-campus-map', ['--dry-run' => true])
        ->expectsOutputToContain('Simulación')
        ->expectsOutputToContain('Creados: Terreno del campus')
        ->doesntExpectOutputToContain('Creados: terrain')
        ->expectsOutputToContain('Normalización del catálogo:')
        ->expectsOutputToContain('Edificios creados')
        ->assertSuccessful();

    expect(MapElement::count())->toBe(0)->and(MapPublication::count())->toBe(0)->and(Building::count())->toBe(0);
});

it('sin los archivos del mapa no importa nada y lo dice', function () {
    app()->instance(LegacyCampusMap::class, new LegacyCampusMap(app(MapProjection::class), app(MapGeometry::class), '/no/existe'));

    $this->artisan('facilities:import-campus-map')->expectsOutputToContain('No están los archivos del mapa en public/ubicatec/geo.')->assertFailed();

    expect(MapElement::count())->toBe(0)->and(Building::count())->toBe(0);
});

it('MP-09: un salón borrado del catálogo se importa sin liga y se reporta', function () {
    app(SyncCampusMap::class)->handle(false, null, 'C1');
    Room::query()->where('map_key', 'Edificio Rivera Lara|105')->sole()->delete();

    $report = ($this->import)();
    $classroom = MapElement::query()->where('kind', MapElementKind::Classroom)->where('key', '105')->sole();

    expect($report['unlinked'])->toBe(['Edificio Rivera Lara|105'])
        ->and($classroom->room_id)->toBeNull()
        ->and(array_sum($report['created']))->toBe(964 + $this->trees)
        ->and(MapPublication::query()->where('is_live', true)->count())->toBe(1);
});

it('con un edificio del mapa sin registro en el catálogo, la simulación lo lista y la corrida real no importa nada', function () {
    $dir = sys_get_temp_dir().'/mapa-'.uniqid();
    mkdir($dir);

    try {
        foreach (['piso0.json', 'piso1.json', 'piso2.json', 'accesos.json', 'arboles.json'] as $file) {
            copy(public_path("ubicatec/geo/{$file}"), "{$dir}/{$file}");
        }

        $square = fn (float $lng, float $lat): array => [[[$lng, $lat], [$lng + 0.00005, $lat], [$lng + 0.00005, $lat + 0.00005], [$lng, $lat + 0.00005], [$lng, $lat]]];
        $add = function (string $file, array $properties, array $ring) use ($dir): void {
            $json = json_decode(file_get_contents("{$dir}/{$file}"), true);
            $json['features'][] = ['type' => 'Feature', 'properties' => $properties, 'geometry' => ['type' => 'Polygon', 'coordinates' => $ring]];
            file_put_contents("{$dir}/{$file}", json_encode($json));
        };
        $add('piso0.json', ['kind' => 0, 'name' => 'Edificio Fantasma'], $square(-106.4228, 31.7216));
        $add('piso1.json', ['kind' => 6, 'name' => 'Oficina fantasma', 'building' => 'Edificio Fantasma'], $square(-106.42278, 31.72162));
        app()->instance(LegacyCampusMap::class, new LegacyCampusMap(app(MapProjection::class), app(MapGeometry::class), $dir));

        $dry = ($this->import)(true);

        expect($dry['missing_buildings'])->toBe(['Edificio Fantasma'])
            ->and($dry['omitted'])->toBe(1)
            ->and(array_sum($dry['created']))->toBe(964 + $this->trees)
            ->and($dry['published'])->not->toBeNull()
            ->and(fn () => ($this->import)())->toThrow(RuntimeException::class, 'Faltan en el catálogo los edificios: Edificio Fantasma. No se importó nada.')
            ->and(MapElement::count())->toBe(0)->and(MapPublication::count())->toBe(0)->and(Building::count())->toBe(0);
    } finally {
        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    }
});

it('la carga no recrea árboles si el campus ya tuvo, aunque estén eliminados', function () {
    ($this->import)();
    MapElement::withTrashed()->where('kind', MapElementKind::Tree)->forceDelete();
    // Un árbol eliminado cuya llave no está en el archivo: solo la guarda de «ya tuvo árboles» lo distingue de un campus nuevo.
    MapElement::factory()->for($this->campus)->tree()->create(['key' => 'extra'])->delete();

    $report = ($this->import)();

    expect($report['created'])->not->toHaveKey('tree')
        ->and($report['trees_kept'])->toBe($this->trees)->and($report['trees_refused'])->toBe(0)
        ->and(MapElement::query()->where('kind', MapElementKind::Tree)->count())->toBe(0)
        ->and(MapElement::withTrashed()->where('kind', MapElementKind::Tree)->count())->toBe(1);
});

it('MP-15: un árbol del archivo que hoy cae dentro de un edificio no se carga; la carga sigue y dice cuántos', function () {
    ($this->import)();
    // El primer árbol del archivo: el que le sigue está a 60 m.
    [$x, $z] = (new MapProjection)->toMeters(...MapElement::query()->where('kind', MapElementKind::Tree)->where('key', 'tree-1')->sole()->points[0]);
    MapElement::withTrashed()->where('kind', MapElementKind::Tree)->forceDelete();
    // Desde la primera carga alguien puso un edificio encima de ese árbol.
    MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Building, 'key' => 'Caseta nueva',
        'points' => mapLatLng([[$x - 3, $z - 3], [$x + 3, $z - 3], [$x + 3, $z + 3], [$x - 3, $z + 3]])]);

    expect(($this->import)(true))->toMatchArray(['created' => ['tree' => $this->trees - 1], 'trees_refused' => 1, 'trees_kept' => 0]);

    $this->artisan('facilities:import-campus-map')
        ->expectsOutputToContain('Árboles sin cargar: dentro de un edificio o fuera del terreno (MP-15)')
        ->expectsOutputToContain('Árboles sin cargar: el campus ya tuvo árboles (MP-15)')
        ->assertSuccessful();

    expect(MapElement::query()->where('kind', MapElementKind::Tree)->count())->toBe($this->trees - 1)
        ->and(MapElement::query()->where('kind', MapElementKind::Tree)->where('key', 'tree-1')->exists())->toBeFalse();
});

it('si la carga solo crea árboles y hay publicación viva, no publica', function () {
    ($this->import)();
    MapElement::withTrashed()->where('kind', MapElementKind::Tree)->forceDelete();
    // La viva se publica sin árboles: si la carga publicara, el hash sería otro.
    $published = app(PublishCampusMap::class)->handle($this->campus)->hash;

    $report = ($this->import)();

    expect($report['created'])->toBe(['tree' => $this->trees])
        ->and($report['published'])->toBe($published)
        ->and(MapPublication::query()->where('is_live', true)->sole()->hash)->toBe($published)
        ->and(MapPublication::count())->toBe(2);
});

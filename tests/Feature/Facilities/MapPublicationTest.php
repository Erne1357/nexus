<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\ActivateMapPublication;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Events\CampusMapPublished;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\CampusMapPayload;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| Publicar y activar (MP-05, MP-12): publicar convierte el borrador (`map_elements`) en una publicación guardada
| (`map_publications`), que desde entonces es la que muestra el mapa público de su campus; una anterior se puede volver a
| activar. Lo que no se ha publicado no se ve, y un borrador que rompe una regla no se publica.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create();
    $this->actingAs($this->admin = User::factory()->admin()->create());
    $this->publish = fn (): MapPublication => app(PublishCampusMap::class)->handle($this->campus);
});

it('MP-05: publicar guarda el JSON del borrador como la publicación viva y deja bitácora', function () {
    $publication = ($this->publish)();
    $payload = json_decode($publication->payload, true);

    expect($publication)->is_live->toBeTrue()->published_by->toBe($this->admin->id)
        ->and($payload['b'])->toHaveCount(1)
        ->and($payload['b'][0])->toMatchArray(['k' => $this->building->key, 'n' => $this->building->building->name, 'c' => $this->building->building->code])
        ->and(app(CampusMapPublicationQuery::class)->current($this->campus->id)['hash'])->toBe($publication->hash)
        ->and(Activity::query()->where('subject_id', $publication->id)->sole()->description)->toBe('Publicó el mapa del campus C1 (2 elementos)');
});

it('MP-05: lo oculto y lo de adentro de un edificio oculto no se publican', function () {
    MapElement::factory()->for($this->campus)->space($this->building)->create();
    MapElement::factory()->for($this->campus)->hidden()->create();
    app(UpdateMapElement::class)->handle($this->building, ['is_active' => false]);

    $payload = json_decode(($this->publish)()->payload, true);

    expect($payload['b'])->toBe([])->and($payload['sp'])->toBe([])->and($payload['gr'])->toBe([]);
});

it('MP-12: no publica un borrador que rompe una regla y dice qué elemento falla', function () {
    $space = MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9', 'kind' => MapElementKind::Office]);
    app(UpdateMapElement::class)->handle($this->building, ['points' => mapLatLng([[100, 100], [140, 100], [140, 120], [100, 120]])]);

    expect($this->publish)->toThrow(ValidationException::class, 'Oficina Cubículo 9: La esquina 1 queda fuera del contorno del edificio.')
        ->and(MapPublication::count())->toBe(0)
        ->and(app(MapElementQuery::class)->violations($this->campus->id))->toHaveCount(1);

    app(UpdateMapElement::class)->handle($space, ['is_active' => false]);
    expect(($this->publish)()->is_live)->toBeTrue();
});

it('no publica sin terreno', function () {
    app(UpdateMapElement::class)->handle($this->terrain, ['is_active' => false]);

    expect($this->publish)->toThrow(ValidationException::class, 'Falta el terreno del campus.');
});

it('una publicación anterior sigue disponible por su hash y se puede volver a activar', function () {
    $first = ($this->publish)();
    MapElement::factory()->for($this->campus)->create();
    $second = ($this->publish)();

    expect(app(CampusMapPublicationQuery::class)->find($first->hash))->toBe($first->payload)
        ->and(MapPublication::query()->where('is_live', true)->sole()->id)->toBe($second->id);

    app(ActivateMapPublication::class)->handle($first->fresh());

    expect(app(CampusMapPublicationQuery::class)->current($this->campus->id)['hash'])->toBe($first->hash)
        ->and(MapPublication::query()->where('is_live', true)->sole()->id)->toBe($first->id);
});

it('publicar sin cambios no crea otra publicación, y se conservan 20', function () {
    $first = ($this->publish)();
    expect(($this->publish)()->id)->toBe($first->id);

    foreach (range(1, 22) as $i) {
        MapElement::factory()->for($this->campus)->create();
        ($this->publish)();
    }

    expect(MapPublication::query()->where('campus_id', $this->campus->id)->count())->toBe(20)
        ->and(MapPublication::query()->where('is_live', true)->count())->toBe(1);
});

it('cuenta los cambios sin publicar', function () {
    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(2);
    $this->travel(1)->minutes();
    ($this->publish)();
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($this->building, ['attributes' => ['description' => 'Nuevo']]);

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(1);
});

it('la dirección de la publicación viva sale de leer solo su hash, y cambia al publicar y al activar', function () {
    $query = app(CampusMapPublicationQuery::class);
    $first = ($this->publish)();

    expect($query->url($this->campus->id))->toBe("/mapa/{$first->hash}.json")
        ->and(Cache::get("facilities:campus-map:live:{$this->campus->id}"))->toBe($first->hash)->toHaveLength(16);

    MapElement::factory()->for($this->campus)->create();
    $second = ($this->publish)();
    expect($query->url($this->campus->id))->toBe("/mapa/{$second->hash}.json");

    app(ActivateMapPublication::class)->handle($first->fresh());
    expect($query->url($this->campus->id))->toBe("/mapa/{$first->hash}.json");

    // Sin caché, la dirección se rehace con una sola consulta, que pide el hash y no el JSON.
    Cache::flush();
    DB::enableQueryLog();
    expect($query->url($this->campus->id))->toBe("/mapa/{$first->hash}.json");
    $queries = array_column(DB::getQueryLog(), 'query');

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toStartWith('select "hash" from "map_publications"')
        ->and(Cache::has("facilities:campus-map:pub:{$first->hash}"))->toBeFalse();
});

it('el borrador lleva el nombre y la clave del catálogo, un piso por omisión y, si se piden, los ids', function () {
    $space = MapElement::factory()->for($this->campus)->space($this->building)->create();
    $parking = MapElement::factory()->for($this->campus)->parking()->hidden()->create();
    MapElement::factory()->for($this->campus)->stallRow($parking)->create();
    MapElement::factory()->for($this->campus)->create(['kind' => MapElementKind::Building, 'key' => 'Caseta', 'name' => 'Caseta', 'attributes' => ['code' => 'CA']]);
    $this->building->building->update(['name' => 'Edificio renombrado']);

    $payload = app(CampusMapPayload::class)->build(app(MapElementQuery::class)->draft($this->campus->id, withIds: true), withIds: true);

    expect($payload['tid'])->toBe($this->terrain->id)
        ->and($payload['b'][0])->toMatchArray(['id' => $this->building->id, 'n' => 'Edificio renombrado', 'c' => $this->building->building->code])
        ->and($payload['b'][1])->toMatchArray(['k' => 'Caseta', 'n' => 'Caseta', 'c' => 'CA', 'fl' => 1])
        ->and($payload['sp'][0])->toMatchArray(['id' => $space->id, 'b' => $this->building->key])
        ->and($payload['st'])->toBe([])
        ->and(app(MapElementQuery::class)->draft($this->campus->id)->pluck('id')->filter()->all())->toBe([]);
});

it('publicar avisa con CampusMapPublished; publicar sin cambios no avisa ni deja otra bitácora', function () {
    Event::fake([CampusMapPublished::class]);
    $publication = ($this->publish)();
    ($this->publish)();

    Event::assertDispatchedTimes(CampusMapPublished::class, 1);
    Event::assertDispatched(CampusMapPublished::class, fn (CampusMapPublished $event): bool => $event->publication->is($publication));
    expect(Activity::query()->where('subject_id', $publication->id)->count())->toBe(1);
});

it('activar deja bitácora con la fecha y hora de la publicación; activar la que ya está viva no hace nada', function () {
    $this->travelTo('2026-12-04 18:30:00');
    $first = ($this->publish)();
    MapElement::factory()->for($this->campus)->create();
    $second = ($this->publish)();

    app(ActivateMapPublication::class)->handle($second->fresh());
    expect(Activity::query()->where('subject_id', $second->id)->count())->toBe(1);

    app(ActivateMapPublication::class)->handle($first->fresh());
    expect(Activity::query()->where('subject_id', $first->id)->orderBy('id')->pluck('description')->all())
        ->toBe(['Publicó el mapa del campus C1 (2 elementos)', 'Activó la publicación del mapa del 04/12/2026 18:30']);
});

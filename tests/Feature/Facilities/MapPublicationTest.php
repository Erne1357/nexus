<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\ActivateMapPublication;
use App\Modules\Facilities\Actions\DeleteMapElement;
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

it('MP-05: lo que se edita después de publicar no se ve hasta volver a publicar', function () {
    $query = app(CampusMapPublicationQuery::class);
    $first = ($this->publish)();
    app(UpdateMapElement::class)->handle($this->building, ['attributes' => ['description' => 'Aulas nuevas']]);

    $live = $query->current($this->campus->id);

    expect($live['hash'])->toBe($first->hash)->and($live['json'])->not->toContain('Aulas nuevas');

    $second = ($this->publish)();
    $live = $query->current($this->campus->id);

    expect($second->hash)->not->toBe($first->hash)
        ->and($live['hash'])->toBe($second->hash)->and($live['json'])->toContain('Aulas nuevas');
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
    // UpdateMapElement no oculta el terreno: para un campus sin terreno se quita directo del borrador.
    $this->terrain->delete();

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
    DB::disableQueryLog();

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

it('la dirección de un campus sin publicación viva consulta la base una vez, no en cada llamada, y publicar la cambia', function () {
    $query = app(CampusMapPublicationQuery::class);
    $legacy = $query->url();

    DB::enableQueryLog();
    expect($query->url($this->campus->id))->toBe($legacy)
        ->and($query->url($this->campus->id))->toBe($legacy);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toStartWith('select "hash" from "map_publications"');

    $publication = ($this->publish)();
    expect($query->url($this->campus->id))->toBe("/mapa/{$publication->hash}.json");
});

it('publicar un borrador igual a lo publicado no crea otra publicación y deja los cambios sin publicar en 0', function () {
    $space = MapElement::factory()->for($this->campus)->space($this->building)->create();
    app(UpdateMapElement::class)->handle($this->building, ['is_active' => false]);
    $this->travel(1)->minutes();
    $first = ($this->publish)();
    $this->travel(1)->minutes();
    // El espacio ya estaba fuera de la publicación (su edificio está oculto): ocultarlo no cambia el JSON.
    app(UpdateMapElement::class)->handle($space, ['is_active' => false]);

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(1);

    $this->travel(1)->minutes();

    expect(($this->publish)()->id)->toBe($first->id)
        ->and(MapPublication::count())->toBe(1)
        ->and(Activity::query()->where('subject_id', $first->id)->count())->toBe(1)
        ->and(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(0);
});

it('un elemento oculto que se editó cuenta como cambio sin publicar', function () {
    $hidden = MapElement::factory()->for($this->campus)->hidden()->create();
    $this->travel(1)->minutes();
    ($this->publish)();
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($hidden, ['name' => 'Jardín']);

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(1);
});

it('al volver a una publicación anterior vuelve a contar lo editado desde que estuvo al día', function () {
    $hidden = MapElement::factory()->for($this->campus)->hidden()->create();
    $this->travel(1)->minutes();
    $first = ($this->publish)();
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($hidden, ['name' => 'Jardín']);
    $this->travel(1)->minutes();
    // Sin cambios en el JSON: la primera publicación queda al día con el borrador a esta hora.
    ($this->publish)();
    $this->travel(1)->minutes();
    MapElement::factory()->for($this->campus)->create();
    ($this->publish)();

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(0);

    app(ActivateMapPublication::class)->handle($first->fresh());

    // Cuenta el elemento que se agregó después; el oculto se editó antes de que la primera quedara al día.
    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(1);
});

it('una publicación viva sin fecha de al día cuenta los cambios desde que se creó', function () {
    MapPublication::factory()->for($this->campus)->live()->create(['synced_at' => null, 'created_at' => now()->addMinute()]);

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(0);
});

it('MP-12: la falta de un elemento sin nombre lo nombra por su llave', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create(['attributes' => ['width' => 30]]);

    expect($this->publish)->toThrow(function (ValidationException $exception) use ($walkway) {
        expect($exception->errors()['map'])->toBe(["Andador {$walkway->key}: El ancho del andador va de 0.5 a 20 m."]);
    });
});

it('MP-05: las filas de cajones de un estacionamiento que no se publica tampoco se publican', function () {
    $hidden = MapElement::factory()->for($this->campus)->parking()->hidden()->create();
    $inside = MapElement::factory()->for($this->campus)->parking()->create(['building_id' => $this->building->building_id, 'floor' => 1]);
    MapElement::factory()->for($this->campus)->stallRow($hidden)->create();
    MapElement::factory()->for($this->campus)->stallRow($inside)->create();
    // El estacionamiento interior sigue activo, pero sale de la publicación con su edificio.
    app(UpdateMapElement::class)->handle($this->building, ['is_active' => false]);

    $payload = json_decode(($this->publish)()->payload, true);

    expect($payload['st'])->toBe([])->and($payload['sp'])->toBe([])->and($payload['g'])->toBe([]);
});

it('MP-12: publicar lee el borrador una sola vez, así lo que revisa es lo que publica', function () {
    MapElement::factory()->for($this->campus)->space($this->building)->create();

    DB::enableQueryLog();
    ($this->publish)();
    $reads = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'from "map_elements"'));
    DB::disableQueryLog();

    expect($reads)->toHaveCount(1);
});

it('MP-07: eliminar cuenta como cambio sin publicar y la publicación nueva no trae el elemento', function () {
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $this->travel(1)->minutes();
    $first = ($this->publish)();

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(0);

    $this->travel(1)->minutes();
    app(DeleteMapElement::class)->handle($walkway);

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(1);

    $this->travel(1)->minutes();

    expect(($this->publish)()->hash)->not->toBe($first->hash)
        ->and(app(MapElementQuery::class)->draft($this->campus->id)->pluck('key'))->not->toContain($walkway->key);
});

it('MP-14: una jardinera que quedó encimada con un edificio impide publicar', function () {
    MapElement::factory()->for($this->campus)->planter()->create();
    // El edificio se mueve encima de la jardinera (de [100, 40] a [104, 44]): ya no hay quien la rechace.
    app(UpdateMapElement::class)->handle($this->building, ['points' => mapLatLng([[90, 30], [130, 30], [130, 50], [90, 50]])]);

    expect($this->publish)->toThrow(ValidationException::class, 'Una jardinera va dentro del terreno y sin encimarse con un edificio.')
        ->and(MapPublication::count())->toBe(0)
        ->and(app(MapElementQuery::class)->violations($this->campus->id))->toHaveCount(1);
});

it('MP-15: un árbol que quedó dentro de un edificio no impide publicar, no se publica y el borrador del editor sí lo trae', function () {
    $query = app(MapElementQuery::class);
    $inside = MapElement::factory()->for($this->campus)->tree()->create(['points' => mapLatLng([[60, 10]])]);
    $outside = MapElement::factory()->for($this->campus)->tree()->create(['points' => mapLatLng([[-60, 10]])]);
    // El edificio se mueve encima del árbol: ya no hay quien lo rechace.
    app(UpdateMapElement::class)->handle($this->building, ['points' => mapLatLng([[50, 0], [90, 0], [90, 20], [50, 20]])]);

    $payload = json_decode(($this->publish)()->payload, true);

    expect($payload['v'])->toBe(2)
        ->and(array_map(fn (array $tree): array => [round($tree[0]), round($tree[1])], $payload['tr']))->toEqual([[-60, 10]])
        ->and($query->markedTrees($this->campus->id))->toBe([$inside->id])
        ->and($query->draft($this->campus->id, true)->where('kind', MapElementKind::Tree)->pluck('id')->all())->toContain($inside->id, $outside->id)
        ->and($query->startsAtOrigin($this->campus->id))->toBeTrue();
});

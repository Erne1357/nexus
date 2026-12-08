<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use App\Modules\Facilities\Support\CampusMapPayload;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Support\Facades\Cache;

/*
| La publicación del mapa del campus por su hash (1.105): `GET /mapa/<hash>.json`, solo con sesión. El hash va en la
| dirección, así que el navegador la guarda para siempre; un hash que no es el de una publicación es 404. En la caché el
| hash va aparte del JSON, para que el Inicio no cargue el JSON solo por saber su dirección.
*/

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->current = app(CampusMapPublicationQuery::class)->current();
});

it('sin sesión no entrega la publicación', function () {
    $this->get("/mapa/{$this->current['hash']}.json")->assertRedirect(route('login'));
});

it('sin sesión, una petición XHR recibe 401 sin redirigir ni guardar la dirección a la que volver', function () {
    // fetch manda Accept: */*, no el Accept de página del cliente de pruebas.
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])->get("/mapa/{$this->current['hash']}.json")
        ->assertUnauthorized()->assertSessionMissing('url.intended');
});

it('MP-05: entrega la publicación vigente con caché para siempre', function () {
    $response = $this->actingAs($this->user)->get(app(CampusMapPublicationQuery::class)->url());

    $response->assertOk()->assertHeader('Content-Type', 'application/json')->assertJsonPath('v', 2)->assertJsonCount(25, 'b');
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=31536000')->toContain('immutable');
});

it('MP-05: entrega una publicación guardada por su hash, también la que ya no está viva', function () {
    $campus = Campus::factory()->create();
    MapElement::factory()->for($campus)->terrain()->create();
    $first = app(PublishCampusMap::class)->handle($campus);
    MapElement::factory()->for($campus)->create();
    $second = app(PublishCampusMap::class)->handle($campus);

    $this->actingAs($this->user)->get("/mapa/{$second->hash}.json")->assertOk()->assertContent($second->payload);
    $this->actingAs($this->user)->get("/mapa/{$first->hash}.json")->assertOk()->assertContent($first->payload);

    expect($first->fresh()->is_live)->toBeFalse()->and($first->hash)->not->toBe($second->hash);
});

it('responde 404 a un hash que no existe', function () {
    $this->actingAs($this->user)->get('/mapa/0000000000000000.json')->assertNotFound();
});

it('guarda el hash por la huella de los archivos y el JSON por su hash', function () {
    Cache::flush();
    $url = app(CampusMapPublicationQuery::class)->url();
    $hash = Cache::get('facilities:campus-map:legacy:v'.CampusMapPayload::VERSION.':'.app(LegacyCampusMap::class)->signature());

    expect($hash)->toBeString()->toBe($this->current['hash'])
        ->and($url)->toBe("/mapa/{$hash}.json")
        ->and(Cache::get('facilities:campus-map:pub:'.$hash))->toBeString()
        ->toBe($this->actingAs($this->user)->get($url)->assertOk()->getContent());
});

it('si el JSON ya no está en la caché, la dirección no lo lee y la ruta lo vuelve a armar', function () {
    $hash = $this->current['hash'];
    Cache::forget('facilities:campus-map:pub:'.$hash);

    expect(app(CampusMapPublicationQuery::class)->url())->toBe("/mapa/{$hash}.json")
        ->and(Cache::has('facilities:campus-map:pub:'.$hash))->toBeFalse();

    $this->actingAs($this->user)->get("/mapa/{$hash}.json")->assertOk()->assertContent($this->current['json']);

    expect(Cache::get('facilities:campus-map:pub:'.$hash))->toBe($this->current['json']);
});

it('sin archivos actuales ni publicación no hay dirección del mapa', function () {
    // LegacyCampusMap es final (Mockery no la imita): una instancia real que apunta a una carpeta que no existe.
    $this->app->instance(LegacyCampusMap::class, new LegacyCampusMap(app(MapProjection::class), app(MapGeometry::class), '/no/existe'));

    expect(app(CampusMapPublicationQuery::class)->current())->toBeNull()
        ->and(app(CampusMapPublicationQuery::class)->url())->toBeNull();
});

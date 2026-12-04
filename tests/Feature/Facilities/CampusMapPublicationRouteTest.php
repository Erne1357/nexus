<?php

use App\Modules\Core\Models\User;
use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use App\Modules\Facilities\Support\LegacyCampusMap;
use App\Modules\Facilities\Support\MapGeometry;
use App\Modules\Facilities\Support\MapProjection;

/*
| La publicación del mapa del campus por su hash (1.105): `GET /mapa/<hash>.json`, solo con sesión. El hash va en la
| dirección, así que el navegador la guarda para siempre; un hash que no es el de una publicación es 404.
*/

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->current = app(CampusMapPublicationQuery::class)->current();
});

it('sin sesión no entrega la publicación', function () {
    $this->get("/mapa/{$this->current['hash']}.json")->assertRedirect(route('login'));
});

it('MP-05: entrega la publicación vigente con caché para siempre', function () {
    $response = $this->actingAs($this->user)->get(app(CampusMapPublicationQuery::class)->url());

    $response->assertOk()->assertHeader('Content-Type', 'application/json')->assertJsonPath('v', 1)->assertJsonCount(25, 'b');
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=31536000')->toContain('immutable');
});

it('responde 404 a un hash que no existe', function () {
    $this->actingAs($this->user)->get('/mapa/0000000000000000.json')->assertNotFound();
});

it('sin archivos actuales ni publicación no hay dirección del mapa', function () {
    // LegacyCampusMap es final (Mockery no la imita): una instancia real que apunta a una carpeta que no existe.
    $this->app->instance(LegacyCampusMap::class, new LegacyCampusMap(app(MapProjection::class), app(MapGeometry::class), '/no/existe'));

    expect(app(CampusMapPublicationQuery::class)->current())->toBeNull()
        ->and(app(CampusMapPublicationQuery::class)->url())->toBeNull();
});

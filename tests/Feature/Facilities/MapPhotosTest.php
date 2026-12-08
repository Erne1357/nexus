<?php

use App\Modules\Core\Exceptions\InvalidPhoto;
use App\Modules\Core\Exceptions\PhotoNotSaved;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapPhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| La foto de un elemento del mapa (1.105): se guarda achicada a 1280 px de ancho en el disco `map_photos` y se sirve solo
| con sesión, con la caché para siempre porque la versión va en la dirección.
*/

beforeEach(function () {
    Storage::fake('map_photos');
    $this->element = MapElement::factory()->for(Campus::factory()->create(['code' => 'C1']))->building()->create();
    // El archivo falso se borra al soltar el UploadedFile: se guarda hasta el final de la prueba.
    $this->uploads = [];
    $this->image = function (int $w, int $h): string {
        $this->uploads[] = $upload = UploadedFile::fake()->image('foto.png', $w, $h);

        return $upload->getPathname();
    };
});

it('guarda la foto achicada a 1280 px de ancho y da su ruta', function () {
    $path = app(MapPhotos::class)->store($this->element, ($this->image)(3000, 2000));
    $file = Storage::disk('map_photos')->files($this->element->id)[0];
    [$width, $height] = getimagesizefromstring(Storage::disk('map_photos')->get($file));

    expect($path)->toMatch("#^/mapa/foto/{$this->element->id}/\d{14}$#")
        ->and([$width, $height])->toBe([1280, 853])
        ->and($file)->toEndWith('.jpg');
});

it('no agranda una foto chica', function () {
    app(MapPhotos::class)->store($this->element, ($this->image)(800, 600));

    expect(getimagesizefromstring(Storage::disk('map_photos')->get(Storage::disk('map_photos')->files($this->element->id)[0]))[0])->toBe(800);
});

it('rechaza lo que no es imagen y no guarda nada', function () {
    $this->uploads[] = $upload = UploadedFile::fake()->create('notas.jpg', 10, 'text/plain');
    $text = $upload->getPathname();

    expect(fn () => app(MapPhotos::class)->store($this->element, $text))->toThrow(InvalidPhoto::class)
        ->and(Storage::disk('map_photos')->allFiles())->toBe([]);
});

it('una foto nueva no borra la anterior y da otra ruta', function () {
    $this->travelTo(now()->startOfSecond());
    $first = app(MapPhotos::class)->store($this->element, ($this->image)(900, 600));
    $this->travel(2)->seconds();
    $second = app(MapPhotos::class)->store($this->element, ($this->image)(900, 600));

    expect($second)->not->toBe($first)
        ->and(Storage::disk('map_photos')->files($this->element->id))->toHaveCount(2);
});

it('lanza PhotoNotSaved cuando el disco no deja escribir', function (string $failure) {
    $failure === 'false' ? failingDisk('map_photos', ['put']) : throwingDisk('map_photos', ['put']);

    expect(fn () => app(MapPhotos::class)->store($this->element, ($this->image)(900, 600)))->toThrow(PhotoNotSaved::class);
})->with(['put devuelve false' => 'false', 'put lanza' => 'throws']);

it('sirve la foto solo con sesión y con caché para siempre', function () {
    $path = app(MapPhotos::class)->store($this->element, ($this->image)(900, 600));

    $this->get($path)->assertRedirect(route('login'));
    $response = $this->actingAs(User::factory()->admin()->create())->get($path)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($response->headers->get('Cache-Control'))->toContain('immutable');
    $this->get("/mapa/foto/{$this->element->id}/20000101000000")->assertNotFound();
});

it('sirve la foto de un elemento oculto', function () {
    $path = app(MapPhotos::class)->store($this->element, ($this->image)(900, 600));
    $this->element->forceFill(['is_active' => false])->save();

    $this->actingAs(User::factory()->admin()->create())->get($path)->assertOk();
});

it('un elemento borrado, desconocido o una versión que no es de 14 dígitos es 404', function () {
    $path = app(MapPhotos::class)->store($this->element, ($this->image)(900, 600));
    $admin = User::factory()->admin()->create();
    $version = basename($path);

    $this->actingAs($admin)->get("/mapa/foto/{$this->element->id}/123")->assertNotFound();
    $this->actingAs($admin)->get("/mapa/foto/00000000-0000-7000-8000-000000000000/{$version}")->assertNotFound();

    $this->element->delete();
    $this->actingAs($admin)->get($path)->assertNotFound();
});

it('un elemento que no es un UUID es 404', function () {
    $this->actingAs(User::factory()->admin()->create())->get('/mapa/foto/abc/20260101000000')->assertNotFound();
});

it('borra una foto por su ruta web y no toca nada que no sea de una foto del mapa', function () {
    $path = app(MapPhotos::class)->store($this->element, ($this->image)(900, 600));
    Storage::disk('map_photos')->put('x/nota.txt', 'x');

    app(MapPhotos::class)->delete('/mapa/foto/../../etc/passwd');
    app(MapPhotos::class)->delete('/mapa/foto/x/nota');
    expect(Storage::disk('map_photos')->allFiles())->toHaveCount(2);

    app(MapPhotos::class)->delete($path);

    expect(Storage::disk('map_photos')->allFiles())->toBe(['x/nota.txt']);
});

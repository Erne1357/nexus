<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/*
| Las URL de antes de pasarlas al español (ADR-0045): cada una lleva con 301 a la nueva, con los parámetros del camino y
| la consulta completa. Las firmadas revisan su firma original y llevan a la nueva firmada otra vez.
*/

/**
 * Una URL vieja firmada como la firmaba Laravel (absoluta, con `expires`), sin ruta con nombre que la arme.
 */
function legacySignedUrl(string $path, int $expires): string
{
    $url = url($path).'?expires='.$expires;

    return $url.'&signature='.hash_hmac('sha256', $url, config('app.key'));
}

it('lleva cada URL vieja a la nueva con 301, sus parámetros y su consulta', function (string $old, string $new) {
    $this->get($old)->assertStatus(301)->assertRedirect($new);
})->with([
    'carga académica' => ['/academic-load/inbox?modalidad=PRES&campus=C2', '/bandeja?modalidad=PRES&campus=C2'],
    'oferta del SII' => ['/academic-load/sii-offer?carga=5', '/oferta-del-sii?carga=5'],
    'horarios' => ['/scheduling/editor?grupo=7', '/editor-de-horarios?grupo=7'],
    'motor' => ['/solver/runs?corrida=5', '/corridas-del-motor?corrida=5'],
    'asignación' => ['/staffing/carga-actual', '/carga-actual'],
    'académico con parámetro' => ['/academic/plans/0190-aaaa', '/planes-de-estudio/0190-aaaa'],
    'validación de catálogos' => ['/catalog-validation?department=9', '/validacion/catalogos?department=9'],
    'plan en validación' => ['/catalog-validation/plans/0190-aaaa', '/validacion/catalogos/planes/0190-aaaa'],
    'instalaciones' => ['/facilities/map/draft.json', '/editor-del-mapa/borrador.json'],
    'importaciones' => ['/imports/batches/0190-bbbb/errors', '/importaciones/lotes/0190-bbbb/errores'],
    'docentes' => ['/faculty/teachers/0190-cccc/availability?x=1', '/docentes/0190-cccc/disponibilidad?x=1'],
    'alumnos' => ['/students/0190-dddd?tab=kardex', '/alumnos/0190-dddd?tab=kardex'],
    'mis datos' => ['/my-record/foto', '/mi-espacio/mis-datos/foto'],
    'personas' => ['/people/0190-eeee', '/personas/0190-eeee'],
    'restablecer contraseña' => ['/reset-password?token=abc&username=ana', '/restablecer-contrasena?token=abc&username=ana'],
    'cambiar contraseña' => ['/user/password', '/cambiar-contrasena'],
]);

it('la consulta no pisa los parámetros del camino', function () {
    $this->get('/people/0190-eeee?user=otro')->assertRedirect('/personas/0190-eeee');
});

it('la foto vieja con firma válida lleva a la nueva firmada otra vez, con la misma caducidad', function () {
    $expires = now()->addHour()->getTimestamp();

    $location = $this->get(legacySignedUrl('/students/0190-dddd/foto/v1', $expires))->assertStatus(301)->headers->get('Location');

    $request = Request::create($location);
    expect($request->getPathInfo())->toBe('/alumnos/0190-dddd/foto/v1')
        ->and((int) $request->query('expires'))->toBe($expires)
        ->and(URL::hasValidSignature($request))->toBeTrue();
});

it('la foto vieja con la firma rota o vencida responde 403', function (string $url) {
    $this->get($url)->assertForbidden();
})->with([
    'rota' => fn () => legacySignedUrl('/students/0190-dddd/foto/v1', now()->addHour()->getTimestamp()).'0',
    'vencida' => fn () => legacySignedUrl('/students/0190-dddd/foto/v1', now()->subMinute()->getTimestamp()),
    'sin firma' => '/students/0190-dddd/foto/v1',
]);

it('la invitación vieja con firma válida lleva a la nueva firmada otra vez', function () {
    $location = $this->get(legacySignedUrl('/access/0190-ffff/HUELLA', now()->addDay()->getTimestamp()))->assertStatus(301)->headers->get('Location');

    expect(Request::create($location)->getPathInfo())->toBe('/acceso/0190-ffff/HUELLA')
        ->and(URL::hasValidSignature(Request::create($location)))->toBeTrue();
});

it('la invitación vieja con la firma rota lleva a la nueva sin firma válida, que la cierra con 403', function () {
    $response = $this->get(legacySignedUrl('/access/0190-ffff/HUELLA', now()->addDay()->getTimestamp()).'0')->assertStatus(301);

    expect(URL::hasValidSignature(Request::create($response->headers->get('Location'))))->toBeFalse();
    $this->followingRedirects()->get(legacySignedUrl('/access/0190-ffff/HUELLA', now()->addDay()->getTimestamp()).'0')->assertForbidden();
});

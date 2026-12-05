<?php

use App\Modules\Facilities\Support\MapCoordinate;

it('lee lo que se copia de Google Maps', function (string $text) {
    expect(MapCoordinate::parse($text))->toBe([31.720694, -106.423461]);
})->with(['31.720694, -106.423461', ' 31.720694,-106.423461 ', '(31.720694, -106.423461)']);

it('rechaza lo que no es un par latitud, longitud', function (string $text) {
    expect(MapCoordinate::parse($text))->toBeNull();
})->with([
    'vacío' => '', 'un solo número' => '31.720694', 'par invertido' => '-106.423461, 31.720694',
    'coma decimal' => '31,720694, -106,423461', 'grados y minutos' => '31°43\'14.5"N 106°25\'24.5"W',
    'texto de más' => '31.720694, -106.423461 norte', 'tres números' => '31.7, -106.4, 12',
]);

it('escribe una coordenada con 6 decimales', function () {
    expect(MapCoordinate::format(31.7206941234, -106.4234609))->toBe('31.720694, -106.423461');
});

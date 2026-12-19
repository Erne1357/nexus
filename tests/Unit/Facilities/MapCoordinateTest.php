<?php

use App\Modules\Facilities\Support\MapCoordinate;

it('lee lo que se copia de Google Maps', function (string $text) {
    expect(MapCoordinate::parse($text))->toBe([31.720694, -106.423461]);
})->with([
    '31.720694, -106.423461', ' 31.720694,-106.423461 ', '(31.720694, -106.423461)',
    // El espacio de no separación (U+00A0) que pegan las hojas de cálculo y algunas páginas.
    'espacio de no separación después de la coma' => "31.720694,\u{00A0}-106.423461",
    'espacios de no separación alrededor' => "\u{00A0}31.720694, -106.423461\u{00A0}",
    'espacios de no separación entre paréntesis' => "(\u{00A0}31.720694\u{00A0},\u{00A0}-106.423461\u{00A0})",
]);

it('rechaza un texto que no es UTF-8 válido', function () {
    expect(MapCoordinate::parse("31.720694, -106.423461\xA0"))->toBeNull();
});

it('rechaza lo que no es un par latitud, longitud', function (string $text) {
    expect(MapCoordinate::parse($text))->toBeNull();
})->with([
    'vacío' => '', 'un solo número' => '31.720694', 'par invertido' => '-106.423461, 31.720694',
    'coma decimal' => '31,720694, -106,423461', 'grados y minutos' => '31°43\'14.5"N 106°25\'24.5"W',
    'texto de más' => '31.720694, -106.423461 norte', 'tres números' => '31.7, -106.4, 12',
    'dígitos de otro alfabeto' => '٣١.٧٢٠٦٩٤, -١٠٦.٤٢٣٤٦١',
]);

it('escribe una coordenada con 6 decimales', function () {
    expect(MapCoordinate::format(31.7206941234, -106.4234609))->toBe('31.720694, -106.423461');
});

it('escribe el punto decimal aunque la configuración regional use coma', function () {
    $previous = setlocale(LC_NUMERIC, '0');
    // Solo cambia algo donde haya una configuración regional con coma instalada; el contenedor de pruebas trae solo C.
    setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'es_ES.UTF-8', 'fr_FR.UTF-8');

    try {
        expect(MapCoordinate::format(31.720694, -106.423461))->toBe('31.720694, -106.423461');
    } finally {
        setlocale(LC_NUMERIC, $previous);
    }
});

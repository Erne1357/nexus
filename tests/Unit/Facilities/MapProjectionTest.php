<?php

use App\Modules\Facilities\Support\MapProjection;

it('proyecta latitud y longitud a metros con el origen del Campus I', function () {
    $projection = new MapProjection;

    expect($projection->toMeters(31.719543, -106.421424))->toEqualWithDelta([0.0, 0.0], 0.0001)
        ->and($projection->toMeters(31.720543, -106.421424))->toEqualWithDelta([0.0, -110.54], 0.0001)
        ->and($projection->toMeters(31.719543, -106.420424))->toEqualWithDelta([94.6923, 0.0], 0.0001)
        ->and($projection->toMeters(31.721530926714863, -106.42312029970506))->toEqualWithDelta([-160.63, -219.75], 0.005);
});

it('regresa de metros a latitud y longitud sin perder un centímetro', function () {
    $projection = new MapProjection;
    [$lat, $lng] = $projection->toLatLng(-289.55, -62.9);

    expect([$lat, $lng])->toEqualWithDelta([31.7201120, -106.4244818], 0.0000002)
        ->and($projection->toMeters($lat, $lng))->toEqualWithDelta([-289.55, -62.9], 0.0001)
        ->and($projection->metersFromOrigin(31.720543, -106.421424))->toEqualWithDelta(110.54, 0.0001);
});

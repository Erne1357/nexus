<?php

use App\Modules\Facilities\Support\MapGeometry;

beforeEach(function () {
    $this->geometry = new MapGeometry;
    $this->square = [[0, 0], [10, 0], [10, 10], [0, 10]];
});

it('sabe si un punto cae dentro y a qué distancia queda del contorno', function () {
    expect($this->geometry->contains($this->square, [5, 5]))->toBeTrue()
        ->and($this->geometry->contains($this->square, [10.3, 5]))->toBeFalse()
        ->and($this->geometry->distanceOutside($this->square, [5, 5]))->toBe(0.0)
        ->and($this->geometry->distanceOutside($this->square, [10.3, 5]))->toEqualWithDelta(0.3, 0.0001)
        ->and($this->geometry->distanceToOutline($this->square, [5, 5]))->toEqualWithDelta(5.0, 0.0001);
});

it('calcula área, centroide y envolvente', function () {
    expect($this->geometry->area($this->square))->toEqualWithDelta(100.0, 0.0001)
        ->and($this->geometry->area([[0, 0], [5, 5], [10, 10]]))->toEqualWithDelta(0.0, 0.0001)
        ->and($this->geometry->centroid($this->square))->toEqualWithDelta([5.0, 5.0], 0.0001)
        ->and($this->geometry->convexHull([[0, 0], [10, 0], [10, 10], [0, 10], [5, 5]]))->toBe([[0, 0], [10, 0], [10, 10], [0, 10]]);
});

it('desplaza un contorno hacia afuera con distancia negativa y hacia adentro con positiva, como offsetPoly', function () {
    expect($this->geometry->offset($this->square, -1))->toEqualWithDelta([[-1, -1], [11, -1], [11, 11], [-1, 11]], 0.0001)
        ->and($this->geometry->offset($this->square, 1))->toEqualWithDelta([[1, 1], [9, 1], [9, 9], [1, 9]], 0.0001);
});

it('gira un punto alrededor de un centro', function () {
    expect($this->geometry->rotate([10, 0], [0, 0], 180))->toEqualWithDelta([-10.0, 0.0], 0.0001);
});

it('polygonsOverlap: separados no, una esquina adentro sí, en cruz sí, uno dentro del otro sí', function () {
    $overlap = fn (array $p, array $q): bool => $this->geometry->polygonsOverlap($p, $q);

    expect($overlap($this->square, [[20, 0], [30, 0], [30, 10], [20, 10]]))->toBeFalse()
        ->and($overlap($this->square, [[5, 5], [15, 5], [15, 15], [5, 15]]))->toBeTrue()
        ->and($overlap([[0, 4], [10, 4], [10, 6], [0, 6]], [[4, 0], [6, 0], [6, 10], [4, 10]]))->toBeTrue()
        ->and($overlap($this->square, [[2, 2], [4, 2], [4, 4], [2, 4]]))->toBeTrue()
        ->and($this->geometry->segmentsCross([0, 0], [10, 10], [0, 10], [10, 0]))->toBeTrue()
        ->and($this->geometry->segmentsCross([0, 0], [1, 1], [5, 0], [6, 1]))->toBeFalse();
});

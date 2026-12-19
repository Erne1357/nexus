<?php

use App\Modules\Solver\Contract\ContractException;
use App\Modules\Solver\Contract\SoftWeights;

it('contrato v1: las reglas blandas del motor son exactamente SC-01 a SC-09 (ampliar el catálogo exige subir la versión del contrato)', function () {
    expect(SoftWeights::rules())->toBe(array_map(fn (int $n) => sprintf('SC-%02d', $n), range(1, 9)));
});

it('contrato v1: rechaza una regla blanda fuera de SC-01 a SC-09', function () {
    SoftWeights::fromArray(['SC-10' => 1]);
})->throws(ContractException::class);

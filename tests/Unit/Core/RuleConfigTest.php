<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Support\RuleConfig;

/*
| RuleConfig (RC-01, RC-02, S8, S9, S11): valor inmutable, sin base. Departamentos ficticios «A» y «B».
*/

it('RC-01: la base manda cuando no hay departamentos (C5)', function () {
    $config = new RuleConfig(['HC-05' => RuleState::Warns], [], [], []);

    expect($config->stateFor('HC-05'))->toBe(RuleState::Warns);
});

it('RC-02: la excepción reemplaza a la base para su departamento y entre departamentos manda el más estricto (C1, C5)', function () {
    $config = new RuleConfig(['HC-05' => RuleState::Blocks], ['A' => ['HC-05' => RuleState::Off]], [], []);

    expect($config->stateFor('HC-05', ['A']))->toBe(RuleState::Off)
        ->and($config->stateFor('HC-05'))->toBe(RuleState::Blocks)
        ->and($config->stateFor('HC-05', ['A', 'B']))->toBe(RuleState::Blocks);

    $open = new RuleConfig(['HC-05' => RuleState::Off], ['A' => ['HC-05' => RuleState::Warns], 'B' => ['HC-05' => RuleState::Blocks]], [], []);

    expect($open->stateFor('HC-05', ['A', 'B']))->toBe(RuleState::Blocks)
        ->and($open->stateFor('HC-05', ['A']))->toBe(RuleState::Warns);
});

it('S8: el departamento dueño del salón entra en el más estricto', function () {
    $config = new RuleConfig([], ['imparte' => ['HC-10' => RuleState::Off], 'dueno' => ['HC-10' => RuleState::Blocks]], [], []);

    expect($config->stateFor('HC-10', ['imparte', 'dueno']))->toBe(RuleState::Blocks);
});

it('una excepción hacia un departamento sin fila usa la base', function () {
    $config = new RuleConfig(['HC-05' => RuleState::Warns], ['A' => ['HC-05' => RuleState::Off]], [], []);

    expect($config->stateFor('HC-05', ['sin-fila']))->toBe(RuleState::Warns);
});

it('S11: las reglas SC salen del peso: 0 es Apagado, >0 es Avisa, y no tienen excepción por departamento', function () {
    $config = new RuleConfig([], [], [], ['SC-01' => 10, 'SC-02' => 0]);

    expect($config->stateFor('SC-01'))->toBe(RuleState::Warns)
        ->and($config->stateFor('SC-02'))->toBe(RuleState::Off)
        ->and($config->stateFor('SC-01', ['A']))->toBe(RuleState::Warns);
});

it('isOn, blocks y activeRules derivan de stateFor', function () {
    $config = new RuleConfig(['HC-05' => RuleState::Off, 'HC-06' => RuleState::Warns], [], [], ['SC-02' => 0]);

    expect($config->isOn('HC-05'))->toBeFalse()
        ->and($config->isOn('HC-06'))->toBeTrue()
        ->and($config->blocks('HC-06'))->toBeFalse()
        ->and($config->blocks('HC-01'))->toBeTrue()
        ->and($config->activeRules())->not->toContain('HC-05', 'SC-02')
        ->and($config->activeRules())->toContain('HC-06', 'SC-01');
});

it('snapshot y fromSnapshot son un viaje de ida y vuelta', function () {
    $config = new RuleConfig(['HC-05' => RuleState::Off], ['A' => ['HC-06' => RuleState::Warns]], ['staffing.extra_hours_tolerance' => 4], ['SC-01' => 7]);
    $snapshot = $config->snapshot();

    expect(RuleConfig::fromSnapshot($snapshot)->snapshot())->toBe($snapshot)
        ->and(json_decode(json_encode($snapshot), true))->toBe($snapshot)
        ->and($snapshot['base']['HC-03'])->toBe('warns')
        ->and($snapshot['base']['HC-05'])->toBe('off')
        ->and($snapshot['departments'])->toBe(['A' => ['HC-06' => 'warns']]);
});

it('fromSnapshot rellena con los valores de fábrica las reglas que faltan y descarta las que ya no existen', function () {
    $config = RuleConfig::fromSnapshot([
        'version' => 1,
        'base' => ['HC-05' => 'off', 'HC-99' => 'off'],
        'departments' => ['A' => ['HC-99' => 'off', 'HC-06' => 'warns']],
        'params' => [],
        'soft_weights' => ['SC-99' => 3],
    ]);

    expect($config->stateFor('HC-05'))->toBe(RuleState::Off)
        ->and($config->stateFor('HC-03'))->toBe(RuleState::Warns)
        ->and($config->stateFor('HC-06', ['A']))->toBe(RuleState::Warns)
        ->and($config->snapshot()['base'])->not->toHaveKey('HC-99')
        ->and($config->snapshot()['departments']['A'])->toBe(['HC-06' => 'warns'])
        ->and($config->snapshot()['soft_weights'])->toBe([]);
});

it('fromSnapshot con otra versión lanza', function () {
    RuleConfig::fromSnapshot(['version' => 2]);
})->throws(InvalidArgumentException::class);

it('S9: factory() reproduce lo de fábrica: HC-03, HC-08, HC-12, HC-23 y HC-24 en Avisa; el resto de las HC en Bloquea', function () {
    $config = RuleConfig::factory();
    $warns = ['HC-03', 'HC-08', 'HC-12', 'HC-23', 'HC-24'];

    foreach (array_keys($config->snapshot()['base']) as $id) {
        expect($config->stateFor($id))->toBe(in_array($id, $warns, true) ? RuleState::Warns : RuleState::Blocks);
    }
});

it('una regla desconocida lanza', function () {
    RuleConfig::factory()->stateFor('HC-99');
})->throws(OutOfBoundsException::class);

it('un parámetro que la configuración no trae lanza', function () {
    RuleConfig::factory()->param('no.existe');
})->throws(OutOfBoundsException::class);

it('RC-03: fromSnapshot ignora excepciones de departamento prohibidas por el candado o de reglas SC', function () {
    $config = RuleConfig::fromSnapshot([
        'version' => 1,
        'base' => [],
        'departments' => ['A' => ['HC-01' => 'off', 'HC-08' => 'off', 'SC-01' => 'warns']],
        'params' => [],
        'soft_weights' => [],
    ]);

    expect($config->stateFor('HC-01', ['A']))->not->toBe(RuleState::Off)
        ->and($config->stateFor('HC-08', ['A']))->not->toBe(RuleState::Off)
        ->and($config->snapshot()['departments'])->toBe([]);
});

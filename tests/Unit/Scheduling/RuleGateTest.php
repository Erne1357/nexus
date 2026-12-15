<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Validation\RuleGate;
use App\Modules\Scheduling\Validation\Violation;
use Tests\Support\Scheduling\States;

/*
| RC-01 y RC-02: el RuleGate resuelve la severidad de cada violación con el estado de su regla (Apagado la descarta,
| Avisa la vuelve aviso, Bloquea la deja dura), con el más estricto entre los grupos y departamentos involucrados.
*/

/**
 * @param  array<string, string>  $base
 * @param  array<string, array<string, string>>  $departments
 */
function gateConfig(array $base = [], array $departments = []): RuleConfig
{
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base'] = [...$snapshot['base'], ...$base];
    $snapshot['departments'] = $departments;

    return RuleConfig::fromSnapshot($snapshot);
}

/**
 * @return list<Violation>
 */
function gated($state, Violation $violation): array
{
    return [...RuleGate::apply($state, [$violation])];
}

it('RC-01: Apagado descarta la violación, Avisa la vuelve aviso y Bloquea la deja dura', function () {
    $violation = Violation::hard('HC-12', 'Horas de más', 'group', 'A', 'A');
    $stateOf = fn (string $state) => States::builder()->group(States::group('A'))->ruleConfig(gateConfig(['HC-12' => $state]))->build();

    expect(gated($stateOf('off'), $violation))->toBe([])
        ->and(gated($stateOf('warns'), $violation)[0]->severity)->toBe(ConflictSeverity::Soft)
        ->and(gated($stateOf('blocks'), $violation)[0]->severity)->toBe(ConflictSeverity::Hard);
});

it('C5, RC-02: el choque entre grupos de dos departamentos toma el estado más estricto', function () {
    $state = States::builder()
        ->group(States::group('A', department: 'D1'))->group(States::group('B', department: 'D2'))->group(States::group('C', department: 'D1'))
        ->ruleConfig(gateConfig(['HC-03' => 'warns'], ['D1' => ['HC-03' => 'off']]))
        ->build();

    $mixed = Violation::hard('HC-03', 'Empalme', 'group', 'A', 'A', ['other_group_id' => 'B']);
    $same = Violation::hard('HC-03', 'Empalme', 'group', 'A', 'A', ['other_group_id' => 'C']);

    expect(gated($state, $mixed)[0]->severity)->toBe(ConflictSeverity::Soft)
        ->and(gated($state, $same))->toBe([]);
});

it('RC-02, S8: HC-10 y HC-11 cuentan también al departamento dueño del salón', function () {
    $state = States::builder()
        ->group(States::group('A', department: 'D1'))
        ->ruleConfig(gateConfig(['HC-10' => 'blocks'], ['D1' => ['HC-10' => 'off']]))
        ->build();

    $withOwner = Violation::hard('HC-10', 'Salón ajeno', 'room', 'R1', 'A', ['owner_department_id' => 'D2']);
    $withoutOwner = Violation::hard('HC-10', 'Salón ajeno', 'room', 'R1', 'A');

    expect(gated($state, $withOwner)[0]->severity)->toBe(ConflictSeverity::Hard)
        ->and(gated($state, $withoutOwner))->toBe([]);
});

it('RC-05: el choque entre una carga viva y otra publicada toma el más estricto de las dos configuraciones', function () {
    $state = States::builder()
        ->group(States::group('A', department: 'D1'))->group(States::group('B', department: 'D2'))
        ->ruleConfig(gateConfig(['HC-03' => 'off']))
        ->load('PRES', 'D1', 'L-viva')
        ->load('PRES', 'D2', 'L-pub', gateConfig(['HC-03' => 'warns']))
        ->build();

    $violation = Violation::hard('HC-03', 'Empalme', 'group', 'A', 'A', ['other_group_id' => 'B']);

    expect(gated($state, $violation)[0]->severity)->toBe(ConflictSeverity::Soft);
});

it('C13: una violación con related.locked queda dura aunque la regla esté apagada', function () {
    $state = States::builder()->group(States::group('A'))->ruleConfig(gateConfig(['HC-04' => 'off']))->build();

    $violation = Violation::hard('HC-04', 'Fuera de 7 a 22', 'group', 'A', 'A', ['locked' => true]);

    expect(gated($state, $violation)[0]->severity)->toBe(ConflictSeverity::Hard);
});

it('una regla fuera del catálogo conserva su severidad', function () {
    $state = States::builder()->group(States::group('A'))->build();

    $violation = Violation::soft('XX-99', 'Ajena', 'group', 'A', 'A');

    expect(gated($state, $violation)[0]->severity)->toBe(ConflictSeverity::Soft);
});

it('RC-01: una regla suave Apagada se descarta y encendida es aviso', function () {
    $state = fn (int $weight) => States::builder()->group(States::group('A'))
        ->ruleConfig(RuleConfig::fromSnapshot([...RuleConfig::factory()->snapshot(), 'soft_weights' => ['SC-09' => $weight]]))->build();
    $violation = Violation::soft('SC-09', 'Traslado', 'teacher', 'T1', 'A');

    expect(gated($state(0), $violation))->toBe([])
        ->and(gated($state(3), $violation)[0]->severity)->toBe(ConflictSeverity::Soft)
        ->and(RuleState::Off->rank())->toBe(0);
});

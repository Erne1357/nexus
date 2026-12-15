<?php

use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Scheduling\Validation\ValidationScope;
use Tests\Support\Scheduling\States;

/*
| RC-01: el validador obedece el estado de cada regla (apagada ni se calcula, en Avisa reporta aviso, en Bloquea
| reporta choque duro).
*/

function hc03Scenario(string $state)
{
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base']['HC-03'] = $state;

    return States::builder()->activePlan('P1')->offering('ISC', 'C2')
        ->group(States::group('A'))->group(States::group('B'))
        ->session('A', 1, '07:00', '09:00')->session('B', 1, '08:00', '10:00')
        ->ruleConfig(RuleConfig::fromSnapshot($snapshot))
        ->build();
}

function hc03Severities(string $state): array
{
    $result = app(ScheduleValidator::class)->validate(hc03Scenario($state), ValidationScope::groups('A', 'B'), ['HC-03']);

    return array_values(array_unique(array_map(fn ($v) => $v->severity->value, [...$result->violations()])));
}

it('RC-01: con HC-03 en Apagado el validador ni la calcula ni la reporta', function () {
    expect(hc03Severities('off'))->toBe([]);
});

it('RC-01: con HC-03 en Avisa la reporta como aviso y con Bloquea como dura', function () {
    expect(hc03Severities('warns'))->toBe([ConflictSeverity::Soft->value])
        ->and(hc03Severities('blocks'))->toBe([ConflictSeverity::Hard->value]);
});

it('C7: de fábrica HC-03 y HC-12 son avisos', function () {
    $state = States::builder()->activePlan('P1')->offering('ISC', 'C2')
        ->group(States::group('A', subject: 'S5'))->group(States::group('B'))->subject(States::subject('S5'))
        ->session('A', 1, '07:00', '09:00')->session('B', 1, '08:00', '10:00')
        ->build();

    $result = app(ScheduleValidator::class)->validate($state, ValidationScope::groups('A', 'B'), ['HC-03', 'HC-12']);
    $byRule = [];
    foreach ($result->violations() as $violation) {
        $byRule[$violation->rule][] = $violation->severity->value;
    }

    expect(array_unique($byRule['HC-03']))->toBe([ConflictSeverity::Soft->value])
        ->and(array_unique($byRule['HC-12']))->toBe([ConflictSeverity::Soft->value]);
});

it('RC-01: inputRules, totalRules y teacherRules salen de las clases y del catálogo', function () {
    expect(ScheduleValidator::inputRules())->toEqualCanonicalizing(['HC-07', 'HC-08', 'HC-13', 'HC-24'])
        ->and(ScheduleValidator::totalRules())->toBe(['HC-12'])
        ->and(ScheduleValidator::teacherRules())->toContain('HC-01', 'HC-08', 'HC-09', 'HC-22')
        ->and(ScheduleValidator::teacherRules())->not->toContain('HC-02');
});

function hc03Pair()
{
    return States::builder()->activePlan('P1')->offering('ISC', 'C2')
        ->group(States::group('A'))->group(States::group('B'))
        ->session('A', 1, '07:00', '09:00')->session('B', 1, '08:00', '10:00');
}

function hc03Config(string $base, ?string $departmentState = null): RuleConfig
{
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base']['HC-03'] = $base;
    if ($departmentState !== null) {
        $snapshot['departments']['D1']['HC-03'] = $departmentState;
    }

    return RuleConfig::fromSnapshot($snapshot);
}

it('RC-05: con HC-03 Apagada en la viva pero en Avisa en una carga publicada, el validador la sigue corriendo', function () {
    $state = hc03Pair()
        ->liveConfig(hc03Config('off'))
        ->load('PRES', 'D1', 'L-pub', hc03Config('warns'))
        ->build();

    $result = app(ScheduleValidator::class)->validate($state, ValidationScope::groups('A', 'B'), ['HC-03']);
    $severities = array_values(array_unique(array_map(fn ($v) => $v->severity->value, [...$result->violations()])));

    expect($severities)->toBe([ConflictSeverity::Soft->value]);
});

it('RC-01: con HC-03 Apagada en la base y en Avisa para un departamento, la regla sigue corriendo', function () {
    $state = hc03Pair()->ruleConfig(hc03Config('off', 'warns'))->build();

    $result = app(ScheduleValidator::class)->validate($state, ValidationScope::groups('A', 'B'), ['HC-03']);
    $severities = array_values(array_unique(array_map(fn ($v) => $v->severity->value, [...$result->violations()])));

    expect($severities)->toBe([ConflictSeverity::Soft->value]);
});

it('C13: con HC-04 Apagada, validate() sigue vigilando 7:00-22:00 como choque duro bloqueado', function () {
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base']['HC-04'] = 'off';
    $state = States::builder()->group(States::group('A'))
        ->session('A', 1, '06:00', '08:00')
        ->ruleConfig(RuleConfig::fromSnapshot($snapshot))
        ->build();

    $violations = [...app(ScheduleValidator::class)->validate($state, ValidationScope::groups('A'), ['HC-04'])->violations()];

    expect($violations)->toHaveCount(1)
        ->and($violations[0]->severity)->toBe(ConflictSeverity::Hard)
        ->and($violations[0]->related['locked'])->toBeTrue();
});

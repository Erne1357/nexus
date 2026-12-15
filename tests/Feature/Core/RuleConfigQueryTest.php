<?php

use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\RuleConfigQuery;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Rules\ConflictParameters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| RuleConfigQuery (RC-01, RC-02, S9, S11): lee rule_settings y los parámetros en dos consultas.
*/

it('sin filas devuelve la configuración de fábrica', function () {
    $config = app(RuleConfigQuery::class)->current();

    expect($config->stateFor('HC-03'))->toBe(RuleState::Warns)
        ->and($config->stateFor('HC-05'))->toBe(RuleState::Blocks)
        ->and($config->snapshot())->toBe(RuleConfig::factory()->snapshot());
});

it('RC-01: una fila global cambia la base', function () {
    RuleSetting::factory()->create(['rule' => 'HC-05', 'state' => RuleState::Off]);

    expect(app(RuleConfigQuery::class)->current()->stateFor('HC-05'))->toBe(RuleState::Off);
});

it('RC-02: una excepción de departamento vale solo con ese departamento listado', function () {
    $dept = OrgUnit::factory()->create();
    $otro = OrgUnit::factory()->create();
    RuleSetting::factory()->forDepartment($dept)->create(['rule' => 'HC-05', 'state' => RuleState::Warns]);

    $config = app(RuleConfigQuery::class)->current();

    expect($config->stateFor('HC-05'))->toBe(RuleState::Blocks)
        ->and($config->stateFor('HC-05', [$dept->id]))->toBe(RuleState::Warns)
        ->and($config->stateFor('HC-05', [$dept->id, $otro->id]))->toBe(RuleState::Blocks);
});

it('lee los parámetros guardados y cae al valor por omisión', function () {
    $registry = app(SettingRegistry::class);
    expect(app(RuleConfigQuery::class)->current()->param('staffing.extra_hours_tolerance'))->toBe(0);

    app(UpdateSetting::class)->handle($registry->get('staffing.extra_hours_tolerance'), 4);

    expect(app(RuleConfigQuery::class)->current()->param('staffing.extra_hours_tolerance'))->toBe(4);
});

it('S11: el peso de una SC en 0 la apaga', function () {
    $registry = app(SettingRegistry::class);
    $weights = [...$registry->get('solver.soft_weights')->default, 'sc_02' => 0];
    app(UpdateSetting::class)->handle($registry->get('solver.soft_weights'), $weights);

    $config = app(RuleConfigQuery::class)->current();

    expect($config->stateFor('SC-02'))->toBe(RuleState::Off)
        ->and($config->stateFor('SC-01'))->toBe(RuleState::Warns);
});

it('hace dos consultas como máximo', function () {
    DB::enableQueryLog();
    app(RuleConfigQuery::class)->current();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(2);
});

it('queda scoped: dos resoluciones en la misma petición son la misma instancia, y tras olvidarla se relee', function () {
    expect(app(RuleConfig::class))->toBe(app(RuleConfig::class));

    RuleSetting::factory()->create(['rule' => 'HC-05', 'state' => RuleState::Off]);
    app()->forgetScopedInstances();

    expect(app(RuleConfig::class)->stateFor('HC-05'))->toBe(RuleState::Off);
});

it('ignora una fila cuyo estado el catálogo no permite', function () {
    $user = User::factory()->create();
    DB::table('rule_settings')->insert([
        'id' => (string) Str::uuid7(), 'rule' => 'HC-01', 'state' => 'off', 'reason' => 'x', 'updated_by' => $user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(app(RuleConfigQuery::class)->current()->stateFor('HC-01'))->toBe(RuleState::Blocks);
});

it('S3: los pesos de Avisa guardados llegan a RuleConfig, a warnWeight y a la foto', function () {
    $registry = app(SettingRegistry::class);
    $definition = $registry->get(ConflictParameters::WARN_WEIGHTS_SETTING);

    app(UpdateSetting::class)->handle($definition, [...ConflictParameters::DEFAULT_WARN_WEIGHTS, 'hc_03' => 70]);

    $config = app(RuleConfigQuery::class)->current();

    expect(ConflictParameters::warnWeight($config, 'HC-03'))->toBe(70)
        ->and(ConflictParameters::warnWeight($config, 'HC-04'))->toBe(50)
        ->and($config->snapshot()['params'][ConflictParameters::WARN_WEIGHTS_SETTING]['hc_03'])->toBe(70);
});

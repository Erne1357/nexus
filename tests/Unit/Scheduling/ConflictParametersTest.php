<?php

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Scheduling\Rules\ConflictParameters;
use Tests\TestCase;

/*
| Parámetros de los choques (RC-01, HC-03, HC-05, HC-06, HC-07, HC-23, S3). Sin base: la configuración se arma con fotos.
*/

function conflictParamsConfig(array $params): RuleConfig
{
    return RuleConfig::fromSnapshot(['version' => RuleConfig::SNAPSHOT_VERSION, 'params' => $params]);
}

it('RC-01: los parámetros nuevos de los choques valen lo de hoy de fábrica', function () {
    $defaults = [];
    foreach (ConflictParameters::definitions() as $definition) {
        $defaults[$definition->key] = $definition->default;
    }
    $config = conflictParamsConfig($defaults);

    expect($config->param(ConflictParameters::ROOM_OVERBOOKING_SETTING))->toBe(0)
        ->and($config->param(ConflictParameters::QUOTA_OVERBOOKING_SETTING))->toBe(0)
        ->and(ConflictParameters::maxDistinctRooms($config))->toBe(1)
        ->and($config->param(ConflictParameters::TYPICAL_STUDENT_UNIQUE_ONLY_SETTING))->toBeTrue()
        ->and($config->param(ConflictParameters::TYPICAL_STUDENT_PACKAGES_SETTING))->toBeTrue()
        ->and(ConflictParameters::practiceTypes($config))->toBe([RoomType::Laboratorio, RoomType::Taller, RoomType::SalaComputo])
        ->and(ConflictParameters::isPracticeSpace($config, RoomType::Aula))->toBeFalse()
        ->and(ConflictParameters::isPracticeSpace($config, RoomType::Taller))->toBeTrue()
        ->and(ConflictParameters::warnWeightsByRule($config))->toBe([
            'HC-03' => 50, 'HC-04' => 50, 'HC-05' => 50, 'HC-06' => 50, 'HC-09' => 50, 'HC-10' => 50, 'HC-11' => 50, 'HC-12' => 50,
        ]);
});

it('HC-05: el sobrecupo de 10 % sobre un salón de 30 deja grupos de hasta 33 y uno de 34 no cabe', function () {
    $config10 = conflictParamsConfig([ConflictParameters::ROOM_OVERBOOKING_SETTING => 10]);
    $config0 = conflictParamsConfig([ConflictParameters::ROOM_OVERBOOKING_SETTING => 0]);

    expect(ConflictParameters::roomLimit($config10, 30))->toBe(33)
        ->and(ConflictParameters::roomLimit($config10, 30) >= 34)->toBeFalse()
        ->and(ConflictParameters::roomLimit($config0, 30))->toBe(30);
});

it('HC-07: el sobrecupo de 20 % sobre un grupo de 35 admite 42 lugares de cupos', function () {
    $config = conflictParamsConfig([ConflictParameters::QUOTA_OVERBOOKING_SETTING => 20]);

    expect(ConflictParameters::quotaLimit($config, 35))->toBe(42);
});

it('HC-06: los tipos que cuentan como espacio de práctica salen de la tabla', function () {
    $config = conflictParamsConfig([ConflictParameters::PRACTICE_ROOM_TYPES_SETTING => ['laboratorio' => false, 'taller' => false, 'sala_computo' => false, 'aula' => true, 'auditorio' => false]]);

    expect(ConflictParameters::practiceTypes($config))->toBe([RoomType::Aula]);
});

it('HC-23: los salones distintos permitidos salen del parámetro', function () {
    expect(ConflictParameters::maxDistinctRooms(conflictParamsConfig([ConflictParameters::MAX_DISTINCT_ROOMS_SETTING => 2])))->toBe(2);
});

it('S3: sin el parámetro guardado cada aviso pesa 50 y uno guardado manda', function () {
    $config = conflictParamsConfig([ConflictParameters::WARN_WEIGHTS_SETTING => ['hc_03' => 70]]);

    expect(ConflictParameters::warnWeight($config, 'HC-03'))->toBe(70)
        ->and(ConflictParameters::warnWeight($config, 'HC-04'))->toBe(50)
        ->and(ConflictParameters::warnWeight($config, 'HC-99'))->toBe(50)
        ->and(ConflictParameters::warnWeight(conflictParamsConfig([]), 'HC-03'))->toBe(50);
});

uses(TestCase::class);

it('CF-S7: cada definición nueva acepta su propio valor de fábrica y exige core.rule.update', function () {
    foreach (ConflictParameters::definitions() as $definition) {
        expect($definition->accepts($definition->default))->toBeTrue($definition->key)
            ->and($definition->permission)->toBe(CorePermission::RuleUpdate)
            ->and($definition->module)->toBe('scheduling');
    }

    expect(fn () => SettingRegistry::fromDefinitions(ConflictParameters::definitions()))->not->toThrow(Throwable::class);
});

it('rechaza sobrecupo fuera de 0 a 100, cero salones distintos y pesos fuera de 0 a 100', function () {
    $by = fn (string $key) => collect(ConflictParameters::definitions())->firstWhere('key', $key);

    expect($by(ConflictParameters::ROOM_OVERBOOKING_SETTING)->accepts(101))->toBeFalse()
        ->and($by(ConflictParameters::QUOTA_OVERBOOKING_SETTING)->accepts(-1))->toBeFalse()
        ->and($by(ConflictParameters::MAX_DISTINCT_ROOMS_SETTING)->accepts(0))->toBeFalse()
        ->and($by(ConflictParameters::WARN_WEIGHTS_SETTING)->accepts([...ConflictParameters::DEFAULT_WARN_WEIGHTS, 'hc_03' => 101]))->toBeFalse();
});

it('RC-01: cada parámetro declarado lo referencia una regla del catálogo', function () {
    $keys = RuleConfig::parameterKeys();

    foreach (ConflictParameters::definitions() as $definition) {
        expect($keys)->toContain($definition->key);
    }
});

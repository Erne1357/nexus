<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('RC-02: la base global y la de un departamento conviven y no se repiten', function () {
    $dept = OrgUnit::factory()->create();

    RuleSetting::factory()->create(['rule' => 'HC-03']);
    RuleSetting::factory()->forDepartment($dept)->create(['rule' => 'HC-03']);

    expect(RuleSetting::query()->where('rule', 'HC-03')->count())->toBe(2)
        ->and(fn () => RuleSetting::factory()->create(['rule' => 'HC-03']))->toThrow(QueryException::class);

    expect(fn () => RuleSetting::factory()->forDepartment($dept)->create(['rule' => 'HC-03']))->toThrow(QueryException::class);
});

it('rechaza un estado fuera de blocks, warns y off', function () {
    $row = RuleSetting::factory()->make()->getAttributes();
    $row['id'] = (string) Str::uuid();
    $row['state'] = 'bad';

    expect(fn () => DB::table('rule_settings')->insert($row))->toThrow(QueryException::class);
});

it('castea state a RuleState y exige motivo', function () {
    expect(RuleSetting::factory()->create(['state' => 'warns'])->state)->toBe(RuleState::Warns);

    expect(fn () => RuleSetting::factory()->create(['reason' => null]))->toThrow(QueryException::class);
});

it('department_id apunta a una unidad del organigrama', function () {
    expect(fn () => RuleSetting::factory()->forDepartment((string) Str::uuid())->create())->toThrow(QueryException::class);
});

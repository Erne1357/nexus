<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('RC-02: la base global y la de un departamento conviven y no se repiten', function () {
    $dept = OrgUnit::factory()->create();
    $user = User::factory()->create();

    RuleSetting::factory()->create(['rule' => 'HC-03', 'updated_by' => $user->id]);
    RuleSetting::factory()->forDepartment($dept)->create(['rule' => 'HC-03', 'updated_by' => $user->id]);

    expect(RuleSetting::query()->where('rule', 'HC-03')->count())->toBe(2)
        ->and(fn () => DB::transaction(fn () => RuleSetting::factory()->create(['rule' => 'HC-03', 'updated_by' => $user->id])))
        ->toThrow(QueryException::class, 'rule_settings_rule_department_unique')
        ->and(fn () => DB::transaction(fn () => RuleSetting::factory()->forDepartment($dept)->create(['rule' => 'HC-03', 'updated_by' => $user->id])))
        ->toThrow(QueryException::class, 'rule_settings_rule_department_unique');
});

it('rechaza un estado fuera de blocks, warns y off', function () {
    $row = RuleSetting::factory()->make(['updated_by' => User::factory()->create()->id])->getAttributes();
    $row['id'] = (string) Str::uuid();
    $row['state'] = 'bad';

    expect(fn () => DB::transaction(fn () => DB::table('rule_settings')->insert($row)))
        ->toThrow(QueryException::class, 'rule_settings_state_check');
});

it('castea state a RuleState y exige motivo', function () {
    expect(RuleSetting::factory()->create(['state' => 'warns'])->state)->toBe(RuleState::Warns);

    expect(fn () => RuleSetting::factory()->create(['reason' => null]))->toThrow(QueryException::class);
});

it('department_id apunta a una unidad del organigrama', function () {
    expect(fn () => RuleSetting::factory()->forDepartment((string) Str::uuid())->create())->toThrow(QueryException::class);
});

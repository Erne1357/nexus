<?php

use App\Modules\Core\Actions\SetRuleState;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\RuleConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| SetRuleState (RC-01, RC-02, RC-03, RC-06). La autorización no es de la Action: la hace el componente con
| RuleSettingPolicy::update, como en ToggleMailDispatch.
*/

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->action = app(SetRuleState::class);
});

function ruleStateError(callable $call): ValidationException
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e;
    }
    throw new RuntimeException('Se esperaba una ValidationException.');
}

it('RC-01: guarda el estado de una regla en la base global y deja bitácora con motivo (RC-06)', function () {
    Event::fake([RuleSettingsChanged::class]);

    $row = $this->action->handle($this->admin, 'HC-05', null, RuleState::Warns, 'Lo acepta el departamento');

    expect($row->state)->toBe(RuleState::Warns)->and($row->department_id)->toBeNull();

    $activity = Activity::query()->latest('id')->first();
    expect($activity->description)->toBe('Puso «Capacidad del salón» (HC-05) en Avisa')
        ->and($activity->attribute_changes['old']['state'])->toBe('blocks')
        ->and($activity->attribute_changes['attributes']['state'])->toBe('warns')
        ->and($activity->properties['reason'])->toBe('Lo acepta el departamento')
        ->and($activity->properties['rule'])->toBe('HC-05');

    Event::assertDispatched(RuleSettingsChanged::class, fn ($e) => $e->rule === 'HC-05' && $e->departmentId === null);
});

it('RC-02: guarda una excepción por departamento sin tocar la base', function () {
    Event::fake([RuleSettingsChanged::class]);
    $dept = OrgUnit::factory()->create(['kind' => OrgUnitKind::DepartamentoAcademico]);

    $this->action->handle($this->admin, 'HC-05', null, RuleState::Warns, 'Base en aviso');
    $this->action->handle($this->admin, 'HC-05', $dept->id, RuleState::Off, 'Excepción del departamento');

    expect(RuleSetting::query()->where('rule', 'HC-05')->count())->toBe(2)
        ->and(RuleSetting::query()->where('rule', 'HC-05')->whereNull('department_id')->first()->state)->toBe(RuleState::Warns);

    Event::assertDispatched(RuleSettingsChanged::class, fn ($e) => $e->departmentId === $dept->id);
});

it('RC-03: rechaza apagar HC-01 y HC-02 (candado físico)', function () {
    Event::fake([RuleSettingsChanged::class]);

    foreach (['HC-01', 'HC-02'] as $rule) {
        $e = ruleStateError(fn () => $this->action->handle($this->admin, $rule, null, RuleState::Off, 'Quiero apagarlo'));
        expect($e->errors()['state'][0])->toBe('Ese choque es físico y no se puede cambiar (RC-03).');
    }

    expect(RuleSetting::query()->count())->toBe(0)->and(Activity::query()->count())->toBe(0);
    Event::assertNotDispatched(RuleSettingsChanged::class);
});

it('RC-03: rechaza apagar HC-08 y HC-24 (candado del reglamento) pero acepta Avisa y Bloquea', function () {
    $e = ruleStateError(fn () => $this->action->handle($this->admin, 'HC-08', null, RuleState::Off, 'Quiero apagarlo'));
    expect($e->errors()['state'][0])->toContain('art-147');

    $e = ruleStateError(fn () => $this->action->handle($this->admin, 'HC-24', null, RuleState::Off, 'Quiero apagarlo'));
    expect($e->errors()['state'][0])->toContain('art-156');

    $this->action->handle($this->admin, 'HC-08', null, RuleState::Blocks, 'Se endurece la banda');
    $this->action->handle($this->admin, 'HC-24', null, RuleState::Warns, 'Se deja en aviso');

    expect(RuleSetting::query()->count())->toBe(2);
});

it('RC-03: HC-23 no tiene candado pero solo admite Avisa y Apagado', function () {
    $e = ruleStateError(fn () => $this->action->handle($this->admin, 'HC-23', null, RuleState::Blocks, 'Quiero bloquear'));
    expect($e->errors()['state'][0])->toBe('Esa regla no admite el estado Bloquea.');

    $this->action->handle($this->admin, 'HC-23', null, RuleState::Off, 'Se apaga el aviso');
    expect(RuleSetting::query()->where('rule', 'HC-23')->first()->state)->toBe(RuleState::Off);
});

it('RC-01: rechaza una regla desconocida y una regla blanda (S11)', function () {
    expect(fn () => $this->action->handle($this->admin, 'HC-99', null, RuleState::Off, 'No existe'))->toThrow(ValidationException::class);

    $e = ruleStateError(fn () => $this->action->handle($this->admin, 'SC-01', null, RuleState::Off, 'Es una preferencia'));
    expect($e->errors()['rule'][0])->toBe('Los pesos de las preferencias se cambian en Parámetros, no aquí (S11).');
});

it('RC-06: exige un motivo escrito', function () {
    $e = ruleStateError(fn () => $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, '  a '));

    expect($e->errors())->toHaveKey('reason')->and(RuleSetting::query()->count())->toBe(0);
});

it('RC-06: el motivo exige 10 caracteres: 9 fallan y 10 pasan', function () {
    $e = ruleStateError(fn () => $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, str_repeat('a', 9)));
    expect($e->errors())->toHaveKey('reason')->and(RuleSetting::query()->count())->toBe(0);

    $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, str_repeat('a', 10));
    expect(RuleSetting::query()->where('rule', 'HC-09')->first()->state)->toBe(RuleState::Warns);
});

it('rechaza una excepción hacia una unidad que no es departamento académico, o inactiva', function () {
    $office = OrgUnit::factory()->create(['kind' => OrgUnitKind::Oficina]);
    $inactive = OrgUnit::factory()->create(['kind' => OrgUnitKind::DepartamentoAcademico, 'is_active' => false]);

    foreach ([$office->id, $inactive->id, '0198a000-0000-7000-8000-000000000000'] as $id) {
        $e = ruleStateError(fn () => $this->action->handle($this->admin, 'HC-09', $id, RuleState::Warns, 'Excepción inválida'));
        expect($e->errors())->toHaveKey('department_id');
    }

    expect(RuleSetting::query()->count())->toBe(0);
});

it('es idempotente: repetir el mismo estado no escribe, no registra ni despacha', function () {
    Event::fake([RuleSettingsChanged::class]);

    $first = $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, 'Primera vez');
    $count = Activity::query()->count();
    $second = $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, 'Segunda vez');

    expect($second->id)->toBe($first->id)
        ->and(Activity::query()->count())->toBe($count)
        ->and($second->reason)->toBe('Primera vez');
    Event::assertDispatchedTimes(RuleSettingsChanged::class, 1);
});

it('actualiza la fila existente y conserva una sola por regla y departamento', function () {
    $other = User::factory()->create();

    $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, 'Primero en aviso');
    $this->action->handle($other, 'HC-09', null, RuleState::Off, 'Luego apagado');

    $rows = RuleSetting::query()->where('rule', 'HC-09')->get();
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->state)->toBe(RuleState::Off)
        ->and($rows->first()->updated_by)->toBe($other->id);
});

it('una excepción registra como estado anterior el de la base vigente', function () {
    $dept = OrgUnit::factory()->create(['kind' => OrgUnitKind::DepartamentoAcademico]);
    $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, 'Base en aviso');

    $this->action->handle($this->admin, 'HC-09', $dept->id, RuleState::Off, 'Excepción apagada');

    $activity = Activity::query()->latest('id')->first();
    expect($activity->attribute_changes['old']['state'])->toBe('warns')
        ->and($activity->description)->toContain($dept->name);
});

it('despacha el evento después del commit, no si la transacción se revierte', function () {
    Event::fake([RuleSettingsChanged::class]);

    try {
        DB::transaction(function () {
            $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, 'Se va a revertir');
            throw new RuntimeException('revertir');
        });
    } catch (RuntimeException) {
    }

    expect(RuleSetting::query()->count())->toBe(0);
    Event::assertNotDispatched(RuleSettingsChanged::class);
});

it('olvida la RuleConfig scoped tras cambiar un estado', function () {
    app()->scoped(RuleConfig::class, fn () => new stdClass);
    $before = app(RuleConfig::class);

    $this->action->handle($this->admin, 'HC-09', null, RuleState::Warns, 'Cambio de estado');

    expect(app(RuleConfig::class))->not->toBe($before);
});

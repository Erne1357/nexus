<?php

use App\Modules\Core\Actions\ResetRuleState;
use App\Modules\Core\Actions\SetRuleState;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| ResetRuleState (RC-06): volver a lo de fábrica borra la fila y deja la bitácora con el estado anterior.
*/

beforeEach(function () {
    $this->admin = User::factory()->create();
    app(SetRuleState::class)->handle($this->admin, 'HC-05', null, RuleState::Warns, 'Lo acepta el departamento');
});

it('RC-06: borra la fila, deja bitácora con el estado anterior y el de fábrica y despacha el evento', function () {
    Event::fake([RuleSettingsChanged::class]);

    app(ResetRuleState::class)->handle($this->admin, 'HC-05', null, 'Se regresa a fábrica');

    expect(RuleSetting::query()->where('rule', 'HC-05')->exists())->toBeFalse();

    $activity = Activity::query()->latest('id')->first();
    expect($activity->event)->toBe('deleted')
        ->and($activity->attribute_changes['old']['state'])->toBe('warns')
        ->and($activity->attribute_changes['attributes']['state'])->toBe('blocks')
        ->and($activity->properties['reason'])->toBe('Se regresa a fábrica')
        ->and($activity->properties['rule'])->toBe('HC-05');

    Event::assertDispatched(RuleSettingsChanged::class, fn ($e) => $e->rule === 'HC-05' && $e->departmentId === null);
});

it('sin fila no hace nada ni despacha', function () {
    Event::fake([RuleSettingsChanged::class]);
    $count = Activity::query()->count();

    app(ResetRuleState::class)->handle($this->admin, 'HC-09', null, 'No había nada');

    expect(Activity::query()->count())->toBe($count);
    Event::assertNotDispatched(RuleSettingsChanged::class);
});

it('RC-06: exige motivo', function () {
    expect(fn () => app(ResetRuleState::class)->handle($this->admin, 'HC-05', null, ' '))->toThrow(ValidationException::class)
        ->and(RuleSetting::query()->where('rule', 'HC-05')->exists())->toBeTrue();
});

it('volver a lo de fábrica de una excepción deja vigente la base', function () {
    $dept = OrgUnit::factory()->create(['kind' => OrgUnitKind::DepartamentoAcademico]);
    app(SetRuleState::class)->handle($this->admin, 'HC-05', $dept->id, RuleState::Off, 'Excepción apagada');

    app(ResetRuleState::class)->handle($this->admin, 'HC-05', $dept->id, 'Se quita la excepción');

    $activity = Activity::query()->latest('id')->first();
    expect(RuleSetting::query()->where('rule', 'HC-05')->count())->toBe(1)
        ->and(RuleSetting::query()->where('rule', 'HC-05')->first()->department_id)->toBeNull()
        ->and($activity->attribute_changes['old']['state'])->toBe('off')
        ->and($activity->attribute_changes['attributes']['state'])->toBe('warns');
});

it('se puede quitar la excepción de un departamento desactivado', function () {
    $dept = OrgUnit::factory()->create(['kind' => OrgUnitKind::DepartamentoAcademico]);
    app(SetRuleState::class)->handle($this->admin, 'HC-05', $dept->id, RuleState::Off, 'Excepción apagada');
    $dept->update(['is_active' => false]);

    app(ResetRuleState::class)->handle($this->admin, 'HC-05', $dept->id, 'Se quita la excepción');

    expect(RuleSetting::query()->where('rule', 'HC-05')->where('department_id', $dept->id)->exists())->toBeFalse();
});

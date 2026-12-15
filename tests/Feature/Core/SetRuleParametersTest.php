<?php

use App\Modules\Core\Actions\SetRuleParameters;
use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| SetRuleParameters (RC-06). La autorización no es de la Action: la hace el componente con RuleSettingPolicy::update.
*/

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->action = app(SetRuleParameters::class);
});

function ruleParametersError(callable $call): ValidationException
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e;
    }
    throw new RuntimeException('Se esperaba una ValidationException.');
}

it('RC-06: guarda el parámetro de una regla con motivo, deja bitácora y despacha el evento', function () {
    Event::fake([RuleSettingsChanged::class]);

    $changed = $this->action->handle($this->admin, 'HC-08', ['staffing.extra_hours_tolerance' => 3], 'Lo acordó la subdirección');

    expect($changed)->toBe(['staffing.extra_hours_tolerance'])
        ->and(Setting::query()->where('key', 'staffing.extra_hours_tolerance')->value('value'))->toBe(3);

    $activity = Activity::query()->where('properties->rule', 'HC-08')->latest('id')->first();
    expect($activity)->not->toBeNull()
        ->and($activity->causer_id)->toBe($this->admin->id)
        ->and($activity->properties['reason'])->toBe('Lo acordó la subdirección')
        ->and($activity->properties['keys'])->toBe(['staffing.extra_hours_tolerance']);

    Event::assertDispatched(RuleSettingsChanged::class, fn ($e) => $e->rule === 'HC-08' && $e->departmentId === null);
});

it('RC-06: exige un motivo escrito', function () {
    Event::fake([RuleSettingsChanged::class]);

    $e = ruleParametersError(fn () => $this->action->handle($this->admin, 'HC-08', ['staffing.extra_hours_tolerance' => 3], '  a '));

    expect($e->errors())->toHaveKey('reason')
        ->and(Setting::query()->where('key', 'staffing.extra_hours_tolerance')->exists())->toBeFalse();
    Event::assertNotDispatched(RuleSettingsChanged::class);
});

it('RC-06: el motivo exige 10 caracteres: 9 fallan y 10 pasan', function () {
    $e = ruleParametersError(fn () => $this->action->handle($this->admin, 'HC-08', ['staffing.extra_hours_tolerance' => 3], str_repeat('a', 9)));
    expect($e->errors())->toHaveKey('reason');

    $this->action->handle($this->admin, 'HC-08', ['staffing.extra_hours_tolerance' => 3], str_repeat('a', 10));
    expect(Setting::query()->where('key', 'staffing.extra_hours_tolerance')->value('value'))->toBe(3);
});

it('rechaza una llave que no pertenece a la regla o una regla desconocida', function () {
    $e = ruleParametersError(fn () => $this->action->handle($this->admin, 'HC-08', ['scheduling.weekly_hours_tolerance' => 1], 'Motivo suficiente'));
    expect($e->errors())->toHaveKey('parameters');

    $e = ruleParametersError(fn () => $this->action->handle($this->admin, 'HC-99', ['staffing.extra_hours_tolerance' => 1], 'Motivo suficiente'));
    expect($e->errors())->toHaveKey('rule');
});

it('rechaza un valor inválido sin escribir nada', function () {
    Event::fake([RuleSettingsChanged::class]);
    $before = Activity::query()->count();

    ruleParametersError(fn () => $this->action->handle($this->admin, 'HC-08', ['staffing.extra_hours_tolerance' => -1], 'Motivo suficiente'));

    expect(Activity::query()->count())->toBe($before)
        ->and(Setting::query()->where('key', 'staffing.extra_hours_tolerance')->exists())->toBeFalse();
    Event::assertNotDispatched(RuleSettingsChanged::class);
});

it('sin cambios no registra ni despacha', function () {
    $this->action->handle($this->admin, 'HC-08', ['staffing.extra_hours_tolerance' => 3], 'Motivo suficiente');
    Event::fake([RuleSettingsChanged::class]);
    $before = Activity::query()->count();

    $changed = $this->action->handle($this->admin, 'HC-08', ['staffing.extra_hours_tolerance' => 3], 'Motivo suficiente');

    expect($changed)->toBe([])->and(Activity::query()->count())->toBe($before);
    Event::assertNotDispatched(RuleSettingsChanged::class);
});

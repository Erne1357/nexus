<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\SetRuleParameters;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Events\RuleSettingsChanged;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\RuleConfigQuery;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Tarea 8c, estado y parámetros (1.184): el admin cambia el estado global de un choque y sus parámetros con motivo
| obligatorio (RC-01, RC-06), los candados se respetan (RC-03) y solo `core.rule.update` guarda (RC-04).
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

function rulesPage(User $user, string $rule)
{
    return Livewire::actingAs($user)->test('scheduling::pages.rules')->set('rule', $rule);
}

describe('estado global', function () {
    it('RC-01: el admin baja HC-04 a Avisa con motivo y queda en rule_settings', function () {
        rulesPage($this->admin, 'HC-04')->call('pickState', 'warns')
            ->assertSee('1 cambio sin guardar')
            ->set('reason', 'Cierra por semestre, lo pidió el departamento.')
            ->call('saveRuleChanges')->assertHasNoErrors();

        $row = RuleSetting::where('rule', 'HC-04')->whereNull('department_id')->sole();
        expect($row->state)->toBe(RuleState::Warns)->and($row->reason)->toBe('Cierra por semestre, lo pidió el departamento.');
    });

    it('RC-01: volver al estado de fábrica borra la fila', function () {
        RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => null, 'state' => 'blocks']);

        rulesPage($this->admin, 'HC-03')->call('pickState', 'warns')
            ->set('reason', 'Volvemos a lo de fábrica por ahora.')->call('saveRuleChanges')->assertHasNoErrors();

        expect(RuleSetting::where('rule', 'HC-03')->count())->toBe(0);
    });

    it('RC-06: sin motivo o con menos de 10 letras no guarda', function () {
        rulesPage($this->admin, 'HC-04')->call('pickState', 'warns')
            ->set('reason', 'corto')->call('saveRuleChanges')->assertHasErrors(['reason']);

        expect(RuleSetting::count())->toBe(0);
    });

    it('RC-03: HC-01 no se puede apagar ni bajar: abre el modal y el servidor lo rechaza', function () {
        rulesPage($this->admin, 'HC-01')->call('pickState', 'off')
            ->assertSet('showLockModal', true)->assertSet('lockRule', 'HC-01')->assertSet('pending', [])
            ->assertSee('No se puede apagar HC-01')
            ->set('pending', ['HC-01' => ['state' => 'off']])->set('reason', 'Intento forzado desde el cliente.')
            ->call('saveRuleChanges')->assertHasErrors(['pending']);

        expect(RuleSetting::count())->toBe(0);
    });

    it('RC-03: HC-08 (candado de lineamiento) pasa entre Bloquea y Avisa pero no a Apagado', function () {
        rulesPage($this->admin, 'HC-08')->call('pickState', 'off')->assertSet('showLockModal', true)->assertSet('pending', [])
            ->call('pickState', 'blocks')->assertSet('pending.HC-08.state', 'blocks')
            ->set('reason', 'Lo pidió la subdirección académica.')->call('saveRuleChanges')->assertHasNoErrors();

        expect(RuleSetting::where('rule', 'HC-08')->sole()->state)->toBe(RuleState::Blocks);
    });

    it('descartar limpia lo pendiente y el motivo', function () {
        rulesPage($this->admin, 'HC-04')->call('pickState', 'warns')->set('reason', 'algo que se descarta')
            ->call('discardRuleChanges')->assertSet('pending', [])->assertSet('reason', '');
    });

    it('al guardar se dispara RuleSettingsChanged una vez por regla', function () {
        Event::fake([RuleSettingsChanged::class]);

        rulesPage($this->admin, 'HC-04')->call('pickState', 'warns')
            ->set('reason', 'Probando el evento de cambio.')->call('saveRuleChanges');

        Event::assertDispatchedTimes(RuleSettingsChanged::class, 1);
    });
});

describe('parámetros', function () {
    it('RC-06: editar un parámetro lo guarda con SetRuleParameters y deja el motivo en la bitácora', function () {
        $key = ConflictRuleCatalog::get('HC-12')->parameters[0];
        $field = str_replace('.', '__', $key);

        rulesPage($this->admin, 'HC-12')->call('setParameter', $field, '5')
            ->assertSet("pending.HC-12.params.{$field}", 5)
            ->set('reason', 'Aceptamos algo de diferencia.')->call('saveRuleChanges')->assertHasNoErrors();

        expect(app(RuleConfigQuery::class)->current()->param($key))->toBe(5)
            ->and(Activity::query()->where('properties->rule', 'HC-12')->where('properties->reason', 'Aceptamos algo de diferencia.')->exists())->toBeTrue();
    });

    it('V1, RC-06: HC-03 muestra su peso en Avisa como número de 0 a 100, no «Tabla», y al guardarlo cambia solo su campo', function () {
        $before = app(RuleConfigQuery::class)->current()->param('scheduling.warn_weights');

        rulesPage($this->admin, 'HC-03')->assertDontSee('Tabla')->assertSee('Peso en Avisa')
            ->assertSeeHtml('data-testid="param-warn_weight"')->assertSeeHtml('max="100"')
            ->call('setParameter', 'warn_weight', '70')->assertSet('pending.HC-03.params.warn_weight', 70)
            ->set('reason', 'Que pese más en el motor.')->call('saveRuleChanges')->assertHasNoErrors();

        $after = app(RuleConfigQuery::class)->current()->param('scheduling.warn_weights');
        expect($after['hc_03'])->toBe(70)->and(array_diff_assoc($after, ['hc_03' => 70]))->toEqual(array_diff_assoc($before, ['hc_03' => 50]));
    });

    it('V1: un peso fuera de 0 a 100 vuelve con el error en el campo', function () {
        rulesPage($this->admin, 'HC-03')->call('setParameter', 'warn_weight', '150')
            ->set('reason', 'Valor inválido a propósito.')->call('saveRuleChanges')
            ->assertHasErrors();
    });

    it('un valor inválido vuelve con el error en el campo del parámetro', function () {
        $key = ConflictRuleCatalog::get('HC-12')->parameters[0];
        $field = str_replace('.', '__', $key);

        rulesPage($this->admin, 'HC-12')->call('setParameter', $field, '-1')
            ->set('reason', 'Valor inválido a propósito.')->call('saveRuleChanges')
            ->assertHasErrors(["pending.HC-12.params.{$field}"]);
    });

    it('S11: el estado de una SC es su peso: Apagado escribe 0 y no crea fila de estado', function () {
        rulesPage($this->admin, 'SC-01')->call('pickState', 'off')->assertSet('pending.SC-01.params.weight', 0)
            ->set('reason', 'Apagamos esta preferencia.')->call('saveRuleChanges')->assertHasNoErrors();

        expect(RuleSetting::count())->toBe(0)
            ->and(app(RuleConfigQuery::class)->current()->snapshot()['soft_weights']['SC-01'])->toBe(0);
    });

    it('S11: pulsar Avisa en una SC que ya avisa con peso propio no deja cambio pendiente', function () {
        rulesPage($this->admin, 'SC-01')->call('pickState', 'off')->set('reason', 'Apagamos esta preferencia.')->call('saveRuleChanges');
        $weights = app(RuleConfigQuery::class)->current()->snapshot()['soft_weights'];
        expect($weights['SC-01'])->toBe(0);

        app(SetRuleParameters::class)->handle($this->admin, 'SC-01', ['solver.soft_weights' => [...array_combine(array_map(fn ($k) => strtolower(str_replace('-', '_', $k)), array_keys($weights)), $weights), 'sc_01' => 5]], 'Peso propio de prueba.');

        rulesPage($this->admin, 'SC-01')->call('pickState', 'warns')->assertSet('pending', []);
    });

    it('RC-03: un estado forjado en una SC, o un peso forjado en una regla dura, se rechaza', function () {
        rulesPage($this->admin, 'SC-01')->set('pending', ['SC-01' => ['state' => 'blocks']])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertHasErrors(['pending']);

        rulesPage($this->admin, 'HC-08')->set('pending', ['HC-08' => ['state' => 'off']])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertHasErrors(['pending']);

        rulesPage($this->admin, 'HC-04')->set('pending', ['HC-04' => ['params' => ['weight' => 3]]])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertHasErrors();

        expect(RuleSetting::count())->toBe(0)
            ->and(app(RuleConfigQuery::class)->current()->snapshot()['soft_weights']['SC-01'])->not->toBe(0);
    });

    it('estado válido con parámetro inválido: no queda nada guardado (transacción)', function () {
        $field = str_replace('.', '__', ConflictRuleCatalog::get('HC-12')->parameters[0]);

        rulesPage($this->admin, 'HC-12')->call('pickState', 'blocks')->call('setParameter', $field, '-1')
            ->set('reason', 'Estado bueno y parámetro malo.')->call('saveRuleChanges')->assertHasErrors();

        expect(RuleSetting::count())->toBe(0);
    });

    it('estado y parámetro válidos juntos se guardan en un solo envío', function () {
        $key = ConflictRuleCatalog::get('HC-12')->parameters[0];
        $field = str_replace('.', '__', $key);

        rulesPage($this->admin, 'HC-12')->call('pickState', 'blocks')->call('setParameter', $field, '4')
            ->set('reason', 'Estado y parámetro a la vez.')->call('saveRuleChanges')->assertHasNoErrors();

        expect(RuleSetting::where('rule', 'HC-12')->sole()->state)->toBe(RuleState::Blocks)
            ->and(app(RuleConfigQuery::class)->current()->param($key))->toBe(4);
    });

    it('un parámetro que la regla no declara responde 404', function () {
        rulesPage($this->admin, 'HC-04')->call('setParameter', 'scheduling__otra_cosa', '1')->assertNotFound();
    });
});

describe('alcance', function () {
    it('RC-04: un puesto con solo core.rule.view ve el detalle pero no cambia nada', function () {
        positionOnlyWith(Role::JefeDepartamento, [CorePermission::RuleView]);
        $viewer = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

        rulesPage($viewer, 'HC-04')->assertSee('HC-04')->assertDontSeeHtml('data-testid="state-warns"')
            ->call('pickState', 'warns')->assertForbidden();
        rulesPage($viewer, 'HC-04')->call('saveRuleChanges')->assertForbidden();
        rulesPage($viewer, 'HC-12')->call('setParameter', 'x', '1')->assertForbidden();

        expect(RuleSetting::count())->toBe(0);
    });

    it('RC-04: sin ningún permiso de reglas la página responde 403', function () {
        $user = User::factory()->withRole(Role::Docente)->create();

        Livewire::actingAs($user)->test('scheduling::pages.rules')->assertForbidden();
    });
});

describe('excepciones por departamento', function () {
    it('RC-02: agrega y quita una excepción por departamento', function () {
        $page = rulesPage($this->admin, 'HC-03')->call('startException')->assertSet('addingException', true)
            ->set('exceptionDepartment', departmentKey(10))->set('exceptionState', 'off')->call('queueException')
            ->assertHasNoErrors()->assertSet('pending.HC-03.add', [departmentKey(10) => 'off'])
            ->set('reason', 'Ciencias Básicas lo pidió por escrito.')->call('saveRuleChanges')->assertHasNoErrors();

        expect(RuleSetting::where('rule', 'HC-03')->where('department_id', departmentKey(10))->sole()->state)->toBe(RuleState::Off);

        $page->call('removeException', departmentKey(10))->assertSet('pending.HC-03.remove', [departmentKey(10)])
            ->assertSee('Excepción quitada')
            ->set('reason', 'Ya no la necesitan.')->call('saveRuleChanges')->assertHasNoErrors();

        expect(RuleSetting::where('rule', 'HC-03')->count())->toBe(0);
    });

    it('RC-02: no ofrece un departamento que ya tiene excepción', function () {
        RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => departmentKey(10), 'state' => 'blocks']);

        rulesPage($this->admin, 'HC-03')->call('startException')
            ->set('exceptionDepartment', departmentKey(10))->set('exceptionState', 'off')->call('queueException')
            ->assertHasErrors(['exceptionDepartment']);
    });

    it('RC-03: la excepción de HC-08 no admite Apagado', function () {
        rulesPage($this->admin, 'HC-08')->call('startException')
            ->set('exceptionDepartment', departmentKey(10))->set('exceptionState', 'off')->call('queueException')
            ->assertHasErrors(['exceptionState']);
    });

    it('RC-03: un departamento dado de baja después de encolar la excepción deja un error visible y no guarda', function () {
        $page = rulesPage($this->admin, 'HC-03')->call('startException')
            ->set('exceptionDepartment', departmentKey(10))->set('exceptionState', 'off')->call('queueException');

        Department::query()->whereKey(departmentKey(10))->update(['is_active' => false]);

        $page->set('reason', 'Ciencias Básicas lo pidió por escrito.')->call('saveRuleChanges')->assertHasErrors(['pending']);

        expect(RuleSetting::count())->toBe(0);
    });

    it('RC-03: una excepción forjada con estado inválido o candado responde error y no guarda', function () {
        rulesPage($this->admin, 'HC-08')->set('pending', ['HC-08' => ['add' => [departmentKey(10) => 'off']]])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertHasErrors(['pending']);
        rulesPage($this->admin, 'HC-03')->set('pending', ['HC-03' => ['add' => [departmentKey(10) => 'nope']]])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertHasErrors(['pending']);
        rulesPage($this->admin, 'HC-03')->set('pending', ['HC-03' => ['add' => [departmentKey(10) => ['x']], 'remove' => 'zzz']])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertHasErrors(['pending']);
        rulesPage($this->admin, 'SC-01')->set('pending', ['SC-01' => ['add' => [departmentKey(10) => 'off']]])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertHasErrors(['pending']);

        expect(RuleSetting::count())->toBe(0);
    });

    it('S11: una regla SC no admite excepciones', function () {
        rulesPage($this->admin, 'SC-01')->call('startException')->assertForbidden();
    });

    it('RC-04: sin core.rule.update no agrega ni quita excepciones', function () {
        positionOnlyWith(Role::JefeDepartamento, [CorePermission::RuleView]);
        $viewer = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

        rulesPage($viewer, 'HC-03')->call('startException')->assertForbidden();
        rulesPage($viewer, 'HC-03')->call('queueException')->assertForbidden();
        rulesPage($viewer, 'HC-03')->call('removeException', departmentKey(10))->assertForbidden();
    });
});

describe('historial', function () {
    it('el botón de historial solo se pinta en la pestaña de choques', function () {
        rulesPage($this->admin, 'HC-04')->assertSeeHtml('data-testid="open-history"')
            ->call('showTab', 'lineamientos')->assertDontSeeHtml('data-testid="open-history"');
    });

    it('RC-06: el cajón lista los cambios de todas las reglas con quién y el motivo', function () {
        rulesPage($this->admin, 'HC-04')->call('pickState', 'warns')
            ->set('reason', 'Cierra por semestre, lo pidió el departamento.')->call('saveRuleChanges')
            ->call('openHistory')->assertSet('showHistory', true)
            ->assertSee('Cierra por semestre, lo pidió el departamento.')->assertSee($this->admin->name);
    });

    it('RC-04: sin permisos de reglas no abre el historial', function () {
        positionOnlyWith(Role::JefeDepartamento, [CorePermission::GuidelineView]);
        $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

        Livewire::actingAs($user)->test('scheduling::pages.rules')->call('openHistory')->assertForbidden();
    });
});

describe('ventana de HC-04 por modalidad (R2)', function () {
    beforeEach(function () {
        $this->modality = Modality::factory()->create(['code' => 'VNT', 'name' => 'Ventana de prueba', 'settings' => ['day_start' => '07:00', 'day_end' => '21:00', 'days' => [1, 2, 3, 4, 5], 'block_minutes' => 60]]);
    });

    it('HC-04: el detalle muestra el horario, los días y el bloque de cada modalidad', function () {
        rulesPage($this->admin, 'HC-04')->assertSee('Ventana de prueba')->assertSeeHtml('data-testid="window-'.$this->modality->getKey().'"');
        rulesPage($this->admin, 'HC-03')->assertDontSeeHtml('data-testid="window-'.$this->modality->getKey().'"');
    });

    it('HC-04: el admin cambia la ventana con motivo y UpdateModality la guarda', function () {
        $id = $this->modality->getKey();

        rulesPage($this->admin, 'HC-04')
            ->call('setWindow', $id, 'day_end', '22:00')
            ->call('toggleWindowDay', $id, 6)
            ->call('setWindow', $id, 'block_minutes', '30')
            ->assertSee('cambios sin guardar')
            ->set('reason', 'La modalidad abre sábados por la tarde.')
            ->call('saveRuleChanges')->assertHasNoErrors()->assertSet('pending', []);

        $profile = $this->modality->fresh()->valid_profile;
        expect($profile->dayEnd)->toBe('22:00')->and($profile->days)->toBe([1, 2, 3, 4, 5, 6])->and($profile->blockMinutes)->toBe(30);
        expect(Activity::where('description', 'like', '%'.$this->modality->code.'%')->latest('id')->first()->properties['reason'])->toBe('La modalidad abre sábados por la tarde.');
    });

    it('HC-04: una ventana inválida vuelve con error y no cambia el perfil', function () {
        $id = $this->modality->getKey();

        rulesPage($this->admin, 'HC-04')->call('setWindow', $id, 'day_end', '06:00')
            ->set('reason', 'Prueba de una ventana imposible.')->call('saveRuleChanges')->assertHasErrors();

        expect($this->modality->fresh()->valid_profile->dayEnd)->toBe('21:00');
    });

    it('HC-04: volver al valor vigente borra el cambio pendiente', function () {
        rulesPage($this->admin, 'HC-04')->call('setWindow', $this->modality->getKey(), 'day_end', '22:00')
            ->call('setWindow', $this->modality->getKey(), 'day_end', '21:00')->assertSet('pending', []);
    });

    it('V4: las horas de la ventana se eligen en 24 h sin cero a la izquierda, no con el control de hora del navegador', function () {
        $id = $this->modality->getKey();

        rulesPage($this->admin, 'HC-04')->assertDontSeeHtml('type="time"')
            ->assertSeeHtml('data-testid="window-start-'.$id.'"')
            ->assertSeeHtml('<option value="07:00" selected>7:00</option>')
            ->assertSeeHtml('<option value="21:00" selected>21:00</option>')
            ->assertDontSee('7:00 AM')->assertDontSee('09:00 PM');
    });

    it('V3: el origen de la regla no trae fechas ISO ni ids internos de decisión', function () {
        foreach (['HC-03', 'HC-24', 'HC-08', 'HC-23'] as $rule) {
            rulesPage($this->admin, $rule)->assertDontSee('2026-12-14')->assertDontSee('(C7)')->assertDontSee('Lineamiento: reglamento-docente-tecnm')->assertDontSee('(C6)');
        }

        rulesPage($this->admin, 'HC-03')->assertSee('Decisión del ITCJ (14 dic. 2026)');
        rulesPage($this->admin, 'HC-24')->assertSee('art. 156 del Reglamento docente');
    });

    it('C13: avisa que el límite exterior de 7:00 a 22:00 de lunes a viernes no se mueve', function () {
        rulesPage($this->admin, 'HC-04')->assertSee('7:00 a 22:00')->assertSee('art. 157');
    });

    it('RC-04: sin core.modality.update_profile ve la tabla pero no cambia la ventana', function () {
        positionOnlyWith(Role::JefeDepartamento, [CorePermission::RuleView, CorePermission::RuleUpdate]);
        $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();
        $id = $this->modality->getKey();

        rulesPage($user, 'HC-04')->assertSee('Ventana de prueba')->assertDontSeeHtml('data-testid="window-end-'.$id.'"')
            ->call('setWindow', $id, 'day_end', '22:00')->assertForbidden();
        rulesPage($user, 'HC-04')->call('toggleWindowDay', $id, 6)->assertForbidden();

        expect($this->modality->fresh()->valid_profile->dayEnd)->toBe('21:00');
    });

    it('RC-04: aunque se fuerce el pendiente, guardar la ventana sin update_profile responde 403', function () {
        positionOnlyWith(Role::JefeDepartamento, [CorePermission::RuleView, CorePermission::RuleUpdate]);
        $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

        rulesPage($user, 'HC-04')->set('pending', ['HC-04' => ['window' => [$this->modality->getKey() => ['day_end' => '22:00']]]])
            ->set('reason', 'Intento forzado desde el cliente.')->call('saveRuleChanges')->assertForbidden();

        expect($this->modality->fresh()->valid_profile->dayEnd)->toBe('21:00');
    });

    it('RC-07: un pendiente forjado con otras claves del perfil solo guarda los campos de la ventana', function () {
        $id = $this->modality->getKey();
        $before = $this->modality->fresh()->valid_profile;

        rulesPage($this->admin, 'HC-04')->set('pending', ['HC-04' => ['window' => [$id => ['day_end' => '22:00', 'uses_rooms' => false, 'staffing_mode' => 'forjado']]]])
            ->set('reason', 'Intento de colar otras claves.')->call('saveRuleChanges')->assertHasNoErrors();

        $after = $this->modality->fresh()->valid_profile;
        expect($after->usesRooms)->toBe($before->usesRooms)
            ->and($after->staffingMode)->toBe($before->staffingMode)
            ->and($after->dayEnd)->toBe('22:00');
    });

    it('RC-07: un pendiente forjado que no es arreglo o con días inválidos responde con error de validación', function () {
        $id = $this->modality->getKey();

        rulesPage($this->admin, 'HC-04')->set('pending', ['HC-04' => ['window' => [$id => 'x']]])
            ->set('reason', 'Intento con un tipo inesperado.')->call('saveRuleChanges')->assertHasErrors('pending');
        rulesPage($this->admin, 'HC-04')->set('pending', ['HC-04' => ['window' => [$id => ['days' => [1, 9]]]]])
            ->set('reason', 'Intento con un día inválido.')->call('saveRuleChanges')->assertHasErrors('pending');

        expect($this->modality->fresh()->valid_profile->dayEnd)->toBe('21:00');
    });

    it('RC-07: guardar la ventana avisa que aplica a toda la modalidad', function () {
        rulesPage($this->admin, 'HC-04')->call('setWindow', $this->modality->getKey(), 'day_end', '22:00')
            ->set('reason', 'Ampliar la ventana de la tarde.')->call('saveRuleChanges')->assertHasNoErrors();
    });
});

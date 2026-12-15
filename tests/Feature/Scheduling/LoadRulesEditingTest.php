<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Events\RuleSettingsChanged;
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

    it('S11: Avisa en una SC con peso personalizado conserva el peso y no deja cambios pendientes', function () {
        rulesPage($this->admin, 'SC-01')->set('pending', ['SC-01' => ['params' => ['weight' => 30]]])
            ->set('reason', 'Subimos el peso de la preferencia.')->call('saveRuleChanges')->assertHasNoErrors();

        rulesPage($this->admin, 'SC-01')->call('pickState', 'warns')->assertSet('pending', []);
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

<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use Livewire\Livewire;

/*
| Tarea 8b (1.184): la pantalla «Reglas de la carga» (`/reglas-de-la-carga`, scheduling::pages.rules), pestaña Choques en
| solo lectura. La ve quien tiene `core.rule.view` o `core.guideline.view` (RC-04); de fábrica, solo el admin.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

/**
 * @return list<string>
 */
function loadRulesMenuLabels(User $user): array
{
    test()->actingAs($user);
    $labels = [];

    foreach (app(Navigation::class)->visibleByArea(app(Actor::class)) as $area) {
        if ($area['area'] !== NavigationArea::CargaAcademica) {
            continue;
        }
        foreach ($area['groups'] as $group) {
            foreach ($group['entries'] as $entry) {
                $labels[] = $entry->item->label;
            }
        }
    }

    return $labels;
}

describe('quién entra', function () {
    it('RC-04: el admin abre /scheduling/rules y ve las reglas agrupadas por familia', function () {
        $this->actingAs($this->admin)->get(route('scheduling.rules'))
            ->assertOk()->assertSee('Reglas de la carga')->assertSee('HC-01')->assertSee('Estructura de la carga');
    });

    it('RC-04: sin core.rule.view ni core.guideline.view no ve la página ni el menú', function (Role $role, Closure $scope) {
        $user = User::factory()->withRole($role, $scope())->create();

        $this->actingAs($user)->get(route('scheduling.rules'))->assertForbidden();
        Livewire::actingAs($user)->test('scheduling::pages.rules')->assertForbidden();
        expect(loadRulesMenuLabels($user))->not->toContain('Reglas de la carga');
    })->with([
        'jefe de departamento' => [Role::JefeDepartamento, fn () => ['department_id' => departmentKey(10)]],
        'subdirección' => [Role::Subdireccion, fn () => []],
        'docente' => [Role::Docente, fn () => []],
        'coordinador de carrera' => [Role::Coordinador, fn () => ['campus_id' => Campus::factory()->create()->id, 'career_id' => Career::factory()->create()->id]],
        'jefe de proyecto docente de otro campus' => [Role::JefeProyectoDocente, fn () => ['campus_id' => Campus::factory()->create()->id, 'department_id' => departmentKey(20)]],
    ]);

    it('quien solo tiene core.guideline.view entra directo a Lineamientos y no ve Choques', function () {
        positionOnlyWith(Role::JefeDepartamento, [CorePermission::GuidelineView]);
        $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

        Livewire::actingAs($user)->test('scheduling::pages.rules')
            ->assertSet('tab', 'lineamientos')->assertDontSee('HC-01')->assertDontSeeHtml('data-testid="tab-choques"');
    });

    it('quien solo tiene core.guideline.view no sale de Lineamientos ni con ?tab=choques ni con showTab', function () {
        positionOnlyWith(Role::JefeDepartamento, [CorePermission::GuidelineView]);
        $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

        Livewire::withQueryParams(['tab' => 'choques'])->actingAs($user)->test('scheduling::pages.rules')
            ->assertSet('tab', 'lineamientos')->assertDontSee('HC-01');

        Livewire::actingAs($user)->test('scheduling::pages.rules')
            ->call('showTab', 'choques')->assertSet('tab', 'lineamientos')->assertDontSee('HC-01')
            ->call('showTab', 'lineamientos')->assertSet('tab', 'lineamientos');
    });

    it('con ambos permisos cambia entre Choques y Lineamientos', function () {
        Livewire::actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSet('tab', 'choques')->assertSee('HC-01')
            ->call('showTab', 'lineamientos')->assertSet('tab', 'lineamientos')->assertDontSee('HC-01')
            ->call('showTab', 'choques')->assertSet('tab', 'choques')->assertSee('HC-01')
            ->call('showTab', 'otra')->assertSet('tab', 'choques');
    });

    it('la entrada «Reglas de la carga» aparece en Carga académica para el admin', function () {
        expect(loadRulesMenuLabels($this->admin))->toContain('Reglas de la carga');
    });
});

describe('la lista de choques', function () {
    it('filtra por estado y por búsqueda y conserva la regla elegida en la URL', function () {
        Livewire::withQueryParams(['regla' => 'HC-03'])->actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSet('rule', 'HC-03')
            ->set('search', 'salón')->assertSee('HC-02')->assertDontSee('HC-09')
            ->set('search', '')->set('stateFilter', 'warns')->assertSee('HC-03')->assertDontSee('HC-01')
            ->set('stateFilter', '')->set('onlyExceptions', true)->assertSeeHtml('data-testid="rules-empty"');
    });

    it('filtra por estado blocks y off, e ignora un ?estado= inválido', function () {
        Livewire::actingAs($this->admin)->test('scheduling::pages.rules')
            ->set('stateFilter', 'blocks')->assertSee('HC-01')->assertDontSee('HC-03')
            ->set('stateFilter', 'off')->assertDontSee('HC-01')->assertDontSee('HC-03');

        Livewire::withQueryParams(['estado' => 'nada'])->actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSee('HC-01')->assertSee('HC-03');
    });

    it('«solo con excepciones» deja las reglas que tienen una excepción por departamento', function () {
        RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => departmentKey(10), 'state' => 'blocks']);

        Livewire::actingAs($this->admin)->test('scheduling::pages.rules')
            ->set('onlyExceptions', true)->assertSee('HC-03')->assertDontSee('HC-01')->assertSee('1 excepción');
    });

    it('una regla que no existe en el catálogo se limpia de la URL', function () {
        Livewire::withQueryParams(['regla' => 'HC-99'])->actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSet('rule', '');
    });

    it('muestra «Otras reglas (no configurables)» plegada con HC-14 a HC-21', function () {
        Livewire::actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSeeHtml('data-testid="other-rules"')->assertSee('HC-14')->assertSee('HC-21')
            ->assertDontSeeHtml('<details data-testid="other-rules" open');
    });

    it('RC-03: el candado se ve en HC-01 y en HC-08 con su artículo', function () {
        Livewire::actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSee('Candado físico')->assertSee('Candado de lineamiento');

        Livewire::withQueryParams(['regla' => 'HC-08'])->actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSee('Art. 147');
    });
});

describe('el detalle de solo lectura', function () {
    it('RC-01 y RC-02: muestra el estado, su efecto y las excepciones por departamento', function () {
        RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => departmentKey(10), 'state' => 'blocks', 'reason' => 'Cierra por semestre completo']);

        Livewire::withQueryParams(['regla' => 'HC-03'])->actingAs($this->admin)->test('scheduling::pages.rules')
            ->assertSeeHtml('data-testid="rule-effect"')->assertSee('Cierra por semestre completo')
            ->assertSee('Regla dura');
    });

    it('al elegir una regla con pickRule la deja en la URL', function () {
        Livewire::actingAs($this->admin)->test('scheduling::pages.rules')
            ->call('pickRule', 'HC-05')->assertSet('rule', 'HC-05')
            ->call('pickRule', 'HC-99')->assertSet('rule', 'HC-05');
    });
});

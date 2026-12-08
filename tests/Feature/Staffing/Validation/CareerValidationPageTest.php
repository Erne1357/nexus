<?php

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use Livewire\Livewire;
use Tests\Support\Staffing\AssignmentWorld;

/*
| «Validar la carga» del coordinador (tarea 1.93, VC-01, VC-02; maqueta 1-coord-b «Lista y panel»): la lista de las
| materias de su carrera, el cajón de observaciones y la validación con confirmación. Alcance: solo quien tiene
| StaffingPermission::LoadValidationCareer sobre la carrera.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->isc = $this->world->career('ISIC');
    $this->itic = $this->world->career('ITIC');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->redes = $this->world->subject('SCC-1020', 'Redes de Computadoras');
    $this->pooB = $this->world->group($this->poo, $this->isc, 'B', 2, [[1, '08:00', '09:00']], ['capacity' => 30]);
    $this->pooC = $this->world->group($this->poo, $this->isc, 'C', 2, [[1, '09:00', '10:00']], ['capacity' => 30]);
    $this->world->group($this->redes, $this->itic, 'A', 4);
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
});

function validationMenuOf(User $user): array
{
    test()->actingAs($user);
    app(Actor::class)->refresh();

    return array_values(array_map(
        fn (NavigationItem $item): string => $item->label.'|'.$item->area->value,
        array_filter(app(Navigation::class)->visibleTo(app(Actor::class)), fn (NavigationItem $item): bool => $item->label === 'Validar la carga'),
    ));
}

it('VC-01: el coordinador de ISIC ve sus materias, grupos y lugares', function () {
    $this->actingAs($this->coordinator)->get(route('staffing.validation.career'))
        ->assertOk()
        ->assertSee('Validar la carga')
        ->assertSee('Programación Orientada a Objetos')
        ->assertSee('SCC-1013')
        ->assertSee('Sin validar')
        ->assertDontSee('Redes de Computadoras');

    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->assertSee('Validas lo que ves hoy: 1 materias, 2 grupos, 60 lugares, con 0 observaciones pendientes.');
});

it('VC-01: se abre con la carga oculta para todos', function () {
    foreach ([AcademicLoadVisibility::SETTING, AcademicLoadVisibility::HEADS_SETTING] as $key) {
        app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get($key), false);
    }

    $this->actingAs($this->coordinator)->get(route('staffing.validation.career'))
        ->assertOk()
        ->assertSee('Programación Orientada a Objetos');
});

it('el coordinador de ITIC no abre la carrera ISIC (403)', function () {
    $other = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->itic->id])->create();

    $this->actingAs($other)->get(route('staffing.validation.career', ['carrera' => 'ISIC']))->assertForbidden();
    $this->actingAs($other)->get(route('staffing.validation.career', ['carrera' => 'ITIC']))->assertOk()->assertSee('Redes de Computadoras');
});

it('el jefe, el docente y el alumno no la abren (403)', function (Role $role) {
    $user = User::factory()->withRole($role, match ($role) {
        Role::JefeDepartamento => ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id],
        Role::Docente => ['campus_id' => $this->world->campus->id],
        default => [],
    })->create();

    $this->actingAs($user)->get(route('staffing.validation.career'))->assertForbidden();
    // El jefe tiene su propia página (1.94); el docente y el alumno no ven la entrada.
    expect(validationMenuOf($user))->toBe($role === Role::JefeDepartamento ? ['Validar la carga|academico'] : []);
})->with([
    'jefe' => [Role::JefeDepartamento],
    'docente' => [Role::Docente],
    'alumno' => [Role::Alumno],
]);

it('VC-02: agrega, edita y retira una observación desde el cajón', function () {
    $page = Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->call('openObservation', $this->poo->id)
        ->assertSet('showObservation', true)
        ->set('kind', 'missing_group')
        ->set('quantity', '2')
        ->set('note', 'Hay demanda en la tarde')
        ->call('saveObservation')
        ->assertSet('showObservation', false)
        ->assertSee('Falta un grupo');

    $observation = LoadObservation::query()->sole();
    expect($observation->kind)->toBe(LoadObservationKind::MissingGroup)
        ->and($observation->quantity)->toBe(2)
        ->and($observation->department_id)->toBe($this->world->department->id);

    $page->assertSee('Validas lo que ves hoy: 1 materias, 2 grupos, 60 lugares, con 1 observación pendiente.')
        ->call('editObservation', $observation->id)
        ->assertSet('kind', 'missing_group')
        ->set('kind', 'extra_group')
        ->set('quantity', '1')
        ->call('saveObservation')
        ->assertHasNoErrors();

    expect($observation->fresh()->kind)->toBe(LoadObservationKind::ExtraGroup);

    $page->call('withdraw', $observation->id);
    expect($observation->fresh()->withdrawn_at)->not->toBeNull();
});

it('VC-02: el cajón muestra lo que rechaza la Action y no cierra', function () {
    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->call('openObservation', $this->poo->id)
        ->set('kind', 'other')
        ->set('note', '')
        ->call('saveObservation')
        ->assertHasErrors(['note'])
        ->assertSet('showObservation', true);
});

it('VC-02: «Falta la materia» ofrece solo materias sin grupo', function () {
    $missing = $this->world->subject('SCC-1099', 'Graficación');
    $plan = StudyPlan::factory()->create(['career_id' => $this->isc->id, 'is_active' => true]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $missing->id, 'semester' => 6]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $this->poo->id, 'semester' => 2]);

    $page = Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->call('openMissingSubject')
        ->assertSet('kind', 'missing_subject')
        ->assertSee('Graficación')
        ->assertDontSee('SCC-1013 ·');

    $page->set('subjectId', $missing->id)->set('quantity', '1')->call('saveObservation')->assertHasNoErrors();

    expect(LoadObservation::query()->sole()->subject_id)->toBe($missing->id);
});

it('VC-01: valida con confirmación y muestra «Validada»', function () {
    $page = Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->call('confirmValidate')
        ->assertSet('showValidate', true);

    expect(LoadValidation::query()->count())->toBe(0);

    $page->call('validateLoad')->assertSet('showValidate', false)->assertSee('Validada')->assertSee('Validar de nuevo');

    expect(LoadValidation::query()->sole()->summary)->toMatchArray(['subjects' => 1, 'groups' => 2, 'seats' => 60]);
});

it('VC-02: no edita ni retira la observación de otro coordinador', function () {
    $other = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->itic->id])->create();
    $observation = LoadObservation::factory()->create([
        'term_id' => $this->world->term->id, 'modality_id' => modalityOf('PRES')->id, 'career_id' => $this->isc->id,
        'department_id' => $this->world->department->id, 'subject_id' => $this->poo->id, 'created_by' => $this->coordinator->id,
    ]);

    Livewire::actingAs($other)->withQueryParams(['carrera' => 'ITIC'])->test('staffing::pages.validation-career')
        ->call('withdraw', $observation->id)
        ->assertForbidden();
});

it('el menú le muestra «Validar la carga» en Académico solo al coordinador', function () {
    expect(validationMenuOf($this->coordinator))->toBe(['Validar la carga|academico']);
});

it('VC-01: la coordinadora de dos carreras ve el selector de carrera y al cambiar cambia la tabla', function () {
    $both = User::factory()
        ->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])
        ->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->itic->id])
        ->create();

    Livewire::actingAs($both)->test('staffing::pages.validation-career')
        ->assertSeeHtml('data-testid="validation-career-select"')
        ->assertSee('Programación Orientada a Objetos')
        ->assertDontSee('Redes de Computadoras')
        ->set('carrera', 'ITIC')
        ->assertSee('Redes de Computadoras')
        ->assertDontSee('Programación Orientada a Objetos');
});

it('VC-01: con una sola carrera no hay selector de carrera', function () {
    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->assertDontSeeHtml('data-testid="validation-career-select"');
});

it('VC-01: una carrera fuera de su alcance en la dirección da 403 aunque tenga selector', function () {
    $both = User::factory()
        ->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])
        ->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->itic->id])
        ->create();

    $this->actingAs($both)->get(route('staffing.validation.career', ['carrera' => 'XXXX']))->assertForbidden();
});

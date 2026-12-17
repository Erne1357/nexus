<?php

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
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
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\Validation\ValidateCareerLoad;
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
        ->assertSee('Validas lo que ves hoy, con 0 observaciones pendientes.')
        ->assertSeeInOrder(['1', 'materias', '2', 'grupos', '60', 'lugares']);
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

    $page->assertSee('Validas lo que ves hoy, con 1 observación pendiente.')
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

it('1.227: la guía de la coordinadora no habla de la orden de selección', function () {
    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->assertSee('Revisa que la carga traiga lo que propusiste para tu carrera.')
        ->assertSee('Validar no frena nada: los docentes siguen eligiendo grupos.')
        ->assertDontSee('orden de selección');
});

it('D2 y VC-01: cada grupo muestra docente y salón de solo lectura, sin controles para cambiarlos', function () {
    $this->pooB->update(['teacher_id' => $this->world->teacher('Ana Ruiz')->id]);
    $this->pooB->sessions()->update(['room_id' => Room::factory()->for(Building::factory()->create(['campus_id' => $this->world->campus->id]))->create(['code' => 'LC-110'])->id]);

    $page = Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->assertSeeInOrder(['Ana Ruiz', 'Sin docente'])
        ->assertSee('LC-110')
        ->assertSee('Sin salón');

    $dom = domOf($page);
    expect($dom->querySelectorAll('[data-subject] select, [data-subject] input, [data-testid="subject-groups"] button'))->toHaveCount(0);
});

it('1.227: las acciones de la materia van en el menú «Acciones»', function () {
    $page = Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career');
    $menu = textOf(domOf($page)->querySelector('[data-testid="subject-actions"]'));

    expect($menu)->toContain('Dejar observación');
    $page->assertSeeHtml('data-testid="subject-actions"')->call('openObservation', $this->poo->id)->assertSet('showObservation', true);
});

it('GD-01: la chapa dice qué departamento la imparte solo cuando difiere del de la materia', function () {
    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')->assertDontSeeHtml('data-testid="teaching-tag"');

    $other = Department::factory()->create(['name' => 'Ciencias Básicas']);
    $this->pooB->update(['teaching_department_id' => $other->id]);

    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->assertSeeHtml('data-testid="teaching-tag"')
        ->assertSee('La imparte Ciencias Básicas (no '.$this->world->department->name.')');
});

it('«Falta una materia» está en el panel y abre el cajón', function () {
    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->assertSeeHtml('data-testid="validation-panel"')
        ->call('openMissingSubject')
        ->assertSet('showObservation', true)
        ->assertSet('kind', 'missing_subject');
});

it('el panel se ve bien ya validada', function () {
    LoadValidation::factory()->forCareer($this->isc)->create([
        'term_id' => $this->world->term->id, 'modality_id' => modalityOf('PRES')->id, 'validated_by' => $this->coordinator->id,
    ]);

    Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career')
        ->assertSeeText('Validada')
        ->assertSeeText('por '.$this->coordinator->name)
        ->assertSee('Validar de nuevo')
        ->assertDontSee('Sin validar');
});

describe('VC-08: «Cambió» después de validar', function () {
    beforeEach(function () {
        $this->validateCareer = fn () => app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, modalityOf('PRES')->id, $this->isc);
        $this->page = fn (array $query = []) => Livewire::withQueryParams($query)->actingAs($this->coordinator)->test('staffing::pages.validation-career');
    });

    it('la validación guarda la huella de cada grupo de la carrera', function () {
        $validation = ($this->validateCareer)();

        expect(array_keys($validation->snapshot['groups']))->toEqualCanonicalizing([$this->pooB->id, $this->pooC->id]);
    });

    it('sin cambios no dice «Cambió» y el botón sigue en contorno', function () {
        ($this->validateCareer)();

        $page = ($this->page)()->assertDontSeeText('cambió desde entonces')->assertDontSeeHtml('data-testid="segment-cambiaron"');

        expect(domOf($page)->querySelector('[data-testid="validate"]')?->getAttribute('class'))->toContain('btn-outline');
    });

    it('un grupo que cambió después de validar: chapa en la materia y el grupo con el detalle, segmento, panel y «Validar de nuevo» primario', function () {
        ($this->validateCareer)();
        $this->pooC->update(['capacity' => 40]);

        $page = ($this->page)()
            ->assertSeeText('Validada')
            ->assertSeeText('cambió desde entonces')
            ->assertSeeHtml('data-testid="subject-changed"')
            ->assertSeeHtml('data-testid="group-changed"')
            ->assertSeeText('Cupo 30 → 40')
            ->assertSeeHtml('data-testid="segment-cambiaron"')
            ->assertSeeHtml('data-testid="panel-changed-subjects"')
            ->assertSeeText('sigue vigente; vuelve a validar si estás de acuerdo con lo que cambió.');

        expect(domOf($page)->querySelector('[data-testid="validate"]')?->getAttribute('class'))->toContain('btn-primary');

        $page->set('segmento', 'cambiaron')->assertSeeText('Programación Orientada a Objetos')->assertDontSeeText('Redes de Computadoras');
    });

    it('un cambio de docente, salón o espacio después de validar no marca a la coordinadora', function () {
        ($this->validateCareer)();
        $this->pooB->update(['teacher_id' => $this->world->teacher('Ana Pérez')->id]);
        $this->poo->forceFill(['required_space' => RequiredSpace::Laboratorio])->save();

        ($this->page)()->assertDontSeeText('cambió desde entonces')->assertDontSeeHtml('data-testid="subject-changed"');
    });

    it('el cambio de horario marca la materia; el grupo lleva solo el detalle, sin repetir la chapa', function () {
        ($this->validateCareer)();
        $this->pooC->sessions()->update(['starts_at' => '10:00', 'ends_at' => '11:00']);

        $dom = domOf(($this->page)());

        expect($dom->querySelectorAll('[data-testid="subject-changed"]'))->toHaveCount(1)
            ->and($dom->querySelector('[data-testid="group-changed"]')?->textContent)->toContain('Horario')
            ->and($dom->querySelectorAll('[data-testid="group-changed"] .badge'))->toHaveCount(0);
    });

    it('un grupo nuevo después de validar dice «Grupo nuevo» y uno cancelado, «Se canceló el grupo»', function () {
        ($this->validateCareer)();
        $this->world->group($this->poo, $this->isc, 'D', 2, [[2, '07:00', '08:00']]);
        $this->pooB->update(['status' => GroupStatus::Cancelled]);

        ($this->page)()
            ->assertSeeText('Grupo nuevo')
            ->assertSeeHtml('data-testid="panel-canceled"')
            ->assertSeeText('Se canceló el grupo B');
    });

    it('cambiar y revertir deja la carga igual: no hay «Cambió»', function () {
        ($this->validateCareer)();
        $this->pooC->update(['capacity' => 40]);
        $this->pooC->update(['capacity' => 30]);

        ($this->page)()->assertDontSeeText('cambió desde entonces');
    });

    it('«Validar de nuevo» guarda otra validación con la huella de hoy y quita el aviso', function () {
        ($this->validateCareer)();
        $this->pooC->update(['capacity' => 40]);
        $this->travel(1)->minutes();

        ($this->page)()->call('validateLoad')->assertDontSeeText('cambió desde entonces');

        expect(LoadValidation::query()->count())->toBe(2);
    });

    it('una validación vieja sin huella y sin entradas de bitácora no marca nada', function () {
        Group::query()->update(['created_at' => now()->subDay()]);
        $this->travelTo(now()->subHour());
        LoadValidation::factory()->forCareer($this->isc)->create(['validated_by' => $this->coordinator->id, 'term_id' => $this->world->term->id, 'modality_id' => modalityOf('PRES')->id]);
        $this->travelBack();

        ($this->page)()->assertOk()->assertSeeText('Validada')->assertDontSeeText('cambió desde entonces');
    });
});

<?php

use App\Modules\Academic\Enums\PrerequisiteKind;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Specialty;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanPrerequisitePending;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectPrerequisite;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| «Por validar» (D18 y D19 de la migración del SII; maqueta B elegida el 5 de noviembre de 2026): las materias que la
| migración no pudo poner en la retícula de un plan porque no traían semestre. En la pantalla del plan, el segmentado
| «Retícula | Por validar (N)»; la bandeja de pendientes a la izquierda de la retícula, con búsqueda; elegir una
| muestra «Colocar aquí» en cada semestre, y el panel lateral confirma con el semestre, la carga del semestre y
| «Agregar a la retícula» (ResolvePendingPlacement). En la lista de planes, «N por validar» y el filtro «Por validar».
| Solo el jefe del Departamento de Servicios Escolares (D19) y el admin: `academic.placement.validate` sobre la unidad
| SERVICIOS-ESCOLARES. Ni un coordinador ni el jefe de un departamento académico ven la pestaña ni resuelven.
*/

/**
 * Un plan de cuatro semestres con tres pendientes (una de especialidad), uno resuelto y uno de otro plan; las
 * personas: el admin, el jefe de Servicios Escolares, el jefe de un departamento académico y un coordinador.
 */
function pendingFixture(object $test): void
{
    $test->services = OrgUnit::factory()->create(['code' => OrgTree::SCHOOL_SERVICES, 'name' => 'Departamento de Servicios Escolares', 'kind' => OrgUnitKind::Departamento]);
    $test->department = Department::factory()->create(['name' => 'Ciencias Básicas']);
    $test->career = Career::factory()->create(['code' => 'IIND', 'name' => 'Ingeniería Industrial', 'department_id' => $test->department->id]);
    $test->plan = StudyPlan::factory()->for($test->career)->create(['code' => 'IIND-2004', 'name' => 'Ingeniería Industrial', 'version' => '2004', 'semesters_count' => 4]);
    $test->otherPlan = StudyPlan::factory()->for($test->career)->create(['code' => 'IIND-2010', 'name' => 'Ingeniería Industrial 2010', 'semesters_count' => 9]);
    $test->idlePlan = StudyPlan::factory()->for($test->career)->create(['code' => 'IIND-2024', 'name' => 'Ingeniería Industrial 2024']);
    $test->quality = Specialty::factory()->for($test->plan)->create(['code' => 'IIND-CAL', 'name' => 'Calidad']);

    $subject = fn (string $code, string $name, int $theory, int $practice, int $credits): Subject => Subject::factory()->for($test->department)->create([
        'code' => $code, 'name' => $name, 'theory_hours' => $theory, 'practice_hours' => $practice, 'credits' => $credits,
    ]);

    placeInPlan($test->plan, $subject('ACF-0901', 'Cálculo Diferencial', 3, 2, 5), 3);
    placeInPlan($test->plan, $subject('AEF-1024', 'Física General', 2, 2, 4), 3);
    placeInPlan($test->plan, $subject('IND-1010', 'Estudio del Trabajo', 3, 2, 5), 3, $test->quality);

    $pending = fn (StudyPlan $plan, Subject $subject, string $grid, ?Specialty $specialty = null): StudyPlanSubjectPending => StudyPlanSubjectPending::factory()
        ->for($plan)->for($subject, 'subject')->create(['sii_grid' => $grid, 'specialty_id' => $specialty?->id]);

    $test->modern = $pending($test->plan, $subject('AE22', 'Física Moderna', 3, 2, 5), '3/5');
    $test->drawing = $pending($test->plan, $subject('AE9', 'Dibujo Electrónico', 2, 2, 4), '5/5');
    $test->seminar = $pending($test->plan, $subject('AE58', 'Seminario de Titulación', 0, 4, 4), '1/5', $test->quality);
    $pending($test->plan, $subject('AE1', 'Ya Resuelta', 2, 2, 4), '5/5')->forceFill(['resolved_at' => now()])->save();
    $pending($test->otherPlan, $subject('AE80', 'Desarrollo Sustentable', 3, 2, 5), '2/5');

    $campus = Campus::factory()->create();
    $test->admin = User::factory()->admin()->create();
    $test->servicesHead = User::factory()->withRole(Role::JefeDepartamento, ['org_unit_id' => $test->services->id])->create(['name' => 'Sara Escolar']);
    $test->academicHead = User::factory()->withRole(Role::JefeDepartamento, ['org_unit_id' => $test->department->id])->create();
    $test->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $campus->id, 'career_id' => $test->career->id])->create();
}

function pendingTab(User $user, StudyPlan $plan): Testable
{
    return Livewire::actingAs($user)->test('academic::components.pending-placements', ['planId' => $plan->id]);
}

function seesPlansEntry(User $user): bool
{
    test()->actingAs($user);

    return collect(app(Navigation::class)->visibleTo(app(Actor::class)))
        ->contains(fn (NavigationItem $item): bool => $item->label === 'Planes de estudio');
}

beforeEach(function () {
    departmentHeadFocus(false);
    pendingFixture($this);
});

describe('pantalla del plan', function () {
    it('el jefe de Servicios Escolares y el admin ven el segmentado con cuántas materias hay por validar', function (string $who) {
        $page = domOf($this->actingAs($this->{$who})->get(route('academic.plans.show', $this->plan))->assertOk());

        expect(textOf($page->querySelector('[data-testid="view-grid"]')))->toBe('Retícula')
            ->and(textOf($page->querySelector('[data-testid="view-pending"]')))->toBe('Por validar 3')
            ->and($page->querySelector('[data-testid="view-grid"]')->getAttribute('aria-pressed'))->toBe('true')
            ->and($page->querySelector('[data-testid="pending-tray"]'))->toBeNull();
    })->with(['servicesHead', 'admin']);

    it('«Por validar» muestra la bandeja con cada materia: nombre, clave, horas y créditos y su retícula del SII', function () {
        $page = domOf($this->actingAs($this->servicesHead)->get(route('academic.plans.show', [$this->plan, 'vista' => 'por-validar']))->assertOk());
        $chips = array_map(textOf(...), iterator_to_array($page->querySelectorAll('[data-pending]')));

        expect($page->querySelector('[data-testid="view-pending"]')->getAttribute('aria-pressed'))->toBe('true')
            ->and(textOf($page->querySelector('[data-testid="pending-tray"] h2')))->toBe('Por validar 3')
            ->and($chips)->toBe([
                'Física Moderna AE22 · 3-2-5 Retícula del SII 3/5',
                'Seminario de Titulación AE58 · 0-4-4 Retícula del SII 1/5',
                'Dibujo Electrónico AE9 · 2-2-4 Retícula del SII 5/5',
            ])
            ->and(textOf($page->querySelector('[data-testid="pending-grid"] [data-semester="3"]')))->toContain('Cálculo Diferencial', 'Física General')
            ->and($page->querySelector('[data-place-semester]'))->toBeNull();
    });

    it('busca en la bandeja por clave o nombre', function () {
        $tab = pendingTab($this->servicesHead, $this->plan)->set('search', 'moderna');

        expect(array_map(fn ($chip) => $chip->getAttribute('data-pending'), iterator_to_array(domOf($tab)->querySelectorAll('[data-pending]'))))->toBe(['AE22']);
    });

    it('elegir una materia muestra «Colocar aquí» en cada semestre y abre el panel con el semestre y su carga', function () {
        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id);
        $dom = domOf($tab);

        expect($dom->querySelector('[data-pending="AE22"]')->getAttribute('aria-pressed'))->toBe('true')
            ->and(array_map(fn ($button) => textOf($button), iterator_to_array($dom->querySelectorAll('[data-place-semester]'))))->toBe(array_fill(0, 4, 'Colocar aquí'))
            ->and($dom->querySelector('[data-place-semester="3"]')->getAttribute('aria-label'))->toBe('Colocar Física Moderna en el semestre 3');

        $tab->call('openPlace', 3)->assertSet('showDrawer', true)->assertSet('semester', '3');
        $drawer = domOf($tab)->querySelector('[data-testid="pending-drawer"]');

        expect(textOf($drawer->querySelector('h2')))->toBe('Física Moderna')
            ->and(textOf($drawer->querySelector('[data-testid="pending-facts"]')))->toBe('Créditos 5 Horas T-P 3-2 Especialidad Ninguna Retícula SII 3/5')
            ->and(textOf($drawer->querySelector('[data-testid="pending-load"]')))->toBe('Semestre 3: 2 materias · 9 cr → 14 cr');

        $tab->set('semester', '1');

        expect(textOf(domOf($tab)->querySelector('[data-testid="pending-load"]')))->toBe('Semestre 1: 0 materias · 0 cr → 5 cr');
    });

    it('la carga de una materia de especialidad cuenta el tronco común y esa especialidad', function () {
        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->seminar->id)->call('openPlace', 3);
        $drawer = domOf($tab)->querySelector('[data-testid="pending-drawer"]');

        expect(textOf($drawer->querySelector('[data-testid="pending-facts"]')))->toContain('Especialidad Calidad')
            ->and(textOf($drawer->querySelector('[data-testid="pending-load"]')))->toBe('Semestre 3: 3 materias · 14 cr → 18 cr');
    });

    it('«Agregar a la retícula» la pone en el semestre, la quita de la bandeja y avisa', function () {
        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 3)->set('semester', '2')->call('place');

        $placement = StudyPlanSubject::where('study_plan_id', $this->plan->id)->where('subject_id', $this->modern->subject_id)->sole();
        $dom = domOf($tab);

        expect($placement->semester)->toBe(2)
            ->and($this->modern->fresh())->resolved_at->not->toBeNull()->resolved_by->toBe($this->servicesHead->id)
            ->and(lastToastOf($tab))->toMatchArray(['type' => 'success', 'title' => '«Física Moderna» agregada al semestre 2'])
            ->and($dom->querySelector('[data-pending="AE22"]'))->toBeNull()
            ->and(textOf($dom->querySelector('[data-testid="pending-grid"] [data-semester="2"]')))->toContain('Física Moderna')
            ->and($dom->querySelector('[data-testid="pending-grid"] [data-subject="AE22"]')->hasAttribute('data-new'))->toBeTrue()
            ->and($dom->querySelector('[data-place-semester]'))->toBeNull();
        $tab->assertSet('showDrawer', false)->assertSet('pickedId', null)->assertDispatched('pending-placed');
    });

    it('el segmentado y los datos del plan se actualizan al colocar una materia', function () {
        $page = Livewire::actingAs($this->servicesHead)->withQueryParams(['vista' => 'por-validar'])->test('academic::pages.plan', ['plan' => $this->plan->id]);
        pendingTab($this->servicesHead, $this->plan)->call('pick', $this->drawing->id)->call('openPlace', 1)->call('place');

        $page->dispatch('pending-placed');
        $dom = domOf($page);

        expect(textOf($dom->querySelector('[data-testid="view-pending"]')))->toBe('Por validar 2')
            ->and(textOf($dom->querySelector('[data-testid="plan-facts"]')))->toContain('Materias 4');
    });

    it('los errores de la Action se ven en el panel', function () {
        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 3);

        $tab->set('semester', '7')->call('place')->assertHasErrors('semester');
        expect($tab->errors()->get('semester'))->toBe(['El semestre debe ser de 1 a 4: el plan tiene 4 semestres.']);

        $this->modern->subject->update(['is_active' => false]);
        $tab->set('semester', '3')->call('place')->assertHasErrors('pending');
        expect($tab->errors()->get('pending'))->toBe(['AE22 está inactiva en el catálogo: actívala antes de ponerla en una retícula.']);

        expect(textOf(domOf($tab)->querySelector('[data-testid="pending-error"]')))->toBe('AE22 está inactiva en el catálogo: actívala antes de ponerla en una retícula.')
            ->and($this->modern->fresh()->resolved_at)->toBeNull();
        $tab->assertSet('showDrawer', true);
    });

    it('D22: en un plan inactivo también se colocan las materias por validar', function () {
        $this->plan->update(['is_active' => false]);

        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 2)->call('place');

        $tab->assertHasNoErrors();
        expect(lastToastOf($tab))->toMatchArray(['type' => 'success', 'title' => '«Física Moderna» agregada al semestre 2'])
            ->and($this->modern->fresh()->resolved_at)->not->toBeNull()
            ->and(StudyPlanSubject::query()->where('study_plan_id', $this->plan->id)->where('subject_id', $this->modern->subject_id)->value('semester'))->toBe(2);
    });

    it('si otra sesión ya la resolvió, lo dice y la quita de la bandeja', function () {
        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 3);
        $this->modern->forceFill(['resolved_at' => now()])->save();

        $tab->call('place');

        expect(lastToastOf($tab))->toMatchArray(['type' => 'info', 'title' => 'Esa materia ya se validó.'])
            ->and(domOf($tab)->querySelector('[data-pending="AE22"]'))->toBeNull();
        $tab->assertSet('showDrawer', false)->assertSet('pickedId', null);
    });

    it('un plan sin pendientes dice que no hay materias por validar', function () {
        $page = domOf($this->actingAs($this->servicesHead)->get(route('academic.plans.show', [$this->idlePlan, 'vista' => 'por-validar']))->assertOk());

        expect(textOf($page->querySelector('[data-testid="pending-empty"]')))->toBe('No hay materias por validar en este plan')
            ->and(textOf($page->querySelector('[data-testid="view-pending"]')))->toBe('Por validar');
    });

    it('un pendiente de otro plan o ya resuelto no se elige', function () {
        $done = StudyPlanSubjectPending::where('study_plan_id', $this->plan->id)->whereNotNull('resolved_at')->sole();

        pendingTab($this->servicesHead, $this->plan)->call('pick', $done->id)->assertNotFound();
        pendingTab($this->servicesHead, $this->plan)->call('pick', StudyPlanSubjectPending::where('study_plan_id', $this->otherPlan->id)->value('id'))->assertNotFound();
        pendingTab($this->servicesHead, $this->plan)->call('openPlace', 2)->assertSet('showDrawer', false);
    });

    it('D18: una materia con semestre sugerido abre el panel con ese semestre elegido y «Sugerido: N»; Escolares lo confirma o lo cambia', function () {
        $this->drawing->update(['suggested_semester' => 2]);
        $tab = pendingTab($this->servicesHead, $this->plan);

        expect(textOf(domOf($tab)->querySelector('[data-pending="AE9"]')))->toBe('Dibujo Electrónico AE9 · 2-2-4 Retícula del SII 5/5 Sugerido: 2');

        $tab->call('pick', $this->drawing->id)->assertSet('showDrawer', true)->assertSet('semester', '2');
        $drawer = domOf($tab)->querySelector('[data-testid="pending-drawer"]');

        expect(textOf($drawer))->toContain('Semestre Semestre 1 Semestre 2 Semestre 3 Semestre 4 Sugerido: 2')
            ->and(textOf($drawer->querySelector('[data-testid="pending-load"]')))->toBe('Semestre 2: 0 materias · 0 cr → 4 cr')
            ->and($this->drawing->fresh()->resolved_at)->toBeNull();

        $tab->set('semester', '4')->call('place')->assertHasNoErrors();

        expect(StudyPlanSubject::where('study_plan_id', $this->plan->id)->where('subject_id', $this->drawing->subject_id)->value('semester'))->toBe(4);
    });

    it('D18: una sugerencia fuera de los semestres que se ofrecen no abre el panel y lo dice', function () {
        $this->modern->update(['suggested_semester' => 7]);
        $tab = pendingTab($this->servicesHead, $this->plan);

        expect(textOf(domOf($tab)->querySelector('[data-pending="AE22"]')))->toEndWith('Sugerido: 7 (aún no se ofrece en esta retícula)');

        $tab->call('pick', $this->modern->id)->assertSet('pickedId', $this->modern->id)->assertSet('showDrawer', false)
            ->call('openPlace', 3);

        expect(textOf(domOf($tab)->querySelector('[data-testid="pending-drawer"]')))->toContain('Sugerido: 7 (aún no se ofrece en esta retícula)');
    });

    it('D18: en una retícula histórica no se usa la sugerencia que haya quedado', function () {
        $this->plan->update(['is_historical' => true]);
        $this->drawing->update(['suggested_semester' => 2]);
        $tab = pendingTab($this->servicesHead, $this->plan);

        expect(textOf(domOf($tab)->querySelector('[data-pending="AE9"]')))->toBe('Dibujo Electrónico AE9 · 2-2-4 Retícula del SII 5/5');

        $tab->call('pick', $this->drawing->id)->assertSet('showDrawer', false)->call('openPlace', 3);

        expect(textOf(domOf($tab)->querySelector('[data-testid="pending-drawer"]')))->not->toContain('Sugerido');
    });

    it('D18: en una retícula histórica, un aviso arriba dice que solo hace falta asignar semestre si vuelve un alumno', function () {
        $this->plan->update(['is_historical' => true]);

        expect(textOf(domOf(pendingTab($this->servicesHead, $this->plan))->querySelector('[data-testid="pending-historical"]')))
            ->toBe('Retícula histórica: el SII no trae el semestre de estas materias y ningún alumno está inscrito en este plan. Solo hace falta asignárselo si vuelve un alumno.')
            ->and(domOf(pendingTab($this->servicesHead, $this->otherPlan))->querySelector('[data-testid="pending-historical"]'))->toBeNull();
    });

    it('para el jefe de Servicios Escolares la retícula es de solo lectura', function () {
        $page = Livewire::actingAs($this->servicesHead)->test('academic::pages.plan', ['plan' => $this->plan->id]);
        $dom = domOf($page);
        $row = StudyPlanSubject::where('study_plan_id', $this->plan->id)->firstOrFail();

        expect($dom->querySelector('[data-testid="open-specialties"]')->hasAttribute('disabled'))->toBeTrue()
            ->and($dom->querySelector('[data-add-semester="1"]')->hasAttribute('disabled'))->toBeTrue();

        $page->call('select', $row->id)->assertSet('showDrawer', false)->assertSet('selectedId', $row->id);
        expect(textOf(domOf($page)->querySelector('[data-testid="chain-info"]')))->not->toBe('');

        $page->call('clearFocus')->assertSet('selectedId', null);
        $page->call('openSpecialties')->assertForbidden();
    });
});

describe('requisitos que esperan (seriación del SII, confirmado el 10 de noviembre de 2026)', function () {
    beforeEach(function () {
        $code = fn (string $code): Subject => Subject::query()->where('code', $code)->sole();
        $this->waiting = fn (string $subject, string $prerequisite, PrerequisiteKind $kind = PrerequisiteKind::Seriacion): StudyPlanPrerequisitePending => StudyPlanPrerequisitePending::factory()->create([
            'study_plan_id' => $this->plan->id, 'subject_id' => $code($subject)->id, 'prerequisite_subject_id' => $code($prerequisite)->id, 'kind' => $kind,
        ]);
        $this->drawer = fn (StudyPlanSubjectPending $pending, int $semester) => domOf(pendingTab($this->servicesHead, $this->plan)->call('pick', $pending->id)->call('openPlace', $semester))
            ->querySelector('[data-testid="pending-drawer"]');
    });

    it('al validar una materia, el panel dice qué requisitos entran con ella a la seriación y cuáles esperan a la otra materia', function () {
        ($this->waiting)('AE22', 'ACF-0901');
        ($this->waiting)('AEF-1024', 'AE22', PrerequisiteKind::Correquisito);
        ($this->waiting)('AE22', 'AE9');

        $drawer = ($this->drawer)($this->modern, 3);

        expect(textOf($drawer->querySelector('[data-testid="pending-prerequisites"]')))->toBe('Al asignarle semestre entran a la seriación: pide ACF-0901 (seriación), AEF-1024 la pide (correquisito).')
            ->and(textOf($drawer->querySelector('[data-testid="pending-prerequisites-waiting"]')))->toBe('Esperan a que se valide la otra materia: pide AE9 (seriación).')
            ->and($drawer->querySelector('[data-testid="pending-prerequisites-notes"]'))->toBeNull();
    });

    it('marca el que no entraría porque cerraría un ciclo, con el semestre elegido: primero entra el que respeta el orden de los semestres', function () {
        ($this->waiting)('ACF-0901', 'AE22');
        ($this->waiting)('AE22', 'ACF-0901');

        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 4);

        expect(textOf(domOf($tab)->querySelector('[data-testid="pending-prerequisites"]')))
            ->toBe('Al asignarle semestre entran a la seriación: pide ACF-0901 (seriación), ACF-0901 la pide (seriación; no entraría: cerraría un ciclo de seriación).');

        $tab->set('semester', '2');

        expect(textOf(domOf($tab)->querySelector('[data-testid="pending-prerequisites"]')))
            ->toBe('Al asignarle semestre entran a la seriación: pide ACF-0901 (seriación; no entraría: cerraría un ciclo de seriación), ACF-0901 la pide (seriación).');
    });

    it('pinta la nota de un requisito que siguió esperando', function () {
        ($this->waiting)('AE22', 'ACF-0901')->forceFill(['note' => 'Cierra un ciclo de seriación: ACF-0901 ya pide, en cadena, a AE22. Sigue esperando.'])->save();

        expect(textOf(($this->drawer)($this->modern, 3)->querySelector('[data-testid="pending-prerequisites-notes"]')))
            ->toBe('ACF-0901: Cierra un ciclo de seriación: ACF-0901 ya pide, en cadena, a AE22. Sigue esperando.');
    });

    it('una materia sin requisitos que esperan no lleva esas líneas', function () {
        ($this->waiting)('AE22', 'ACF-0901');

        $drawer = ($this->drawer)($this->seminar, 3);

        expect($drawer->querySelector('[data-testid="pending-facts"]'))->not->toBeNull()
            ->and($drawer->querySelector('[data-testid="pending-prerequisites"]'))->toBeNull()
            ->and($drawer->querySelector('[data-testid="pending-prerequisites-waiting"]'))->toBeNull();
    });

    it('al agregarla a la retícula entran sus requisitos y lo dice', function () {
        ($this->waiting)('AE22', 'ACF-0901');
        ($this->waiting)('AEF-1024', 'AE22', PrerequisiteKind::Correquisito);

        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 4)->call('place');

        expect(lastToastOf($tab))->toMatchArray([
            'type' => 'success', 'title' => '«Física Moderna» agregada al semestre 4', 'description' => 'Entraron a la seriación: pide ACF-0901 (seriación), AEF-1024 la pide (correquisito).',
        ])
            ->and(SubjectPrerequisite::where('study_plan_id', $this->plan->id)->count())->toBe(2)
            ->and(StudyPlanPrerequisitePending::whereNull('applied_at')->count())->toBe(0);
    });

    it('un requisito que cerraría un ciclo de seriación no entra y la pantalla lo avisa', function () {
        ($this->waiting)('ACF-0901', 'AE22');
        ($this->waiting)('AE22', 'ACF-0901');

        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 4)->call('place');

        expect(lastToastOf($tab))->toMatchArray([
            'type' => 'warning', 'title' => '«Física Moderna» agregada al semestre 4',
            'description' => 'Entraron a la seriación: pide ACF-0901 (seriación). No entró, porque cerraría un ciclo de seriación, y sigue esperando: ACF-0901 la pide (seriación).',
        ])
            ->and(SubjectPrerequisite::where('study_plan_id', $this->plan->id)->count())->toBe(1);
    });

    it('si la materia ya estaba en la retícula, dice qué requisito ya estaba y cuál no entró porque se quitó en Nexus', function () {
        $physics = $this->modern->subject;
        placeInPlan($this->plan, $physics, 2);
        seriate($this->plan, $physics, Subject::query()->where('code', 'AEF-1024')->sole(), PrerequisiteKind::Correquisito);
        seriate($this->plan, $physics, Subject::query()->where('code', 'ACF-0901')->sole())->delete();
        ($this->waiting)('AE22', 'AEF-1024');
        ($this->waiting)('AE22', 'ACF-0901');

        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 3)->call('place');

        expect(lastToastOf($tab))->toMatchArray([
            'type' => 'warning', 'title' => '«Física Moderna» ya estaba en el semestre 2',
            'description' => 'Quedó validada sin moverla. Ya estaban en la seriación, con su tipo: pide AEF-1024 (correquisito). No entró, porque se quitó de la seriación en Nexus: pide ACF-0901 (seriación).',
        ]);
    });

    it('el panel lee los requisitos que esperan con las mismas consultas, tenga uno o varios (la primera vuelta llena los cachés de permisos)', function () {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 3);

            return count(DB::getQueryLog());
        };

        ($this->waiting)('AE22', 'ACF-0901');
        $queries();
        $one = $queries();
        ($this->waiting)('AEF-1024', 'AE22', PrerequisiteKind::Correquisito);
        ($this->waiting)('IND-1010', 'AE22');
        ($this->waiting)('ACF-0901', 'AE22');
        ($this->waiting)('AE22', 'AE9')->forceFill(['note' => 'Una nota.'])->save();

        expect($queries())->toBe($one);
    });
});

describe('alcance', function () {
    it('el coordinador y el jefe de un departamento académico no entran a la pantalla del plan ni a la lista', function (string $who) {
        $this->actingAs($this->{$who})->get(route('academic.plans.show', [$this->plan, 'vista' => 'por-validar']))->assertForbidden();
        $this->actingAs($this->{$who})->get(route('academic.plans'))->assertForbidden();

        expect(seesPlansEntry($this->{$who}))->toBeFalse();
    })->with(['coordinator', 'academicHead']);

    it('el coordinador y el jefe de un departamento académico no abren la bandeja', function (string $who) {
        pendingTab($this->{$who}, $this->plan)->assertForbidden();
    })->with(['coordinator', 'academicHead']);

    it('el coordinador y el jefe de un departamento académico no resuelven, aunque llamen con una página que abrió el jefe de Servicios Escolares', function (string $who, string $method) {
        $tab = pendingTab($this->servicesHead, $this->plan)->call('pick', $this->modern->id)->call('openPlace', 3);

        $this->actingAs($this->{$who});
        $tab->call($method, ...match ($method) {
            'pick' => [$this->drawing->id],
            'openPlace' => [2],
            default => [],
        })->assertForbidden();

        expect($this->modern->fresh()->resolved_at)->toBeNull()
            ->and(StudyPlanSubject::where('subject_id', $this->modern->subject_id)->exists())->toBeFalse();
    })->with(['coordinator', 'academicHead'])->with(['pick', 'openPlace', 'place']);

    it('un jefe de Servicios Escolares cuyo nombramiento terminó ya no entra', function () {
        $this->servicesHead->roleAssignments()->update(['valid_to' => today()->subDay()]);

        $this->actingAs($this->servicesHead->fresh())->get(route('academic.plans.show', $this->plan))->assertForbidden();
    });

    it('el jefe de Servicios Escolares ve Planes de estudio en el menú', function () {
        expect(seesPlansEntry($this->servicesHead))->toBeTrue();
    });

    it('el jefe de Servicios Escolares no escribe en la retícula, aunque llame con una página que abrió el admin', function (string $method) {
        $rows = StudyPlanSubject::with('subject')->where('study_plan_id', $this->plan->id)->get();
        [$calculus, $physics] = [$rows->firstWhere('subject.code', 'ACF-0901'), $rows->firstWhere('subject.code', 'AEF-1024')];
        $before = fn (): array => [
            StudyPlanSubject::withTrashed()->where('study_plan_id', $this->plan->id)->orderBy('id')->get(['id', 'semester', 'specialty_id', 'is_required', 'deleted_at'])->toArray(),
            $this->quality->fresh()->only(['is_active', 'deleted_at']),
            SubjectPrerequisite::where('study_plan_id', $this->plan->id)->count(),
        ];
        $snapshot = $before();

        $page = Livewire::actingAs($this->admin)->test('academic::pages.plan', ['plan' => $this->plan->id]);
        match ($method) {
            'savePlacement' => $page->call('select', $calculus->id)->set('semester', '1'),
            'place' => $page->call('openAdd', 2)->call('pick', $this->modern->subject_id),
            'addPrerequisite' => $page->call('select', $physics->id)->call('pickRequisite', $calculus->subject_id),
            default => $page,
        };

        $this->actingAs($this->servicesHead);
        $page->call($method, ...match ($method) {
            'savePlacement', 'removePlacement' => [$calculus->id],
            'toggleSpecialty', 'removeSpecialty' => [$this->quality->id],
            default => [],
        })->assertForbidden();

        expect($before())->toBe($snapshot);
    })->with(['savePlacement', 'place', 'removePlacement', 'addPrerequisite', 'toggleSpecialty', 'removeSpecialty']);

    it('el jefe de Servicios Escolares no edita ni activa planes, aunque llame con la lista que abrió el admin', function (string $method) {
        $snapshot = $this->plan->fresh()->toArray();
        $page = Livewire::actingAs($this->admin)->test('academic::pages.plans');

        if ($method === 'save') {
            $page->call('edit', $this->plan->id)->set('name', 'Otro nombre');
        }

        $this->actingAs($this->servicesHead);
        $page->call($method, ...($method === 'save' ? [] : [$this->plan->id]))->assertForbidden();

        expect($this->plan->fresh()->toArray())->toBe($snapshot);
    })->with(['edit', 'save', 'toggleActive']);
});

/**
 * La entrada del menú que ve el usuario para `$route`, o null si no la ve.
 */
function visibleEntryFor(User $user, string $route): ?NavigationItem
{
    test()->actingAs($user);

    return collect(app(Navigation::class)->visibleTo(app(Actor::class)))->first(fn (NavigationItem $item): bool => $item->route === $route);
}

describe('Materias por colocar, en Servicios escolares (tarea 1.21)', function () {
    it('MN-01: el admin la ve en el área Servicios escolares del menú', function () {
        $entry = visibleEntryFor($this->admin, 'academic.placements');

        expect($entry?->label)->toBe('Materias por colocar')
            ->and($entry?->area)->toBe(NavigationArea::ServiciosEscolares);
    });

    it('MN-08: el jefe de Servicios Escolares no la ve en el menú, pero la pantalla abre por su enlace', function () {
        expect(visibleEntryFor($this->servicesHead, 'academic.placements'))->toBeNull();

        $this->actingAs($this->servicesHead)->get(route('academic.placements'))->assertOk();
    });

    it('abre la lista de planes con el filtro «Por validar» puesto', function () {
        $page = domOf($this->actingAs($this->servicesHead)->get(route('academic.placements'))->assertOk());

        expect($page->querySelector('[data-testid="filter-pending"]')->getAttribute('aria-pressed'))->toBe('true')
            ->and($page->querySelector('table [data-pending-plan="IIND-2004"]'))->not->toBeNull()
            ->and($page->querySelector('table [data-pending-plan="IIND-2010"]'))->not->toBeNull()
            ->and(textOf($page->querySelector('table')))->not->toContain('IIND-2024');
    });

    it('«Planes de estudio» no hereda el «Por validar» de «Materias por colocar»: cada entrada abre como debe', function () {
        $this->actingAs($this->servicesHead);
        $pressed = fn (string $route): string => domOf($this->get(route($route))->assertOk())
            ->querySelector('[data-testid="filter-pending"]')->getAttribute('aria-pressed');

        expect($pressed('academic.placements'))->toBe('true')
            ->and($pressed('academic.plans'))->toBe('false');

        // «Planes de estudio» recuerda el suyo: puesto ahí, se queda puesto aunque se pase por «Materias por colocar».
        Livewire::test('academic::pages.plans')->call('togglePending')->assertSet('pendingOnly', true);

        expect($pressed('academic.placements'))->toBe('true')
            ->and($pressed('academic.plans'))->toBe('true');
    });

    it('MN-01: la ruta de la banda y la pestaña dicen «Materias por colocar»; la lista de planes sigue diciendo «Planes de estudio»', function () {
        $this->actingAs($this->servicesHead);

        $placements = $this->get(route('academic.placements'))->assertOk()->assertSee('<title>Materias por colocar · Nexus</title>', false);
        $plans = $this->get(route('academic.plans'))->assertOk()->assertSee('<title>Planes de estudio · Nexus</title>', false);

        expect(textOf(domOf($placements)->querySelector('nav[aria-label="Ruta"]')))->toBe('Servicios escolares Materias por colocar')
            ->and(textOf(domOf($plans)->querySelector('nav[aria-label="Ruta"]')))->toBe('Administración Planes de estudio');
    });

    it('MN-08: el Inicio del jefe de Servicios Escolares ya no la enlaza', function () {
        $page = domOf($this->actingAs($this->servicesHead)->get(route('core.my-position'))->assertOk());

        expect($page->querySelector('[data-testid="position-board"] a[href="'.route('academic.placements').'"]'))->toBeNull();
    });

    it('IN-02: el coordinador y el jefe de un departamento académico no la ven, no entran y su Inicio no la enlaza', function (string $who) {
        expect(visibleEntryFor($this->{$who}, 'academic.placements'))->toBeNull();

        $this->actingAs($this->{$who})->get(route('academic.placements'))->assertForbidden();
        $this->actingAs($this->{$who})->get(route('home'))->assertOk()->assertDontSee('Materias por colocar');
    })->with(['coordinator', 'academicHead']);
});

describe('lista de planes', function () {
    it('muestra «N por validar» con enlace a la pestaña y el filtro «Por validar» con cuántos planes', function (string $who) {
        $page = domOf($this->actingAs($this->{$who})->get(route('academic.plans'))->assertOk());
        $badge = $page->querySelector('table [data-pending-plan="IIND-2004"]');

        expect(textOf($badge))->toBe('3 por validar')
            ->and($badge->getAttribute('href'))->toBe(route('academic.plans.show', [$this->plan, 'vista' => 'por-validar']))
            ->and(textOf($page->querySelector('table [data-pending-plan="IIND-2010"]')))->toBe('1 por validar')
            ->and($page->querySelector('[data-pending-plan="IIND-2024"]'))->toBeNull()
            ->and(textOf($page->querySelector('[data-testid="plan-cards"] [data-pending-plan="IIND-2004"]')))->toBe('3 por validar')
            ->and(textOf($page->querySelector('[data-testid="filter-pending"]')))->toBe('Por validar 2')
            ->and($page->querySelector('[data-testid="filter-pending"]')->getAttribute('aria-pressed'))->toBe('false');
    })->with(['servicesHead', 'admin']);

    it('el filtro deja solo los planes con materias por validar', function () {
        $page = Livewire::actingAs($this->servicesHead)->test('academic::pages.plans')->call('togglePending');

        $page->assertSet('pendingOnly', true)
            ->assertViewHas('plans', fn ($plans): bool => $plans->pluck('code')->all() === ['IIND-2004', 'IIND-2010']);
        expect(domOf($page)->querySelector('[data-testid="filter-pending"]')->getAttribute('aria-pressed'))->toBe('true');
    });

    it('D18: una retícula histórica no cuenta en «Por validar» de la lista, no lleva su insignia y el filtro la deja fuera', function () {
        $this->otherPlan->update(['is_historical' => true]);
        $page = domOf($this->actingAs($this->servicesHead)->get(route('academic.plans'))->assertOk());

        expect(textOf($page->querySelector('[data-testid="filter-pending"]')))->toBe('Por validar 1')
            ->and($page->querySelector('[data-pending-plan="IIND-2010"]'))->toBeNull()
            ->and(textOf($page->querySelector('table [data-pending-plan="IIND-2004"]')))->toBe('3 por validar');

        Livewire::actingAs($this->servicesHead)->test('academic::pages.plans')->call('togglePending')
            ->assertViewHas('plans', fn ($plans): bool => $plans->pluck('code')->all() === ['IIND-2004']);
    });

    it('para el jefe de Servicios Escolares dar de alta, editar y activar quedan deshabilitados con su motivo', function () {
        $dom = domOf($this->actingAs($this->servicesHead)->get(route('academic.plans'))->assertOk());

        expect($dom->querySelector('[data-testid="create-plan"]')->hasAttribute('disabled'))->toBeTrue()
            ->and($dom->querySelector('[data-testid="edit-IIND-2004"]')->hasAttribute('disabled'))->toBeTrue()
            ->and(textOf($dom->querySelector('[data-testid="plan-cards"]')))->toContain('Solo el administrador activa o desactiva planes.');

        Livewire::actingAs($this->servicesHead)->test('academic::pages.plans')->call('create')->assertForbidden();
    });
});

it('el jefe de Servicios Escolares ve el orden pero no puede reordenar la retícula (D21)', function () {
    $physics = StudyPlanSubject::query()->where('study_plan_id', $this->plan->id)->whereHas('subject', fn ($query) => $query->where('code', 'AEF-1024'))->sole();

    $page = Livewire::actingAs($this->servicesHead)->test('academic::pages.plan', ['plan' => $this->plan->id]);

    expect(domOf($page)->querySelector('[wire\\:sort], [wire\\:sort\\:handle]'))->toBeNull();

    $page->call('sortPlacement', $physics->id, 0)->assertForbidden();

    expect($physics->fresh()->position)->toBeNull();
});

<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AssignedSurface;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherAvailability;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Scheduling\Jobs\RecomputeScheduleConflicts;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use Dom\Element;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ViewErrorBag;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Editor de horarios (tarea 3.5; maqueta A «Semana con bandeja», DESIGN.md "Editor de horarios"): el coordinador de la
| carrera dueña y el jefe del departamento de la materia acomodan las sesiones de los grupos de un semestre de una
| retícula; la Subdirección lo ve sin editar, con el motivo; el docente no entra; nadie ve ni toca lo de otra carrera u
| otro campus (reglas-de-negocio.md, "Editor de horarios" y "Aprobaciones y permisos").
*/

const SCHEDULE_EDITOR = 'scheduling::pages.schedule-editor';

const SESSION_DRAWER = 'scheduling::components.session-drawer';

const GROUP_DRAWER = 'scheduling::components.group-drawer';

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    $this->otherCampus = Campus::factory()->create(['code' => 'C1', 'name' => 'Campus I']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->sc = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->cb = Department::factory()->create(['code' => 'CB', 'name' => 'Ciencias Básicas']);
    $this->isc = editorCareer('ISC', 'Ingeniería en Sistemas Computacionales', $this->sc);
    $this->iind = editorCareer('IIND', 'Ingeniería Industrial', Department::factory()->create());
    $this->plan = StudyPlan::factory()->create(['career_id' => $this->isc->id, 'code' => 'ISIC-2010-224', 'is_current' => true]);
    $this->oldPlan = StudyPlan::factory()->create(['career_id' => $this->isc->id, 'code' => 'ISIC-2004-296', 'is_current' => false]);

    foreach ([$this->sc, $this->cb] as $department) {
        AcademicLoad::factory()->inStatus(LoadStatus::Proposed)->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $department->id]);
    }

    $this->calculus = editorSubject('ACF-0904', 'Cálculo Vectorial', $this->cb, theory: 2);
    $this->structures = editorSubject('AED-1026', 'Estructura de Datos', $this->sc, theory: 2, practice: 1);
    $this->calcGroup = editorGroup($this->calculus, 'A');
    $this->dataGroup = editorGroup($this->structures, 'B');

    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $this->isc->id])->create();
});

function editorCareer(string $code, string $name, Department $department): Career
{
    $career = Career::factory()->create(['code' => $code, 'name' => $name, 'department_id' => $department->id]);
    CareerCampus::factory()->create(['career_id' => $career->id, 'campus_id' => test()->campus->id]);

    return $career;
}

function editorSubject(string $code, string $name, Department $department, int $theory, int $practice = 0): Subject
{
    $subject = Subject::factory()->create(['code' => $code, 'name' => $name, 'department_id' => $department->id, 'theory_hours' => $theory, 'practice_hours' => $practice]);
    placeInPlan(test()->plan, $subject, 3);

    return $subject;
}

function editorGroup(Subject $subject, string $code, array $attributes = []): Group
{
    return Group::factory()->create([
        'term_id' => test()->term->id,
        'campus_id' => test()->campus->id,
        'subject_id' => $subject->id,
        'owner_career_id' => test()->isc->id,
        'study_plan_id' => test()->plan->id,
        'semester' => 3,
        'code' => $code,
        ...$attributes,
    ]);
}

/**
 * La página como `$user`, con el campus activo (los puestos sin campus ven todos) y los parámetros de la URL.
 *
 * @param  array<string, string>  $query
 */
function editorAs(User $user, array $query = []): Testable
{
    onCampusPage(test()->campus);

    return Livewire::withQueryParams(['semestre' => '3', ...$query])->actingAs($user)->test(SCHEDULE_EDITOR);
}

/**
 * Un cajón del editor como `$user`, con el periodo y el campus de la página.
 */
function editorDrawerAs(User $user, string $drawer): Testable
{
    return Livewire::actingAs($user)->test($drawer, ['termId' => test()->term->id, 'campusId' => test()->campus->id]);
}

/**
 * Las sesiones de un grupo como «día inicio-fin tipo».
 *
 * @return list<string>
 */
function editorSessionsOf(Group $group): array
{
    return $group->sessions()->orderBy('day')->orderBy('starts_at')->get()
        ->map(fn (GroupSession $session): string => "{$session->day} ".substr($session->starts_at, 0, 5).'-'.substr($session->ends_at, 0, 5)." {$session->kind->value}")
        ->all();
}

describe('coordinador de la carrera dueña', function () {
    it('ve la carrera, la retícula vigente y el semestre con sus grupos por materia, y la retícula vieja como plan anterior', function () {
        $page = editorAs($this->coordinator)
            ->assertOk()
            ->assertSee('Editor de horarios')
            ->assertSee('Ene-Jun 2027')
            ->assertSee('Campus II')
            ->assertSee('ISIC-2010-224')
            ->assertSee('Vigente')
            ->assertSee('Plan anterior')
            ->assertSee('0 choques');

        $tray = domOf($page)->querySelector('[data-testid=tray]');

        expect(textOf(domOf($page)->querySelector('[data-testid=editor-facts]')))->toContain('Horas colocadas 0 de 5')
            ->and(textOf($tray))->toContain('ACF-0904', 'Cálculo Vectorial', 'ACF-0904 · A', 'Sin docente', '0 de 2 h', 'AED-1026 · B', '0 de 3 h')
            ->and(textOf(domOf($page)->querySelector('[data-testid=editor-semester]')))->toContain('Semestre 3 · 2 sin acomodar');
    });

    it('D8: llama «Plan anterior» a la retícula no vigente, y no «Prioridad»', function () {
        $plan = domOf(editorAs($this->coordinator))->querySelector('[data-testid="plan-ISIC-2004-296"]');

        expect(textOf($plan))->toContain('ISIC-2004-296', 'Plan anterior')->not->toContain('Prioridad');

        editorAs($this->coordinator)->assertSee('Plan anterior')->assertDontSee('Prioridad');
    });

    it('D8: el aviso dice primero el texto y deja la clave de la regla al final (HC-24)', function () {
        $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
        TeacherPosition::factory()->for($teacher)->tiempoCompleto()->create();
        $this->calcGroup->update(['teacher_id' => $teacher->id]);
        Group::factory()->count(3)->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'teacher_id' => $teacher->id]);

        $notice = domOf(editorAs($this->coordinator))->querySelector('[data-testid=conflicts] [data-conflict="HC-24"]');

        expect(textOf($notice?->querySelector('p')))->toStartWith('Ana Pérez imparte 4 materias distintas')->toEndWith('· HC-24');
    });

    it('D8: el docente del cajón del grupo dice quién lo asigna y en qué pantalla', function () {
        editorDrawerAs($this->coordinator, GROUP_DRAWER)
            ->dispatch('open-group', id: $this->calcGroup->id)
            ->assertSee('Lo asignan el jefe o la JPD en Asignación docente')
            ->assertDontSee('Lo asigna Asignación docente');
    });

    it('la bandeja es una sola parada de tabulación: la pieza elegida o la primera, con los botones del cajón fuera del Tab', function () {
        $stops = fn (Testable $page): array => array_map(fn (Element $element): string => $element->getAttribute('data-group') ?? 'cajón', [...domOf($page)->querySelectorAll('[data-testid=tray] [tabindex="0"]')]);

        expect($stops(editorAs($this->coordinator)))->toBe([$this->calcGroup->id])
            ->and($stops(editorAs($this->coordinator)->call('pick', $this->dataGroup->id)))->toBe([$this->dataGroup->id])
            ->and(domOf(editorAs($this->coordinator))->querySelectorAll('[data-testid=tray] [data-group-drawer][tabindex="-1"]')->length)->toBe(2)
            ->and(domOf(editorAs($this->coordinator))->querySelector('[data-testid=skip-to-week]')?->getAttribute('href'))->toBe('#editor-week');
    });

    it('elige un grupo, ve dónde cabe y coloca una sesión en una celda que cabe', function () {
        $page = editorAs($this->coordinator)
            ->call('pick', $this->calcGroup->id)
            ->assertSet('groupId', $this->calcGroup->id)
            ->assertSee('Quitar selección');

        expect(domOf($page)->querySelector('[data-testid=week] [data-cell="1|07:00"][data-fit=fits]')?->tagName)->toBe('BUTTON');

        $page->call('place', $this->calcGroup->id, 1, '07:00')
            ->call('place', $this->calcGroup->id, 1, '08:00');

        expect(editorSessionsOf($this->calcGroup))->toBe(['1 07:00-09:00 teoria'])
            ->and(lastToastOf($page))->toMatchArray(['type' => 'success', 'title' => 'Sesión colocada'])
            ->and(lastToastOf($page)['description'])->toContain('ACF-0904 · A', '2 de 2 h');
    });

    it('avisa «Colocada con choque» con cualquier regla dura nueva del grupo, aunque no nombre la sesión (HC-09), y no con las que ya tenía (HC-07)', function () {
        $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
        $this->calcGroup->update(['teacher_id' => $teacher->id]);
        TeacherAvailability::factory()->create(['teacher_id' => $teacher->id, 'term_id' => $this->term->id, 'day' => 1, 'starts_at' => '07:00', 'ends_at' => '09:00']);
        // HC-07 no depende de dónde queden las sesiones: el grupo ya lo rompe antes de colocar (cupos de más que su
        // capacidad). HC-08 es aviso desde la tarea 1.50 y ya no sirve para esto.
        DB::statement('set constraints group_quotas_check deferred');
        GroupQuota::factory()->create(['group_id' => $this->calcGroup->id, 'career_id' => $this->iind->id, 'max_seats' => $this->calcGroup->capacity + 10, 'is_owner' => false]);
        expect(app(ScheduleValidator::class)->validateGroup($this->calcGroup)->forRule('HC-07'))->not->toBe([]);

        $page = editorAs($this->coordinator)->call('place', $this->calcGroup->id, 1, '07:00');

        expect(editorSessionsOf($this->calcGroup))->toBe(['1 07:00-08:00 teoria'])
            ->and(lastToastOf($page))->toMatchArray(['type' => 'warning', 'title' => 'Colocada con choque'])
            ->and(lastToastOf($page)['description'])->toContain('Ana Pérez no está disponible')->toEndWith(' · HC-09');

        $page->call('place', $this->calcGroup->id, 3, '07:00');

        expect(lastToastOf($page))->toMatchArray(['type' => 'success', 'title' => 'Sesión colocada']);
    });

    it('D5: la sesión de la semana trae su clave completa y la corta para el carril estrecho, y su detalle en el motivo', function () {
        $session = GroupSession::factory()->for($this->calcGroup)->on(2, '07:00', '08:00')->create();

        $block = domOf(editorAs($this->coordinator))->querySelector('[data-testid=week] [data-session="'.$session->id.'"]');

        expect(textOf($block?->querySelector('[data-title=full]')))->toBe('ACF-0904 · A')
            ->and(textOf($block?->querySelector('[data-title=short]')))->toBe('0904 · A')
            ->and($block?->getAttribute('data-why'))->toBe($block?->getAttribute('aria-label'))
            ->and($block?->getAttribute('aria-label'))->toStartWith('ACF-0904 · A, martes 7:00–8:00');
    });

    it('D5: los días tienen el mismo ancho y cada uno reparte el suyo entre sus carriles', function () {
        foreach (['B', 'C'] as $code) {
            GroupSession::factory()->for(editorGroup($this->calculus, $code))->on(1, '13:00', '14:00')->create();
        }
        GroupSession::factory()->for($this->calcGroup)->on(1, '13:00', '14:00')->create();

        $grid = domOf(editorAs($this->coordinator))->querySelector('[data-testid=week] [role=group][style*="--cols"]');

        expect($grid?->getAttribute('style'))->toContain('--cols: minmax(calc(3*var(--lane-min)),1fr) minmax(calc(1*var(--lane-min)),1fr) minmax(calc(1*var(--lane-min)),1fr) minmax(calc(1*var(--lane-min)),1fr) minmax(calc(1*var(--lane-min)),1fr)')
            ->toContain('--units: 7');
    });

    it('con un grupo elegido, las sesiones de los demás grupos quedan bajo las celdas y fuera de las flechas', function () {
        $mine = GroupSession::factory()->for($this->calcGroup)->on(2, '07:00', '08:00')->create();
        $other = GroupSession::factory()->for($this->dataGroup)->on(1, '13:00', '14:00')->create();

        $dom = domOf(editorAs($this->coordinator)->call('pick', $this->calcGroup->id));
        $under = $dom->querySelector('[data-testid=week] [data-session="'.$other->id.'"]');

        expect($under?->hasAttribute('data-nav'))->toBeFalse()
            ->and($under?->getAttribute('tabindex'))->toBe('-1')
            ->and($dom->querySelector('[data-testid=week] [data-session="'.$mine->id.'"]')?->hasAttribute('data-nav'))->toBeTrue();
    });

    it('si después de guardar cupos o salón el grupo elegido ya no es del semestre, suelta la selección sin 403', function () {
        $page = editorAs($this->coordinator)->call('pick', $this->calcGroup->id)->assertSet('groupId', $this->calcGroup->id);
        $this->calcGroup->update(['semester' => 4]);
        app()->forgetScopedInstances(); // otra petición: la Query del editor memoriza por petición

        $page->dispatch('quotas-saved')->assertOk()->assertSet('groupId', '')->assertDontSee('Quitar selección');

        $page->call('pick', $this->dataGroup->id)->dispatch('session-room-saved')->assertOk()->assertSet('groupId', $this->dataGroup->id);
    });

    it('coloca teoría hasta cubrir sus horas y luego práctica', function () {
        GroupSession::factory()->for($this->dataGroup)->on(1, '07:00', '09:00')->create();

        editorAs($this->coordinator)->call('place', $this->dataGroup->id, 2, '07:00');

        expect(editorSessionsOf($this->dataGroup))->toBe(['1 07:00-09:00 teoria', '2 07:00-08:00 practica']);
    });

    it('?grupo= abre la carrera, la retícula y el semestre del grupo con el grupo elegido', function () {
        $old = editorGroup(editorSubject('ACF-0901', 'Cálculo Diferencial', $this->cb, theory: 4), 'V', ['study_plan_id' => $this->oldPlan->id, 'semester' => 1]);
        onCampusPage($this->campus);

        Livewire::withQueryParams(['grupo' => $old->id])->actingAs($this->coordinator)->test(SCHEDULE_EDITOR)
            ->assertSet('careerId', $this->isc->id)
            ->assertSet('planId', $this->oldPlan->id)
            ->assertSet('semester', '1')
            ->assertSet('groupId', $old->id)
            ->assertSee('ACF-0901 · V')
            ->assertSee('Quitar selección');
    });

    it('?grupo= de un grupo de otra carrera que ve por el cupo de la suya abre su carrera, en la retícula y el semestre de la materia', function () {
        $industrial = StudyPlan::factory()->create(['career_id' => $this->iind->id]);
        $shared = editorGroup($this->calculus, 'S', ['owner_career_id' => $this->iind->id, 'study_plan_id' => $industrial->id, 'semester' => 5]);
        GroupQuota::factory()->create(['group_id' => $shared->id, 'career_id' => $this->iind->id, 'is_owner' => true]);
        GroupQuota::factory()->create(['group_id' => $shared->id, 'career_id' => $this->isc->id, 'is_owner' => false]);
        onCampusPage($this->campus);

        Livewire::withQueryParams(['grupo' => $shared->id])->actingAs($this->coordinator)->test(SCHEDULE_EDITOR)
            ->assertOk()
            ->assertSet('careerId', $this->isc->id)
            ->assertSet('planId', $this->plan->id)
            ->assertSet('semester', '3')
            ->assertSet('groupId', $shared->id)
            ->assertSee('Grupo de IIND');
    });

    it('«Ver» y elegir solo toman grupos del semestre: uno de otro semestre no entra a la URL', function () {
        $elsewhere = editorGroup(editorSubject('ACF-0901', 'Cálculo Diferencial', $this->cb, theory: 4), 'V', ['semester' => 1]);

        editorAs($this->coordinator)->call('pick', $this->calcGroup->id)
            ->call('pick', $elsewhere->id, false)->assertForbidden();

        editorAs($this->coordinator)->call('pick', $this->calcGroup->id)->assertSet('groupId', $this->calcGroup->id);
    });

    it('en celular, con un grupo elegido, la hora que cubre la sesión de otro grupo también coloca (marcada si choca)', function () {
        GroupSession::factory()->for($this->dataGroup)->on(1, '07:00', '09:00')->create();

        $list = domOf(editorAs($this->coordinator)->call('pick', $this->calcGroup->id))->querySelector('[data-testid=day-list] [data-day="1"]');
        $eight = $list?->querySelector('button[aria-label^="Colocar ACF-0904 · A lunes y martes a las 8:00"]');

        expect($eight)->not->toBeNull()
            ->and(textOf($list))->toContain('AED-1026 · B');
    });

    it('una retícula inactiva con grupos en el periodo sale en el segmentado como «Inactiva» y se abre', function () {
        $retired = StudyPlan::factory()->inactive()->create(['career_id' => $this->isc->id, 'code' => 'ISIC-1993-001', 'is_current' => false]);
        editorGroup(editorSubject('ACF-0902', 'Cálculo Integral', $this->cb, theory: 4), 'R', ['study_plan_id' => $retired->id, 'semester' => 2]);

        $page = editorAs($this->coordinator);

        expect(textOf(domOf($page)->querySelector('[data-testid="plan-ISIC-1993-001"]')))->toContain('Inactiva', 'Plan anterior');

        $page->call('choosePlan', $retired->id)->assertOk()->assertSet('semester', '2')->assertSee('ACF-0902 · R');
    });

    it('con cinco retículas el segmentado se desplaza dentro de su caja y sus botones no se encogen: la página no desborda', function () {
        view()->share('errors', new ViewErrorBag);
        $plans = array_map(fn (int $n): array => ['id' => (string) $n, 'code' => 'ISIC-200'.$n.'-001', 'is_current' => $n === 1, 'is_active' => true, 'unscheduled' => $n], range(1, 5));
        $html = view('scheduling::editor.controls', [
            'careers' => [['id' => $this->isc->id, 'code' => 'ISC', 'name' => 'Ingeniería en Sistemas Computacionales']],
            'career' => $this->isc, 'plan' => $this->oldPlan, 'view' => 'semestre', 'teacherOptions' => [], 'roomOptions' => [],
            'plans' => $plans, 'semesters' => [['semester' => 3, 'unscheduled' => 2]],
            'modalityOptions' => collect([modalityOf('PRES')]), 'shownModality' => modalityOf('PRES'),
            'campusOptions' => collect([$this->campus]), 'campusCode' => $this->campus->code, 'campusCounts' => null,
        ])->render();
        $dom = domOf($html);
        $strip = $dom->querySelector('[data-testid="plan-strip"]');

        expect($strip->getAttribute('class'))->toContain('max-w-full')->toContain('overflow-x-auto')->toContain('relative')
            ->and($strip->parentNode->getAttribute('class'))->toContain('min-w-0')->toContain('max-w-full')
            ->and($dom->querySelector('[data-testid="plan-ISIC-2005-001"]')->getAttribute('class'))->toContain('shrink-0');
    });

    it('con una sola retícula la muestra como texto y, si es vieja, con «Plan anterior» y sus grupos sin acomodar', function () {
        view()->share('errors', new ViewErrorBag);
        $html = view('scheduling::editor.controls', [
            'careers' => [['id' => $this->isc->id, 'code' => 'ISC', 'name' => 'Ingeniería en Sistemas Computacionales']],
            'career' => $this->isc, 'plan' => $this->oldPlan, 'view' => 'semestre', 'teacherOptions' => [], 'roomOptions' => [],
            'plans' => [['id' => $this->oldPlan->id, 'code' => 'ISIC-2004-296', 'is_current' => false, 'is_active' => true, 'unscheduled' => 2]],
            'semesters' => [['semester' => 3, 'unscheduled' => 2]],
            'modalityOptions' => collect([modalityOf('PRES')]), 'shownModality' => modalityOf('PRES'),
            'campusOptions' => collect([$this->campus]), 'campusCode' => $this->campus->code, 'campusCounts' => null,
        ])->render();
        $plan = domOf($html)->querySelector('[data-testid="plan-ISIC-2004-296"]');

        expect($plan?->tagName)->toBe('DIV')
            ->and(textOf($plan))->toContain('ISIC-2004-296', 'Plan anterior', '2 grupos sin acomodar');
    });

    it('avisa de la retícula vieja con grupos sin acomodar y la abre con «Ir»', function () {
        editorGroup(editorSubject('ACF-0901', 'Cálculo Diferencial', $this->cb, theory: 4), 'V', ['study_plan_id' => $this->oldPlan->id, 'semester' => 1]);

        $page = editorAs($this->coordinator);

        expect(textOf(domOf($page)->querySelector('[data-testid=priority-notice]')))->toContain('Retícula ISIC-2004-296: 1 grupo sin acomodar');

        $page->call('choosePlan', $this->oldPlan->id)
            ->assertSet('planId', $this->oldPlan->id)
            ->assertSet('semester', '1')
            ->assertSee('ACF-0901 · V');
    });

    it('D7: la celda que solo agrega una regla en Avisa (HC-03) dice «Aviso» con su motivo y coloca como la que cabe', function () {
        RuleSetting::factory()->create(['rule' => 'HC-03', 'state' => RuleState::Warns]);
        GroupSession::factory()->for($this->dataGroup)->on(2, '09:00', '10:00')->create();

        $page = editorAs($this->coordinator)->call('pick', $this->calcGroup->id);
        $cell = domOf($page)->querySelector('[data-testid=week] [data-cell="2|09:00"]');

        expect($cell?->tagName)->toBe('BUTTON')
            ->and($cell?->getAttribute('data-fit'))->toBe('warns')
            ->and($cell?->getAttribute('aria-disabled'))->toBeNull()
            ->and($cell?->getAttribute('wire:click'))->toBe("placePattern('{$this->calcGroup->id}', '09:00', 2)")
            ->and($cell?->getAttribute('data-why'))->toStartWith('Aviso: Se empalma con Estructura de Datos, grupo B')->toEndWith(' · HC-03')
            ->and(textOf(domOf($page)->querySelector('[data-testid=selection-bar]')))->toContain('Aviso: se guarda con aviso');

        $page->call('place', $this->calcGroup->id, 2, '09:00');

        expect(editorSessionsOf($this->calcGroup))->toBe(['2 09:00-10:00 teoria']);
    });

    it('HC-01: la celda donde el docente ya da clase es un botón deshabilitado con su motivo que deja tocar las sesiones de abajo, y colocar ahí muestra el error y no escribe', function () {
        $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
        $this->calcGroup->update(['teacher_id' => $teacher->id]);
        $busy = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->otherCampus->id, 'teacher_id' => $teacher->id, 'code' => 'F',
            'subject_id' => Subject::factory()->create(['name' => 'Química'])->id]);
        GroupSession::factory()->for($busy)->on(1, '07:00', '08:00')->create();

        $page = editorAs($this->coordinator)->call('pick', $this->calcGroup->id);
        $cell = domOf($page)->querySelector('[data-testid=week] [data-cell="1|07:00"]');

        expect($cell?->getAttribute('data-fit'))->toBe('blocked')
            ->and($cell?->getAttribute('aria-disabled'))->toBe('true')
            ->and($cell?->hasAttribute('wire:click'))->toBeFalse()
            ->and($cell?->getAttribute('data-why'))->toStartWith('No se puede: Ana Pérez ya da Química')->toEndWith(' · HC-01')
            ->and(explode(' ', (string) $cell?->getAttribute('class')))->toContain('pointer-events-none')
            ->and(explode(' ', (string) $cell?->querySelector('[data-why-target]')?->getAttribute('class')))->toContain('pointer-events-auto')
            ->and(textOf(domOf($page)->getElementById((string) $cell?->getAttribute('aria-describedby'))))->toContain('HC-01', 'Ana Pérez ya da Química');

        $page->call('place', $this->calcGroup->id, 1, '07:00');

        expect(editorSessionsOf($this->calcGroup))->toBe([])
            ->and(lastToastOf($page))->toMatchArray(['type' => 'error', 'title' => 'No se colocó'])
            ->and(lastToastOf($page)['description'])->toContain('Ana Pérez ya da Química');
    });

    it('mueve una sesión desde su cajón, que avisa a la página, y la quita', function () {
        $session = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();

        $drawer = editorDrawerAs($this->coordinator, SESSION_DRAWER)
            ->dispatch('open-session', id: $session->id)
            ->assertSet('show', true)
            ->assertSet('day', '1')
            ->assertSet('startsAt', '07:00')
            ->assertSet('endsAt', '09:00')
            ->assertSee('Sesión de ACF-0904 · A')
            ->assertSee('Lo asigna el jefe o el jefe de proyecto docente de Ciencias Básicas')
            ->set('day', '3')
            ->set('startsAt', '10:00')
            ->set('endsAt', '12:00')
            ->set('kind', 'practica')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('schedule-changed');

        expect(editorSessionsOf($this->calcGroup))->toBe(['3 10:00-12:00 practica'])
            ->and(lastToastOf($drawer)['title'])->toBe('Sesión guardada');

        $drawer->call('remove')->assertSet('show', false)->assertDispatched('schedule-changed');

        expect(editorSessionsOf($this->calcGroup))->toBe([])
            ->and(lastToastOf($drawer)['title'])->toBe('Sesión quitada');
    });

    it('el horario sin guardar se nota en el navegador: el salón cede su lugar a su motivo y solo «Guardar horario» guarda, si hay cambios', function () {
        $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();
        Room::factory()->capacity(40)->create(['code' => 'A-7', 'building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
        $session = GroupSession::factory()->for($this->calcGroup)->on(2, '09:00', '10:00')->create();

        $drawer = editorDrawerAs($jefe, SESSION_DRAWER)->dispatch('open-session', id: $session->id)->assertSee('Salones sugeridos');
        $dom = domOf($drawer);
        $gate = $dom->querySelector('[data-testid=room-gate]');
        $save = $dom->querySelector('[data-testid=save-session]');

        // Cambiar el día, las horas o el tipo no va al servidor: el navegador compara con lo guardado (`panel`).
        expect(str_replace('\\u0022', '"', (string) $dom->querySelector('[data-testid=session-form]')?->getAttribute('x-data')))->toContain('"day":"day"', '"startsAt":"starts_at"', '"endsAt":"ends_at"', '"kind":"kind"')
            ->and($dom->querySelector('select[wire\\:model="startsAt"]'))->not->toBeNull()
            ->and($dom->querySelector('select[wire\\:model\\.live="startsAt"]'))->toBeNull()
            ->and($dom->querySelector('[data-testid=room-section]')?->getAttribute('x-show'))->toBe('! dirty')
            ->and($gate?->getAttribute('x-show'))->toBe('dirty')
            ->and(textOf($gate))->toContain('Guarda el horario para ver los salones libres a esa hora', 'Descartar cambios')
            ->and(textOf($save))->toBe('Guardar horario')
            ->and($save?->getAttribute('x-bind:disabled'))->toBe('! dirty');

        $drawer->call('save')->assertNotDispatched('schedule-changed');
        expect(editorSessionsOf($this->calcGroup))->toBe(['2 09:00-10:00 teoria']);

        $drawer->set('day', '4')->set('kind', 'practica')->call('save')->assertHasNoErrors()->assertDispatched('schedule-changed')
            ->assertSet('panel.day', 4)->assertSet('day', '4')->assertSet('kind', 'practica');
        expect(editorSessionsOf($this->calcGroup))->toBe(['4 09:00-10:00 practica']);
    });

    it('quien no acomoda el grupo ve el cajón de la sesión con «Guardar horario» deshabilitado y sin el aviso de cambios', function () {
        $session = GroupSession::factory()->for($this->calcGroup)->on(2, '09:00', '10:00')->create();
        $dom = domOf(editorDrawerAs(User::factory()->withRole(Role::Subdireccion)->create(), SESSION_DRAWER)->dispatch('open-session', id: $session->id));
        $save = $dom->querySelector('[data-testid=save-session]');

        expect($dom->querySelector('[data-testid=session-reason]'))->not->toBeNull()
            ->and($save?->hasAttribute('disabled'))->toBeTrue()
            ->and($save?->hasAttribute('x-bind:disabled'))->toBeFalse()
            ->and($dom->querySelector('[data-testid=room-gate]'))->toBeNull()
            ->and($dom->querySelector('[data-testid=session-room]'))->not->toBeNull()
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });

    it('cambiar el tipo en el cajón no vuelve a validar el grupo: valida al abrir y al guardar', function () {
        $session = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();
        $drawer = editorDrawerAs($this->coordinator, SESSION_DRAWER)->call('open', $session->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $drawer->set('kind', 'practica')->assertSee('Sesión de ACF-0904 · A');
        DB::disableQueryLog();

        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(1);
    });

    it('el cajón del grupo muestra su materia, docente, sesiones y cupos', function () {
        GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();

        editorDrawerAs($this->coordinator, GROUP_DRAWER)
            ->dispatch('open-group', id: $this->calcGroup->id)
            ->assertSet('show', true)
            ->assertSee('Cálculo Vectorial')
            ->assertSee('CB · Ciencias Básicas')
            ->assertSee('Lo asignan el jefe o la JPD en Asignación docente')
            ->assertSeeText('2 de 2 h')
            ->assertSee('Cupos por carrera');
    });

    it('LV-01 y LV-03: en la bandeja el grupo con docente lleva el relleno «asignado» y la cadena sigue siendo su riel; el que no, el faltante único', function () {
        $this->calcGroup->update(['teacher_id' => Teacher::factory()->create(['name' => 'Ana Ruiz'])->id]);
        $dom = domOf(editorAs($this->coordinator));
        $piece = $dom->querySelector('[data-testid=tray] [data-group="'.$this->calcGroup->id.'"]');
        $other = $dom->querySelector('[data-testid=tray] [data-group]:not([data-group="'.$this->calcGroup->id.'"])');

        expect($piece->getAttribute('class'))->toContain('bg-assigned')->toContain('shadow-[inset_4px_0_0_var(--chain)]')
            ->and(textOf($piece->querySelector('[data-entity="teacher"]')))->toBe('Ana Ruiz')
            ->and($piece->querySelector('a[data-entity="teacher"]'))->toBeNull()
            ->and($other->getAttribute('class'))->not->toContain('bg-assigned')
            ->and(textOf($other->querySelector('[data-missing]')))->toBe('Sin docente');
    });

    it('LV-01: en la semana la sesión de un grupo con docente lleva el relleno lila y conserva el riel de su cadena; la de uno sin docente, no', function () {
        $with = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();
        $without = editorGroup($this->calculus, 'Z');
        $bare = GroupSession::factory()->for($without)->on(2, '07:00', '09:00')->create();
        $this->calcGroup->update(['teacher_id' => Teacher::factory()->create(['name' => 'Ana Ruiz'])->id]);
        $dom = domOf(editorAs($this->coordinator));
        $assigned = $dom->querySelector('[data-session="'.$with->id.'"]');
        $free = $dom->querySelector('[data-session="'.$bare->id.'"]');

        expect($assigned->getAttribute('class'))->toContain('bg-assigned')->toContain('shadow-[inset_4px_0_0_var(--chain)]')->toContain('--chain:')
            ->and($free->getAttribute('class'))->not->toContain('bg-assigned')->toContain('shadow-[inset_4px_0_0_var(--chain)]');
    });

    it('LV-01, LV-02 y LV-03: el cajón del grupo pinta «asignado» al que tiene docente, con su materia y su ficha; sin docente, el faltante', function () {
        $drawer = editorDrawerAs($this->coordinator, GROUP_DRAWER)->dispatch('open-group', id: $this->calcGroup->id);
        $free = domOf($drawer)->querySelector('[data-testid="group-drawer-teacher"]');

        expect($free->hasAttribute('data-assigned'))->toBeFalse()
            ->and(textOf($free->querySelector('[data-missing]')))->toBe('Sin docente');

        $teacher = Teacher::factory()->create(['name' => 'Ana Ruiz']);
        $this->calcGroup->update(['teacher_id' => $teacher->id]);
        $dom = domOf(editorDrawerAs($this->coordinator, GROUP_DRAWER)->dispatch('open-group', id: $this->calcGroup->id));
        $box = $dom->querySelector('[data-testid="group-drawer-teacher"]');

        expect($box->hasAttribute('data-assigned'))->toBeTrue()
            ->and($box->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
            ->and(textOf($box->querySelector('[data-entity="teacher"]')))->toBe('Ana Ruiz')
            ->and($dom->querySelector('[data-testid="group-drawer"] [data-group-key]')->getAttribute('class'))->toContain(AssignedSurface::KEY)
            ->and($dom->querySelector('[data-testid="group-drawer"] h2 [data-entity="subject"]'))->not->toBeNull();
    });

    it('RC-01: HC-12 de fábrica sale como aviso en el editor y con Bloquea sale como choque duro', function () {
        GroupSession::factory()->for($this->calcGroup)->on(2, '09:00', '10:00')->create();
        $sessionOf = fn () => domOf(editorAs($this->coordinator))->querySelector('[data-testid=conflicts] [data-conflict="HC-12"]');

        expect($sessionOf()?->getAttribute('class'))->toContain('border-warning/40')->not->toContain('border-error/40');

        RuleSetting::factory()->create(['rule' => 'HC-12', 'state' => RuleState::Blocks]);
        app()->forgetScopedInstances();

        expect($sessionOf()?->getAttribute('class'))->toContain('border-error/40')->not->toContain('border-warning/40');
    });

    it('marca la sesión con choque duro con su regla y la lista en «Choques del semestre» con «Ver»', function () {
        $room = Room::factory()->create(['code' => 'A-1', 'capacity' => 40, 'building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
        $mine = GroupSession::factory()->for($this->calcGroup)->inRoom($room)->on(2, '09:00', '10:00')->create();
        $other = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);
        $taken = GroupSession::factory()->for($other)->on(2, '09:00', '10:00')->create();
        DB::statement('set constraints group_sessions_room_no_overlap deferred');
        DB::table('group_sessions')->where('id', $taken->id)->update(['room_id' => $room->id]);

        $page = editorAs($this->coordinator);
        $block = domOf($page)->querySelector('[data-testid=week] [data-session="'.$mine->id.'"]');

        expect(textOf(domOf($page)->querySelector('[data-testid=editor-facts]')))->toContain('1 choque', '1 aviso')
            ->and(textOf($block))->toContain('ACF-0904 · A', '9:00–10:00', 'A-1', 'HC-02')
            ->and(textOf(domOf($page)->querySelector('[data-testid=conflicts]')))->toContain('HC-02', 'El salón A-1 ya está ocupado', 'Ver');

        expect($page->html())->toContain("found('{$mine->id}')");
    });

    it('cambia a la vista por docente y por salón con los de los grupos del semestre', function () {
        $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
        $this->calcGroup->update(['teacher_id' => $teacher->id]);
        GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();

        editorAs($this->coordinator)
            ->call('setView', 'docente')
            ->assertSet('view', 'docente')
            ->assertSee('Ana Pérez')
            ->assertSee('Semana en todos los campus');

        editorAs($this->coordinator, ['vista' => 'docente', 'docente' => Teacher::factory()->create()->id])
            ->assertSet('teacherId', $teacher->id);
    });

    it('«Ver por» desde un grupo elegido muestra a su docente y el salón de su primera sesión con salón, y al volver sigue elegido', function () {
        $building = Building::factory()->create(['campus_id' => $this->campus->id]);
        $first = Room::factory()->create(['code' => 'A-1', 'building_id' => $building->id]);
        $own = Room::factory()->create(['code' => 'B-9', 'building_id' => $building->id]);
        $this->calcGroup->update(['teacher_id' => Teacher::factory()->create(['name' => 'Ana Pérez'])->id]);
        $this->dataGroup->update(['teacher_id' => ($zoe = Teacher::factory()->create(['name' => 'Zoé Ruiz']))->id]);
        GroupSession::factory()->for($this->calcGroup)->inRoom($first)->on(1, '07:00', '09:00')->create();
        GroupSession::factory()->for($this->dataGroup)->on(1, '09:00', '10:00')->create();
        GroupSession::factory()->for($this->dataGroup)->inRoom($own)->on(3, '09:00', '11:00')->create();
        $barOf = fn (Testable $page): string => textOf(domOf($page)->querySelector('[data-testid=person-bar]'));

        $page = editorAs($this->coordinator)->call('pick', $this->dataGroup->id)->call('setView', 'docente')->assertSet('teacherId', $zoe->id);
        expect($barOf($page))->toContain('Zoé Ruiz');

        $page->call('setView', 'salon')->assertSet('roomId', $own->id);
        expect($barOf($page))->toContain('B-9');

        $page->call('setView', 'semestre')->assertSet('groupId', $this->dataGroup->id)->assertSeeHtml('data-testid="selection-bar"');
    });

    it('«Ver por» desde un grupo sin docente ni salón muestra al primero de la lista', function () {
        $building = Building::factory()->create(['campus_id' => $this->campus->id]);
        $room = Room::factory()->create(['code' => 'A-1', 'building_id' => $building->id]);
        $this->calcGroup->update(['teacher_id' => ($ana = Teacher::factory()->create(['name' => 'Ana Pérez']))->id]);
        GroupSession::factory()->for($this->calcGroup)->inRoom($room)->on(1, '07:00', '09:00')->create();
        GroupSession::factory()->for($this->dataGroup)->on(1, '09:00', '10:00')->create();

        editorAs($this->coordinator)->call('pick', $this->dataGroup->id)
            ->call('setView', 'docente')->assertSet('teacherId', $ana->id)
            ->call('setView', 'salon')->assertSet('roomId', $room->id);
    });

    it('en la vista por docente, una sesión de otro campus fuera del horario de este se ve con su altura y cuenta sus horas', function () {
        $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
        $this->calcGroup->update(['teacher_id' => $teacher->id]);
        $elsewhere = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->otherCampus->id, 'teacher_id' => $teacher->id, 'code' => 'S1']);
        $early = GroupSession::factory()->for($elsewhere)->on(6, '06:00', '08:00')->create();

        $dom = domOf(editorAs($this->coordinator, ['vista' => 'docente']));
        $block = $dom->querySelector('[data-testid=week] [data-session="'.$early->id.'"]');

        expect($block?->getAttribute('style'))->toContain('--top: 0;', '--span: 2;')
            ->and(textOf($dom->querySelector('[data-testid=week] [data-day-head="6"]')))->toContain('Sábado', '2 h ocupadas')
            ->and(textOf($dom->querySelector('[data-testid=week]')))->toContain('6:00')
            ->and(textOf($block))->toContain('Campus I');
    });
});

describe('coordinador de otra carrera', function () {
    beforeEach(function () {
        $this->other = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $this->iind->id])->create();
    });

    it('«Ver por» con un grupo que no es de su semestre no toma su docente ni su salón', function () {
        $ana = Teacher::factory()->create(['name' => 'Ana Pérez']);
        $room = Room::factory()->create(['code' => 'A-1', 'building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
        $this->calcGroup->update(['teacher_id' => $ana->id]);
        GroupSession::factory()->for($this->calcGroup)->inRoom($room)->on(1, '07:00', '09:00')->create();

        $page = editorAs($this->other, ['vista' => 'docente'])->set('groupId', $this->calcGroup->id)
            ->call('setView', 'docente')->call('setView', 'salon')->assertOk();

        expect($page->get('teacherId'))->not->toBe($ana->id)
            ->and($page->get('roomId'))->not->toBe($room->id)
            ->and($page->html())->not->toContain('Ana Pérez');
    });

    it('no ve la carrera ni la puede pedir por la URL', function () {
        $page = editorAs($this->other)->assertOk()->assertDontSee('ACF-0904');

        expect(textOf(domOf($page)->querySelector('[data-testid=editor-career]')))->toContain('IIND')->not->toContain('ISC');

        onCampusPage($this->campus);
        Livewire::withQueryParams(['carrera' => $this->isc->id])->actingAs($this->other)->test(SCHEDULE_EDITOR)->assertNotFound();
        Livewire::withQueryParams(['grupo' => $this->calcGroup->id])->actingAs($this->other)->test(SCHEDULE_EDITOR)->assertForbidden();
    });

    it('cada método llamado directo sobre un grupo o sesión de otra carrera da 403 y no escribe', function (string $component, string $method, Closure $arguments) {
        $session = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();
        $tested = $component === SCHEDULE_EDITOR ? editorAs($this->other) : editorDrawerAs($this->other, $component);

        $tested->call($method, ...$arguments($this, $session))->assertForbidden();

        expect(editorSessionsOf($this->calcGroup))->toBe(['1 07:00-09:00 teoria']);
    })->with([
        'elegir' => [SCHEDULE_EDITOR, 'pick', fn ($test) => [$test->calcGroup->id]],
        'colocar' => [SCHEDULE_EDITOR, 'place', fn ($test) => [$test->calcGroup->id, 2, '07:00']],
        'abrir la sesión' => [SESSION_DRAWER, 'open', fn ($test, $session) => [$session->id]],
        'abrir el grupo' => [GROUP_DRAWER, 'open', fn ($test) => [$test->calcGroup->id]],
    ]);

    it('guardar o quitar una sesión ajena desde un cajón que abrió el admin da 403', function () {
        $session = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();

        foreach (['save', 'remove'] as $method) {
            $drawer = editorDrawerAs(User::factory()->admin()->create(), SESSION_DRAWER)->call('open', $session->id)->set('day', '2');
            $this->actingAs($this->other);
            $drawer->call($method)->assertForbidden();
        }

        expect(editorSessionsOf($this->calcGroup))->toBe(['1 07:00-09:00 teoria']);
    });
});

describe('jefe del departamento de la materia', function () {
    it('coloca las sesiones de los grupos de su departamento, y los de otro departamento los ve de solo lectura', function () {
        $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();

        // D1/D2: sin carreras propias abre en «Por materia»; ahí elige los grupos que su departamento imparte.
        $page = editorAs($jefe)->assertSet('view', 'materia')->call('pick', $this->calcGroup->id)->call('place', $this->calcGroup->id, 4, '13:00');

        expect(editorSessionsOf($this->calcGroup))->toBe(['4 13:00-14:00 teoria']);

        $page->call('place', $this->dataGroup->id, 4, '13:00')->assertForbidden();
        editorAs($jefe)->call('pick', $this->dataGroup->id)->assertForbidden();
    });

    it('asigna un salón desde el cajón de la sesión, el cajón vuelve a leer el validador y la semana lo muestra', function () {
        $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();
        $room = Room::factory()->capacity(30)->create(['code' => 'A-7', 'building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
        $session = GroupSession::factory()->for($this->calcGroup)->on(2, '09:00', '10:00')->create();
        $blockOf = fn (Testable $page) => domOf($page)->querySelector('[data-testid=week] [data-session="'.$session->id.'"]');
        $checksOf = fn (Testable $drawer): string => textOf(domOf($drawer)->querySelector('[aria-labelledby=session-checks-title]'));

        $page = editorAs($jefe)->call('pick', $this->calcGroup->id);
        $drawer = editorDrawerAs($jefe, SESSION_DRAWER)->dispatch('open-session', id: $session->id)
            ->assertSee('Salón actual')
            ->assertSee('Salones sugeridos')
            ->assertSee('A-7')
            ->assertDontSee('Lo asigna el jefe');

        expect(textOf($blockOf($page)))->toContain('Sin salón')
            ->and($checksOf($drawer))->not->toContain('HC-05');

        $this->travel(1)->minute();
        Livewire::actingAs($jefe)->test('scheduling::components.session-room', ['sessionId' => $session->id])
            ->call('assign', $room->id)
            ->assertHasNoErrors()
            ->assertDispatched('session-room-saved', sessionId: $session->id);
        app()->forgetScopedInstances(); // otra petición: la Query del editor memoriza por petición

        // El grupo (35) no cabe en A-7 (30): se guarda y queda marcado con HC-05, en el cajón y en la semana.
        $drawer->dispatch('session-room-saved', sessionId: $session->id)
            ->assertSet('panel.room', 'A-7')
            ->assertSet('panel.updated_at', (string) $session->fresh()->updated_at->getTimestamp());
        $page->dispatch('session-room-saved', sessionId: $session->id);

        expect($session->fresh()->room_id)->toBe($room->id)
            ->and($checksOf($drawer))->toContain('HC-05')
            ->and(textOf($blockOf($page)))->toContain('ACF-0904', 'A-7', 'HC-05')->not->toContain('Sin salón');
    });
});

describe('Subdirección', function () {
    it('GD-01: si el grupo lo imparte otro departamento, los cajones nombran al que imparte y no al de la materia', function () {
        $this->calcGroup->update(['teaching_department_id' => $this->sc->id]);
        $session = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();

        editorDrawerAs($subdireccion, SESSION_DRAWER)->dispatch('open-session', id: $session->id)
            ->assertSee('Solo lectura: acomodan sus sesiones el coordinador de ISC y el jefe de Sistemas y Computación.')
            ->assertDontSee('el jefe de Ciencias Básicas');
        editorDrawerAs($subdireccion, GROUP_DRAWER)->dispatch('open-group', id: $this->calcGroup->id)
            ->assertSee('SC · Sistemas y Computación')
            ->assertDontSee('CB · Ciencias Básicas');
    });

    it('ve el semestre y los grupos sin editar: el motivo va una vez en la barra y las celdas no colocan', function () {
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
        $page = editorAs($subdireccion, ['carrera' => $this->isc->id])->assertSee('ACF-0904 · A')->call('pick', $this->calcGroup->id)->assertSee('Solo lectura');
        $dom = domOf($page);

        $cells = iterator_to_array($dom->querySelectorAll('[data-testid=week] [data-cell]'));

        expect(array_filter($cells, fn ($cell): bool => ! str_contains($cell->getAttribute('class'), 'pointer-events-none')))->toBe([])
            ->and($dom->querySelectorAll('[data-testid=week] button[data-cell]'))->toHaveCount(0)
            ->and($dom->querySelectorAll('[data-testid=week] [data-cell][data-fit=fits]')->length)->toBeGreaterThan(0)
            ->and($dom->querySelectorAll('[data-testid=edit-reason]'))->toHaveCount(1);

        $page->call('place', $this->calcGroup->id, 1, '07:00')->assertForbidden();
    });
});

describe('docente', function () {
    it('no entra a la ruta ni ve la entrada del menú', function () {
        $docente = User::factory()->withRole(Role::Docente)->create();

        $this->actingAs($docente)->get(route('scheduling.editor'))->assertForbidden();

        expect(textOf(domOf($this->get('/'))->getElementById('nexus-menu')))->not->toContain('Editor de horarios');
    });
});

describe('otro campus', function () {
    it('MS6: el coordinador de la carrera limitado a otro campus abre en el suyo; en el filtro elige este y ve sus grupos de solo lectura, con dónde sí edita, sin acomodarlos', function () {
        $elsewhere = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->otherCampus->id, 'career_id' => $this->isc->id])->create();
        onCampusPage(null);

        Livewire::actingAs($elsewhere)->test(SCHEDULE_EDITOR)->assertOk()->assertSet('campus', $this->otherCampus->code)
            ->assertDontSee('ACF-0904')->assertSee('no ofrece carreras');

        $page = Livewire::withQueryParams(['campus' => $this->campus->code, 'semestre' => '3'])->actingAs($elsewhere)->test(SCHEDULE_EDITOR)
            ->assertSee('ACF-0904 · A')
            ->call('pick', $this->calcGroup->id)
            ->assertSee('Solo lectura: solo puedes editar los grupos de C1.');

        $page->call('place', $this->calcGroup->id, 1, '07:00')->assertForbidden();
        expect($this->calcGroup->sessions()->count())->toBe(0);
    });

    it('en la página de su campus, el coordinador limitado a otro campus no ve los grupos de este: el campus de la página es un filtro', function () {
        $elsewhere = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->otherCampus->id, 'career_id' => $this->isc->id])->create();
        onCampusPage($this->otherCampus);

        Livewire::actingAs($elsewhere)->test(SCHEDULE_EDITOR)->call('place', $this->calcGroup->id, 1, '07:00')->assertNotFound();
    });
});

describe('modalidad', function () {
    it('MS6: el coordinador de la carrera limitado a otro campus ve la sesión, de solo lectura, y el motivo dice dónde sí edita', function () {
        $elsewhere = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->otherCampus->id, 'career_id' => $this->isc->id])->create();
        $session = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();

        editorDrawerAs($elsewhere, SESSION_DRAWER)->call('open', $session->id)
            ->assertSee('Solo lectura: solo puedes editar los grupos de C1.');
        editorDrawerAs($this->coordinator, SESSION_DRAWER)->call('open', $session->id)
            ->assertDontSee('Solo lectura');
    });

    it('M1: un semestre que mezcla modalidades sigue la elegida en el select «Modalidad»', function () {
        modalityOf('EAD')->update(['is_active' => true]);
        $ead = editorGroup($this->calculus, 'E', ['modality_id' => modalityOf('EAD')->id]);
        $jefe = User::factory()->withRole(Role::Subdireccion)->create();

        $presencial = editorAs($jefe, ['carrera' => $this->isc->id, 'modalidad' => 'PRES'])
            ->assertSeeHtml('data-testid="modality-scope"');
        $distancia = editorAs($jefe, ['carrera' => $this->isc->id, 'modalidad' => 'EAD']);

        expect(array_column($presencial->viewData('groups'), 'id'))->toContain($this->calcGroup->id)->not->toContain($ead->id)
            ->and(array_column($distancia->viewData('groups'), 'id'))->toBe([$ead->id]);
    });

    it('cambiar de modalidad reabre la página en ella, en el mismo campus', function () {
        modalityOf('EAD')->update(['is_active' => true]);
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();

        editorAs($subdireccion, ['campus' => $this->campus->code, 'modalidad' => 'PRES'])
            ->set('modalidad', 'EAD')
            ->assertRedirect(route('scheduling.editor', ['modalidad' => 'EAD', 'campus' => $this->campus->code]));
    });

    it('otra modalidad: el coordinador de la carrera en EAD no ve los grupos presenciales aunque pida ?modalidad=PRES, ni los acomoda', function () {
        modalityOf('EAD')->update(['is_active' => true]);
        $ead = User::factory()->withRole(Role::Coordinador, ['modality_id' => modalityOf('EAD')->id, 'career_id' => $this->isc->id])->create();

        $page = editorAs($ead, ['carrera' => $this->isc->id, 'modalidad' => 'PRES'])->assertSet('modalidad', 'EAD')->assertDontSee('ACF-0904');

        expect($page->viewData('shownModality')->code)->toBe('EAD');
        $page->call('place', $this->calcGroup->id, 1, '07:00')->assertForbidden();
    });

    it('U2: el filtro de campus ofrece los campus de la modalidad, uno a la vez, con los grupos del semestre en cada uno; cada grupo lleva su etiqueta', function () {
        $dom = domOf(editorAs($this->coordinator, ['carrera' => $this->isc->id]));

        expect($dom->querySelector('[data-testid="campus-filter-todos"]'))->toBeNull()
            ->and(textOf($dom->querySelector('[data-testid="campus-count-C2"]')))->toBe('2')
            ->and(textOf($dom->querySelector('[data-testid="campus-count-C1"]')))->toBe('0')
            ->and($dom->querySelector('[data-testid="campus-filter-C2"]')?->getAttribute('aria-pressed'))->toBe('true')
            ->and($dom->querySelectorAll('[data-testid="tray-campus"]'))->toHaveCount(2)
            ->and(textOf($dom->querySelector('[data-testid="editor-modality"]')))->toBe('Presencial');
    });

    it('MS4: con En línea activa y abierta junto a Presencial, abre en Presencial; elegir En línea lo dice en lugar de dar 403', function () {
        modalityOf('ENL')->update(['is_active' => true]);
        $admin = User::factory()->admin()->create();

        foreach (['ENL', 'PRES'] as $code) {
            TermOpening::query()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf($code)->id, 'opened_by' => $admin->id, 'opened_at' => now()]);
        }

        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
        onCampusPage($this->campus);

        Livewire::withQueryParams(['semestre' => '3', 'carrera' => $this->isc->id])->actingAs($subdireccion)->test(SCHEDULE_EDITOR)
            ->assertOk()->assertSet('modalidad', 'PRES')->assertSee('ACF-0904 · A');
        Livewire::withQueryParams(['modalidad' => 'ENL'])->actingAs($subdireccion)->test(SCHEDULE_EDITOR)
            ->assertOk()
            ->assertSee('En línea no usa salones: sus grupos no se dan en un campus, y el editor acomoda las sesiones de un campus a la vez.')
            ->assertSeeHtml('data-testid="modality-scope"')
            ->set('modalidad', 'PRES')
            ->assertRedirect(route('scheduling.editor', ['modalidad' => 'PRES']));
    });

    it('MS30: una modalidad activa con perfil guardado inválido cuenta como sin salones y no rompe la de omisión', function () {
        $broken = Modality::factory()->create(['code' => 'A01', 'name' => 'Rota']);
        $broken->forceFill(['settings' => ['block_minutes' => 45]])->save();
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();

        editorAs($subdireccion)->assertOk()->assertSet('modalidad', 'PRES');
    });

    it('fija la modalidad que resolvió: si después se abre otra antes por clave, la página no cambia de modalidad', function () {
        modalityOf('EAD')->update(['is_active' => true]);
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
        $page = editorAs($subdireccion)->assertSet('modalidad', 'EAD');

        TermOpening::query()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'opened_by' => $subdireccion->id, 'opened_at' => now()]);

        $page->call('clearSelection')->assertSet('modalidad', 'EAD');
    });

    it('?grupo= abre el campus y la modalidad del grupo, aunque la sesión recuerde otro campus', function () {
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
        onCampusPage($this->otherCampus);

        Livewire::withQueryParams(['grupo' => $this->calcGroup->id])->actingAs($subdireccion)->test(SCHEDULE_EDITOR)
            ->assertSet('campus', $this->campus->code)
            ->assertSet('modalidad', 'PRES')
            ->assertSet('groupId', $this->calcGroup->id)
            ->assertSee('ACF-0904 · A');
    });

    it('HC-04: un semestre sin grupos pinta la semana con el perfil de la modalidad de la página, no con el de omisión', function () {
        modalityOf('PRES')->update(['settings' => [...ModalityProfile::DEFAULTS, 'days' => [1, 2, 3, 4, 5, 6]]]);

        $page = editorAs($this->coordinator, ['carrera' => $this->isc->id, 'reticula' => $this->plan->id, 'semestre' => '1']);

        expect($page->viewData('groups'))->toBe([])
            ->and(array_column($page->viewData('grid')->days, 'day'))->toBe([1, 2, 3, 4, 5, 6]);
    });

    it('HC-04: la semana del editor y del cajón son las del perfil de la modalidad del grupo (el campus no tiene perfil, MS3)', function () {
        $this->calcGroup->modality->update(['settings' => [...ModalityProfile::DEFAULTS, 'days' => [1, 2, 3, 4, 5, 6]]]);
        $session = GroupSession::factory()->for($this->calcGroup)->on(1, '07:00', '09:00')->create();

        $page = editorAs($this->coordinator)->call('pick', $this->calcGroup->id);
        $drawer = editorDrawerAs($this->coordinator, SESSION_DRAWER)->call('open', $session->id);

        expect(array_column($page->viewData('grid')->days, 'day'))->toBe([1, 2, 3, 4, 5, 6])
            ->and(array_column($drawer->get('panel')['days'], 'id'))->toBe(['1', '2', '3', '4', '5', '6']);
    });
});

describe('contexto', function () {
    it('sin ningún campus activo donde trabaje, responde 403', function () {
        Campus::query()->update(['is_active' => false]);
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();

        Livewire::actingAs($subdireccion)->test(SCHEDULE_EDITOR)->assertForbidden();
    });

    it('AZ-02: Subdirección elige el campus en la página y cambiarlo la reabre en él, sin el grupo', function () {
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();

        Livewire::withQueryParams(['campus' => $this->otherCampus->code])->actingAs($subdireccion)->test(SCHEDULE_EDITOR)
            ->assertSee($this->otherCampus->name)
            ->assertSeeHtml('data-testid="campus-filter-'.$this->campus->code.'"')
            ->set('campus', $this->campus->code)
            ->assertRedirect(route('scheduling.editor', ['modalidad' => 'PRES', 'campus' => $this->campus->code]));
    });

    it('el menú lleva a «Editor de horarios» en Carga académica a quien ve los horarios', function () {
        $this->actingAs($this->coordinator)->get(route('scheduling.editor'))->assertOk()->assertSee('Editor de horarios');

        expect(textOf(domOf($this->get('/'))->getElementById('nexus-menu')))->toContain('Editor de horarios');
    });
});

it('no dispara consultas de más al pintar, elegir, colocar ni abrir un cajón, y no crecen con los grupos del semestre', function () {
    // El recálculo del tablero de choques corre en la cola, no en la petición del editor (colocar sí incluye la clave
    // del grupo, AssignCodeOnScheduleChange, y la validación del grupo antes de colocar, para avisar lo que agrega).
    // Cada llamada es una petición nueva: la Query del editor es `scoped` y memoriza por petición.
    Queue::fake([RecomputeScheduleConflicts::class]);
    onCampusPage($this->campus);
    $this->actingAs($this->coordinator);
    $queries = function (Closure $action): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $page = null;
    $render = function () use ($queries, &$page): int {
        return $queries(function () use (&$page) {
            $page = Livewire::withQueryParams(['semestre' => '3'])->test(SCHEDULE_EDITOR);
        });
    };

    $render();
    $few = $render();

    foreach (range(1, 6) as $index) {
        $group = editorGroup(editorSubject("ZZZ-000{$index}", "Materia {$index}", $this->sc, theory: 3), "G{$index}");
        GroupSession::factory()->for($group)->on(($index % 5) + 1, '07:00', '09:00')->create();
    }

    $many = $render();
    $pick = $queries(fn () => $page->call('pick', $this->calcGroup->id));
    $place = $queries(fn () => $page->call('place', $this->calcGroup->id, 3, '07:00'));
    $drawer = editorDrawerAs($this->coordinator, SESSION_DRAWER);
    $openSession = $queries(fn () => $drawer->call('open', $this->calcGroup->sessions()->value('id')));
    $groupDrawer = editorDrawerAs($this->coordinator, GROUP_DRAWER);
    $openGroup = $queries(fn () => $groupDrawer->call('open', $this->calcGroup->id));

    // Cada petición lee una vez las modalidades activas para el alcance del coordinador (Actor, MS8), la versión de las
    // concesiones (GrantTable, CF-01), qué perfiles inician sesión (AC-21), y los campus de la modalidad y los grupos del
    // semestre en cada uno para el filtro de campus (maqueta U2).
    expect($many)->toBe($few)
        ->and($many)->toBeLessThanOrEqual(39)
        ->and($pick)->toBeLessThanOrEqual(41)
        ->and($place)->toBeLessThanOrEqual(111) // con la pregunta de si el periodo tiene oferta del SII (RecordOfferEdit, OF-03)
        ->and($openSession)->toBeLessThanOrEqual(43) // con la sección del salón y sus sugerencias (tarea 3.7)
        ->and($openGroup)->toBeLessThanOrEqual(23); // con el perfil de su modalidad, los campus a los que se puede cambiar (M8) y su horario (D4: sus renglones y si se acomoda)
});

describe('Por materia (D1, D2)', function () {
    beforeEach(function () {
        $this->cbJefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();
    });

    it('la vista Por materia lista las materias del departamento', function () {
        $page = editorAs($this->cbJefe, ['vista' => 'materia'])->assertOk()
            ->assertSee('Mis materias')
            ->assertSee('ACF-0904')
            ->assertSee('Cálculo Vectorial')
            ->assertDontSee('AED-1026');

        expect(textOf(domOf($page)->querySelector('[data-subject="'.$this->calculus->id.'"]')))->toContain('1 grupo')->toContain('1 sin horario');

        $page->set('subjectSearch', 'zzz')->assertSee('Ninguna materia coincide')->assertDontSee('ACF-0904');
        $page->set('subjectSearch', 'vectorial')->assertSee('ACF-0904');
    });

    it('abrir una materia muestra sus grupos en cualquier carrera, con su carrera, semestre y docente', function () {
        $other = editorGroup($this->calculus, 'Z', ['owner_career_id' => $this->iind->id, 'study_plan_id' => StudyPlan::factory()->create(['career_id' => $this->iind->id])->id, 'semester' => 1]);

        $page = editorAs($this->cbJefe, ['vista' => 'materia'])->call('chooseSubject', $this->calculus->id);
        $groups = textOf(domOf($page)->querySelector('[data-testid=subject-groups]'));

        expect($groups)->toContain('ACF-0904 · A')->toContain('ISC')->toContain('Semestre 3')
            ->toContain('ACF-0904 · Z')->toContain('IIND')->toContain('Semestre 1')->toContain('Sin docente');

        $page->call('chooseSubject', $this->calculus->id)->assertDontSeeHtml('data-testid="subject-groups"');
    });

    it('al elegir un grupo de carrera ajena muestra el semestre de su carrera dueña, con los demás grupos atenuados y el elegido editable (HC-03)', function () {
        $dataSession = GroupSession::factory()->for($this->dataGroup)->on(1, '07:00', '09:00')->create();

        $page = editorAs($this->cbJefe, ['vista' => 'materia'])->call('pick', $this->calcGroup->id);

        expect($page->viewData('career')->code)->toBe('ISC')
            ->and($page->viewData('selected')['id'])->toBe($this->calcGroup->id)
            ->and($page->viewData('canPlace'))->toBeTrue()
            ->and(array_column($page->viewData('groups'), 'id'))->toContain($this->dataGroup->id)
            ->and(textOf(domOf($page)->querySelector('[data-testid=subject-context]')))->toContain('ISC')->toContain('Semestre 3')->toContain('HC-03')
            ->and(domOf($page)->querySelector('[data-testid=week] [data-session="'.$dataSession->id.'"]'))->not->toBeNull();

        $page->call('place', $this->calcGroup->id, 2, '09:00');

        expect(editorSessionsOf($this->calcGroup))->toBe(['2 09:00-10:00 teoria']);
    });

    it('quien no tiene carreras propias abre en Por materia', function () {
        editorAs($this->cbJefe)->assertSet('view', 'materia')->assertSee('Mis materias')->assertSeeHtml('data-testid="subject-prompt"');
    });

    it('quien tiene carreras propias abre en el semestre', function () {
        editorAs($this->coordinator)->assertSet('view', 'semestre');
    });

    it('un enlace ?grupo= a una carrera ajena abre Por materia con el grupo, no un 403 (Review Focus 4)', function () {
        $page = editorAs($this->cbJefe, ['grupo' => $this->calcGroup->id])->assertOk();

        $page->assertSet('view', 'materia')->assertSet('subjectId', $this->calculus->id)->assertSet('groupId', $this->calcGroup->id);

        expect($page->viewData('selected')['id'])->toBe($this->calcGroup->id)
            ->and($page->viewData('career')->code)->toBe('ISC');
    });

    it('un enlace ?grupo= a un grupo de su propia carrera abre el semestre de siempre', function () {
        editorAs($this->coordinator, ['grupo' => $this->calcGroup->id])->assertSet('view', 'semestre')->assertSet('careerId', $this->isc->id);
    });

    it('cambiar de Materia a Semestre con un grupo de carrera ajena lo suelta; si ves su carrera, la sigue', function () {
        $page = editorAs($this->cbJefe, ['vista' => 'materia'])->call('pick', $this->calcGroup->id)->call('setView', 'semestre');
        $page->assertSet('groupId', '');

        $admin = User::factory()->admin()->create();
        editorAs($admin, ['vista' => 'materia'])->call('pick', $this->calcGroup->id)->call('setView', 'semestre')
            ->assertSet('careerId', $this->isc->id)->assertSet('groupId', $this->calcGroup->id);
    });

    it('negativa de alcance: otro departamento u otra carrera no ve las materias ni elige los grupos de Por materia', function () {
        $sc = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();

        editorAs($sc, ['vista' => 'materia'])->assertDontSee('ACF-0904')->assertSee('AED-1026');
        $iind = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $this->iind->id])->create();
        editorAs($iind, ['vista' => 'materia'])->call('pick', $this->calcGroup->id)->assertForbidden();
        editorAs($this->cbJefe, ['vista' => 'materia'])->call('pick', $this->dataGroup->id)->assertForbidden();
        // Ni forzando el grupo por la URL se abre la semana de un grupo que no imparte ni ve.
        editorAs($this->cbJefe, ['vista' => 'materia', 'grupo' => $this->dataGroup->id])->assertForbidden();
    });

    it('negativa de alcance: el docente no entra a Por materia', function () {
        editorAs(User::factory()->withRole(Role::Docente)->create(), ['vista' => 'materia'])->assertForbidden();
    });
});

/**
 * El docente del grupo ya da Química a las 10:00 los días dados (HC-01).
 *
 * @param  list<int>  $days
 */
function patternEditorBusy(Group $group, array $days): void
{
    $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
    $group->update(['teacher_id' => $teacher->id]);
    $busy = Group::factory()->create(['term_id' => test()->term->id, 'campus_id' => test()->otherCampus->id, 'teacher_id' => $teacher->id, 'code' => 'F',
        'subject_id' => Subject::factory()->create(['name' => 'Química'])->id]);

    foreach ($days as $day) {
        GroupSession::factory()->for($busy)->on($day, '10:00', '11:00')->create();
    }
}

/**
 * Los chips de días de la barra como «L:true».
 *
 * @return list<string>
 */
function patternChipsOf(Testable $page): array
{
    return array_map(fn (Element $chip): string => textOf($chip).':'.$chip->getAttribute('aria-pressed'), [...domOf($page)->querySelectorAll('[data-testid=pattern-days] button')]);
}

describe('Colocar por patrón (D3)', function () {
    beforeEach(function () {
        // Un grupo de 4 h: su patrón es lunes a jueves (PS-01).
        $this->networks = editorGroup(editorSubject('SCD-1021', 'Redes de Computadoras', $this->sc, theory: 4), 'C');
    });

    it('elegir un grupo de 4 h marca lunes a jueves en los chips de días, cada uno con su nombre y su estado (PS-01)', function () {
        $page = editorAs($this->coordinator)->call('pick', $this->networks->id)->assertSet('patternDays', [1, 2, 3, 4]);
        $monday = domOf($page)->querySelector('[data-testid=pattern-days] button');

        expect(patternChipsOf($page))->toBe(['L:true', 'M:true', 'Mi:true', 'J:true', 'V:false'])
            ->and($monday?->getAttribute('aria-label'))->toBe('Lunes')
            ->and($monday?->getAttribute('wire:click'))->toBe('toggleDay(1)')
            ->and(textOf(domOf($page)->querySelector('[data-testid=selection-bar]')))->toContain('Días');
    });

    it('un grupo con 2 sesiones ya puestas marca solo los días que faltan (Review Focus 2)', function () {
        GroupSession::factory()->for($this->networks)->on(1, '07:00', '08:00')->create();
        GroupSession::factory()->for($this->networks)->on(2, '07:00', '08:00')->create();

        editorAs($this->coordinator)->call('pick', $this->networks->id)->assertSet('patternDays', [3, 4])
            ->call('placePattern', $this->networks->id, '10:00');

        expect(editorSessionsOf($this->networks))->toBe(['1 07:00-08:00 teoria', '2 07:00-08:00 teoria', '3 10:00-11:00 teoria', '4 10:00-11:00 teoria']);
    });

    it('los chips se prenden y apagan, solo con los días del perfil de la modalidad', function () {
        editorAs($this->coordinator)->call('pick', $this->networks->id)
            ->call('toggleDay', 5)->assertSet('patternDays', [1, 2, 3, 4, 5])
            ->call('toggleDay', 1)->assertSet('patternDays', [2, 3, 4, 5])
            ->call('toggleDay', 6)->assertSet('patternDays', [2, 3, 4, 5]);
    });

    it('elegir otro grupo vuelve a marcar su patrón', function () {
        editorAs($this->coordinator)->call('pick', $this->networks->id)->call('toggleDay', 5)
            ->call('pick', $this->calcGroup->id)->assertSet('patternDays', [1, 2]);
    });

    it('al ver por docente y volver al semestre, el grupo elegido conserva sus chips; quitar la selección los suelta', function () {
        editorAs($this->coordinator)->call('pick', $this->networks->id)->call('toggleDay', 5)
            ->call('setView', 'docente')->call('setView', 'semestre')->assertSet('patternDays', [1, 2, 3, 4, 5])
            ->call('clearSelection')->assertSet('patternDays', []);
    });

    it('la celda coloca por patrón: llama a placePattern con su hora y su día, dice los días marcados y lleva su fantasma', function () {
        $cell = domOf(editorAs($this->coordinator)->call('pick', $this->networks->id))->querySelector('[data-testid=week] [data-cell="2|10:00"]');

        expect($cell?->getAttribute('wire:click'))->toBe("placePattern('{$this->networks->id}', '10:00', 2)")
            ->and($cell?->getAttribute('aria-label'))->toBe('Colocar SCD-1021 · C lunes a jueves a las 10:00')
            ->and(textOf($cell?->querySelector('[data-ghost]')))->toContain('SCD-1021 · C', 'Cabe');
    });

    it('coloca en los días marcados y el aviso dice «Colocado lunes a jueves a las 10:00»; los chips quedan sin marcar', function () {
        $page = editorAs($this->coordinator)->call('pick', $this->networks->id)->call('placePattern', $this->networks->id, '10:00', 2);

        expect(editorSessionsOf($this->networks))->toBe(['1 10:00-11:00 teoria', '2 10:00-11:00 teoria', '3 10:00-11:00 teoria', '4 10:00-11:00 teoria'])
            ->and(lastToastOf($page))->toMatchArray(['type' => 'success', 'title' => 'Colocado lunes a jueves a las 10:00'])
            ->and(lastToastOf($page)['description'])->toContain('SCD-1021 · C', '4 de 4 h');

        $page->assertSet('patternDays', [])->assertDispatched('editor-placed', id: $this->networks->sessions()->where('day', 2)->value('id'));
    });

    it('salta el día con choque HC-01: coloca los demás, dice cuál y por qué, y deja marcado solo su chip', function () {
        patternEditorBusy($this->networks, [4]);

        $page = editorAs($this->coordinator)->call('pick', $this->networks->id)->call('placePattern', $this->networks->id, '10:00');

        expect(editorSessionsOf($this->networks))->toBe(['1 10:00-11:00 teoria', '2 10:00-11:00 teoria', '3 10:00-11:00 teoria'])
            ->and(lastToastOf($page))->toMatchArray(['type' => 'warning', 'title' => 'Colocado lunes a miércoles a las 10:00'])
            ->and(lastToastOf($page)['description'])->toStartWith('El jueves no: Ana Pérez ya da Química, grupo F el jueves de 10:00 a 11:00.')
            ->and(patternChipsOf($page))->toBe(['L:false', 'M:false', 'Mi:false', 'J:true', 'V:false']);

        $page->assertSet('patternDays', [4]);
    });

    it('si todos los días chocan no guarda nada y lo dice (Review Focus 3)', function () {
        patternEditorBusy($this->networks, [1, 2, 3, 4]);

        $page = editorAs($this->coordinator)->call('pick', $this->networks->id)->call('placePattern', $this->networks->id, '10:00');

        expect(editorSessionsOf($this->networks))->toBe([])
            ->and(lastToastOf($page))->toMatchArray(['type' => 'error', 'title' => 'No se colocó'])
            ->and(lastToastOf($page)['description'])->toContain('El lunes no: Ana Pérez ya da Química', 'El jueves no: Ana Pérez ya da Química');

        $page->assertSet('patternDays', [1, 2, 3, 4]);
    });

    it('coloca teoría hasta cubrir sus horas y luego práctica (PS-05, Review Focus 1)', function () {
        $group = editorGroup(editorSubject('SCD-1022', 'Sistemas Operativos', $this->sc, theory: 3, practice: 2), 'D');

        editorAs($this->coordinator)->call('pick', $group->id)->assertSet('patternDays', [1, 2, 3, 4, 5])->call('placePattern', $group->id, '12:00');

        expect(editorSessionsOf($group))->toBe(['1 12:00-13:00 teoria', '2 12:00-13:00 teoria', '3 12:00-13:00 teoria', '4 12:00-13:00 practica', '5 12:00-13:00 practica']);
    });

    it('avisa el choque duro nuevo que deja el patrón aunque se guarde (HC-09)', function () {
        $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
        $this->networks->update(['teacher_id' => $teacher->id]);
        TeacherAvailability::factory()->create(['teacher_id' => $teacher->id, 'term_id' => $this->term->id, 'day' => 1, 'starts_at' => '10:00', 'ends_at' => '11:00']);

        $page = editorAs($this->coordinator)->call('pick', $this->networks->id)->call('placePattern', $this->networks->id, '10:00');

        expect(editorSessionsOf($this->networks))->toHaveCount(4)
            ->and(lastToastOf($page))->toMatchArray(['type' => 'warning', 'title' => 'Colocado lunes a jueves a las 10:00'])
            ->and(lastToastOf($page)['description'])->toContain('Con choque: Ana Pérez no está disponible')->toEndWith(' · HC-09');
    });

    it('sin chips marcados no coloca y pide marcar un día', function () {
        $page = editorAs($this->coordinator)->call('pick', $this->networks->id);

        foreach ([1, 2, 3, 4] as $day) {
            $page->call('toggleDay', $day);
        }

        $page->call('placePattern', $this->networks->id, '10:00');

        expect(editorSessionsOf($this->networks))->toBe([])
            ->and(lastToastOf($page))->toMatchArray(['type' => 'error', 'title' => 'No se colocó'])
            ->and(lastToastOf($page)['description'])->toContain('Marca en «Días» al menos un día');
    });

    it('en celular, la hora de la lista del día coloca por patrón con los chips', function () {
        $list = domOf(editorAs($this->coordinator)->call('pick', $this->networks->id))->querySelector('[data-testid=day-list] [data-day="1"]');
        $ten = $list?->querySelector('button[aria-label^="Colocar SCD-1021 · C lunes a jueves a las 10:00"]');

        expect($ten?->getAttribute('wire:click'))->toBe("placePattern('{$this->networks->id}', '10:00', 1)");
    });

    it('negativa de alcance: quien no acomoda el grupo no ve los chips ni coloca por patrón', function () {
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
        $page = editorAs($subdireccion, ['carrera' => $this->isc->id])->call('pick', $this->networks->id);

        expect(domOf($page)->querySelector('[data-testid=pattern-days]'))->toBeNull()
            ->and(domOf($page)->querySelectorAll('[data-testid=week] [data-ghost]'))->toHaveCount(0);

        $page->call('placePattern', $this->networks->id, '10:00')->assertForbidden();

        $other = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $this->iind->id])->create();
        editorAs($other)->call('placePattern', $this->networks->id, '10:00')->assertForbidden();

        expect(editorSessionsOf($this->networks))->toBe([]);
    });
});

describe('Cajón del grupo (D4)', function () {
    beforeEach(function () {
        // Un grupo de 4 h de Ciencias Básicas, de lunes a jueves de 10:00 a 11:00 sin salón.
        $this->equations = editorGroup(editorSubject('ACF-0905', 'Ecuaciones Diferenciales', $this->cb, theory: 4), 'C');

        foreach ([1, 2, 3, 4] as $day) {
            GroupSession::factory()->for($this->equations)->on($day, '10:00', '11:00')->create();
        }

        $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();
        $this->building = Building::factory()->create(['campus_id' => $this->campus->id]);
    });

    function drawerRoom(string $code, array $attributes = []): Room
    {
        return Room::factory()->capacity(40)->create(['code' => $code, 'building_id' => test()->building->id, ...$attributes]);
    }

    function openEquations(User $user, ?int $day = null): Testable
    {
        return editorDrawerAs($user, GROUP_DRAWER)->dispatch('open-group', id: test()->equations->id, day: $day);
    }

    it('muestra un renglón por horario con sus días marcados, sus horas y su tipo', function () {
        $drawer = openEquations($this->coordinator)
            ->assertSet('rows', [['days' => [1, 2, 3, 4], 'starts_at' => '10:00', 'ends_at' => '11:00', 'kind' => 'teoria', 'room_id' => null]]);
        $rows = domOf($drawer)->querySelectorAll('[data-testid=schedule-row]');
        $pressed = array_map(textOf(...), iterator_to_array($rows[0]->querySelectorAll('[data-day-chip][aria-pressed=true]')));

        expect($rows)->toHaveCount(1)
            ->and($pressed)->toBe(['L', 'M', 'Mi', 'J'])
            ->and(textOf($rows[0]->querySelector('[data-testid=schedule-row-summary]')))->toBe('Lunes a jueves de 10:00 a 11:00 · Teoría')
            ->and(textOf($rows[0]->querySelector('[data-kind][aria-pressed=true]')))->toBe('Teoría');
    });

    it('cambiar la hora y guardar escribe el horario completo de una vez', function () {
        openEquations($this->coordinator)
            ->set('rows.0.starts_at', '11:00')
            ->set('rows.0.ends_at', '12:00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('schedule-changed');

        expect(editorSessionsOf($this->equations))->toBe(['1 11:00-12:00 teoria', '2 11:00-12:00 teoria', '3 11:00-12:00 teoria', '4 11:00-12:00 teoria'])
            ->and(Activity::query()->where('event', 'sessions_replaced')->where('subject_id', $this->equations->id)->count())->toBe(1);
    });

    it('«Otro horario» agrega un renglón y un día de otro renglón se guarda con su hora', function () {
        openEquations($this->coordinator)
            ->call('toggleDay', 0, 4)
            ->call('addRow')
            ->call('toggleDay', 1, 4)
            ->set('rows.1.starts_at', '12:00')
            ->set('rows.1.ends_at', '13:00')
            ->call('save')
            ->assertHasNoErrors();

        expect(editorSessionsOf($this->equations))->toBe(['1 10:00-11:00 teoria', '2 10:00-11:00 teoria', '3 10:00-11:00 teoria', '4 12:00-13:00 teoria']);
    });

    it('HC-02: las sugerencias del salón siguen a la hora sin guardarla; ocupado solo el jueves no se elige', function () {
        $room = drawerRoom('LC-110');
        GroupSession::factory()->for(editorGroup($this->calculus, 'Z'))->inRoom($room)->on(4, '11:00', '12:00')->create();
        $drawer = openEquations($this->jefe);
        $option = fn (): Element => domOf($drawer)->querySelector('[data-testid=group-rooms] [data-room="'.$room->id.'"]');

        expect($option()->hasAttribute('disabled'))->toBeFalse();

        $drawer->set('rows.0.starts_at', '11:00')->set('rows.0.ends_at', '12:00');

        expect($option()->hasAttribute('disabled'))->toBeTrue()
            ->and(textOf($option()))->toContain('Ocupado el jueves')
            ->and(editorSessionsOf($this->equations)[0])->toBe('1 10:00-11:00 teoria');
    });

    it('HC-10: con un salón de otro departamento el botón pide el préstamo, dice que el dueño decide día por día y lo pide al guardar', function () {
        roomLoans();
        $foreign = drawerRoom('CC-03', ['department_id' => $this->sc->id]);

        openEquations($this->jefe)
            ->assertSee('Guardar')
            ->assertDontSee('Guardar y pedir préstamo')
            ->set('roomId', $foreign->id)
            ->assertSee('Guardar y pedir préstamo')
            ->assertSee('Se pide préstamo a Sistemas y Computación para lunes a jueves; el dueño decide día por día.')
            ->call('save')
            ->assertHasNoErrors();

        expect($this->equations->sessions()->pluck('room_id')->unique()->all())->toBe([$foreign->id])
            ->and(InterdepartmentalAgreement::query()->where('group_id', $this->equations->id)->where('room_id', $foreign->id)->count())->toBe(4);
    });

    it('un choque de un día no guarda nada y lo dice en el cajón', function () {
        $room = drawerRoom('LC-110');
        GroupSession::factory()->for(editorGroup($this->calculus, 'Z'))->inRoom($room)->on(3, '10:00', '11:00')->create();

        openEquations($this->jefe)
            ->set('roomId', $room->id)
            ->call('save')
            ->assertHasErrors('schedule');

        expect($this->equations->sessions()->whereNotNull('room_id')->count())->toBe(0);
    });

    it('el bloque de la semana abre el cajón del grupo con «Cambiar un día» desplegado en su día', function () {
        $friday = GroupSession::factory()->for($this->calcGroup)->on(5, '07:00', '09:00')->create();
        $block = domOf(editorAs($this->coordinator))->querySelector('[data-testid=week] [data-session="'.$friday->id.'"]');

        expect($block->getAttribute('wire:click'))->toContain(GROUP_DRAWER)->toContain('day: 5');

        $drawer = editorDrawerAs($this->coordinator, GROUP_DRAWER)->dispatch('open-group', id: $this->calcGroup->id, day: 5)->assertSet('focusDay', 5);
        $fold = domOf($drawer)->querySelector('[data-testid=change-day]');

        expect($fold->hasAttribute('open'))->toBeTrue()
            ->and(textOf($fold))->toContain('Cambiar solo el viernes')
            ->and($fold->querySelector('[data-testid=change-day-open]')->getAttribute('wire:click'))->toContain(SESSION_DRAWER)->toContain($friday->id);
    });

    it('volver a «Cada horario con su salón» sin cambiar horas no marca el formulario ni pide asignar salón', function () {
        $room = drawerRoom('LC-110');
        $this->equations->sessions()->update(['room_id' => $room->id]);

        $drawer = openEquations($this->coordinator)->assertSet('roomId', $room->id)->set('roomId', '');

        expect(domOf($drawer)->querySelector('[data-testid=group-schedule-save]')->hasAttribute('disabled'))->toBeTrue();

        $drawer->call('save')->assertOk()->assertNotDispatched('schedule-changed');

        expect($this->equations->sessions()->whereNull('room_id')->count())->toBe(0);
    });

    it('quien no acomoda el grupo ve el horario de solo lectura con el motivo y no lo guarda', function () {
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
        $drawer = openEquations($subdireccion)->assertSee('Solo lectura: acomodan sus sesiones el coordinador de ISC y el jefe de Ciencias Básicas.');

        expect(domOf($drawer)->querySelector('[data-testid=group-schedule-save]')->hasAttribute('disabled'))->toBeTrue();

        $drawer->set('rows.0.starts_at', '11:00')->set('rows.0.ends_at', '12:00')->call('save')->assertForbidden();

        expect(editorSessionsOf($this->equations)[0])->toBe('1 10:00-11:00 teoria');
    });

    it('el coordinador acomoda el horario, pero el salón lo ve de solo lectura con quién lo asigna y no lo cambia', function () {
        $room = drawerRoom('LC-110');

        openEquations($this->coordinator)
            ->assertSee('Lo asigna el jefe o el jefe de proyecto docente de Ciencias Básicas')
            ->set('roomId', $room->id)
            ->call('save')
            ->assertForbidden();
        openEquations($this->coordinator)->set('rows.0.room_id', $room->id)->call('save')->assertForbidden();

        expect($this->equations->sessions()->whereNotNull('room_id')->count())->toBe(0);
    });
});

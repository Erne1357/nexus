<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Specialty;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectAlias;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Queries\ReviewOwner;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/*
| 1.166 (#1137), CV22, RE1, RE5 y RE10: la página del plan en la revisión de Planes (`/validacion/catalogos/planes/{plan}`,
| catalog-validation::pages.review-plan), opción A: la retícula con la clave del SII grande, la bandeja «Por colocar» y un
| drawer para corregir la materia. Sin marca por materia (RE10). La ve el jefe de Servicios Escolares; el admin, en lectura
| (CV-S1); el jefe de un departamento académico no entra (CV15).
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->career = Career::factory()->create(['code' => 'ISC', 'name' => 'Ingeniería en Sistemas Computacionales']);
    $this->plan = StudyPlan::factory()->for($this->career)->create([
        'code' => 'ISIC-2010-224', 'name' => 'Plan ISIC 2010', 'semesters_count' => 3, 'total_credits' => 260,
        'valid_from' => '2010-08-25', 'min_load' => 22, 'max_load' => 36, 'is_current' => true,
    ]);
    $this->physics = Subject::factory()->create(['code' => 'SCF-1006', 'name' => 'Física General', 'theory_hours' => 3, 'practice_hours' => 2, 'credits' => 5]);
    $this->calculus = Subject::factory()->create(['code' => 'ACF-0901', 'name' => 'Cálculo Diferencial', 'theory_hours' => 3, 'practice_hours' => 2, 'credits' => 5]);
    $this->physicsPlace = StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $this->physics->id, 'semester' => 2]);
    $this->calculusPlace = StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $this->calculus->id, 'semester' => 1]);
});

function reviewPlanPage(?User $user = null, ?StudyPlan $plan = null)
{
    return Livewire::actingAs($user ?? test()->escolares)->test('catalog-validation::pages.review-plan', ['plan' => ($plan ?? test()->plan)->id]);
}

it('el jefe de Servicios Escolares abre la retícula del plan desde la revisión de Planes', function () {
    $this->actingAs($this->escolares)->get(route('catalog-validation.review.plan', $this->plan))
        ->assertOk()
        ->assertSee($this->career->name)
        ->assertSee($this->plan->code)
        ->assertSee('Planes de estudio')
        ->assertSee('Física General');
});

it('el encabezado dice tipo, obligatorio con sus alumnos activos, vigencia, créditos, semestres, carga, materias y por colocar', function () {
    Student::factory()->count(2)->create(['study_plan_id' => $this->plan->id]);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id]);

    reviewPlanPage()
        ->assertSeeText('Vigente')
        ->assertSeeText('Obligatorio')
        ->assertSeeText('2 alumnos activos')
        ->assertSeeText('2010')
        ->assertSeeText('sin término')
        ->assertSeeText('260 créditos')
        ->assertSeeText('3 semestres')
        ->assertSeeText('carga 22-36')
        ->assertSeeText('2 materias')
        ->assertSeeText('1 por colocar');
});

it('un plan sin alumnos activos es opcional', function () {
    reviewPlanPage()->assertSeeText('Opcional')->assertSeeText('0 alumnos activos');
});

it('meta 8: el mosaico lleva la clave SII del plan grande y la de Nexus chica; sin alias del plan, otro alias; sin alias, la de Nexus', function () {
    $otherPlan = StudyPlan::factory()->create();
    $loose = Subject::factory()->create(['code' => 'AEF-1009', 'name' => 'Circuitos']);
    StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $loose->id, 'semester' => 3]);
    SubjectAlias::query()->create(['subject_id' => $this->physics->id, 'study_plan_id' => $this->plan->id, 'code' => '6EC']);
    SubjectAlias::query()->create(['subject_id' => $this->calculus->id, 'study_plan_id' => $otherPlan->id, 'code' => '1EA']);

    $html = reviewPlanPage()->html();

    // Con alias del plan: 6EC grande y SCF-1006 chica.
    expect($html)->toMatch('/<span[^>]*font-semibold[^>]*>6EC<\/span>(?:\s|<!--.*?-->)*<span[^>]*data-secondary-code>SCF-1006<\/span>/')
        // Alias de otro plan: se usa ese.
        ->and($html)->toMatch('/<span[^>]*font-semibold[^>]*>1EA<\/span>(?:\s|<!--.*?-->)*<span[^>]*data-secondary-code>ACF-0901<\/span>/')
        // Sin alias: la de Nexus sola.
        ->and($html)->toMatch('/<span[^>]*font-semibold[^>]*>AEF-1009<\/span>/')
        ->and($html)->not->toContain('data-secondary-code>AEF-1009');
});

it('RE10: ni los mosaicos ni el encabezado llevan marca o avance por materia', function () {
    reviewPlanPage()
        ->assertDontSee('Avance de revisión')
        ->assertDontSeeHtml('data-testid="mark-subject"')
        ->assertDontSee('Marcar revisada')
        ->assertDontSeeHtml('data-reviewed');
});

it('despliega el tronco común y la primera especialidad activa; las demás se despliegan al tocarlas y con «Desplegar todas»', function () {
    $inactive = Specialty::factory()->create(['study_plan_id' => $this->plan->id, 'code' => '0-ESP', 'name' => 'Antigua', 'is_active' => false]);
    $first = Specialty::factory()->create(['study_plan_id' => $this->plan->id, 'code' => 'A-ESP', 'name' => 'Ciberseguridad aplicada']);
    $second = Specialty::factory()->create(['study_plan_id' => $this->plan->id, 'code' => 'B-ESP', 'name' => 'Redes y seguridad']);
    $third = Specialty::factory()->create(['study_plan_id' => $this->plan->id, 'code' => 'C-ESP', 'name' => 'Datos']);
    foreach ([[$inactive, 'CID-2401', 'Antigua A'], [$first, 'CID-2501', 'Seguridad A'], [$second, 'CID-2601', 'Redes B'], [$third, 'CID-2701', 'Datos C']] as [$specialty, $code, $name]) {
        $subject = Subject::factory()->create(['code' => $code, 'name' => $name]);
        StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $subject->id, 'semester' => 3, 'specialty_id' => $specialty->id]);
    }

    $page = reviewPlanPage()
        ->assertSeeHtml('data-subject="SCF-1006"')
        ->assertSeeHtml('data-subject="CID-2501"')
        ->assertDontSeeHtml('data-subject="CID-2401"')
        ->assertDontSeeHtml('data-subject="CID-2601"')
        ->assertSeeHtml('data-collapsed-band="'.$inactive->id.'"')
        ->assertSeeHtml('data-collapsed-band="'.$second->id.'"');

    $page->call('toggleBand', $second->id)->assertSeeHtml('data-subject="CID-2601"')->assertDontSeeHtml('data-collapsed-band="'.$second->id.'"');
    $page->call('toggleBand', $second->id)->assertDontSeeHtml('data-subject="CID-2601"');
    $page->call('expandAll')->assertSeeHtml('data-subject="CID-2601"')->assertSeeHtml('data-subject="CID-2501"')->assertSeeHtml('data-subject="CID-2401"');
});

it('con dos especialidades activas o menos se abren todas las activas y la inactiva queda plegada', function () {
    $inactive = Specialty::factory()->create(['study_plan_id' => $this->plan->id, 'code' => '0-ESP', 'name' => 'Redes', 'is_active' => false]);
    $first = Specialty::factory()->create(['study_plan_id' => $this->plan->id, 'code' => 'A-ESP', 'name' => 'Ciberseguridad aplicada']);
    $second = Specialty::factory()->create(['study_plan_id' => $this->plan->id, 'code' => 'B-ESP', 'name' => 'Inteligencia artificial']);
    foreach ([[$inactive, 'CID-2401'], [$first, 'CID-2501'], [$second, 'CID-2601']] as [$specialty, $code]) {
        StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => Subject::factory()->create(['code' => $code])->id, 'semester' => 3, 'specialty_id' => $specialty->id]);
    }

    reviewPlanPage()
        ->assertSeeHtml('data-subject="CID-2501"')
        ->assertSeeHtml('data-subject="CID-2601"')
        ->assertDontSeeHtml('data-subject="CID-2401"')
        ->assertSeeHtml('data-collapsed-band="'.$inactive->id.'"');
});

it('sin pendientes la bandeja es una línea («Nada por colocar») y la retícula ocupa todo el ancho; con pendientes vuelve la columna', function () {
    reviewPlanPage()
        ->assertSeeHtml('data-testid="tray-empty"')
        ->assertDontSeeHtml('data-testid="tray-chips"')
        ->assertDontSeeHtml('lg:flex-row lg:items-start');

    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id]);

    reviewPlanPage()
        ->assertSeeHtml('data-testid="tray-chips"')
        ->assertDontSeeHtml('data-testid="tray-empty"')
        ->assertSeeHtml('lg:flex-row lg:items-start');
});

it('la bandeja «Por colocar» lista los pendientes del plan con su clave SII', function () {
    $pending = Subject::factory()->create(['code' => 'DK9-0001', 'name' => 'Probabilidad', 'theory_hours' => 4, 'practice_hours' => 0, 'credits' => 8]);
    SubjectAlias::query()->create(['subject_id' => $pending->id, 'study_plan_id' => $this->plan->id, 'code' => 'DK9']);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $pending->id]);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => StudyPlan::factory()->create()->id, 'subject_id' => Subject::factory()->create(['name' => 'De otro plan'])->id]);

    reviewPlanPage()
        ->assertSeeHtml('data-testid="review-plan-tray"')
        ->assertSeeText('Por colocar')
        ->assertSeeText('Probabilidad')
        ->assertSeeText('DK9')
        ->assertSeeText('DK9-0001')
        ->assertDontSeeText('De otro plan');
});

it('CV22: el drawer dice «También en N planes»', function () {
    $other = StudyPlan::factory()->create();
    StudyPlanSubject::factory()->create(['study_plan_id' => $other->id, 'subject_id' => $this->physics->id, 'semester' => 1]);

    reviewPlanPage()
        ->call('select', $this->physicsPlace->id)
        ->assertSet('showDrawer', true)
        ->assertSet('name', 'Física General')
        ->assertSeeText('También en 1 plan')
        ->assertSeeText('Se revisa una vez y cuenta en todos.');

    reviewPlanPage()->call('select', $this->calculusPlace->id)->assertSeeText('Solo está en este plan.');
});

it('corregir desde el drawer guarda la materia y cierra el panel', function () {
    reviewPlanPage()
        ->call('select', $this->physicsPlace->id)
        ->set('name', 'Física')
        ->set('credits', '4')
        ->call('saveSubject')
        ->assertHasNoErrors()
        ->assertSet('showDrawer', false);

    expect($this->physics->fresh())->name->toBe('Física')->credits->toBe(4);
});

it('CV-S1: el admin la ve sin formulario ni «Marcar plan revisado»', function () {
    $admin = User::factory()->admin()->create();

    reviewPlanPage($admin)
        ->assertOk()
        ->assertDontSeeHtml('data-testid="mark-plan"')
        ->call('select', $this->physicsPlace->id)
        ->assertSeeText('Física General')
        ->assertDontSeeHtml('data-testid="subject-form"')
        ->assertDontSeeHtml('data-testid="save-subject"');

    reviewPlanPage($admin)->call('select', $this->physicsPlace->id)->set('name', 'Hackeada')->call('saveSubject')->assertForbidden();
    expect($this->physics->fresh()->name)->toBe('Física General');
});

it('CV15: el jefe de un departamento académico no entra', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Subject::factory()->create()->department_id])->create();

    $this->actingAs($jefe)->get(route('catalog-validation.review.plan', $this->plan))->assertForbidden();
});

it('coordinador y docente no entran', function () {
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => Campus::query()->first()->id])->create();

    $this->actingAs($user)->get(route('catalog-validation.review.plan', $this->plan))->assertForbidden();
});

it('sin revisión de Planes abierta en el periodo responde 404', function () {
    CatalogReview::query()->where('catalog', Catalog::StudyPlans)->delete();

    $this->actingAs($this->escolares)->get(route('catalog-validation.review.plan', $this->plan))->assertNotFound();
});

it('un plan de una carrera borrada no existe aquí', function () {
    $this->career->delete();

    $this->actingAs($this->escolares)->get(route('catalog-validation.review.plan', $this->plan))->assertNotFound();
});

it('un id que no es un plan responde 404', function () {
    $this->actingAs($this->escolares)->get(route('catalog-validation.review.plan', 'no-es-uuid'))->assertNotFound();
});

it('un invitado va al login', function () {
    $this->get(route('catalog-validation.review.plan', $this->plan))->assertRedirect(route('login'));
});

it('las pestañas llevan a cada catálogo y Planes está seleccionada', function () {
    $this->actingAs($this->escolares)->get(route('catalog-validation.review.plan', $this->plan))
        ->assertSeeHtml('data-testid="review-tabs"')
        ->assertSeeHtml('data-testid="tab-study_plans"')
        ->assertSeeHtml(ReviewOwner::SCHOOL_SERVICES);
});

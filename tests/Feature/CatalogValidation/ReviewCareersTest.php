<?php

use App\Modules\Academic\Enums\CareerLevel;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\CatalogValidation\Queries\CareerReviewRowsQuery;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/*
| 1.164 (#1135): la revisión de Carreras de Servicios Escolares, opción A: tabla enriquecida, filtros, drawer de detalle e
| interruptor «Activa» con aviso (CV20). Las carreras las valida Servicios Escolares (CV15).
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create();
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->admin = User::factory()->admin()->create();
    $this->review = CatalogReview::factory()->general(Catalog::Careers)->create(['term_id' => $this->term->id]);
    $this->plansReview = CatalogReview::factory()->general(Catalog::StudyPlans)->create(['term_id' => $this->term->id]);
    $this->sis = Department::factory()->create(['code' => 'SIS', 'name' => 'Sistemas y Computación']);
    $this->ele = Department::factory()->create(['code' => 'ELE', 'name' => 'Eléctrica-Electrónica']);
    $this->c1 = Campus::factory()->create(['code' => 'C1']);
    $this->c2 = Campus::factory()->create(['code' => 'C2']);

    $this->isic = Career::factory()->create(['code' => 'ISIC', 'name' => 'Ingeniería en Sistemas Computacionales', 'department_id' => $this->sis->id, 'level' => CareerLevel::Licenciatura, 'created_at' => '2026-11-20 10:00:00']);
    $this->mpiin = Career::factory()->create(['code' => 'MPIIN', 'name' => 'Maestría en Ingeniería Industrial', 'department_id' => $this->ele->id, 'level' => CareerLevel::Posgrado]);
    $this->old = Career::factory()->inactive()->create(['code' => 'OLDC', 'name' => 'Carrera antigua', 'department_id' => $this->sis->id, 'level' => CareerLevel::Licenciatura]);

    CareerCampus::factory()->create(['career_id' => $this->isic->id, 'campus_id' => $this->c2->id]);
    CareerCampus::factory()->create(['career_id' => $this->isic->id, 'campus_id' => $this->c1->id]);
    CareerCampus::factory()->inactive()->create(['career_id' => $this->mpiin->id, 'campus_id' => $this->c2->id]);

    $this->current = StudyPlan::factory()->for($this->isic)->create(['code' => 'ISIC-2010-224', 'is_current' => true, 'valid_from' => '2010-08-01']);
    $this->hist = StudyPlan::factory()->for($this->isic)->historical()->create(['code' => 'ISIC-1990-266', 'valid_from' => '1990-08-01']);
    Student::factory()->count(3)->create(['study_plan_id' => $this->current->id]);
});

function careersPage(?User $user = null, array $query = [])
{
    return Livewire::withQueryParams(['department' => 'servicios-escolares', 'catalogo' => 'careers', 'revision' => 'todos', ...$query])
        ->actingAs($user ?? test()->escolares)
        ->test('catalog-validation::pages.review');
}

it('la tabla dice departamento académico, nivel, estado, plan vigente, planes, alumnos activos y campus', function () {
    careersPage()
        ->assertSee('Departamento académico')
        ->assertSee('Plan vigente')
        ->assertSee('Sistemas y Computación')
        ->assertSee('ISIC-2010-224')
        ->assertSee('Sin plan vigente')
        ->assertSeeHtmlInOrder(['data-testid="career-campuses-ISIC"', 'C1', 'C2'])
        ->assertSeeHtml('data-testid="career-students-ISIC"')
        ->assertSeeHtml('data-testid="career-level-MPIIN"')
        ->assertSee('Inactiva');

    $rows = app(CareerReviewRowsQuery::class)->rows(Career::query()->get());

    expect($rows[$this->isic->id])->toMatchArray(['plans' => 2, 'active_students' => 3, 'current_plan' => 'ISIC-2010-224', 'campuses' => ['C1', 'C2']])
        ->and($rows[$this->mpiin->id]['campuses'])->toBe([]);
});

it('filtra por departamento, nivel y estado', function () {
    careersPage()->set('recordDepartment', $this->ele->id)->assertSee('MPIIN')->assertDontSee('ISIC-2010-224');
    careersPage()->set('careerLevel', 'posgrado')->assertSee('MPIIN')->assertDontSee('Ingeniería en Sistemas Computacionales');
    careersPage()->set('careerLevel', 'licenciatura')->assertSee('ISIC')->assertDontSee('MPIIN');
    careersPage()->set('activity', 'inactivas')->assertSee('OLDC')->assertDontSee('MPIIN');
    careersPage()->set('activity', 'activas')->assertDontSee('OLDC')->assertSee('MPIIN');
    careersPage(query: ['nivel' => 'posgrado', 'actividad' => 'activas'])->assertSet('careerLevel', 'posgrado')->assertSet('activity', 'activas');
});

it('el drawer dice «Desde» (inicio de su primer plan) y «Alta en Nexus» y lista sus planes con su tipo, su revisión y sus por colocar', function () {
    CatalogReviewMark::query()->create(['catalog_review_id' => $this->plansReview->id, 'record_id' => $this->current->id, 'reviewed_by' => $this->escolares->id, 'reviewed_at' => now()]);

    careersPage()
        ->call('edit', $this->isic->id)
        ->assertSee('Desde')
        ->assertSee('1 ago. 1990')
        ->assertSee('Alta en Nexus')
        ->assertSee('20 nov. 2026')
        ->assertSee('Alumnos activos')
        ->assertSee('Planes de estudio')
        ->assertSee('ISIC-1990-266')
        ->assertSee('Histórico')
        ->assertSee('Vigente')
        ->assertSee('Sara · ')
        ->assertSeeHtml('data-testid="career-plan-ISIC-2010-224"');
});

it('CV20: «Desactivar» abre el modal con los alumnos activos y la consecuencia; confirmar la desactiva', function () {
    careersPage()
        ->call('askActive', $this->isic->id)
        ->assertSet('showActive', true)
        ->assertSee('¿Desactivar la carrera ISIC?')
        ->assertSee('Tiene 3 alumnos activos. Desactivarla solo cierra el nuevo ingreso')
        ->assertSee('Sus planes no cambian: cada plan se desactiva aparte.')
        ->assertSee('Queda en la bitácora de la carrera y de la revisión.')
        ->call('confirmActive')
        ->assertSet('showActive', false);

    expect($this->isic->fresh()->is_active)->toBeFalse()
        ->and($this->current->fresh()->is_active)->toBeTrue()
        ->and($this->review->fresh()->status)->toBe(ReviewStatus::InReview)
        ->and($this->review->marks()->count())->toBe(0);
});

it('CV20: sin alumnos activos el modal lo dice', function () {
    careersPage()
        ->call('askActive', $this->mpiin->id)
        ->assertSee('No tiene alumnos activos. Desactivarla cierra el nuevo ingreso.');

    careersPage()
        ->call('askActive', $this->old->id)
        ->assertSee('¿Activar la carrera OLDC?')
        ->assertSee('Vuelve a abrirse al nuevo ingreso.')
        ->call('confirmActive');

    expect($this->old->fresh()->is_active)->toBeTrue();
});

it('corrige el nombre y el nivel desde el drawer y queda revisada', function () {
    careersPage()
        ->call('edit', $this->mpiin->id)
        ->set('name', 'Maestría en Ingeniería Industrial y Logística')
        ->set('level', 'licenciatura')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->mpiin->fresh())->name->toBe('Maestría en Ingeniería Industrial y Logística')
        ->and($this->mpiin->fresh()->level)->toBe(CareerLevel::Licenciatura)
        ->and($this->review->marks()->where('record_id', $this->mpiin->id)->exists())->toBeTrue();
});

it('el tablero dice cuántas activas, de licenciatura y de posgrado', function () {
    Livewire::withQueryParams(['department' => 'servicios-escolares'])->actingAs($this->escolares)->test('catalog-validation::pages.review')
        ->assertSeeHtml('data-testid="career-figures"')
        ->assertSeeInOrder(['2', 'activas', '2', 'de licenciatura', '1', 'de posgrado']);
});

it('CV-S1: el admin ve la tabla sin «Desactivar» ni el modal', function () {
    $page = careersPage($this->admin)->assertSee('ISIC-2010-224')->assertDontSee('Desactivar')->assertDontSeeHtml('data-testid="active-modal"');

    $page->call('askActive', $this->isic->id)->assertForbidden();
    expect($this->isic->fresh()->is_active)->toBeTrue();
});

it('CV15: el jefe de un departamento académico no abre la revisión de carreras', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sis->id])->create();

    Livewire::withQueryParams(['department' => 'servicios-escolares', 'catalogo' => 'careers'])->actingAs($jefe)
        ->test('catalog-validation::pages.review')
        ->assertForbidden();
});

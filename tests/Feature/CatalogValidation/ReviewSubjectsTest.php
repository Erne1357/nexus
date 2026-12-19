<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectAlias;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewFlag;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewFlag;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| 1.169 (#1140): la pestaña Materias de la revisión de Servicios Escolares: solo las materias sin lugar en ningún plan
| (CV21, RE1), con su clave del SII como principal (meta 8), «Por colocar en <plan>» con «Colocar» y los filtros de lugar.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create();
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->admin = User::factory()->admin()->create();
    $this->review = CatalogReview::factory()->general(Catalog::Subjects)->create(['term_id' => $this->term->id]);
    $this->sis = Department::factory()->create(['code' => 'SIS', 'name' => 'Sistemas y Computación']);
    $this->ele = Department::factory()->create(['code' => 'ELE', 'name' => 'Eléctrica']);
    $career = Career::factory()->create();
    $this->plan = StudyPlan::factory()->for($career)->create(['code' => 'ISIC-2010-224']);
    $this->optional = StudyPlan::factory()->for($career)->create(['code' => 'IELE-2010-209']);
    Student::factory()->create(['study_plan_id' => $this->plan->id]);

    $this->waiting = Subject::factory()->create(['code' => 'ISC-1001', 'name' => 'Cálculo diferencial', 'department_id' => $this->sis->id, 'theory_hours' => 4, 'practice_hours' => 2, 'credits' => 6]);
    $this->pending = StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $this->waiting->id, 'suggested_semester' => 3]);
    $this->loose = Subject::factory()->create(['code' => 'ELE-2002', 'name' => 'Instalación eléctrica', 'department_id' => $this->ele->id]);
    SubjectAlias::query()->create(['subject_id' => $this->waiting->id, 'study_plan_id' => $this->plan->id, 'code' => 'SCC1001', 'source' => 'sii']);
});

function subjectsPage(?User $user = null, array $query = [])
{
    return Livewire::withQueryParams(['department' => 'servicios-escolares', 'catalogo' => 'subjects', ...$query])
        ->actingAs($user ?? test()->escolares)
        ->test('catalog-validation::pages.review');
}

it('la pestaña dice clave SII, materia, HT-HP-CR, departamento y «Por colocar en <plan> · semestre sugerido N»', function () {
    subjectsPage(query: ['revision' => 'todas'])
        ->assertSeeInOrder(['Clave SII', 'Materia', 'HT-HP-CR', 'Departamento'])
        ->assertSee('Cálculo diferencial')->assertSee('4-2-6')->assertSee('Sistemas y Computación')
        ->assertSeeInOrder(['Por colocar', 'en', 'ISIC-2010-224', 'semestre sugerido', '3'])
        ->assertSee('Suelta')
        ->assertSeeHtml('data-testid="subject-place-ISC-1001"');
});

it('D19: «Con observación» de Materias cuenta y lista las materias sin lugar con observación abierta, exigidas o no', function () {
    CatalogReviewFlag::factory()->on($this->loose)->create(['review_id' => $this->review->id, 'flag' => ReviewFlag::MissingData]);
    CatalogReviewFlag::factory()->on($this->waiting)->resolved()->create(['review_id' => $this->review->id]);

    subjectsPage(query: ['revision' => 'por-revisar'])
        ->assertSeeHtmlInOrder(['data-testid="segment-con-observacion"', '1', 'data-testid="segment-todas"'])
        ->set('segment', 'con-observacion')->assertSet('segment', 'con-observacion')
        ->assertSee('ELE-2002')->assertDontSee('ISC-1001');
});

it('Colocar enlaza a la página del plan con el pendiente a la vista cuando la ruta existe', function () {
    $page = subjectsPage(query: ['revision' => 'todas']);

    if (Route::has('catalog-validation.review.plan')) {
        $page->assertSeeHtml('?colocar='.$this->pending->id)->assertSeeHtml('data-testid="place-ISC-1001"');
    } else {
        $page->assertDontSeeHtml('data-testid="place-ISC-1001"'); // 1.170 quita la guarda de planPageUrl
    }
});

it('meta 8: la clave principal es el alias del SII de la materia y la de Nexus va chica', function () {
    subjectsPage(query: ['revision' => 'todas'])
        ->assertSeeHtmlInOrder(['data-testid="subject-code-ISC-1001"', 'SCC1001', 'Nexus ISC-1001'])
        ->assertSeeHtmlInOrder(['data-testid="subject-code-ELE-2002"', 'ELE-2002']);
});

it('busca también por clave del SII', function () {
    subjectsPage(query: ['revision' => 'todas'])->set('search', 'SCC1001')->assertSee('Cálculo diferencial')->assertDontSee('Instalación eléctrica');
});

it('filtra Por colocar, Sueltas y Todas, y por plan y departamento', function () {
    subjectsPage(query: ['revision' => 'por-colocar'])->assertSee('Cálculo diferencial')->assertDontSee('Instalación eléctrica');
    subjectsPage(query: ['revision' => 'sueltas'])->assertSee('Instalación eléctrica')->assertDontSee('Cálculo diferencial');
    subjectsPage(query: ['revision' => 'todas'])->assertSee('Cálculo diferencial')->assertSee('Instalación eléctrica');
    subjectsPage(query: ['revision' => 'todas', 'plan' => $this->plan->id])->assertSee('Cálculo diferencial')->assertDontSee('Instalación eléctrica');
    subjectsPage(query: ['revision' => 'todas'])->set('recordDepartment', $this->ele->id)->assertSee('Instalación eléctrica')->assertDontSee('Cálculo diferencial');
});

it('la tarjeta del tablero dice por colocar y sueltas', function () {
    Livewire::withQueryParams(['department' => 'servicios-escolares'])->actingAs($this->escolares)->test('catalog-validation::pages.review')
        ->assertSeeHtml('data-testid="subject-figures"')
        ->assertSeeInOrder(['por colocar', 'sueltas']);
});

it('la lista no crece en consultas con más materias', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        subjectsPage(query: ['revision' => 'todas']);
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };
    $make = fn (int $n) => Subject::factory()->count($n)->create(['department_id' => $this->sis->id])
        ->each(fn (Subject $subject) => StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->optional->id, 'subject_id' => $subject->id]));

    $make(3);
    $count(); // calienta cachés de proceso
    $small = $count();
    $make(35);

    expect($count())->toBe($small);
});

it('CV-S1: el admin la ve en lectura', function () {
    subjectsPage($this->admin, ['revision' => 'todas'])->assertSee('Cálculo diferencial')->assertDontSeeHtml('data-testid="select-page"');
});

it('CV15: el jefe de un departamento académico no la abre', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sis->id])->create();

    subjectsPage($jefe)->assertForbidden();
});

it('el drawer dice la clave del SII y «Nexus <clave>»', function () {
    subjectsPage(query: ['revision' => 'todas'])->call('edit', $this->waiting->id)
        ->assertSeeHtml('data-testid="drawer-subject-code"')->assertSeeInOrder(['SCC1001', 'Nexus ISC-1001']);
});

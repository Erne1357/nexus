<?php

use App\Modules\Academic\Contracts\ActiveStudyPlans;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewFlag;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewFlag;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\CatalogValidation\Queries\CatalogRecordsQuery;
use App\Modules\CatalogValidation\Queries\PlanReviewRowsQuery;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Query\Builder;
use Livewire\Livewire;

/*
| 1.165 (#1136): la revisión de Planes de Servicios Escolares: lista por carrera con lo obligatorio primero (CV21, RE2),
| filtros, por colocar (RE5) e interruptor «Activo» con aviso (CV20, RE13). Los planes los valida Servicios Escolares (CV15).
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create();
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->admin = User::factory()->admin()->create();
    $this->review = CatalogReview::factory()->general(Catalog::StudyPlans)->create(['term_id' => $this->term->id]);
    CatalogReview::factory()->general(Catalog::Careers)->create(['term_id' => $this->term->id]);
    $this->sis = Department::factory()->create(['code' => 'SIS']);

    $this->isic = Career::factory()->create(['code' => 'ISIC', 'name' => 'Ingeniería en Sistemas Computacionales', 'department_id' => $this->sis->id]);
    $this->iele = Career::factory()->create(['code' => 'IELE', 'name' => 'Ingeniería Eléctrica', 'department_id' => $this->sis->id]);

    $this->current = StudyPlan::factory()->for($this->isic)->create(['code' => 'ISIC-2010-224', 'name' => 'ISIC 2010', 'is_current' => true, 'valid_from' => '2010-08-02', 'total_credits' => 260, 'semesters_count' => 9, 'min_load' => 20, 'max_load' => 36]);
    $this->history = StudyPlan::factory()->for($this->isic)->historical()->create(['code' => 'ISIC-1993-224', 'valid_from' => '1993-08-01', 'valid_until' => '2009-06-30']);
    $this->ieleCurrent = StudyPlan::factory()->for($this->iele)->create(['code' => 'IELE-2010-209', 'is_current' => true]);
    Student::factory()->count(3)->create(['study_plan_id' => $this->current->id]);
    Student::factory()->create(['study_plan_id' => $this->ieleCurrent->id]);
});

function plansPage(?User $user = null, array $query = [])
{
    return Livewire::withQueryParams(['department' => 'servicios-escolares', 'catalogo' => 'study_plans', ...$query])
        ->actingAs($user ?? test()->escolares)
        ->test('catalog-validation::pages.review');
}

it('lista los planes por nombre de carrera con los obligatorios primero (RE2)', function () {
    // Sin filtros ('Todos'): ISIC va antes que IELE por «Ingeniería Eléctrica» < «Ingeniería en Sistemas…»? No: el orden es por nombre.
    $page = app(PlanReviewRowsQuery::class)->page($this->review, '', 'todos', '', '', '', 50);

    expect($page->pluck('code')->all())->toBe(['IELE-2010-209', 'ISIC-2010-224', 'ISIC-1993-224']);

    plansPage(query: ['revision' => 'todos'])->assertSeeInOrder(['Ingeniería Eléctrica', 'IELE-2010-209', 'Ingeniería en Sistemas Computacionales', 'ISIC-2010-224', 'ISIC-1993-224']);
});

it('cada plan dice clave, tipo, obligatorio u opcional con sus alumnos activos, inicio–término, créditos, semestres, carga, materias, por colocar y su revisión', function () {
    StudyPlanSubjectPending::factory()->count(2)->create(['study_plan_id' => $this->current->id]);
    CatalogReviewMark::factory()->for($this->review, 'review')->create(['record_id' => $this->ieleCurrent->id, 'reviewed_by' => $this->escolares->id]);

    plansPage(query: ['revision' => 'todos'])
        ->assertSeeHtml('data-testid="plan-required-ISIC-2010-224"')
        ->assertSeeInOrder(['ISIC-2010-224', 'Vigente', 'Obligatorio', '3 alumnos', '2 ago. 2010', 'sin término'])
        ->assertSeeHtmlInOrder(['data-testid="plan-pending-ISIC-2010-224"', '2'])
        ->assertSee('260')->assertSee('20–36')
        ->assertSee('ISIC-1993-224')->assertSee('Histórico')->assertSee('Opcional')->assertSee('0 alumnos')
        ->assertSee('1 ago. 1993')->assertSee('30 jun. 2009')
        ->assertSee('Sara · ')->assertSee('Por revisar')
        ->assertDontSee('Avance de revisión'); // RE10: sin marca por materia

    $row = app(PlanReviewRowsQuery::class)->rows(collect([$this->current, $this->history]));

    expect($row[$this->current->id])->toMatchArray(['required' => true, 'active_students' => 3, 'pending' => 2, 'subjects' => 0])
        ->and($row[$this->history->id])->toMatchArray(['required' => false, 'active_students' => 0]);
});

it('filtra por carrera, tipo y estado y busca por clave o carrera', function () {
    plansPage(query: ['revision' => 'todos'])
        ->set('planCareer', $this->iele->id)->assertSee('IELE-2010-209')->assertDontSee('ISIC-2010-224')
        ->set('planCareer', '')->set('planStanding', 'historico')->assertSee('ISIC-1993-224')->assertDontSee('IELE-2010-209')
        ->set('planStanding', 'vigente')->assertSee('IELE-2010-209')->assertDontSee('ISIC-1993-224')
        ->set('planStanding', '')->set('planState', 'revisados')->assertDontSee('IELE-2010-209')
        ->set('planState', 'por-revisar')->assertSee('IELE-2010-209')->assertSee('ISIC-2010-224')->assertDontSee('ISIC-1993-224') // exigidos sin marca: el opcional no
        ->set('planState', '')->set('search', 'Eléctrica')->assertSee('IELE-2010-209')->assertDontSee('ISIC-2010-224')
        ->set('search', '1993')->assertSee('ISIC-1993-224')->assertDontSee('IELE-2010-209');

    StudyPlan::factory()->for($this->isic)->inactive()->create(['code' => 'ISIC-OLD']);

    plansPage(query: ['revision' => 'todos', 'plan-estado' => 'inactivos', 'carrera' => $this->isic->id, 'tipo' => 'historico'])
        ->assertSet('planState', 'inactivos')->assertSet('planCareer', $this->isic->id)->assertSet('planStanding', 'historico')
        ->assertDontSee('ISIC-OLD')->set('planStanding', '')->assertSee('ISIC-OLD')->assertDontSee('ISIC-2010-224');
});

it('«Revisar retícula» enlaza a la página del plan (CV22)', function () {
    $url = route('catalog-validation.review.plan', ['plan' => $this->current->id]);

    plansPage(query: ['revision' => 'todos'])
        ->assertSeeHtml('data-testid="plan-grid-ISIC-2010-224"')
        ->assertSeeHtml('href="'.$url.'"')
        ->assertSee('Revisar retícula');
});

it('Obligatorios es la entrada; Opcionales y Todos cambian la lista', function () {
    plansPage()
        ->assertSet('segment', 'obligatorios')
        ->assertSee('ISIC-2010-224')->assertSee('IELE-2010-209')->assertDontSee('ISIC-1993-224')
        ->assertSeeHtmlInOrder(['data-testid="segment-obligatorios"', '2', 'data-testid="segment-opcionales"', '1', 'data-testid="segment-todos"', '3'])
        ->set('segment', 'opcionales')->assertSee('ISIC-1993-224')->assertDontSee('ISIC-2010-224')
        ->set('segment', 'todos')->assertSee('ISIC-1993-224')->assertSee('ISIC-2010-224')
        ->set('segment', 'nada')->assertSet('segment', 'obligatorios');

    plansPage(query: ['revision' => 'por-revisar'])->assertSet('segment', 'obligatorios');
});

it('CV20 (RE12): «Desactivar» de un plan obligatorio avisa sus alumnos activos y sigue exigido', function () {
    $page = plansPage()
        ->call('askActive', $this->ieleCurrent->id)
        ->assertSet('showActive', true)
        ->assertSee('¿Desactivar el plan IELE-2010-209?')
        ->assertSee('Tiene 1 alumnos activos. Desactivarlo solo cierra el nuevo ingreso: sus alumnos siguen con él, y sus materias se siguen ofertando, programando y proyectando para ellos.')
        ->assertDontSee('Deja de exigirse')
        ->assertSee('Queda en la bitácora del plan y de la revisión.');

    $page->call('confirmActive')->assertSet('showActive', false);

    expect($this->ieleCurrent->fresh()->is_active)->toBeFalse()
        ->and($this->review->fresh()->status->value)->toBe('in_review')
        ->and(app(CatalogContentsQuery::class)->progress($this->review))->toBe(['reviewed' => 0, 'total' => 2]);
});

it('RE12: un plan obligatorio desactivado se puede elegir y marcar en la lista', function () {
    $this->ieleCurrent->update(['is_active' => false]);

    $page = plansPage()
        ->assertSeeHtml('data-testid="select-IELE-2010-209"')
        ->assertSeeHtml('data-testid="mark-IELE-2010-209"');

    expect(app(CatalogRecordsQuery::class)->pendingIds($this->review))->toContain($this->ieleCurrent->id);

    $page->call('markSelected', [$this->ieleCurrent->id])->assertHasNoErrors();

    expect($this->review->marks()->where('record_id', $this->ieleCurrent->id)->exists())->toBeTrue();
});

it('I3: «N planes» del grupo cuenta los de la carrera, no los de la página', function () {
    foreach (range(1, 3) as $n) {
        $plan = StudyPlan::factory()->for($this->iele)->create(['code' => "IELE-X{$n}"]);
        Student::factory()->create(['study_plan_id' => $plan->id]);
    }

    // IELE tiene 4 planes obligatorios: el grupo sale de la consulta, no de la porción de la página (que se parte en 50).
    $counts = app(PlanReviewRowsQuery::class)->groupSizes($this->review, [$this->iele->id, $this->isic->id], 'obligatorios');

    expect($counts)->toMatchArray([$this->iele->id => 4, $this->isic->id => 1])->toHaveCount(2);
    plansPage()->assertSee('4 planes');
});

it('I2: «Elegir los N por revisar» respeta carrera, tipo, estado, pestaña y búsqueda de la lista', function () {
    $opt = StudyPlan::factory()->for($this->iele)->create(['code' => 'IELE-OPT']);
    $records = app(CatalogRecordsQuery::class);
    $rows = app(PlanReviewRowsQuery::class);

    // Exigidos sin marca: ISIC-2010-224 y IELE-2010-209.
    expect($rows->pendingIds($this->review, '', 'obligatorios', '', '', ''))->toEqualCanonicalizing([$this->current->id, $this->ieleCurrent->id])
        ->and($rows->pendingIds($this->review, '', 'obligatorios', $this->iele->id, '', ''))->toBe([$this->ieleCurrent->id])
        ->and($rows->pendingIds($this->review, 'ISIC', 'obligatorios', '', '', ''))->toBe([$this->current->id])
        ->and($rows->pendingIds($this->review, '', 'obligatorios', '', 'historico', ''))->toBe([])
        ->and($rows->pendingIds($this->review, '', 'opcionales', '', '', ''))->toBe([]) // los opcionales no son «por revisar»
        ->and($rows->pendingIds($this->review, '', 'obligatorios', '', '', 'revisados'))->toBe([]);

    // En pantalla: con el filtro de carrera, el elegir-todos lleva solo esa.
    $page = plansPage()->set('planCareer', $this->iele->id);
    expect($page->html())->toContain(e(json_encode([$this->ieleCurrent->id])));
});

it('CV20: el plan vigente se desactiva con su aviso y sigue siendo el vigente', function () {
    plansPage()
        ->call('askActive', $this->current->id)
        ->assertSee('Es el plan vigente de Ingeniería en Sistemas Computacionales: mientras no haya otro vigente, la carrera no tiene plan para alumnos nuevos.')
        ->call('confirmActive');

    expect($this->current->fresh())->is_active->toBeFalse()->is_current->toBeTrue();

    // Un plan que no es el vigente no lleva ese aviso.
    plansPage(query: ['revision' => 'todos'])->call('askActive', $this->history->id)->assertDontSee('Es el plan vigente');
});

it('CV20: activar un plan inactivo lo reabre al nuevo ingreso', function () {
    $off = StudyPlan::factory()->for($this->isic)->inactive()->create(['code' => 'ISIC-OFF']);

    plansPage(query: ['revision' => 'todos'])->call('askActive', $off->id)->assertSee('¿Activar el plan ISIC-OFF?')->assertSee('Vuelve a abrirse al nuevo ingreso.')->call('confirmActive');

    expect($off->fresh()->is_active)->toBeTrue();
});

it('confirmActive cumple lo que pidió el modal y no lo invierte si otra sesión ya lo cambió', function () {
    $page = plansPage()->call('askActive', $this->ieleCurrent->id); // pide desactivar

    $this->ieleCurrent->update(['is_active' => false]); // otra sesión ya lo desactivó

    $page->call('confirmActive');

    expect($this->ieleCurrent->fresh()->is_active)->toBeFalse()
        ->and(lastToastOf($page)['title'])->toContain('Sin cambios');
});

it('el drawer corrige término y carga mínima y máxima', function () {
    plansPage()
        ->call('edit', $this->current->id)
        ->assertSet('valid_until', '')
        ->assertSet('min_load', '20')
        ->set('valid_until', '2030-12-31')->set('min_load', '18')->set('max_load', '40')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->current->fresh())->valid_until->toDateString()->toBe('2030-12-31')->min_load->toBe(18)->max_load->toBe(40)
        ->and($this->review->marks()->where('record_id', $this->current->id)->exists())->toBeTrue();

    plansPage()->call('edit', $this->current->id)->set('min_load', '50')->set('max_load', '40')->call('save')->assertHasErrors(['max_load']);
});

it('RE5: guardar un plan con materias por colocar dice que queda por revisar y no lo marca', function () {
    StudyPlanSubjectPending::factory()->count(3)->create(['study_plan_id' => $this->current->id]);

    $page = plansPage()->call('edit', $this->current->id)->set('name', 'ISIC 2010 corregido')->call('save');

    expect(lastToastOf($page)['title'])->toBe('Plan actualizado; queda por revisar: tiene 3 materias por colocar.')
        ->and($this->review->marks()->where('record_id', $this->current->id)->exists())->toBeFalse();
});

it('RE5: guardar sin cambios un plan con materias por colocar no dice «Plan actualizado»', function () {
    StudyPlanSubjectPending::factory()->count(2)->create(['study_plan_id' => $this->current->id]);

    $page = plansPage()->call('edit', $this->current->id)->call('save');

    expect(lastToastOf($page)['title'])->toBe('Queda por revisar: tiene 2 materias por colocar.')
        ->and($this->review->marks()->where('record_id', $this->current->id)->exists())->toBeFalse();
});

it('CV15: el filtro «Departamento» de Planes deja los planes de las carreras de ese departamento, también en «Elegir los N» y en los grupos', function () {
    $mat = Department::factory()->create(['code' => 'MAT']);
    $this->iele->update(['department_id' => $mat->id]);
    $rows = app(PlanReviewRowsQuery::class);

    expect($rows->page($this->review, '', 'todos', '', '', '', 50, $mat->id)->pluck('code')->all())->toBe(['IELE-2010-209'])
        ->and($rows->pendingIds($this->review, '', 'obligatorios', '', '', '', departmentId: $mat->id))->toBe([$this->ieleCurrent->id])
        ->and($rows->pendingIds($this->review, '', 'obligatorios', '', '', '', departmentId: $this->sis->id))->toBe([$this->current->id])
        ->and($rows->groupSizes($this->review, [$this->isic->id, $this->iele->id], 'todos', departmentId: $mat->id))->toBe([$this->iele->id => 1])
        ->and($rows->page($this->review, '', 'todos', '', '', '', 50, 'no-es-uuid')->total())->toBe(0)
        ->and($rows->page($this->review, '', 'todos', '', '', '', 50, onlyIds: [$this->history->id])->pluck('code')->all())->toBe(['ISIC-1993-224']);

    plansPage(query: ['revision' => 'todos'])
        ->set('recordDepartment', $mat->id)->assertSee('IELE-2010-209')->assertDontSee('ISIC-2010-224')
        ->set('recordDepartment', $this->sis->id)->assertSee('ISIC-2010-224')->assertDontSee('IELE-2010-209');
});

it('D19 (CV14): «Con observación» de Planes cuenta y lista los planes con observación abierta, obligatorios o no', function () {
    CatalogReviewFlag::factory()->on($this->history)->create(['review_id' => $this->review->id, 'flag' => ReviewFlag::MissingData]);
    CatalogReviewFlag::factory()->on($this->current)->resolved()->create(['review_id' => $this->review->id]);

    plansPage()
        ->assertSeeHtmlInOrder(['data-testid="segment-con-observacion"', '1', 'data-testid="segment-todos"'])
        ->set('segment', 'con-observacion')->assertSet('segment', 'con-observacion')
        ->assertSee('ISIC-1993-224')->assertDontSee('ISIC-2010-224')->assertDontSee('IELE-2010-209');
});

it('RE5: «Marcar revisado» de un plan con materias por colocar va deshabilitado con su motivo', function () {
    StudyPlanSubjectPending::factory()->count(2)->create(['study_plan_id' => $this->current->id]);

    plansPage()
        ->assertSeeHtml('data-testid="mark-ISIC-2010-224"')
        ->assertSee('Tiene 2 por colocar')
        ->assertSeeHtml('data-testid="mark-IELE-2010-209"')
        ->assertDontSeeHtml('data-testid="select-ISIC-2010-224"')
        ->assertSeeHtml('data-testid="select-IELE-2010-209"');
});

it('RE5: la selección y el lote dejan fuera los planes con materias por colocar y lo dicen', function () {
    StudyPlanSubjectPending::factory()->count(2)->create(['study_plan_id' => $this->current->id]);

    $page = plansPage();

    expect(app(CatalogRecordsQuery::class)->pendingIds($this->review))->toBe([$this->ieleCurrent->id]);

    $page->call('markSelected', [$this->current->id, $this->ieleCurrent->id])->assertHasNoErrors();

    expect($this->review->marks()->pluck('record_id')->all())->toBe([$this->ieleCurrent->id])
        ->and($page->effects['xjs'] ?? [])->not->toBeEmpty();

    $toasts = collect($page->effects['xjs'])->pluck('expression')->filter(fn ($e) => str_starts_with($e, 'toast('))->implode(' ');

    expect($toasts)->toContain('1 plan no se marc\u00f3: tiene materias por colocar.');

    // Todos con pendientes: no hay nada que marcar y no falla.
    $page->call('markSelected', [$this->current->id])->assertHasNoErrors();
    expect($this->review->marks()->count())->toBe(1);
});

it('la tarjeta del tablero dice los planes obligatorios revisados y los opcionales', function () {
    CatalogReviewMark::factory()->for($this->review, 'review')->create(['record_id' => $this->ieleCurrent->id, 'reviewed_by' => $this->escolares->id]);

    Livewire::withQueryParams(['department' => 'servicios-escolares'])->actingAs($this->escolares)->test('catalog-validation::pages.review')
        ->assertSeeHtml('data-testid="plan-figures"')
        ->assertSeeInOrder(['1 de 2', 'revisados'])
        ->assertSeeHtmlInOrder(['data-testid="plan-figures"', '2', 'obligatorios', '1', 'opcionales']);
});

it('CV-S1: el admin lo ve en lectura', function () {
    $page = plansPage($this->admin)->assertSee('ISIC-2010-224')->assertDontSeeHtml('data-testid="active-modal"')->assertDontSee('Desactivar');

    $page->call('askActive', $this->current->id)->assertForbidden();
    expect($this->current->fresh()->is_active)->toBeTrue();
});

it('CV15: el jefe de un departamento académico no la abre', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sis->id])->create();

    plansPage($jefe)->assertForbidden();
});

it('hallazgo 1.164: abrir con ?actividad=inactivas deja «Todos» y no una lista vacía', function () {
    Livewire::withQueryParams(['department' => 'servicios-escolares', 'catalogo' => 'careers', 'actividad' => 'inactivas'])
        ->actingAs($this->escolares)->test('catalog-validation::pages.review')
        ->assertSet('segment', 'todos');
});

it('hallazgo 1.164: los alumnos activos se cuentan pocas veces por pintada', function () {
    $counter = new class implements ActiveStudyPlans
    {
        public int $calls = 0;

        public function ids(): array
        {
            return array_keys($this->counts());
        }

        public function counts(): array
        {
            $this->calls++;

            return Student::query()->selectRaw('study_plan_id, count(*) as total')->groupBy('study_plan_id')->pluck('total', 'study_plan_id')->map(fn ($t): int => (int) $t)->all();
        }

        public function planIdsQuery(): ?Builder
        {
            return null;
        }
    };
    app()->instance(ActiveStudyPlans::class, $counter);

    Livewire::withQueryParams(['department' => 'servicios-escolares', 'catalogo' => 'careers', 'revision' => 'todos'])
        ->actingAs($this->escolares)->test('catalog-validation::pages.review');

    // Una por la tabla de carreras y otra por el avance de la revisión de planes: no una por cada llamada.
    expect($counter->calls)->toBeLessThanOrEqual(2);
});

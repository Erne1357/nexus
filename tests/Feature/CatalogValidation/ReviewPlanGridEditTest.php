<?php

use App\Modules\Academic\Enums\PrerequisiteKind;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Specialty;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectPrerequisite;
use App\Modules\Academic\Queries\PlanGridEditorQuery;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| 1.167 (#1138), CV23, RE3, RE6, RE8, RE11 y #278: la edición de la retícula desde la página del plan en la revisión de
| Planes, que hace el jefe de Servicios Escolares sin pedir `academic.study_plan.edit_grid`: arrastrar entre semestres y
| alturas, «Altura» en el panel, agregar y quitar materias, seriación y activar o desactivar especialidades.
|
| El plan de las pruebas (cada semestre con las materias fijas, para que las posiciones sean deterministas):
| semestre 1: M1, M2 (tronco); semestre 3: C1, C2 (tronco), A1 (especialidad AAA) y B1 (especialidad BBB).
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->plansReview = CatalogReview::query()->where('term_id', $this->term->id)->whereNull('department_id')->where('catalog', Catalog::StudyPlans)->sole();
    $this->plan = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'ISIC-2010-224', 'semesters_count' => 4]);
    $this->specialtyA = Specialty::factory()->for($this->plan)->create(['code' => 'ISIC-AAA', 'name' => 'Especialidad A']);
    $this->specialtyB = Specialty::factory()->for($this->plan)->create(['code' => 'ISIC-BBB', 'name' => 'Especialidad B']);
    $subject = fn (string $code, array $attributes = []): Subject => Subject::factory()->create(['code' => $code, 'name' => "Materia {$code}", ...$attributes]);
    $this->subjects = [];

    foreach ([['M1', 1, null], ['M2', 1, null], ['C1', 3, null], ['C2', 3, null], ['A1', 3, 'A'], ['B1', 3, 'B']] as [$code, $semester, $specialty]) {
        $this->subjects[$code] = $subject($code);
        $this->rows[$code] = placeInPlan($this->plan, $this->subjects[$code], $semester, $specialty === null ? null : ($specialty === 'A' ? $this->specialtyA : $this->specialtyB));
        $this->rows[$code]->update(['position' => $semester === 1 ? (int) substr($code, 1) : ($code === 'C1' ? 1 : ($code === 'C2' ? 2 : 1))]);
    }
});

/** Las claves de un semestre como las pinta el editor. */
function gridOrder(int $semester): array
{
    return array_map(fn (string $code): string => substr($code, 0, 2), array_column(app(PlanGridEditorQuery::class)->forPlan(test()->plan)['semesters'][$semester], 'code'));
}

function gridPage(?User $user = null)
{
    return Livewire::actingAs($user ?? test()->escolares)->test('catalog-validation::pages.review-plan', ['plan' => test()->plan->id]);
}

it('CV23: mueve una materia a otro semestre y altura arrastrando (y conserva la marca del plan, RE11)', function () {
    app(MarkRecordsReviewed::class)->handle($this->plansReview, [$this->plan->id], $this->escolares);

    gridPage()->call('moveTile', $this->rows['M1']->id, 1, '3');

    expect($this->rows['M1']->fresh()->only(['semester', 'position']))->toBe(['semester' => 3, 'position' => 2])
        ->and(gridOrder(3))->toBe(['C1', 'M1', 'C2', 'A1', 'B1'])
        ->and(gridOrder(1))->toBe(['M2'])
        ->and($this->plansReview->fresh()->status)->toBe(ReviewStatus::InReview)
        ->and($this->plansReview->marks()->where('record_id', $this->plan->id)->exists())->toBeTrue();
});

it('CV23: la reordena dentro de su semestre arrastrando', function () {
    gridPage()->call('moveTile', $this->rows['M1']->id, 1);

    expect(gridOrder(1))->toBe(['M2', 'M1']);
});

it('CV23: la reordena dentro de su semestre con «Altura» en el panel (teclado, #278)', function () {
    gridPage()->call('select', $this->rows['M1']->id)
        ->assertSet('height', '1')
        ->set('height', '2')
        ->call('savePlace', $this->rows['M1']->id)
        ->assertHasNoErrors()
        ->assertSet('height', '2');

    expect(gridOrder(1))->toBe(['M2', 'M1']);
});

it('CV23: cambiar de semestre desde el panel sin tocar la altura la deja al final del semestre', function () {
    gridPage()->call('select', $this->rows['M1']->id)->set('semester', '3')->call('savePlace', $this->rows['M1']->id)->assertHasNoErrors();

    expect(gridOrder(3))->toBe(['C1', 'C2', 'M1', 'A1', 'B1']);
});

it('arrastrar con especialidades plegadas deja la materia en la altura que se soltó', function () {
    // A plegada, B abierta: lo que se ve en el semestre 3 es C1, C2, B1 (sin A1).
    $page = gridPage()->call('toggleBand', $this->specialtyB->id);
    $page->call('toggleBand', $this->specialtyA->id);
    $yRow = placeInPlan($this->plan, Subject::factory()->create(['code' => 'Y1', 'name' => 'Materia Y1']), 1, $this->specialtyB);
    $yRow->update(['position' => 3]);

    $page->call('moveTile', $yRow->id, 2, '3');

    expect(gridOrder(3))->toBe(['C1', 'C2', 'A1', 'Y1', 'B1'])
        ->and($yRow->fresh()->specialty_id)->toBe($this->specialtyB->id);
});

it('#278: soltarla en otra sección avisa y no la cambia de sección', function () {
    $page = gridPage()->call('moveTile', $this->rows['A1']->id, 0);

    expect(lastToastOf($page))->type->toBe('info')->title->toBe('Se queda en su sección')
        ->and($this->rows['A1']->fresh()->specialty_id)->toBe($this->specialtyA->id)
        ->and(gridOrder(3))->toBe(['C1', 'C2', 'A1', 'B1']);
});

it('el destino ya se pinta con lo que hay en la base: una materia quitada por otra sesión no estorba', function () {
    $page = gridPage();
    $this->rows['M2']->delete();

    $page->call('moveTile', $this->rows['M1']->id, 0, '3');

    expect($this->rows['M1']->fresh()->semester)->toBe(3);
});

it('si la retícula cambió mientras se movía avisa «La retícula cambió» y no escribe', function () {
    $page = gridPage();
    $deleted = false;
    // Otra sesión quita M2 después de que MovePlacement leyó el semestre y antes de que ReorderPlacements bloquee el plan.
    DB::listen(function ($query) use (&$deleted): void {
        if (! $deleted && str_contains($query->sql, 'from "study_plans"') && str_contains($query->sql, 'for share')) {
            $deleted = true;
            DB::table('study_plan_subjects')->where('id', test()->rows['M2']->id)->update(['deleted_at' => now()]);
        }
    });

    $page->call('moveTile', $this->rows['M2']->id, 0)->assertHasNoErrors();

    expect($deleted)->toBeTrue()
        ->and(lastToastOf($page))->type->toBe('info')->title->toBe('La retícula cambió')
        ->and($this->rows['M1']->fresh()->position)->toBe(1)
        ->and(Activity::query()->where('description', 'like', 'Reordenó%')->count())->toBe(0);
});

it('una fila de otro plan no existe', function () {
    $foreign = placeInPlan(StudyPlan::factory()->create(), Subject::factory()->create());

    gridPage()->call('moveTile', $foreign->id, 0)->assertNotFound();
});

it('moveTile con un semestre fuera del plan se rechaza', function () {
    gridPage()->call('moveTile', $this->rows['M1']->id, 0, '9');

    expect($this->rows['M1']->fresh()->semester)->toBe(1);
});

it('CV23: agrega una materia del catálogo y quita otra con su seriación', function () {
    $new = Subject::factory()->create(['code' => 'NEW-1', 'name' => 'Materia Nueva']);
    seriate($this->plan, $this->subjects['C1'], $this->subjects['M1']);

    $page = gridPage()
        ->call('openAdd', 3)
        ->assertSet('showAdd', true)
        ->set('addSearch', 'NEW-1')
        ->call('pick', $new->id)
        ->call('place')
        ->assertHasNoErrors()
        ->assertSet('showAdd', false);

    expect(StudyPlanSubject::query()->where('study_plan_id', $this->plan->id)->where('subject_id', $new->id)->sole()->semester)->toBe(3)
        ->and(gridOrder(3))->toBe(['C1', 'C2', 'NE', 'A1', 'B1']);

    $page->call('select', $this->rows['M1']->id)->call('confirmRemove')->assertSet('showRemove', true)->call('removePlacement', $this->rows['M1']->id);

    expect(StudyPlanSubject::query()->whereKey($this->rows['M1']->id)->exists())->toBeFalse()
        ->and(SubjectPrerequisite::query()->where('study_plan_id', $this->plan->id)->count())->toBe(0)
        ->and($this->plansReview->fresh()->status)->toBe(ReviewStatus::InReview);
});

it('CV23: agrega, cambia de tipo y quita un requisito; un ciclo se rechaza con su cadena', function () {
    $page = gridPage()->call('select', $this->rows['C1']->id)
        ->set('requisiteSearch', 'M1')
        ->call('pickRequisite', $this->subjects['M1']->id)
        ->call('addPrerequisite')
        ->assertHasNoErrors();

    $link = SubjectPrerequisite::query()->where('subject_id', $this->subjects['C1']->id)->sole();
    expect($link->kind)->toBe(PrerequisiteKind::Seriacion);

    $page->set("kinds.{$link->id}", 'correquisito');
    expect($link->fresh()->kind)->toBe(PrerequisiteKind::Correquisito);

    $page->set("kinds.{$link->id}", 'seriacion')->call('removePrerequisite', $link->id);
    expect(SubjectPrerequisite::query()->count())->toBe(0);

    // C2 pide C1; C1 pidiendo a C2 cierra un ciclo: la cadena va del requisito a la materia.
    seriate($this->plan, $this->subjects['C2'], $this->subjects['C1']);
    $page->call('select', $this->rows['C1']->id)
        ->set('requisiteSearch', 'C2')
        ->call('pickRequisite', $this->subjects['C2']->id)
        ->call('addPrerequisite')
        ->assertHasErrors('kind');

    expect(textOf(domOf($page)->querySelector('[data-testid="cycle-path"]')))->toBe('C2 C1');

    expect(SubjectPrerequisite::query()->count())->toBe(1);
});

it('CV23: cambia la especialidad de la materia', function () {
    gridPage()->call('select', $this->rows['M1']->id)->set('specialty_id', $this->specialtyA->id)->call('savePlace', $this->rows['M1']->id)->assertHasNoErrors();

    expect($this->rows['M1']->fresh()->specialty_id)->toBe($this->specialtyA->id);
});

it('RE8: activa y desactiva una especialidad', function () {
    $page = gridPage()->call('toggleSpecialty', $this->specialtyA->id);
    expect($this->specialtyA->fresh()->is_active)->toBeFalse();

    $page->call('toggleSpecialty', $this->specialtyA->id);
    expect($this->specialtyA->fresh()->is_active)->toBeTrue()
        ->and($this->plansReview->fresh()->status)->toBe(ReviewStatus::InReview);
});

it('RE8: una especialidad sin materias se ve plegada y desplegada, y se puede activar o desactivar', function () {
    $empty = Specialty::factory()->for($this->plan)->create(['code' => 'ISIC-ZZZ', 'name' => 'Especialidad vacía']);
    $switch = fn ($page): bool => domOf($page)->querySelector("[data-toggle-specialty=\"{$empty->id}\"]") !== null;

    $page = gridPage();
    expect($switch($page))->toBeTrue();

    $page->call('toggleBand', $empty->id);
    expect($switch($page))->toBeTrue()
        ->and(domOf($page)->querySelector("[data-open-band=\"{$empty->id}\"]"))->not->toBeNull();

    $page->call('expandAll');
    expect($switch($page))->toBeTrue();

    $page->call('toggleSpecialty', $empty->id);
    expect($empty->fresh()->is_active)->toBeFalse()
        ->and($switch($page))->toBeTrue();
});

it('RE8: una especialidad de otro plan no existe', function () {
    $foreign = Specialty::factory()->for(StudyPlan::factory()->create())->create();

    gridPage()->call('toggleSpecialty', $foreign->id)->assertNotFound();
});

it('RE6: con la revisión de Planes validada ninguna edición escribe', function () {
    validateAllReviewed($this->plansReview, $this->escolares);
    $page = gridPage();

    $page->call('moveTile', $this->rows['M1']->id, 1, '3')->assertHasErrors('status');
    $page->call('select', $this->rows['M1']->id)->set('height', '2')->call('savePlace', $this->rows['M1']->id)->assertHasErrors('status');
    $page->call('toggleSpecialty', $this->specialtyA->id)->assertHasErrors('status');
    $page->call('removePlacement', $this->rows['M1']->id)->assertHasErrors('status');

    expect($this->rows['M1']->fresh()->only(['semester', 'position']))->toBe(['semester' => 1, 'position' => 1])
        ->and($this->specialtyA->fresh()->is_active)->toBeTrue()
        ->and(StudyPlanSubject::query()->whereKey($this->rows['M1']->id)->exists())->toBeTrue();
});

it('no pide academic.study_plan.edit_grid', function () {
    expect(Gate::forUser($this->escolares)->allows('editGrid', $this->plan))->toBeFalse();

    gridPage()->call('moveTile', $this->rows['M1']->id, 1);

    expect(gridOrder(1))->toBe(['M2', 'M1']);
});

it('CV-S1 y CV15: el admin y el jefe de un departamento académico no editan', function () {
    $admin = User::factory()->admin()->create();
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Subject::factory()->create()->department_id])->create();

    gridPage($admin)->call('moveTile', $this->rows['M1']->id, 1)->assertForbidden();
    gridPage($admin)->call('toggleSpecialty', $this->specialtyA->id)->assertForbidden();
    gridPage($admin)->call('openAdd', 1)->assertForbidden();
    $this->actingAs($jefe)->get(route('catalog-validation.review.plan', $this->plan))->assertForbidden();

    expect(gridOrder(1))->toBe(['M1', 'M2'])
        ->and($this->specialtyA->fresh()->is_active)->toBeTrue();
});

it('el jefe de Servicios Escolares ve los mosaicos arrastrables entre semestres y el admin no', function () {
    $html = fn (User $user) => domOf(gridPage($user));

    expect($html($this->escolares)->querySelectorAll('[data-semester][wire\\:sort\\:group="reticula"]'))->toHaveCount(4)
        ->and($html($this->escolares)->querySelector('[data-semester="3"]')->getAttribute('wire:sort:group-id'))->toBe('3')
        ->and($html($this->escolares)->querySelectorAll('[wire\\:sort\\:item]')->length)->toBeGreaterThan(0)
        ->and($html(User::factory()->admin()->create())->querySelectorAll('[wire\\:sort\\:item]'))->toHaveCount(0);
});

it('el drawer muestra el error de cada campo que edita', function (string $field, string $value, string $message) {
    gridPage()->call('select', $this->rows['M1']->id)->set($field, $value)->call('saveSubject')->assertHasErrors($field)->assertSeeText($message);
})->with([
    'nombre' => ['name', '', 'nombre'],
    'teoría' => ['theory_hours', 'x', 'horas de teoría'],
    'práctica' => ['practice_hours', '-1', 'horas de práctica'],
    'créditos' => ['credits', '', 'créditos'],
    'tipo' => ['subjectKind', 'inventado', 'tipo de materia'],
]);

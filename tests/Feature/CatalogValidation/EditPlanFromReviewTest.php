<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Actions\EditPlanFromReview;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| 1.166 (#1137): EditPlanFromReview, la envoltura de toda edición de la retícula desde la revisión de Planes (RE6, CV23,
| RE11). La usan CorrectPlanSubject y, en 1.167 y 1.168, las demás ediciones.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->plansReview = CatalogReview::query()->where('term_id', $this->term->id)->whereNull('department_id')->where('catalog', Catalog::StudyPlans)->sole();
    $this->subjectsReview = CatalogReview::query()->where('term_id', $this->term->id)->whereNull('department_id')->where('catalog', Catalog::Subjects)->sole();
    $this->plan = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'ISIC-2010-224']);
    $this->subject = Subject::factory()->create(['code' => 'SCF-1006', 'name' => 'Física General']);
    $this->placement = StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $this->subject->id, 'semester' => 1]);
});

it('CV23: pasa la revisión a en revisión y devuelve lo que hizo el cambio', function () {
    $result = app(EditPlanFromReview::class)->handle($this->plansReview, $this->plan, $this->escolares, fn (): string => 'hecho');

    expect($result)->toBe('hecho')
        ->and($this->plansReview->fresh()->status)->toBe(ReviewStatus::InReview);
});

it('RE6: con la revisión de Planes validada no ejecuta el cambio', function () {
    validateAllReviewed($this->plansReview, $this->escolares);
    $ran = false;

    expect(fn () => app(EditPlanFromReview::class)->handle($this->plansReview->fresh(), $this->plan, $this->escolares, function () use (&$ran): void {
        $ran = true;
    }))->toThrow(ValidationException::class, 'La revisión de Planes ya está validada: reábrela para editar la retícula.');

    expect($ran)->toBeFalse();
});

it('RE6: una corrección que llega con la pantalla abierta después de validar se rechaza y no escribe', function () {
    $page = Livewire::actingAs($this->escolares)->test('catalog-validation::pages.review-plan', ['plan' => $this->plan->id])->call('select', $this->placement->id);

    validateAllReviewed($this->plansReview, $this->escolares);

    $page->set('name', 'Otro nombre')->call('saveSubject')->assertHasErrors('status');

    expect($this->subject->fresh()->name)->not->toBe('Otro nombre');
});

it('RE6: solo la revisión de Planes edita la retícula', function () {
    $ran = false;

    expect(fn () => app(EditPlanFromReview::class)->handle($this->subjectsReview, $this->plan, $this->escolares, function () use (&$ran): void {
        $ran = true;
    }))->toThrow(ValidationException::class, 'La retícula se edita desde la revisión de Planes.');

    expect($ran)->toBeFalse();
});

it('CV23: un plan que no es de la revisión (de una carrera borrada) no se edita', function () {
    $career = Career::factory()->create();
    $orphan = StudyPlan::factory()->for($career)->create();
    $career->delete();

    expect(fn () => app(EditPlanFromReview::class)->handle($this->plansReview, $orphan, $this->escolares, fn () => 1))->toThrow(ValidationException::class);
});

it('RE11: un cambio no quita la marca del plan', function () {
    app(MarkRecordsReviewed::class)->handle($this->plansReview, [$this->plan->id], $this->escolares);

    app(EditPlanFromReview::class)->handle($this->plansReview->fresh(), $this->plan, $this->escolares, fn () => 1);

    expect(CatalogReviewMark::query()->where('catalog_review_id', $this->plansReview->id)->where('record_id', $this->plan->id)->exists())->toBeTrue();
});

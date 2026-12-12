<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| 1.166 (#1137), RE5: un plan no se marca revisado mientras tenga materias por colocar. Lo hace cumplir MarkRecordsReviewed
| con CatalogReviewRules::ensureNothingToPlace, y la página deshabilita «Marcar plan revisado» con su motivo.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->plansReview = CatalogReview::query()->where('term_id', $this->term->id)->whereNull('department_id')->where('catalog', Catalog::StudyPlans)->sole();
    $this->plan = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'ISIC-2010-224']);
    $this->clean = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'IELC-2010-211']);
});

it('RE5: no marca el plan revisado con materias por colocar', function () {
    StudyPlanSubjectPending::factory()->count(3)->create(['study_plan_id' => $this->plan->id]);

    expect(fn () => app(MarkRecordsReviewed::class)->handle($this->plansReview, [$this->plan->id], $this->escolares))
        ->toThrow(ValidationException::class, 'El plan ISIC-2010-224 tiene 3 materias por colocar: colócalas o descártalas antes de marcarlo revisado.');

    expect(CatalogReviewMark::query()->count())->toBe(0);
});

it('RE5: dice «1 materia» en singular', function () {
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id]);

    expect(fn () => app(MarkRecordsReviewed::class)->handle($this->plansReview, [$this->plan->id], $this->escolares))
        ->toThrow(ValidationException::class, 'tiene 1 materia por colocar');
});

it('RE5: lo marca cuando ya no le quedan', function () {
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id, 'resolved_at' => now()]);

    expect(app(MarkRecordsReviewed::class)->handle($this->plansReview, [$this->plan->id], $this->escolares))->toBe(1);
});

it('RE5: en el lote, si uno tiene por colocar no marca ninguno', function () {
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id]);

    expect(fn () => app(MarkRecordsReviewed::class)->handle($this->plansReview, [$this->clean->id, $this->plan->id], $this->escolares))
        ->toThrow(ValidationException::class, 'por colocar');

    expect(CatalogReviewMark::query()->count())->toBe(0);
});

it('RE5: solo aplica a la revisión de Planes', function () {
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id]);
    $careers = CatalogReview::query()->where('term_id', $this->term->id)->whereNull('department_id')->where('catalog', Catalog::Careers)->sole();
    $career = Career::factory()->create();

    expect(app(MarkRecordsReviewed::class)->handle($careers, [$career->id], $this->escolares))->toBe(1);
});

it('«Marcar plan revisado» va deshabilitado con su motivo y la página dice quién y cuándo lo marcó', function () {
    StudyPlanSubjectPending::factory()->count(2)->create(['study_plan_id' => $this->plan->id]);

    $page = Livewire::actingAs($this->escolares)->test('catalog-validation::pages.review-plan', ['plan' => $this->plan->id])
        ->assertSeeText('Por revisar')
        ->assertSeeText('El plan ISIC-2010-224 tiene 2 materias por colocar')
        ->assertSeeHtml('data-testid="mark-plan"');

    expect($page->html())->toMatch('/<button[^>]*data-testid="mark-plan"[^>]*>/')
        ->and($page->html())->toMatch('/<button(?=[^>]*data-testid="mark-plan")(?=[^>]*\sdisabled)[^>]*>/');

    $page->call('markPlan')->assertHasErrors('records');
    expect(CatalogReviewMark::query()->count())->toBe(0);

    StudyPlanSubjectPending::query()->update(['resolved_at' => now()]);

    $page->call('markPlan')->assertHasNoErrors()->assertSeeText('Revisado por Sara Escolar')->assertSeeHtml('data-testid="unmark-plan"');

    expect(CatalogReviewMark::query()->where('record_id', $this->plan->id)->count())->toBe(1);

    $page->call('unmarkPlan')->assertSeeText('Por revisar');
    expect(CatalogReviewMark::query()->count())->toBe(0);
});

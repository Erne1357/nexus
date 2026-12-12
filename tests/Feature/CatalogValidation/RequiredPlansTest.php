<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\CatalogValidation\Actions\CorrectRecord;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Actions\ValidateReview;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\CatalogValidation\Queries\CatalogRecordsQuery;
use App\Modules\CatalogValidation\Queries\PlanReviewRowsQuery;
use App\Modules\CatalogValidation\Queries\ValidationProgressQuery;
use App\Modules\Core\Models\Term;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;

/*
| 1.165 (#1136): CV21 (RE2, RE12): en la revisión de Planes solo se exigen los planes con al menos un alumno activo,
| activos o no. Los demás son opcionales: se ven, se marcan si se quiere y no bloquean Validar. La pestaña, la tarjeta,
| Validar, la selección y el avance cuentan los mismos. RE5: un plan con materias por colocar se guarda sin marcarlo.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create();
    $this->escolares = schoolServicesHead();
    $this->plansReview = CatalogReview::factory()->general(Catalog::StudyPlans)->create(['term_id' => $this->term->id]);
    $this->career = Career::factory()->create();
    $this->required = StudyPlan::factory()->for($this->career)->create(['code' => 'REQ-1']);
    $this->optional = StudyPlan::factory()->for($this->career)->create(['code' => 'OPT-1']);
    Student::factory()->create(['study_plan_id' => $this->required->id]);
});

it('CV21: solo se exigen los planes con al menos un alumno activo, activos o no', function () {
    $inactive = StudyPlan::factory()->for($this->career)->inactive()->create(['code' => 'INA-1']);
    Student::factory()->create(['study_plan_id' => $inactive->id]);
    $other = StudyPlan::factory()->for($this->career)->create(['code' => 'OTH-1']);
    Student::factory()->create(['study_plan_id' => $other->id, 'status' => StudentStatus::Egresado]);

    $contents = app(CatalogContentsQuery::class);

    // RE12: un plan desactivado con alumnos activos sigue exigido; uno sin alumnos activos (OPT-1, OTH-1) no.
    expect($contents->requiredQuery($this->plansReview)->orderBy('code')->pluck('code')->all())->toBe(['INA-1', 'REQ-1'])
        ->and(app(StudyPlanFactsQuery::class)->withActiveStudentsIds())->toContain($inactive->id)
        ->and($contents->progress($this->plansReview))->toBe(['reviewed' => 0, 'total' => 2]);
});

it('CV21: un opcional se marca si se quiere y no bloquea Validar', function () {
    app(MarkRecordsReviewed::class)->handle($this->plansReview, [$this->optional->id], $this->escolares);

    expect(CatalogReviewMark::query()->where('record_id', $this->optional->id)->exists())->toBeTrue()
        ->and(app(CatalogContentsQuery::class)->progress($this->plansReview))->toBe(['reviewed' => 0, 'total' => 1]);

    CatalogReviewMark::query()->delete();
    // Solo el obligatorio detiene Validar: con él marcado, el opcional sin marca no estorba.
    CatalogReviewMark::factory()->for($this->plansReview, 'review')->create(['record_id' => $this->required->id, 'reviewed_by' => $this->escolares->id]);
    app(ValidateReview::class)->handle($this->plansReview->fresh(), $this->escolares); // no lanza

    expect($this->plansReview->fresh()->status->value)->toBe('validated');
});

it('CV21: la pestaña, la tarjeta, Validar, la selección y el avance cuentan los mismos planes obligatorios', function () {
    // Otro obligatorio sin marca, uno desactivado con alumnos (RE12: sigue exigido) y un opcional marcado.
    $second = StudyPlan::factory()->for($this->career)->create(['code' => 'REQ-2']);
    Student::factory()->create(['study_plan_id' => $second->id]);
    $inactive = StudyPlan::factory()->for($this->career)->inactive()->create(['code' => 'INA-1']);
    Student::factory()->create(['study_plan_id' => $inactive->id]);
    CatalogReviewMark::factory()->for($this->plansReview, 'review')->create(['record_id' => $this->required->id, 'reviewed_by' => $this->escolares->id]);
    CatalogReviewMark::factory()->for($this->plansReview, 'review')->create(['record_id' => $this->optional->id, 'reviewed_by' => $this->escolares->id]);

    $contents = app(CatalogContentsQuery::class);
    $records = app(CatalogRecordsQuery::class);
    $board = collect(app(ValidationProgressQuery::class)->board($this->term)['rows'])->first(fn (array $row): bool => $row['department']->isSchoolServices());
    $tab = app(PlanReviewRowsQuery::class)->counts($this->plansReview)['obligatorios'];

    expect($tab)->toBe(3)
        ->and($contents->progress($this->plansReview))->toBe(['reviewed' => 1, 'total' => 3])
        ->and($contents->unreviewedCount($this->plansReview))->toBe(2)
        ->and($records->segmentCounts($this->plansReview)['pending'])->toBe(2)
        ->and($records->pendingIds($this->plansReview))->toEqualCanonicalizing([$second->id, $inactive->id])
        ->and($records->page($this->plansReview, reviewed: 'pending')->total())->toBe(2)
        ->and(app(PlanReviewRowsQuery::class)->page($this->plansReview, '', 'todos', '', '', 'por-revisar', 50)->total())->toBe(2)
        ->and($board['reviewed']['study_plans'])->toBe(['reviewed' => 1, 'total' => 3]);

    // «Validar» lo detienen los dos obligatorios sin marca, el desactivado incluido, y lo suelta al marcarlos.
    expect(fn () => app(ValidateReview::class)->handle($this->plansReview->fresh(), $this->escolares))->toThrow(ValidationException::class);
    CatalogReviewMark::factory()->for($this->plansReview, 'review')->create(['record_id' => $second->id, 'reviewed_by' => $this->escolares->id]);
    expect(fn () => app(ValidateReview::class)->handle($this->plansReview->fresh(), $this->escolares))->toThrow(ValidationException::class);
    CatalogReviewMark::factory()->for($this->plansReview, 'review')->create(['record_id' => $inactive->id, 'reviewed_by' => $this->escolares->id]);
    app(ValidateReview::class)->handle($this->plansReview->fresh(), $this->escolares);
});

it('CV21 (RE12): un plan obligatorio desactivado se marca solo y en lote, y cuenta en el avance', function () {
    $inactive = StudyPlan::factory()->for($this->career)->inactive()->create(['code' => 'INA-1']);
    Student::factory()->create(['study_plan_id' => $inactive->id]);

    app(MarkRecordsReviewed::class)->handle($this->plansReview, [$inactive->id], $this->escolares);

    expect(app(CatalogContentsQuery::class)->progress($this->plansReview))->toBe(['reviewed' => 1, 'total' => 2]);

    CatalogReviewMark::query()->delete();
    app(MarkRecordsReviewed::class)->handle($this->plansReview, app(CatalogRecordsQuery::class)->pendingIds($this->plansReview), $this->escolares);

    expect(app(CatalogContentsQuery::class)->progress($this->plansReview))->toBe(['reviewed' => 2, 'total' => 2]);
});

it('RE5: guardar los datos de un plan con materias por colocar guarda y no lo marca', function () {
    StudyPlanSubjectPending::factory()->count(2)->create(['study_plan_id' => $this->required->id]);

    $record = app(CorrectRecord::class)->handle($this->plansReview, $this->required, ['name' => 'Plan corregido'], $this->escolares);

    expect($record->fresh()->name)->toBe('Plan corregido')
        ->and(CatalogReviewMark::query()->where('record_id', $this->required->id)->exists())->toBeFalse()
        ->and(app(StudyPlanFactsQuery::class)->pendingPlacements([$this->required->id]))->toBe([$this->required->id => 2]);

    // Sin pendientes, guardar sí marca.
    app(CorrectRecord::class)->handle($this->plansReview, $this->optional, ['name' => 'Otro'], $this->escolares);

    expect(CatalogReviewMark::query()->where('record_id', $this->optional->id)->exists())->toBeTrue();
});

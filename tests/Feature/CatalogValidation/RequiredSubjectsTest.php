<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Actions\ValidateReview;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\CatalogValidation\Queries\CatalogRecordsQuery;
use App\Modules\CatalogValidation\Queries\CatalogReviewQuery;
use App\Modules\CatalogValidation\Queries\UnplacedSubjectsQuery;
use App\Modules\CatalogValidation\Queries\ValidationProgressQuery;
use App\Modules\Core\Models\Term;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;

/*
| 1.169 (#1140): CV21 (RE1, RE12) en Materias: la revisión solo trae las materias sin lugar en ningún plan; se exigen las
| sueltas y las que esperan lugar en un plan obligatorio (con al menos un alumno activo). Las colocadas se revisan con su
| plan (CV22) y no se marcan aquí.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create();
    $this->escolares = schoolServicesHead();
    $this->review = CatalogReview::factory()->general(Catalog::Subjects)->create(['term_id' => $this->term->id]);
    $career = Career::factory()->create();
    $this->required = StudyPlan::factory()->for($career)->create(['code' => 'REQ-1']);
    $this->optional = StudyPlan::factory()->for($career)->create(['code' => 'OPT-1']);
    Student::factory()->create(['study_plan_id' => $this->required->id]);

    $this->placed = Subject::factory()->create(['code' => 'PLA-1']);
    StudyPlanSubject::factory()->create(['study_plan_id' => $this->required->id, 'subject_id' => $this->placed->id]);
    $this->loose = Subject::factory()->create(['code' => 'LOO-1']);
    $this->waitsRequired = Subject::factory()->create(['code' => 'WRQ-1']);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->required->id, 'subject_id' => $this->waitsRequired->id]);
    $this->waitsOptional = Subject::factory()->create(['code' => 'WOP-1']);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->optional->id, 'subject_id' => $this->waitsOptional->id]);
});

it('CV21: la revisión de Materias solo trae las materias sin lugar en ningún plan', function () {
    $contents = app(CatalogContentsQuery::class);

    expect($contents->records($this->review))->toHaveCount(3)
        ->and(collect($contents->records($this->review))->pluck('code')->all())->toBe(['LOO-1', 'WOP-1', 'WRQ-1'])
        ->and($contents->progress($this->review))->toBe(['reviewed' => 0, 'total' => 2]);
});

it('CV21: se exigen las sueltas y las que esperan lugar en un plan obligatorio; las que solo esperan en opcionales no', function () {
    $required = app(CatalogContentsQuery::class)->requiredQuery($this->review)->pluck('code')->sort()->values()->all();

    expect($required)->toBe(['LOO-1', 'WRQ-1']);
});

it('CV21: una materia que espera en un plan obligatorio y en uno opcional se exige', function () {
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->required->id, 'subject_id' => $this->waitsOptional->id]);

    expect(app(CatalogContentsQuery::class)->requiredQuery($this->review)->pluck('code')->sort()->values()->all())->toBe(['LOO-1', 'WOP-1', 'WRQ-1']);
});

it('CV22: una materia colocada no se marca en Materias', function () {
    expect(fn () => app(MarkRecordsReviewed::class)->handle($this->review, [$this->placed->id], $this->escolares))
        ->toThrow(ValidationException::class, 'El registro no es de esta revisión.');
});

it('CV21: con su pendiente resuelto y sin lugar queda suelta y exigida', function () {
    StudyPlanSubjectPending::query()->where('subject_id', $this->waitsOptional->id)->update(['resolved_at' => now()]);
    $unplaced = app(UnplacedSubjectsQuery::class);

    expect($unplaced->loose(Subject::query())->pluck('code')->sort()->values()->all())->toBe(['LOO-1', 'WOP-1'])
        ->and(app(CatalogContentsQuery::class)->requiredQuery($this->review)->pluck('code')->sort()->values()->all())->toBe(['LOO-1', 'WOP-1', 'WRQ-1']);
});

it('CV21: sin ninguna exigida la revisión se valida (CV7)', function () {
    Subject::query()->whereIn('id', [$this->loose->id, $this->waitsRequired->id])->update(['is_active' => false]);

    expect(app(CatalogContentsQuery::class)->progress($this->review))->toBe(['reviewed' => 0, 'total' => 0]);

    app(ValidateReview::class)->handle($this->review->fresh(), $this->escolares);

    expect($this->review->fresh()->status->value)->toBe('validated');
});

it('lista por colocar con el plan, si es obligatorio y el semestre sugerido, obligatorios primero', function () {
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->required->id, 'subject_id' => $this->waitsOptional->id, 'suggested_semester' => 4]);
    $places = app(UnplacedSubjectsQuery::class)->placesOf([$this->waitsOptional->id, $this->loose->id]);

    expect($places[$this->loose->id])->toBe([])
        ->and(array_map(fn (array $place): array => [$place['plan_code'], $place['required'], $place['suggested_semester']], $places[$this->waitsOptional->id]))
        ->toBe([['REQ-1', true, 4], ['OPT-1', false, null]]);
});

it('CV21: una materia suelta inactiva no se exige', function () {
    $this->loose->update(['is_active' => false]);

    expect(app(CatalogContentsQuery::class)->requiredQuery($this->review)->pluck('code')->all())->toBe(['WRQ-1']);
});

it('CV21: una materia cuyo único pendiente es de un plan borrado cuenta como suelta', function () {
    $gone = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'GON-1']);
    $subject = Subject::factory()->create(['code' => 'GON-S']);
    StudyPlanSubjectPending::factory()->create(['study_plan_id' => $gone->id, 'subject_id' => $subject->id]);
    $gone->delete();

    expect(app(UnplacedSubjectsQuery::class)->loose(Subject::query())->pluck('code')->all())->toContain('GON-S')
        ->and(app(CatalogContentsQuery::class)->requiredQuery($this->review)->pluck('code')->all())->toContain('GON-S');
});

it('CV21: la pestaña, el avance, «Elegir los N» y la tarjeta del tablero cuentan las mismas exigidas', function () {
    $contents = app(CatalogContentsQuery::class);
    $records = app(CatalogRecordsQuery::class);
    $board = collect(app(ValidationProgressQuery::class)->board($this->term)['rows'])->first(fn (array $row): bool => $row['department']->isSchoolServices());

    expect($contents->progress($this->review)['total'])->toBe(2)
        ->and($records->subjectCounts($this->review)['pending'])->toBe(2)
        ->and($records->page($this->review, reviewed: 'pending')->total())->toBe(2)
        ->and($records->pendingIds($this->review))->toHaveCount(2)
        ->and($board['reviewed']['subjects'])->toBe(['reviewed' => 0, 'total' => 2]);
});

it('CV3: colocar una materia no la vuelve baja en la foto', function () {
    $previous = Term::factory()->create(['starts_on' => now()->subMonths(8)->toDateString(), 'ends_on' => now()->subMonths(2)->toDateString()]);
    CatalogReview::factory()->general(Catalog::Subjects)->validated()->create([
        'term_id' => $previous->id,
        'snapshot' => [['id' => $this->loose->id, 'code' => 'LOO-1', 'name' => $this->loose->name]],
    ]);

    // Se coloca la suelta en un plan: ya no está en la revisión de Materias, pero tampoco es una baja.
    StudyPlanSubject::factory()->create(['study_plan_id' => $this->required->id, 'subject_id' => $this->loose->id, 'semester' => 2]);
    $summary = app(CatalogReviewQuery::class)->summary($this->review);
    $snapshotIds = array_column(app(CatalogContentsQuery::class)->snapshot($this->review), 'id');

    expect($summary['removed'])->toBe([])
        ->and($snapshotIds)->toContain($this->loose->id, $this->placed->id)
        ->and(app(CatalogContentsQuery::class)->records($this->review))->toHaveCount(2);
});

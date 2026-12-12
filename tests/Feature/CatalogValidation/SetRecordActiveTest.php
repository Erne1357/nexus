<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Actions\SetRecordActive;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Models\Term;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| CV20 (1.164): el jefe de Servicios Escolares activa o desactiva una carrera o un plan desde la revisión. Desactivar una
| carrera solo cierra el nuevo ingreso (RE9: no toca sus planes) y se puede con alumnos activos (RE7).
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create();
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->careersReview = CatalogReview::factory()->general(Catalog::Careers)->create(['term_id' => $this->term->id]);
    $this->plansReview = CatalogReview::factory()->general(Catalog::StudyPlans)->create(['term_id' => $this->term->id]);
    $this->career = Career::factory()->create(['code' => 'ISIC', 'department_id' => Department::factory()]);
    $this->plan = StudyPlan::factory()->for($this->career)->create(['code' => 'ISIC-2010-224']);
    Student::factory()->count(2)->create(['study_plan_id' => $this->plan->id]);
});

it('CV20: desactiva una carrera con alumnos activos y no cambia sus planes (RE9)', function () {
    app(SetRecordActive::class)->handle($this->careersReview, $this->career, false, $this->escolares);

    expect($this->career->fresh()->is_active)->toBeFalse()
        ->and($this->plan->fresh()->is_active)->toBeTrue()
        ->and($this->careersReview->marks()->count())->toBe(0)
        ->and($this->careersReview->fresh()->status)->toBe(ReviewStatus::InReview);
});

it('CV20: queda en la bitácora de la carrera y de la revisión, con sus alumnos activos', function () {
    app(SetRecordActive::class)->handle($this->careersReview, $this->career, false, $this->escolares);

    $entry = Activity::where('subject_id', $this->careersReview->id)->where('event', 'deactivated')->sole();

    expect($entry->properties['active_students'])->toBe(2)
        ->and($entry->properties['code'])->toBe('ISIC')
        ->and($entry->causer_id)->toBe($this->escolares->id)
        ->and($entry->description)->toContain('Desactivó la carrera ISIC')
        ->and(Activity::where('subject_id', $this->career->id)->where('description', 'like', 'Actualizó la carrera%')->exists())->toBeTrue();

    app(SetRecordActive::class)->handle($this->careersReview, $this->career->fresh(), true, $this->escolares);

    expect(Activity::where('subject_id', $this->careersReview->id)->where('event', 'activated')->count())->toBe(1);
});

it('CV20: activa y desactiva un plan desde la revisión', function () {
    app(SetRecordActive::class)->handle($this->plansReview, $this->plan, false, $this->escolares);

    expect($this->plan->fresh()->is_active)->toBeFalse()
        ->and(Activity::where('subject_id', $this->plansReview->id)->where('event', 'deactivated')->sole()->properties['active_students'])->toBe(2);

    app(SetRecordActive::class)->handle($this->plansReview, $this->plan->fresh(), true, $this->escolares);

    expect($this->plan->fresh()->is_active)->toBeTrue();
});

it('CV20: con la revisión validada no cambia nada', function () {
    $this->careersReview->update(['status' => ReviewStatus::Validated]);

    expect(fn () => app(SetRecordActive::class)->handle($this->careersReview, $this->career, false, $this->escolares))
        ->toThrow(ValidationException::class);

    expect($this->career->fresh()->is_active)->toBeTrue();
});

it('CV20: solo carreras y planes', function () {
    $review = CatalogReview::factory()->general(Catalog::Subjects)->create(['term_id' => $this->term->id]);
    $subject = Subject::factory()->create();

    try {
        app(SetRecordActive::class)->handle($review, $subject, false, $this->escolares);
        $this->fail('Debió fallar.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('record');
    }

    expect($subject->fresh()->is_active)->toBeTrue();
});

it('CV20: no marca el registro y pasa la revisión a en revisión', function () {
    expect($this->careersReview->status)->toBe(ReviewStatus::Pending);

    app(SetRecordActive::class)->handle($this->careersReview, $this->career, false, $this->escolares);

    expect($this->careersReview->marks()->count())->toBe(0)
        ->and($this->careersReview->fresh()->status)->toBe(ReviewStatus::InReview);
});

it('CV20: activar lo que ya está activo no escribe', function () {
    app(SetRecordActive::class)->handle($this->careersReview, $this->career, true, $this->escolares);

    expect(Activity::where('subject_id', $this->careersReview->id)->count())->toBe(0)
        ->and($this->careersReview->fresh()->status)->toBe(ReviewStatus::Pending);
});

it('CV20: un registro que no es de la revisión no se cambia', function () {
    $other = Career::factory()->inactive()->create();
    $this->career->delete();

    expect(fn () => app(SetRecordActive::class)->handle($this->careersReview, $this->career, false, $this->escolares))->toThrow(ValidationException::class)
        ->and($other->fresh()->is_active)->toBeFalse();
});

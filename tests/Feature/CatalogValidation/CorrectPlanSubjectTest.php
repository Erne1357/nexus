<?php

use App\Modules\Academic\Events\SubjectDeactivating;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Actions\CorrectPlanSubject;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
| 1.166 (#1137), CV22: corregir una materia desde la página del plan (CorrectPlanSubject): los campos y los vetos de
| UpdateSubject, sin marcar nada (RE10) y sin cambiar la clave ni el departamento (CV-S3).
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->plansReview = CatalogReview::query()->where('term_id', $this->term->id)->whereNull('department_id')->where('catalog', Catalog::StudyPlans)->sole();
    $this->department = Department::factory()->create();
    $this->plan = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'ISIC-2010-224']);
    $this->otherPlan = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'IELC-2010-211']);
    $this->subject = Subject::factory()->create(['code' => 'SCF-1006', 'name' => 'Física General', 'department_id' => $this->department->id, 'credits' => 5]);
    foreach ([$this->plan, $this->otherPlan] as $plan) {
        StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $this->subject->id, 'semester' => 1]);
    }
});

it('CV22: corregir la materia desde el drawer la cambia en todos sus planes y no la marca', function () {
    $subject = app(CorrectPlanSubject::class)->handle($this->plansReview, $this->plan, $this->subject, ['name' => 'Física', 'credits' => 4], $this->escolares);

    expect($subject->name)->toBe('Física')
        ->and($this->subject->fresh()->credits)->toBe(4)
        ->and($this->otherPlan->subjects()->first()->name)->toBe('Física')
        ->and(CatalogReviewMark::query()->count())->toBe(0)
        ->and($this->plansReview->fresh()->status)->toBe(ReviewStatus::InReview);
});

it('CV22: aplica el veto de desactivar una materia que los alumnos necesitan', function () {
    Event::listen(SubjectDeactivating::class, fn (SubjectDeactivating $event) => $event->block('La necesita 1 alumno (activo o en baja temporal) del plan ISIC-2010-224.'));

    expect(fn () => app(CorrectPlanSubject::class)->handle($this->plansReview, $this->plan, $this->subject, ['is_active' => false], $this->escolares))
        ->toThrow(ValidationException::class, 'La necesita 1 alumno');

    expect($this->subject->fresh()->is_active)->toBeTrue();
});

it('CV22: una materia que no está en la retícula del plan no se corrige aquí', function () {
    $outsider = Subject::factory()->create(['name' => 'Ajena']);

    expect(fn () => app(CorrectPlanSubject::class)->handle($this->plansReview, $this->plan, $outsider, ['name' => 'Cambiada'], $this->escolares))
        ->toThrow(ModelNotFoundException::class);

    expect($outsider->fresh()->name)->toBe('Ajena');
});

it('CV-S3: la clave y el departamento no cambian', function () {
    $other = Department::factory()->create();

    app(CorrectPlanSubject::class)->handle($this->plansReview, $this->plan, $this->subject, ['code' => 'XXX-0001', 'department_id' => $other->id, 'name' => 'Física'], $this->escolares);

    $fresh = $this->subject->fresh();

    expect($fresh->code)->toBe('SCF-1006')
        ->and($fresh->department_id)->toBe($this->department->id)
        ->and($fresh->name)->toBe('Física');
});

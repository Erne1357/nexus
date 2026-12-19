<?php

use App\Modules\Academic\Actions\DiscardPendingPlacement;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanPrerequisitePending;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\PendingPlacementsQuery;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\Core\Models\User;
use App\Modules\Students\Queries\PlanGridQuery;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| CV24 (1.168, #1139): «No es de este plan». Servicios Escolares descarta un pendiente de la migración del SII que no
| pertenece a la retícula: queda resuelto sin lugar (`discarded_at`, `resolved_at`, `resolved_by`), la materia sigue en
| el catálogo y, si no tiene otro lugar ni pendiente, queda suelta (CV21). La seriación que esperaba esa materia se cierra.
*/

beforeEach(function () {
    $this->plan = StudyPlan::factory()->create(['code' => 'ISIC-2010-224', 'semesters_count' => 9]);
    $this->escolares = User::factory()->create();
});

it('CV24: descartar resuelve el pendiente sin lugar, con quién y cuándo en la bitácora', function () {
    $this->travelTo('2026-12-11 10:30:00');
    $subject = Subject::factory()->create(['code' => 'DK9-0001']);
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create(['subject_id' => $subject->id]);

    app(DiscardPendingPlacement::class)->handle($pending, $this->escolares);

    $fresh = $pending->fresh();
    $entry = Activity::where('subject_type', (new StudyPlanSubjectPending)->getMorphClass())->where('subject_id', $pending->id)->sole();

    expect($fresh->discarded_at)->not->toBeNull()
        ->and($fresh->resolved_at->equalTo($fresh->discarded_at))->toBeTrue()
        ->and($fresh->resolved_by)->toBe($this->escolares->id)
        ->and(StudyPlanSubject::query()->where('study_plan_id', $this->plan->id)->count())->toBe(0)
        ->and($entry->description)->toBe('Descartó el pendiente de la materia DK9-0001 del plan ISIC-2010-224: no es de este plan')
        ->and($entry->attribute_changes['attributes'])->toBe(['discarded_at' => $fresh->discarded_at->toIso8601String(), 'resolved_at' => $fresh->resolved_at->toIso8601String(), 'resolved_by' => $this->escolares->id])
        ->and($entry->attribute_changes['old'])->toBe(['discarded_at' => null, 'resolved_at' => null, 'resolved_by' => null]);
});

it('CV24: la materia sigue en el catálogo y, sin otro lugar ni pendiente, queda suelta', function () {
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create();

    app(DiscardPendingPlacement::class)->handle($pending, $this->escolares);

    expect($pending->fresh()->discarded_at)->not->toBeNull()
        ->and($pending->fresh()->resolved_by)->toBe($this->escolares->id)
        ->and(Subject::query()->whereKey($pending->subject_id)->exists())->toBeTrue()
        ->and(app(PendingPlacementsQuery::class)->countForPlan($this->plan))->toBe(0)
        ->and(app(PendingPlacementsQuery::class)->isLoose($pending->subject_id))->toBeTrue()
        ->and(app(StudyPlanFactsQuery::class)->looseSubjectIds([$pending->subject_id]))->toBe([$pending->subject_id]);
});

it('CV24: con lugar en otro plan o pendiente en otro plan la materia no queda suelta', function () {
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create();
    $other = StudyPlan::factory()->create();
    StudyPlanSubject::factory()->create(['study_plan_id' => $other->id, 'subject_id' => $pending->subject_id, 'semester' => 1]);

    app(DiscardPendingPlacement::class)->handle($pending, $this->escolares);

    expect(app(PendingPlacementsQuery::class)->isLoose($pending->subject_id))->toBeFalse();

    $second = StudyPlanSubjectPending::factory()->for($this->plan)->create();
    StudyPlanSubjectPending::factory()->for(StudyPlan::factory()->create())->create(['subject_id' => $second->subject_id]);

    app(DiscardPendingPlacement::class)->handle($second, $this->escolares);

    expect(app(PendingPlacementsQuery::class)->isLoose($second->subject_id))->toBeFalse();
});

it('uno ya resuelto no se descarta', function () {
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create(['resolved_at' => now(), 'resolved_by' => $this->escolares->id]);

    expect(fn () => app(DiscardPendingPlacement::class)->handle($pending, $this->escolares))
        ->toThrow(ValidationException::class, 'Este pendiente ya se resolvió.');

    expect($pending->fresh()->discarded_at)->toBeNull();
});

it('uno de un plan borrado no se descarta', function () {
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create();
    $this->plan->delete();

    try {
        app(DiscardPendingPlacement::class)->handle($pending, $this->escolares);
        $this->fail('debió rechazarlo');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('pending');
    }

    expect($pending->fresh()->resolved_at)->toBeNull();
});

it('un descartado ya no está en «Por validar» ni en la retícula del alumno', function () {
    $subject = Subject::factory()->create(['credits' => 6]);
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create(['subject_id' => $subject->id]);
    expect(app(PlanGridQuery::class)->forPlan($this->plan->id)->unplaced)->toHaveKey($subject->id);

    app(DiscardPendingPlacement::class)->handle($pending, $this->escolares);

    expect(app(PlanGridQuery::class)->forPlan($this->plan->id)->unplaced)->not->toHaveKey($subject->id)
        ->and(app(PendingPlacementsQuery::class)->forPlan($this->plan))->toHaveCount(0)
        ->and(app(PendingPlacementsQuery::class)->countsByPlan())->toBe([]);
});

it('descartar una materia cierra la seriación que la esperaba', function () {
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create();
    $placed = StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'semester' => 2]);
    $asSubject = StudyPlanPrerequisitePending::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $pending->subject_id, 'prerequisite_subject_id' => $placed->subject_id]);
    $asRequisite = StudyPlanPrerequisitePending::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $placed->subject_id, 'prerequisite_subject_id' => $pending->subject_id]);
    $unrelated = StudyPlanPrerequisitePending::factory()->create(['study_plan_id' => $this->plan->id]);
    $otherPlan = StudyPlanPrerequisitePending::factory()->create(['subject_id' => $pending->subject_id]);

    app(DiscardPendingPlacement::class)->handle($pending, $this->escolares);

    expect($asSubject->fresh()->applied_at)->not->toBeNull()->and($asSubject->fresh()->note)->toBe('No entró: la materia se descartó de este plan.')
        ->and($asRequisite->fresh()->applied_at)->not->toBeNull()
        ->and($unrelated->fresh()->applied_at)->toBeNull()
        ->and($otherPlan->fresh()->applied_at)->toBeNull()
        ->and(DB::table('subject_prerequisites')->where('study_plan_id', $this->plan->id)->count())->toBe(0);

    $entry = Activity::where('subject_type', $this->plan->getMorphClass())->where('subject_id', $this->plan->id)->sole();

    expect($entry->description)->toBe('Cerró 2 requisitos de seriación que esperaban la materia descartada '.$pending->subject->code.' del plan ISIC-2010-224');
});

it('la base rechaza descartado sin resuelto', function () {
    $pending = StudyPlanSubjectPending::factory()->for($this->plan)->create();

    expect(fn () => DB::table('study_plan_subject_pendings')->where('id', $pending->id)->update(['discarded_at' => now()]))
        ->toThrow(QueryException::class, 'study_plan_subject_pendings_discarded_check');
});

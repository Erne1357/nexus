<?php

use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\AcademicLoad\Actions\Proposals\StartCareerProposal;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Queries\ScheduleStateQuery;
use App\Modules\Scheduling\Rules\Constraints\OfferableGroup;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Staffing\Queries\CareerLoadQuery;
use App\Modules\Students\Models\Student;
use Tests\Support\Staffing\AssignmentWorld;

/*
| CV20 y VC-02: la validación de la carga de una carrera inactiva sigue mientras tenga un plan en uso.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->modality = modalityOf('PRES');
    $this->isc = $this->world->career('ISC');
    $this->isc->update(['is_active' => false]);
    $this->kept = StudyPlan::factory()->inactive()->create(['career_id' => $this->isc->id]);
    $this->closed = StudyPlan::factory()->inactive()->create(['career_id' => $this->isc->id]);
});

it('CV20: se valida la carga de una carrera inactiva con un plan en uso', function () {
    $coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
    $actor = app(Actor::class)->forUser($coordinator);

    expect(app(CareerLoadQuery::class)->careersFor($actor, $this->modality->id)->pluck('code')->all())->toBe([]);

    Student::factory()->for($this->kept)->create();

    expect(app(CareerLoadQuery::class)->careersFor($actor, $this->modality->id)->pluck('code')->all())->toBe(['ISC']);
});

it('VC-02 y CV20: «Falta la materia» mira los planes en uso', function () {
    Student::factory()->for($this->kept)->create();
    $alive = $this->world->subject('SCC-1013', 'Viva');
    $dead = $this->world->subject('OLD-0001', 'Cerrada');
    placeInPlan($this->kept, $alive, 3);
    placeInPlan($this->closed, $dead, 1);

    $missing = app(CareerLoadQuery::class)->missingSubjects($this->world->term->id, $this->modality->id, $this->isc->id);

    expect($missing->pluck('code')->all())->toBe(['SCC-1013']);
});

it('CV20: el mismo plan inactivo con alumnos activos entra a la propuesta, pasa HC-13 y cuenta en «Falta la materia»', function () {
    $this->isc->update(['is_active' => true]);
    CareerCampus::factory()->create(['career_id' => $this->isc->id, 'campus_id' => $this->world->campus->id]);
    TermOpening::factory()->create(['term_id' => $this->world->term->id, 'modality_id' => $this->modality->id]);
    Student::factory()->for($this->kept)->create(['campus_id' => $this->world->campus->id]);
    $subject = $this->world->subject('SCC-1013', 'Viva');
    placeInPlan($this->kept, $subject, 3);
    $group = $this->world->group($subject, $this->isc, 'A', 3, [], ['study_plan_id' => $this->kept->id, 'modality_id' => $this->modality->id]);
    $groupId = $group->id;
    $missingSubject = $this->world->subject('SCD-1021', 'Pendiente');
    placeInPlan($this->kept, $missingSubject, 4);

    $proposal = app(StartCareerProposal::class)->handle($this->world->term, $this->modality, $this->isc, User::factory()->create());
    $state = app(ScheduleStateQuery::class)->forModality($this->world->term, $this->modality->id);
    $reasons = collect([...(new OfferableGroup)->check($state, ValidationScope::groups($groupId))])->map(fn ($v) => $v->related['reason'] ?? '')->all();
    $missing = app(CareerLoadQuery::class)->missingSubjects($this->world->term->id, $this->modality->id, $this->isc->id);

    expect($proposal->items()->with('subject')->get()->pluck('subject.code')->unique()->sort()->values()->all())->toBe(['SCC-1013', 'SCD-1021'])
        ->and($reasons)->not->toContain('plan_inactive')
        ->and($missing->pluck('code')->all())->toBe(['SCD-1021']);
});

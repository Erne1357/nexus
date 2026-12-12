<?php

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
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

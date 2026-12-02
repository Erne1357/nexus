<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Queries\CareerLoadQuery;
use Tests\Support\Staffing\AssignmentWorld;

/*
| CareerLoadQuery (tarea 1.93, VC-01, VC-S1): la carga de una carrera por materia, de todos los departamentos.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->modality = modalityOf('PRES');
    $this->isc = $this->world->career('ISC');
    $this->itic = $this->world->career('ITIC');
    $this->cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $this->cea);
    $this->query = fn () => app(CareerLoadQuery::class);
});

it('VC-01: lista por materia los grupos de su carrera de todos los departamentos, sin los cancelados', function () {
    $this->world->group($this->poo, $this->isc, 'D', 3, [[1, '10:00', '11:00']], ['capacity' => 30]);
    $this->world->group($this->poo, $this->isc, 'G', 3, [[2, '10:00', '11:00']], ['capacity' => 25]);
    $this->world->group($this->calculo, $this->isc, 'A', 1, [[3, '08:00', '09:00']], ['capacity' => 40, 'department_id' => $this->cea->id]);
    $this->world->group($this->calculo, $this->isc, 'B', 1, [], ['capacity' => 40, 'department_id' => $this->cea->id, 'status' => GroupStatus::Cancelled]);
    $this->world->group($this->poo, $this->itic, 'X', 3, [[4, '10:00', '11:00']], ['capacity' => 99]);

    $board = ($this->query)()->board($this->world->term->id, $this->modality->id, $this->isc->id);

    expect(array_map(fn ($subject) => $subject->subject->code, $board->subjects))->toBe(['ACF-0901', 'SCC-1013'])
        ->and($board->subjects[0]->department->code)->toBe('CEA')
        ->and($board->subjects[0]->semester)->toBe(1)
        ->and(array_map(fn ($row) => $row['group']->code, $board->subjects[1]->groups))->toBe(['D', 'G'])
        ->and($board->subjects[1]->groups[0]['chips'])->not->toBeEmpty()
        ->and($board->subjects[1]->seats)->toBe(55)
        ->and($board->groups())->toBe(3)
        ->and($board->seats())->toBe(95);
});

it('VC-01: las observaciones visibles van con la materia y las pendientes se cuentan; filtra por semestre, segmento y búsqueda', function () {
    $this->world->group($this->poo, $this->isc, 'D', 3);
    $this->world->group($this->calculo, $this->isc, 'A', 1, [[3, '08:00', '09:00']], ['department_id' => $this->cea->id]);
    $base = ['term_id' => $this->world->term->id, 'modality_id' => $this->modality->id, 'career_id' => $this->isc->id];
    LoadObservation::factory()->create([...$base, 'subject_id' => $this->poo->id]);
    LoadObservation::factory()->create([...$base, 'subject_id' => $this->calculo->id, 'resolved_at' => now(), 'resolved_by' => User::factory()->create()->id]);
    LoadObservation::factory()->create([...$base, 'subject_id' => $this->calculo->id, 'withdrawn_at' => now(), 'withdrawn_by' => User::factory()->create()->id]);

    $board = ($this->query)()->board($this->world->term->id, $this->modality->id, $this->isc->id);
    $codes = fn (array $subjects) => array_map(fn ($subject) => $subject->subject->code, $subjects);

    expect($board->observations)->toHaveCount(2)
        ->and($board->pendingObservations())->toBe(1)
        ->and($board->subjects[0]->observation?->isPending())->toBeFalse()
        ->and($codes($board->filtered('3', 'todas', '')))->toBe(['SCC-1013'])
        ->and($codes($board->filtered('', 'con-observacion', '')))->toBe(['ACF-0901', 'SCC-1013'])
        ->and($codes($board->filtered('', 'todas', 'calculo')))->toBe(['ACF-0901'])
        ->and($board->validation)->toBeNull();
});

it('VC-01: las materias que faltan son las de sus planes activos sin grupo en la carga', function () {
    $plan = StudyPlan::factory()->create(['career_id' => $this->isc->id, 'is_active' => true]);
    $oldPlan = StudyPlan::factory()->create(['career_id' => $this->isc->id, 'is_active' => false]);
    $redes = $this->world->subject('SCD-1021', 'Redes de Computadoras');
    $viejo = $this->world->subject('OLD-0001', 'Materia vieja');
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $this->poo->id, 'semester' => 3]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $redes->id, 'semester' => 5]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $this->calculo->id, 'semester' => 1]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $oldPlan->id, 'subject_id' => $viejo->id, 'semester' => 1]);
    $this->world->group($this->poo, $this->isc, 'D', 3);
    $this->world->group($redes, $this->isc, 'H', 5, [], ['status' => GroupStatus::Cancelled]);

    $missing = ($this->query)()->missingSubjects($this->world->term->id, $this->modality->id, $this->isc->id);

    expect($missing->pluck('code')->all())->toBe(['ACF-0901', 'SCD-1021']);
});

it('VC-S1: careersFor da solo las carreras de sus nombramientos', function () {
    $coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();

    $careers = ($this->query)()->careersFor(app(Actor::class)->forUser($coordinator), $this->modality->id);

    expect($careers->pluck('code')->all())->toBe(['ISC']);
});

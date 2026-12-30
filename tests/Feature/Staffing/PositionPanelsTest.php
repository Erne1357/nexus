<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\User;
use App\Modules\Core\Position\PositionPanels;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Staffing\Actions\Validation\MarkGroupsReviewed;
use App\Modules\Staffing\Actions\Validation\ValidateCareerLoad;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Queries\LoadValidationPanelsQuery;
use Tests\Support\Staffing\AssignmentWorld;

/*
| MN-12 (tarea 1.229): lo que «Validar la carga» pone en «Mi puesto». El jefe y el JPD ven grupos por revisar,
| observaciones por atender y grupos que cambiaron después de revisarlos (VC-03, VC-08); la coordinadora, validar su carga
| o que cambió desde que la validó. Los demás puestos y otros departamentos, nada.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->modality = modalityOf('PRES');
    $this->isc = $this->world->career('ISC');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->a = $this->world->group($this->poo, $this->isc, 'A', 2, [[1, '08:00', '09:00']], ['capacity' => 30]);
    $this->b = $this->world->group($this->poo, $this->isc, 'B', 2, [[1, '09:00', '10:00']], ['capacity' => 30]);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $this->jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id])->create();
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
    $this->observe = fn (array $attributes = []) => LoadObservation::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => $this->modality->id,
        'career_id' => $this->isc->id,
        'department_id' => $this->world->department->id,
        'subject_id' => $this->poo->id,
        'created_by' => $this->coordinator->id,
        ...$attributes,
    ]);
});

function loadPanelsFor(User $user, Role $role): array
{
    app()->forgetScopedInstances();
    actingAsRole($user, $role);
    onCampusPage(test()->world->campus);
    $actor = app(Actor::class);
    $panels = app(PositionPanels::class);

    return [$panels->pendingFor($actor), $panels->progressFor($actor)];
}

it('MN-12: el JPD ve sus grupos por revisar como pendiente principal y «Grupos revisados»', function () {
    [$pending, $progress] = loadPanelsFor($this->jpd, Role::JefeProyectoDocente);

    expect($pending)->toHaveCount(1)
        ->and($pending[0]->label)->toBe('grupos por revisar')
        ->and($pending[0]->count)->toBe(2)
        ->and($pending[0]->route)->toBe('staffing.validation.department')
        ->and($pending[0]->params['revision'])->toBe('por-revisar')
        ->and($pending[0]->primary)->toBeTrue()
        ->and($progress)->toHaveCount(1)
        ->and([$progress[0]->label, $progress[0]->value, $progress[0]->total])->toBe(['Grupos revisados', 0, 2]);
});

it('MN-12: el jefe ve las observaciones de coordinación por atender y los grupos que cambiaron tras revisarlos', function () {
    app(MarkGroupsReviewed::class)->handle($this->jefe, $this->world->term->id, $this->modality->id, $this->world->department->id, [$this->a->id]);
    ($this->observe)();
    $this->a->update(['capacity' => 45]);

    [$pending, $progress] = loadPanelsFor($this->jefe, Role::JefeDepartamento);
    $byLabel = collect($pending)->keyBy('label');

    expect($byLabel['grupo por revisar']->count)->toBe(1)
        ->and($byLabel['observación de coordinación por atender']->count)->toBe(1)
        ->and($byLabel['observación de coordinación por atender']->tone)->toBe('warning')
        ->and($byLabel['observación de coordinación por atender']->params['revision'])->toBe('con-observacion')
        ->and($byLabel['grupo cambió después de revisarlo']->count)->toBe(1)
        ->and($byLabel['grupo cambió después de revisarlo']->params['revision'])->toBe('cambiaron')
        ->and($pending[0]->primary)->toBeTrue()
        ->and([$progress[0]->value, $progress[0]->total])->toBe([1, 2]);
});

it('MN-12: con todo revisado el jefe no ve pendientes y el medidor queda completo', function () {
    app(MarkGroupsReviewed::class)->handle($this->jefe, $this->world->term->id, $this->modality->id, $this->world->department->id, [$this->a->id, $this->b->id]);

    [$pending, $progress] = loadPanelsFor($this->jefe, Role::JefeDepartamento);

    expect($pending)->toBe([])
        ->and([$progress[0]->value, $progress[0]->total])->toBe([2, 2]);
});

it('MN-12: la coordinadora sin validar ve «carga de ISC por validar» como pendiente principal', function () {
    [$pending, $progress] = loadPanelsFor($this->coordinator, Role::Coordinador);

    expect($pending)->toHaveCount(1)
        ->and($pending[0]->label)->toBe('carga de ISC por validar')
        ->and($pending[0]->route)->toBe('staffing.validation.career')
        ->and($pending[0]->params['carrera'])->toBe('ISC')
        ->and($pending[0]->primary)->toBeTrue()
        ->and($progress)->toBe([]);
});

it('MN-12: validada y sin cambios no hay pendiente; si cambió, «grupo cambió desde tu validación» (en singular con uno)', function () {
    app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, $this->modality->id, $this->isc);

    expect(loadPanelsFor($this->coordinator, Role::Coordinador)[0])->toBe([]);

    $this->a->update(['capacity' => 45]);
    [$pending] = loadPanelsFor($this->coordinator, Role::Coordinador);

    expect($pending)->toHaveCount(1)
        ->and($pending[0]->label)->toBe('grupo cambió desde tu validación')
        ->and($pending[0]->tone)->toBe('warning')
        ->and($pending[0]->count)->toBe(1)
        ->and($pending[0]->params['segmento'])->toBe('cambiaron');
});

it('MN-12: «Observaciones atendidas» cuenta las atendidas de las que hizo la coordinadora', function () {
    ($this->observe)();
    ($this->observe)(['resolved_at' => now(), 'resolved_by' => $this->jefe->id]);

    [, $progress] = loadPanelsFor($this->coordinator, Role::Coordinador);

    expect($progress)->toHaveCount(1)
        ->and([$progress[0]->label, $progress[0]->value, $progress[0]->total])->toBe(['Observaciones atendidas', 1, 2]);
});

it('MN-12: «grupo cambió desde tu validación» cuenta también el grupo que salió de la carrera sin cancelarse', function () {
    app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, $this->modality->id, $this->isc);
    $isa = $this->world->career('ISA');
    $this->b->update(['study_plan_id' => StudyPlan::factory()->create(['career_id' => $isa->id])->id, 'owner_career_id' => $isa->id]);

    [$pending] = loadPanelsFor($this->coordinator, Role::Coordinador);

    expect($pending)->toHaveCount(1)->and($pending[0]->count)->toBe(1);
});

it('MN-12: si la primera modalidad no tiene grupos, «Mi puesto» sigue con la siguiente que sí', function () {
    Modality::factory()->create(['code' => 'AAA', 'is_active' => true]);

    [$pending, $progress] = loadPanelsFor($this->jefe, Role::JefeDepartamento);

    expect($pending[0]->params['modalidad'])->toBe('PRES')
        ->and($pending[0]->count)->toBe(2)
        ->and($progress[0]->total)->toBe(2);
});

it('MN-12: LoadValidationPanelsQuery se registra scoped: una instancia nueva por petición', function () {
    $first = app(LoadValidationPanelsQuery::class);
    expect(app(LoadValidationPanelsQuery::class))->toBe($first);

    app()->forgetScopedInstances();

    expect(app(LoadValidationPanelsQuery::class))->not->toBe($first);
});

it('MN-12: admin, Subdirección y directivo no ven nada de la validación de la carga', function (Role $role) {
    $user = User::factory()->withRole($role)->create();

    expect(loadPanelsFor($user, $role))->toBe([[], []]);
})->with([
    'subdirección' => [Role::Subdireccion],
    'directivo' => [Role::Directivo],
    'admin' => [Role::Admin],
]);

it('MN-12: el jefe de otro departamento no ve los grupos de Sistemas', function () {
    $cea = Department::factory()->create(['code' => 'CEA']);
    $other = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $cea->id])->create();

    expect(loadPanelsFor($other, Role::JefeDepartamento))->toBe([[], []]);
});

it('MN-12: sin periodo de carga no hay nada', function () {
    $this->world->term->update(['is_current' => false]);

    expect(loadPanelsFor($this->jpd, Role::JefeProyectoDocente))->toBe([[], []]);
});

it('MN-12: sin grupos en la carga no hay nada', function () {
    $this->a->update(['status' => GroupStatus::Cancelled]);
    $this->b->update(['status' => GroupStatus::Cancelled]);

    expect(loadPanelsFor($this->jpd, Role::JefeProyectoDocente))->toBe([[], []])
        ->and(loadPanelsFor($this->coordinator, Role::Coordinador))->toBe([[], []]);
});

<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Staffing\Actions\Validation\RecordLoadObservation;
use App\Modules\Staffing\Actions\Validation\UpdateLoadObservation;
use App\Modules\Staffing\Actions\Validation\ValidateCareerLoad;
use App\Modules\Staffing\Actions\Validation\WithdrawLoadObservation;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Notifications\CareerLoadValidated;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\Staffing\AssignmentWorld;

/*
| Actions del coordinador (tarea 1.93): observar, corregir, retirar y validar la carga de su carrera (VC-01, VC-02, VC-04).
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->modality = modalityOf('PRES');
    $this->isc = $this->world->career('ISC');
    $this->cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $this->cea);
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
    $this->record = fn (LoadObservationKind $kind, ?int $quantity = 1, ?string $note = null, $subject = null, $group = null) => app(RecordLoadObservation::class)->handle(
        $this->coordinator, $this->world->term->id, $this->modality->id, $this->isc, $subject ?? $this->calculo, $group, $kind, $quantity, $note,
    );
});

it('VC-02: la observación de una materia de CEA le llega a CEA', function () {
    $observation = ($this->record)(LoadObservationKind::MissingGroup, 2);

    expect($observation->department_id)->toBe($this->cea->id)
        ->and($observation->isPending())->toBeTrue()
        ->and($observation->created_by)->toBe($this->coordinator->id)
        ->and($observation->quantity)->toBe(2)
        ->and(Gate::forUser($this->coordinator)->allows('update', $observation))->toBeTrue()
        ->and(Gate::forUser($this->coordinator)->allows('resolve', $observation))->toBeFalse();
});

it('VC-02: «Otra» pide nota y «Falta un grupo» pide cantidad', function () {
    expect(fn () => ($this->record)(LoadObservationKind::Other, null, '  '))->toThrow(ValidationException::class)
        ->and(fn () => ($this->record)(LoadObservationKind::Other, null, str_repeat('a', 501)))->toThrow(ValidationException::class)
        ->and(fn () => ($this->record)(LoadObservationKind::MissingGroup, null))->toThrow(ValidationException::class)
        ->and(fn () => ($this->record)(LoadObservationKind::MissingGroup, 0))->toThrow(ValidationException::class);

    $other = ($this->record)(LoadObservationKind::Other, 7, 'Revisar el turno');

    expect($other->quantity)->toBeNull()
        ->and($other->note)->toBe('Revisar el turno')
        ->and(LoadObservation::query()->count())->toBe(1);
});

it('VC-02: «Falta la materia» solo para una materia del plan sin grupo y sin grupo; el grupo debe ser de la materia y la carrera', function () {
    $plan = StudyPlan::factory()->create(['career_id' => $this->isc->id, 'is_active' => true]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $this->calculo->id, 'semester' => 1]);
    $pooGroup = $this->world->group($this->poo, $this->isc, 'D', 3);
    $otherCareerGroup = $this->world->group($this->poo, $this->world->career('ITIC'), 'X', 3);

    expect(($this->record)(LoadObservationKind::MissingSubject, 1)->kind)->toBe(LoadObservationKind::MissingSubject)
        ->and(fn () => ($this->record)(LoadObservationKind::MissingSubject, 1, null, $this->poo))->toThrow(ValidationException::class)
        ->and(fn () => ($this->record)(LoadObservationKind::MissingSubject, 1, null, $this->calculo, $pooGroup))->toThrow(ValidationException::class)
        ->and(fn () => ($this->record)(LoadObservationKind::ChangeSeats, 10, null, $this->poo, $otherCareerGroup))->toThrow(ValidationException::class)
        ->and(($this->record)(LoadObservationKind::ChangeSeats, 10, null, $this->poo, $pooGroup)->group_id)->toBe($pooGroup->id)
        ->and(($this->record)(LoadObservationKind::ChangeSeats, 10, null, $this->poo)->group_id)->toBeNull();
});

it('VC-02: no edita ni retira una observación atendida', function () {
    $observation = ($this->record)(LoadObservationKind::MissingGroup, 1);
    $edited = app(UpdateLoadObservation::class)->handle($observation, $this->coordinator, LoadObservationKind::ExtraGroup, 2, null);
    expect($edited->kind)->toBe(LoadObservationKind::ExtraGroup)->and($edited->quantity)->toBe(2);

    $observation->update(['resolved_at' => now(), 'resolved_by' => User::factory()->create()->id]);

    expect(fn () => app(UpdateLoadObservation::class)->handle($observation, $this->coordinator, LoadObservationKind::ExtraGroup, 3, null))->toThrow(ValidationException::class, 'La observación ya fue atendida')
        ->and(fn () => app(WithdrawLoadObservation::class)->handle($observation, $this->coordinator))->toThrow(ValidationException::class, 'La observación ya fue atendida');
});

it('VC-02: retirar una observación pendiente la oculta y no se retira dos veces', function () {
    $observation = ($this->record)(LoadObservationKind::MissingGroup, 1);

    $withdrawn = app(WithdrawLoadObservation::class)->handle($observation, $this->coordinator);

    expect($withdrawn->withdrawn_by)->toBe($this->coordinator->id)
        ->and(LoadObservation::query()->visible()->count())->toBe(0)
        ->and(fn () => app(WithdrawLoadObservation::class)->handle($observation, $this->coordinator))->toThrow(ValidationException::class, 'Ya la retiraste')
        ->and(fn () => app(UpdateLoadObservation::class)->handle($observation, $this->coordinator, LoadObservationKind::ExtraGroup, 1, null))->toThrow(ValidationException::class);
});

it('VC-01: validar guarda el resumen y avisa al jefe y al JPD de cada departamento con grupos u observaciones', function () {
    Notification::fake();
    $unit = fn (Department $department) => ['department_id' => $department->id];
    $jefeSc = User::factory()->withRole(Role::JefeDepartamento, $unit($this->world->department))->create();
    $jpdSc = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, ...$unit($this->world->department)])->create();
    $jefeCea = User::factory()->withRole(Role::JefeDepartamento, $unit($this->cea))->create();
    $jefeOtro = User::factory()->withRole(Role::JefeDepartamento, $unit(Department::factory()->create(['code' => 'ZZ'])))->create();
    $this->world->group($this->poo, $this->isc, 'D', 3, [], ['capacity' => 30]);
    ($this->record)(LoadObservationKind::MissingGroup, 1);

    $validation = app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, $this->modality->id, $this->isc);

    expect($validation->summary)->toBe(['subjects' => 1, 'groups' => 1, 'seats' => 30, 'pending_observations' => 1])
        ->and($validation->validated_by)->toBe($this->coordinator->id);
    Notification::assertSentTo($jefeSc, CareerLoadValidated::class);
    Notification::assertSentTo($jpdSc, CareerLoadValidated::class);
    Notification::assertSentTo($jefeCea, CareerLoadValidated::class);
    Notification::assertNotSentTo($jefeOtro, CareerLoadValidated::class);
    Notification::assertNotSentTo($this->coordinator, CareerLoadValidated::class);
});

it('VC-01: validar dos veces deja dos renglones y la vigente es la última', function () {
    $first = app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, $this->modality->id, $this->isc);
    $this->travel(1)->minutes();
    $second = app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, $this->modality->id, $this->isc);

    $latest = LoadValidation::query()->latestFor($this->world->term->id, $this->modality->id, LoadValidationScope::Career, $this->isc->id)->first();

    expect(LoadValidation::query()->count())->toBe(2)
        ->and($latest->id)->toBe($second->id)
        ->and($latest->id)->not->toBe($first->id);
});

it('VC-04: validar no cambia el estado de la carga', function () {
    ($this->record)(LoadObservationKind::MissingGroup, 1);

    app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, $this->modality->id, $this->isc);

    expect($this->world->load->fresh()->status)->toBe(LoadStatus::Staffing);
});

it('VC-02: cambiar a «Falta la materia» repite la regla de registrar y un grupo cancelado no se observa', function () {
    $observation = ($this->record)(LoadObservationKind::MissingGroup, 1);
    expect(fn () => app(UpdateLoadObservation::class)->handle($observation, $this->coordinator, LoadObservationKind::MissingSubject, 1, null))->toThrow(ValidationException::class);

    $plan = StudyPlan::factory()->create(['career_id' => $this->isc->id, 'is_active' => true]);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $this->calculo->id, 'semester' => 1]);
    expect(app(UpdateLoadObservation::class)->handle($observation, $this->coordinator, LoadObservationKind::MissingSubject, 1, null)->kind)->toBe(LoadObservationKind::MissingSubject);

    $cancelled = $this->world->group($this->poo, $this->isc, 'D', 3, [], ['status' => GroupStatus::Cancelled]);
    expect(fn () => ($this->record)(LoadObservationKind::ChangeSeats, 10, null, $this->poo, $cancelled))->toThrow(ValidationException::class);
});

it('VC-02: la cantidad de una observación tiene tope y el grupo se suelta al cambiar de tipo', function () {
    expect(fn () => ($this->record)(LoadObservationKind::MissingGroup, 40000))->toThrow(ValidationException::class, 'no puede pasar');

    $group = $this->world->group($this->calculo, $this->isc, 'B', 1, [], ['capacity' => 30]);
    $observation = ($this->record)(LoadObservationKind::ChangeSeats, 10, null, $this->calculo, $group);
    expect($observation->group_id)->toBe($group->id);

    $updated = app(UpdateLoadObservation::class)->handle($observation, $this->coordinator, LoadObservationKind::MissingGroup, 2, null);

    expect($updated->group_id)->toBeNull();
});

it('VC-01: el aviso de validar pluraliza y lleva el departamento; filtra a observaciones solo si hay', function () {
    Notification::fake();
    $jefeSc = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $jefeCea = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cea->id])->create();
    $this->world->group($this->poo, $this->isc, 'D', 3, [], ['capacity' => 30]);
    ($this->record)(LoadObservationKind::MissingGroup, 1);

    app(ValidateCareerLoad::class)->handle($this->coordinator, $this->world->term->id, $this->modality->id, $this->isc);

    Notification::assertSentTo($jefeCea, CareerLoadValidated::class, function (CareerLoadValidated $notice) use ($jefeCea): bool {
        $message = $notice->message($jefeCea);

        return $message->body === '1 observación pendiente.' && $message->parameters === ['depto' => 'CEA', 'revision' => 'con-observacion'];
    });
    Notification::assertSentTo($jefeSc, CareerLoadValidated::class, function (CareerLoadValidated $notice) use ($jefeSc): bool {
        $message = $notice->message($jefeSc);

        return $message->body === 'Sin observaciones pendientes.' && $message->parameters === ['depto' => 'SC'];
    });
});

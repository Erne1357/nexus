<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Actions\TeachingDepartment\SetGroupTeachingDepartment;
use App\Modules\Scheduling\Events\GroupTeachingDepartmentChanged;
use App\Modules\Scheduling\Jobs\RecomputeScheduleConflicts;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Notifications\TeachingDepartmentChanged;
use App\Modules\Scheduling\Queries\TeachingDepartmentOptionsQuery;
use App\Modules\Scheduling\Rules\LoadEditability;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Jobs\ComputeRankings;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| GD-01 «Departamento que imparte el grupo» (tarea 1.120, confirmado el 8 de diciembre de 2026): cada grupo tiene un
| departamento que lo imparte, por omisión el de su materia. Lo pone la coordinación de la carrera dueña mientras el grupo
| no tenga docente; el grupo pasa a la carga de ese departamento y se avisa a los jefes del de la materia y del que imparte.
*/

beforeEach(function () {
    $this->pres = modalityOf('PRES');
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->term = Term::factory()->create();
    $this->sistemas = Department::factory()->create(['name' => 'Sistemas y Computación']);
    $this->cea = Department::factory()->create(['name' => 'Ciencias Económico Administrativas']);
    $this->basicas = Department::factory()->create(['name' => 'Ciencias Básicas']);
    $this->isic = Career::factory()->create(['code' => 'ISIC', 'department_id' => $this->sistemas->id]);
    $this->loads = collect([$this->sistemas, $this->cea])->mapWithKeys(fn (Department $department): array => [$department->id => AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create([
        'term_id' => $this->term->id, 'modality_id' => $this->pres->id, 'department_id' => $department->id,
    ])]);
    $this->group = Group::factory()->create([
        'term_id' => $this->term->id,
        'campus_id' => $this->campus->id,
        'modality_id' => $this->pres->id,
        'subject_id' => Subject::factory()->create(['code' => 'ACH-2307', 'name' => 'Taller de Ética', 'department_id' => $this->cea->id])->id,
        'owner_career_id' => $this->isic->id,
        'study_plan_id' => StudyPlan::factory()->create(['career_id' => $this->isic->id])->id,
        'code' => 'G',
    ]);
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['career_id' => $this->isic->id])->create(['name' => 'Coordinadora ISIC']);
});

function setTeachingDepartment(Department $department, ?User $actor = null): Group
{
    return app(SetGroupTeachingDepartment::class)->handle(test()->group, $department, $actor ?? test()->coordinator);
}

function teachingDepartmentErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('GD-01: por omisión imparte el departamento de la materia', function () {
    expect($this->group->teaching_department_id)->toBeNull()
        ->and($this->group->teachingDepartmentId())->toBe($this->cea->id)
        ->and(Group::query()->taughtBy($this->cea->id)->pluck('id')->all())->toBe([$this->group->id])
        ->and(Group::query()->taughtBy($this->sistemas->id)->exists())->toBeFalse();
});

it('GD-01: la coordinación pasa el grupo a Sistemas, deja la bitácora y el grupo entra a la carga de Sistemas', function () {
    Event::fake([GroupTeachingDepartmentChanged::class]);

    $group = setTeachingDepartment($this->sistemas);

    $log = Activity::query()->where('subject_id', $this->group->id)->where('description', 'like', 'Cambió el departamento que imparte%')->sole();

    expect($group->fresh()->teaching_department_id)->toBe($this->sistemas->id)
        ->and($group->fresh()->department_id)->toBe($this->cea->id)
        ->and($group->fresh()->teachingDepartmentId())->toBe($this->sistemas->id)
        ->and(Group::query()->taughtBy($this->sistemas->id)->pluck('id')->all())->toBe([$this->group->id])
        ->and(app(LoadEditability::class)->lockLoad($group->fresh())->id)->toBe($this->loads[$this->sistemas->id]->id)
        ->and($log->description)->toBe('Cambió el departamento que imparte el grupo G de Ciencias Económico Administrativas a Sistemas y Computación')
        ->and($log->causer_id)->toBe($this->coordinator->id);
    Event::assertDispatched(GroupTeachingDepartmentChanged::class, fn (GroupTeachingDepartmentChanged $event): bool => $event->fromDepartmentId === $this->cea->id && $event->toDepartmentId === $this->sistemas->id);
});

it('GD-01: volver al departamento de la materia guarda la omisión (nulo)', function () {
    setTeachingDepartment($this->sistemas);
    setTeachingDepartment($this->cea);

    expect($this->group->fresh()->teaching_department_id)->toBeNull()
        ->and($this->group->fresh()->teachingDepartmentId())->toBe($this->cea->id);
});

it('GD-01: al mismo departamento no escribe ni avisa', function () {
    Event::fake([GroupTeachingDepartmentChanged::class]);

    setTeachingDepartment($this->cea);

    expect(Activity::query()->where('subject_id', $this->group->id)->where('description', 'like', 'Cambió el departamento%')->exists())->toBeFalse();
    Event::assertNotDispatched(GroupTeachingDepartmentChanged::class);
});

it('GD-01: con docente no se cambia', function () {
    $this->group->update(['teacher_id' => Teacher::factory()->create()->id]);

    expect(teachingDepartmentErrors(fn () => setTeachingDepartment($this->sistemas))['teaching_department'])
        ->toBe(['Ya tiene docente: el departamento que lo imparte solo se cambia mientras no tenga (GD-01).'])
        ->and($this->group->fresh()->teaching_department_id)->toBeNull();
});

it('GD-01: el departamento nuevo debe estar activo y tener carga editable en el periodo y la modalidad', function () {
    $sinCarga = teachingDepartmentErrors(fn () => setTeachingDepartment($this->basicas));
    $this->loads[$this->sistemas->id]->update(['status' => LoadStatus::Closed]);
    $cerrada = teachingDepartmentErrors(fn () => setTeachingDepartment($this->sistemas));
    $this->cea->update(['is_active' => false]);
    $inactivo = teachingDepartmentErrors(fn () => setTeachingDepartment($this->cea));

    expect($sinCarga['teaching_department'][0])->toBe('Ciencias Básicas no tiene carga en Presencial en este periodo: no se editan grupos.')
        ->and($cerrada['teaching_department'][0])->toContain('La carga de Sistemas y Computación en Presencial')
        ->and($inactivo)->toBe([])
        ->and($this->group->fresh()->teaching_department_id)->toBeNull();

    $this->loads[$this->sistemas->id]->update(['status' => LoadStatus::Staffing]);
    setTeachingDepartment($this->sistemas);
    $this->cea->update(['is_active' => false]);

    expect(teachingDepartmentErrors(fn () => setTeachingDepartment($this->cea))['teaching_department'])->toBe(['Ciencias Económico Administrativas está inactivo: no puede impartir el grupo.']);
});

it('GD-01: con salón en alguna sesión primero se quita', function () {
    $room = Room::factory()->create(['building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id, 'department_id' => $this->cea->id]);
    GroupSession::factory()->for($this->group)->on(1, '13:00', '14:00')->create(['room_id' => $room->id]);

    expect(teachingDepartmentErrors(fn () => setTeachingDepartment($this->sistemas))['teaching_department'])
        ->toBe(['El grupo G tiene salón en 1 sesión: quítalo antes de cambiar el departamento que lo imparte.']);
});

it('GD-01: avisa a los jefes del departamento de la materia y del que imparte, recalcula choques y los rankings de los dos', function () {
    Queue::fake([RecomputeScheduleConflicts::class, ComputeRankings::class]);
    Notification::fake();
    $jefeSistemas = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create();
    $jefeCea = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cea->id])->create();
    $jefeBasicas = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->basicas->id])->create();

    setTeachingDepartment($this->sistemas);

    Notification::assertSentTo([$jefeSistemas, $jefeCea], TeachingDepartmentChanged::class);
    Notification::assertSentToTimes($jefeSistemas, TeachingDepartmentChanged::class, 1);
    Notification::assertNotSentTo([$jefeBasicas, $this->coordinator], TeachingDepartmentChanged::class);
    Notification::assertSentTo($jefeCea, TeachingDepartmentChanged::class, fn (TeachingDepartmentChanged $notice): bool => $notice->message($jefeCea)->title === 'ISIC: ACH-2307 Taller de Ética G lo imparte ahora Sistemas y Computación');
    Queue::assertPushed(RecomputeScheduleConflicts::class, fn (RecomputeScheduleConflicts $job): bool => $job->termId === $this->term->id && $job->modalityId === $this->pres->id);
    Queue::assertPushed(ComputeRankings::class, fn (ComputeRankings $job): bool => $job->departmentId === $this->cea->id);
    Queue::assertPushed(ComputeRankings::class, fn (ComputeRankings $job): bool => $job->departmentId === $this->sistemas->id);
});

it('GD-01: lo pone la coordinación de la carrera dueña o el admin; no la de otra carrera ni el jefe', function () {
    $otra = User::factory()->withRole(Role::Coordinador, ['career_id' => Career::factory()->create(['department_id' => $this->sistemas->id])->id])->create();
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sistemas->id])->create();

    expect(Gate::forUser($this->coordinator)->allows('setTeachingDepartment', $this->group))->toBeTrue()
        ->and(Gate::forUser(User::factory()->admin()->create())->allows('setTeachingDepartment', $this->group))->toBeTrue()
        ->and(Gate::forUser($otra)->allows('setTeachingDepartment', $this->group))->toBeFalse()
        ->and(Gate::forUser($jefe)->allows('setTeachingDepartment', $this->group))->toBeFalse();
});

it('GD-01: las opciones son la materia primero, luego la carrera y los departamentos con carga editable', function () {
    $options = app(TeachingDepartmentOptionsQuery::class)->for($this->group);

    expect($options->pluck('id')->all())->toBe([$this->cea->id, $this->sistemas->id])
        ->and(TeachingDepartmentOptionsQuery::blockedReason($this->group))->toBeNull();
});

it('GD-01: las observaciones pendientes del grupo pasan al departamento que imparte y se quita su marca de revisado', function () {
    $subjectId = $this->group->subject_id;
    $base = ['term_id' => $this->term->id, 'modality_id' => $this->pres->id, 'career_id' => $this->isic->id, 'subject_id' => $subjectId, 'department_id' => $this->cea->id];
    $pendiente = LoadObservation::factory()->create([...$base, 'group_id' => $this->group->id, 'kind' => LoadObservationKind::ChangeSeats, 'quantity' => 5]);
    $atendida = LoadObservation::factory()->create([...$base, 'group_id' => $this->group->id, 'kind' => LoadObservationKind::ChangeSeats, 'quantity' => 5, 'resolved_at' => now(), 'resolved_by' => $this->coordinator->id, 'resolution_note' => 'Listo']);
    $sinGrupo = LoadObservation::factory()->create($base);
    LoadGroupReview::factory()->create(['group_id' => $this->group->id]);

    setTeachingDepartment($this->sistemas);

    expect($pendiente->fresh()->department_id)->toBe($this->sistemas->id)
        ->and($atendida->fresh()->department_id)->toBe($this->cea->id)
        ->and($sinGrupo->fresh()->department_id)->toBe($this->cea->id)
        ->and(LoadGroupReview::query()->where('group_id', $this->group->id)->exists())->toBeFalse();
});

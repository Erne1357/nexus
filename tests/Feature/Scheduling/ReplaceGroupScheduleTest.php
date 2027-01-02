<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\AgreementStatus;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Actions\Sessions\GroupScheduleResult;
use App\Modules\Scheduling\Actions\Sessions\ReplaceGroupSchedule;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

// Estas pruebas piden préstamos de salón, apagados por omisión (tarea 1.53).
beforeEach(fn () => roomLoans());

/*
| ReplaceGroupSchedule (D4, «Cajón del grupo»): el «Guardar» del cajón del grupo. Recibe el horario completo del grupo
| (un renglón por horario: días, inicio, fin y tipo) y un salón para todas sus sesiones, y lo escribe de una vez con
| ReplaceGroupSessions: solo lo diferente, con HC-01 y HC-02 revisados antes (si un día choca no cambia nada y el error
| lo nombra), los préstamos de salón al tamaño de las sesiones (HC-10) y una sola bitácora.
*/

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->term = Term::factory()->create();
    $this->campus = Campus::factory()->create();
    $this->department = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->owner = Department::factory()->create(['code' => 'CB', 'name' => 'Ciencias Básicas']);
    $this->load = AcademicLoad::factory()->inStatus(LoadStatus::Proposed)->create([
        'term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->department->id,
    ]);
    $this->teacher = Teacher::factory()->create();
    $this->building = Building::factory()->create(['campus_id' => $this->campus->id]);
    $this->room = Room::factory()->create(['building_id' => $this->building->id, 'code' => 'LC-110']);
    $this->group = scheduleGroup('3C');
});

function scheduleGroup(string $code): Group
{
    return Group::factory()->create([
        'term_id' => test()->term->id,
        'campus_id' => test()->campus->id,
        'subject_id' => Subject::factory()->create(['department_id' => test()->department->id, 'theory_hours' => 4, 'practice_hours' => 0])->id,
        'teacher_id' => test()->teacher->id,
        'code' => $code,
    ]);
}

/**
 * @param  list<int>  $days
 * @return array{days: list<int>, starts_at: string, ends_at: string, kind: SessionKind, room_id: ?string}
 */
function scheduleRow(array $days, string $startsAt, string $endsAt, SessionKind $kind = SessionKind::Teoria, ?Room $room = null): array
{
    return ['days' => $days, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'kind' => $kind, 'room_id' => $room?->id];
}

/**
 * @param  list<array{days: list<int>, starts_at: string, ends_at: string, kind: SessionKind}>  $rows
 */
function replaceSchedule(array $rows, ?Room $room, ?Group $group = null): GroupScheduleResult
{
    return app(ReplaceGroupSchedule::class)->handle($group ?? test()->group, $rows, $room, test()->user);
}

/**
 * @return list<string>
 */
function scheduleOf(Group $group): array
{
    return $group->sessions()->orderBy('day')->orderBy('starts_at')->get()
        ->map(fn (GroupSession $session): string => "{$session->day} ".substr($session->starts_at, 0, 5).'-'.substr($session->ends_at, 0, 5).' '.$session->kind->value.($session->room_id ? ' '.Room::find($session->room_id)->code : ''))
        ->all();
}

it('cambia lunes a jueves de 9:00 a 10:00 por 10:00 a 11:00 y deja las 4 sesiones en el salón para todas, con una bitácora y un aviso', function () {
    Event::fake([GroupScheduleChanged::class]);
    foreach ([1, 2, 3, 4] as $day) {
        GroupSession::factory()->for($this->group)->on($day, '09:00', '10:00')->create();
    }

    $result = replaceSchedule([scheduleRow([1, 2, 3, 4], '10:00', '11:00', room: Room::factory()->create(['building_id' => $this->building->id]))], $this->room);

    expect(scheduleOf($this->group))->toBe(['1 10:00-11:00 teoria LC-110', '2 10:00-11:00 teoria LC-110', '3 10:00-11:00 teoria LC-110', '4 10:00-11:00 teoria LC-110'])
        ->and($result->changed)->toBeTrue()
        ->and($result->loanRequested)->toBeFalse()
        ->and(Activity::query()->where('event', 'sessions_replaced')->where('subject_id', $this->group->id)->count())->toBe(1);
    Event::assertDispatchedTimes(GroupScheduleChanged::class, 1);
});

it('HC-10: un salón de otro departamento queda en todas las sesiones y pide su préstamo para cada día', function () {
    $foreign = Room::factory()->create(['building_id' => $this->building->id, 'code' => 'LC-201', 'department_id' => $this->owner->id]);

    $result = replaceSchedule([scheduleRow([1, 2, 3, 4], '10:00', '11:00')], $foreign);

    $loans = InterdepartmentalAgreement::query()->where('group_id', $this->group->id)->where('room_id', $foreign->id)->orderBy('day')->get();

    expect($result->loanRequested)->toBeTrue()
        ->and($loans->pluck('day')->all())->toBe([1, 2, 3, 4])
        ->and($loans->pluck('status')->unique()->all())->toBe([AgreementStatus::Proposed])
        ->and($loans->pluck('to_department_id')->unique()->all())->toBe([$this->owner->id]);
});

it('HC-02: si el salón está ocupado el jueves no cambia nada y el error nombra el día', function () {
    foreach ([1, 2, 3, 4] as $day) {
        GroupSession::factory()->for($this->group)->on($day, '09:00', '10:00')->create();
    }
    $other = scheduleGroup('3A');
    $other->update(['teacher_id' => Teacher::factory()->create()->id]);
    GroupSession::factory()->for($other)->inRoom($this->room)->on(4, '10:00', '11:00')->create();
    $before = scheduleOf($this->group);

    expect(fn () => replaceSchedule([scheduleRow([1, 2, 3, 4], '10:00', '11:00')], $this->room))
        ->toThrow(ValidationException::class, 'jueves');
    expect(scheduleOf($this->group))->toBe($before);
});

it('HC-01: si el docente ya da clase el martes a esa hora no cambia nada y el error nombra el día', function () {
    GroupSession::factory()->for(scheduleGroup('3B'))->on(2, '10:00', '11:00')->create();

    expect(fn () => replaceSchedule([scheduleRow([1, 2, 3, 4], '10:00', '11:00')], null))
        ->toThrow(ValidationException::class, 'martes');
    expect(scheduleOf($this->group))->toBe([]);
});

it('sin salón para todas, cada horario conserva el suyo y dos horarios distintos se escriben juntos', function () {
    $lab = Room::factory()->create(['building_id' => $this->building->id, 'code' => 'CC-05']);
    foreach ([1, 2, 3] as $day) {
        GroupSession::factory()->for($this->group)->inRoom($this->room)->on($day, '09:00', '10:00')->create();
    }
    GroupSession::factory()->for($this->group)->practica()->inRoom($lab)->on(5, '12:00', '13:00')->create();

    replaceSchedule([scheduleRow([1, 2, 3], '11:00', '12:00', room: $this->room), scheduleRow([5], '12:00', '14:00', SessionKind::Practica, $lab)], null);

    expect(scheduleOf($this->group))->toBe(['1 11:00-12:00 teoria LC-110', '2 11:00-12:00 teoria LC-110', '3 11:00-12:00 teoria LC-110', '5 12:00-14:00 practica CC-05']);
});

it('sin cambios no escribe ni deja bitácora', function () {
    foreach ([1, 2] as $day) {
        GroupSession::factory()->for($this->group)->inRoom($this->room)->on($day, '09:00', '10:00')->create();
    }

    $result = replaceSchedule([scheduleRow([1, 2], '09:00', '10:00')], $this->room);

    expect($result->changed)->toBeFalse()
        ->and(Activity::query()->where('event', 'sessions_replaced')->count())->toBe(0);
});

it('con la carga cerrada LoadEditability lo impide y no cambia nada', function () {
    GroupSession::factory()->for($this->group)->on(1, '09:00', '10:00')->create();
    $this->load->update(['status' => LoadStatus::Closed]);

    expect(fn () => replaceSchedule([scheduleRow([1], '10:00', '11:00')], $this->room))->toThrow(ValidationException::class);
    expect(scheduleOf($this->group))->toBe(['1 09:00-10:00 teoria']);
});

it('pide al menos un día', function () {
    expect(fn () => replaceSchedule([scheduleRow([], '10:00', '11:00')], null))->toThrow(ValidationException::class, 'Marque al menos un día');
});

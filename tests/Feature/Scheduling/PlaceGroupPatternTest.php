<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Actions\Sessions\PatternResult;
use App\Modules\Scheduling\Actions\Sessions\PlaceGroupPattern;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| PlaceGroupPattern (D3, «Colocar por patrón»; reglas-de-negocio.md, "Editor de horarios"): coloca un bloque del perfil
| de la modalidad en cada día marcado a la misma hora (PS-01, PS-02), cada día con PlaceGroupSession y el tipo que sigue
| (teoría hasta cubrir la de la materia y luego práctica, PS-05). Un día que la base no guarda (HC-01, HC-02, encimarse
| con el mismo grupo, HC-04) se salta con su mensaje y los demás se guardan; si ninguno cabe, no queda nada.
*/

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->term = Term::factory()->create();
    $this->campus = Campus::factory()->create(['name' => 'Campus II']);
    $this->department = Department::factory()->create(['name' => 'Sistemas y Computación']);
    AcademicLoad::factory()->inStatus(LoadStatus::Proposed)->create([
        'term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->department->id,
    ]);
    $this->group = patternGroup(theory: 4);
});

function patternGroup(int $theory, int $practice = 0): Group
{
    return Group::factory()->create([
        'term_id' => test()->term->id,
        'campus_id' => test()->campus->id,
        'subject_id' => Subject::factory()->create(['name' => 'Cálculo Diferencial', 'department_id' => test()->department->id, 'theory_hours' => $theory, 'practice_hours' => $practice])->id,
        'code' => 'D',
    ]);
}

/**
 * @param  list<int>  $days
 */
function placePattern(Group $group, array $days, string $startsAt): PatternResult
{
    return app(PlaceGroupPattern::class)->handle($group, $days, $startsAt, test()->user);
}

/**
 * Las sesiones del grupo como «día inicio-fin tipo».
 *
 * @return list<string>
 */
function patternSessionsOf(Group $group): array
{
    return $group->sessions()->orderBy('day')->orderBy('starts_at')->get()
        ->map(fn (GroupSession $session): string => "{$session->day} ".substr($session->starts_at, 0, 5).'-'.substr($session->ends_at, 0, 5)." {$session->kind->value}")
        ->all();
}

/**
 * Un docente del grupo que ya da otra materia a las 10:00 los días dados (HC-01).
 *
 * @param  list<int>  $days
 */
function patternTeacherBusy(Group $group, array $days): void
{
    $teacher = Teacher::factory()->create(['name' => 'Ana Pérez']);
    $group->update(['teacher_id' => $teacher->id]);
    $busy = Group::factory()->create(['term_id' => test()->term->id, 'teacher_id' => $teacher->id, 'code' => 'F',
        'subject_id' => Subject::factory()->create(['name' => 'Química'])->id]);

    foreach ($days as $day) {
        GroupSession::factory()->for($busy)->on($day, '10:00', '11:00')->create();
    }
}

it('coloca un grupo de 4 h de lunes a jueves a la misma hora (PS-01), una sesión de un bloque por día', function () {
    $result = placePattern($this->group, [1, 2, 3, 4], '10:00');

    expect($result->placed)->toBe([1, 2, 3, 4])
        ->and($result->skipped)->toBe([])
        ->and(patternSessionsOf($this->group))->toBe(['1 10:00-11:00 teoria', '2 10:00-11:00 teoria', '3 10:00-11:00 teoria', '4 10:00-11:00 teoria'])
        ->and(array_map(fn (GroupSession $session): int => $session->day, $result->sessions))->toBe([1 => 1, 2 => 2, 3 => 3, 4 => 4]);
});

it('el patrón avisa un solo cambio de horario aunque coloque cinco días', function () {
    $group = patternGroup(theory: 3, practice: 2);
    Event::fake([GroupScheduleChanged::class]);

    placePattern($group, [1, 2, 3, 4, 5], '10:00');

    Event::assertDispatchedTimes(GroupScheduleChanged::class, 1);
    Event::assertDispatched(GroupScheduleChanged::class, fn (GroupScheduleChanged $event): bool => $event->group->is($group) && $event->timesChanged);
});

it('si ningún día se guarda, no avisa cambio de horario', function () {
    patternTeacherBusy($this->group, [1, 2]);
    Event::fake([GroupScheduleChanged::class]);

    placePattern($this->group, [1, 2], '10:00');

    Event::assertNotDispatched(GroupScheduleChanged::class);
});

it('deja la bitácora de cada sesión y no agrega otra por el patrón', function () {
    placePattern($this->group, [1, 2, 3, 4], '10:00');

    expect(Activity::query()->where('subject_id', $this->group->id)->pluck('event')->all())->toBe(array_fill(0, 4, 'session_placed'));
});

it('salta el día con choque de docente HC-01 y coloca los demás', function () {
    patternTeacherBusy($this->group, [4]);

    $result = placePattern($this->group, [1, 2, 3, 4], '10:00');

    expect($result->placed)->toBe([1, 2, 3])
        ->and($result->skipped)->toBe([4 => 'Ana Pérez ya da Química, grupo F el jueves de 10:00 a 11:00.'])
        ->and(patternSessionsOf($this->group))->toBe(['1 10:00-11:00 teoria', '2 10:00-11:00 teoria', '3 10:00-11:00 teoria']);
});

it('no guarda nada si todos los días chocan con HC-01: nada queda a medias', function () {
    patternTeacherBusy($this->group, [1, 2, 3, 4]);

    $result = placePattern($this->group, [1, 2, 3, 4], '10:00');

    expect($result->placed)->toBe([])
        ->and(array_keys($result->skipped))->toBe([1, 2, 3, 4])
        ->and($result->sessions)->toBe([])
        ->and($result->validation)->toBeNull()
        ->and($this->group->sessions()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'like', 'session_%')->count())->toBe(0);
});

it('no repite días donde el grupo ya tiene sesión: a la misma hora la salta con el mensaje del grupo', function () {
    foreach ([1, 2] as $day) {
        GroupSession::factory()->for($this->group)->on($day, '10:00', '11:00')->create();
    }

    $result = placePattern($this->group, [1, 2, 3, 4], '10:00');

    expect($result->placed)->toBe([3, 4])
        ->and($result->skipped)->toBe([
            1 => 'El grupo D ya tiene sesión el lunes de 10:00 a 11:00: no se encima otra.',
            2 => 'El grupo D ya tiene sesión el martes de 10:00 a 11:00: no se encima otra.',
        ])
        ->and(patternSessionsOf($this->group))->toBe(['1 10:00-11:00 teoria', '2 10:00-11:00 teoria', '3 10:00-11:00 teoria', '4 10:00-11:00 teoria']);
});

it('HC-04: salta el día que la modalidad no trae y la hora fuera de su ventana', function () {
    $result = placePattern($this->group, [5, 6], '10:00');

    expect($result->placed)->toBe([5])
        ->and($result->skipped)->toBe([6 => 'HC-04: Presencial no da clases el sábado (lunes a viernes, 7:00 a 21:00).']);

    $late = placePattern($this->group, [1, 2], '21:00');

    expect($late->placed)->toBe([])
        ->and(array_unique($late->skipped))->toBe([1 => 'HC-04: la sesión debe caer dentro del horario de Presencial (lunes a viernes, 7:00 a 21:00).'])
        ->and(patternSessionsOf($this->group))->toBe(['5 10:00-11:00 teoria']);
});

it('coloca teoría hasta cubrir la de la materia y luego práctica (PS-05)', function () {
    $group = patternGroup(theory: 3, practice: 2);

    placePattern($group, [1, 2, 3, 4, 5], '10:00');

    expect(patternSessionsOf($group))->toBe(['1 10:00-11:00 teoria', '2 10:00-11:00 teoria', '3 10:00-11:00 teoria', '4 10:00-11:00 practica', '5 10:00-11:00 practica']);
});

it('el tipo sigue lo que de verdad se guardó: el día saltado no cuenta como teoría', function () {
    $group = patternGroup(theory: 2, practice: 1);
    patternTeacherBusy($group, [1]);

    $result = placePattern($group, [1, 2, 3], '10:00');

    expect($result->placed)->toBe([2, 3])
        ->and(patternSessionsOf($group))->toBe(['2 10:00-11:00 teoria', '3 10:00-11:00 teoria']);
});

it('devuelve la validación del grupo con la foto de después del último día', function () {
    $result = placePattern($this->group, [1, 2, 3, 4], '10:00');

    expect($result->validation)->not->toBeNull()
        ->and($result->validation->forRule('HC-12'))->toBe([]);
});

it('una falla que no es del validador deshace todo el patrón', function () {
    GroupSession::creating(function (GroupSession $creating): void {
        if (GroupSession::query()->where('group_id', $creating->group_id)->count() === 2) {
            throw new RuntimeException('Se cae la base a medio patrón.');
        }
    });

    expect(fn () => placePattern($this->group, [1, 2, 3, 4], '10:00'))->toThrow(RuntimeException::class)
        ->and($this->group->sessions()->count())->toBe(0);
});

it('con la carga cerrada da un solo motivo y no guarda nada, en vez de repetirlo por día', function () {
    AcademicLoad::query()->update(['status' => LoadStatus::Closed]);

    expect(fn () => placePattern($this->group, [1, 2, 3, 4, 5], '10:00'))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors()['session'])
            ->toBe(['La carga de Sistemas y Computación en Presencial ya está cerrada: no se editan horarios.']))
        ->and($this->group->sessions()->count())->toBe(0);
});

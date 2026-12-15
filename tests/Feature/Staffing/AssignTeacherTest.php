<?php

use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Actions\SetRuleState;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherAvailability;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Staffing\Actions\AssignTeacher;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\StaffingRanking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| AssignTeacher: asigna el docente de un grupo y deja el historial (HC-16; reglas-de-negocio.md, "Ranking docente").
| Solo con la carga en `staffing` o `adjusting` (confirmado el 7 de noviembre de 2026).
*/

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
    $this->group = Group::factory()->create(['code' => 'D']);
    GroupSession::factory()->for($this->group)->on(1, '10:00', '12:00')->create();
    $this->load = AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create([
        'term_id' => $this->group->term_id,
        'modality_id' => $this->group->modality_id,
        'department_id' => $this->group->department_id,
    ]);
    $this->teachers = collect(range(1, 3))->map(function (int $rank): Teacher {
        $teacher = Teacher::factory()->create();
        TeacherPosition::factory()->for($teacher)->tiempoCompleto()->create();
        StaffingRanking::factory()->create(['group_id' => $this->group->id, 'teacher_id' => $teacher->id, 'rank' => $rank]);

        return $teacher;
    });
});

function assignTeacher(Group $group, Teacher $teacher, User $actor, ?string $reason = null): GroupTeacherAssignment
{
    return app(AssignTeacher::class)->handle($group, $teacher, $actor, $reason);
}

function assignmentErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('asigna al primer lugar sin motivo, deja el historial y la bitácora', function () {
    $assignment = assignTeacher($this->group, $this->teachers[0], $this->actor);

    $entry = Activity::query()->where('event', 'teacher_assigned')->sole();

    expect($this->group->fresh()->teacher_id)->toBe($this->teachers[0]->id)
        ->and($assignment)
        ->group_id->toBe($this->group->id)
        ->teacher_id->toBe($this->teachers[0]->id)
        ->term_id->toBe($this->group->term_id)
        ->modality_id->toBe($this->group->modality_id)
        ->assigned_by->toBe($this->actor->id)
        ->ranking_position_at_assignment->toBe(1)
        ->ranking_size_at_assignment->toBe(3)
        ->reason->toBeNull()
        ->replaced_at->toBeNull()
        ->and($entry->causer->is($this->actor))->toBeTrue()
        ->and($entry->subject->is($this->group))->toBeTrue()
        ->and($entry->properties['position'])->toBe('lugar 1 de 3');
});

it('la asignación copia la modalidad de su grupo (ampliación de la ronda 2)', function () {
    $ead = Modality::query()->where('code', 'EAD')->sole();
    $ead->update(['is_active' => true]);
    $this->group->update(['modality_id' => $ead->id]);
    $this->load->update(['modality_id' => $ead->id]);

    $assignment = assignTeacher($this->group, $this->teachers[0], $this->actor);

    expect($assignment->fresh()->modality->code)->toBe('EAD');
});

it('HC-16: rechaza al tercer lugar sin motivo y no escribe nada', function () {
    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[2], $this->actor, '   '));

    expect($errors['reason'])->toBe(['Ocupa el lugar 3 de 3: escribe por qué no eliges al primer lugar (HC-16).'])
        ->and($this->group->fresh()->teacher_id)->toBeNull()
        ->and(GroupTeacherAssignment::query()->count())->toBe(0);
});

it('HC-16: acepta al tercer lugar con motivo y guarda «3 de N»', function () {
    $assignment = assignTeacher($this->group, $this->teachers[2], $this->actor, '  Prefiere este grupo.  ');

    expect($assignment)
        ->ranking_position_at_assignment->toBe(3)
        ->ranking_size_at_assignment->toBe(3)
        ->reason->toBe('Prefiere este grupo.')
        ->and(Activity::query()->where('event', 'teacher_assigned')->sole()->properties['reason'])->toBe('Prefiere este grupo.');
});

it('HC-16: un docente fuera del ranking pide motivo y queda sin lugar', function () {
    $outsider = Teacher::factory()->create();
    TeacherPosition::factory()->for($outsider)->tiempoCompleto()->create();

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $outsider, $this->actor));
    $assignment = assignTeacher($this->group, $outsider, $this->actor, 'Es el único con la especialidad.');

    expect($errors['reason'])->toBe(['No está en el ranking del grupo: escribe el motivo (HC-16).'])
        ->and($assignment->ranking_position_at_assignment)->toBeNull()
        ->and($assignment->ranking_size_at_assignment)->toBe(3);
});

it('rechaza si la carga no está en asignación ni ajustes y acepta en ajustes', function () {
    $this->load->update(['status' => LoadStatus::Proposed]);

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors['group'])->toBe(['La carga está en Propuesta: los docentes se asignan en Asignación, Ajustes o Re-análisis.'])
        ->and($this->group->fresh()->teacher_id)->toBeNull();

    $this->load->update(['status' => LoadStatus::Adjusting]);

    expect(assignTeacher($this->group, $this->teachers[0], $this->actor)->exists)->toBeTrue();
});

it('asigna docentes con la carga en re-análisis', function () {
    $this->load->update(['status' => LoadStatus::Reanalysis]);

    expect(assignTeacher($this->group, $this->teachers[0], $this->actor)->exists)->toBeTrue();
});

it('rechaza a un docente inactivo', function () {
    $this->teachers[0]->update(['is_active' => false]);

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors)->toHaveKey('teacher')
        ->and(GroupTeacherAssignment::query()->count())->toBe(0);
});

it('HC-01: rechaza al docente que ya da clase a esa hora y no escribe nada', function () {
    $busy = Group::factory()->create(['term_id' => $this->group->term_id, 'campus_id' => $this->group->campus_id, 'teacher_id' => $this->teachers[0]->id, 'code' => 'F']);
    GroupSession::factory()->for($busy)->on(1, '11:00', '13:00')->create();

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors)->toHaveKey('teacher')
        ->and($this->group->fresh()->teacher_id)->toBeNull()
        ->and(GroupTeacherAssignment::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'teacher_assigned')->count())->toBe(0);
});

it('al reemplazar el docente marca la asignación anterior como reemplazada', function () {
    $first = assignTeacher($this->group, $this->teachers[0], $this->actor);
    $second = assignTeacher($this->group, $this->teachers[1], $this->actor, 'Cambio de plantilla.');

    expect($first->fresh())
        ->replaced_at->not->toBeNull()
        ->replaced_by->toBe($this->actor->id)
        ->and($second->fresh()->replaced_at)->toBeNull()
        ->and($this->group->fresh()->teacher_id)->toBe($this->teachers[1]->id)
        ->and(GroupTeacherAssignment::query()->current()->where('group_id', $this->group->id)->count())->toBe(1);
});

it('asignar otra vez al mismo docente no cambia nada ni deja otra fila', function () {
    $first = assignTeacher($this->group, $this->teachers[0], $this->actor);
    $again = assignTeacher($this->group, $this->teachers[0], $this->actor);

    expect($again->is($first))->toBeTrue()
        ->and(GroupTeacherAssignment::query()->count())->toBe(1)
        ->and(Activity::query()->where('event', 'teacher_assigned')->count())->toBe(1);
});

it('toma la carga con FOR SHARE antes de revisar su estado y de bloquear el grupo', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = mb_strtolower($query->sql);
    });

    assignTeacher($this->group, $this->teachers[0], $this->actor);

    $lockLoad = collect($queries)->search(fn (string $sql) => str_contains($sql, 'academic_loads') && str_contains($sql, 'for share'));
    $lockGroup = collect($queries)->search(fn (string $sql) => str_contains($sql, 'from "groups"') && str_contains($sql, 'for update'));

    expect($lockLoad)->not->toBeFalse()
        ->and($lockGroup)->not->toBeFalse()
        ->and($lockLoad)->toBeLessThan($lockGroup);
});

function assignTeacherSelection(AcademicLoad $load, SelectionStatus $status): Selection
{
    $selection = Selection::factory()->create([
        'term_id' => $load->term_id, 'modality_id' => $load->modality_id, 'department_id' => $load->department_id, 'status' => $status,
    ]);
    $selection->loads()->attach($load->id);

    return $selection;
}

it('con selección viva el jefe asigna sin motivo de HC-16 y HC-08 no veta', function (SelectionStatus $status) {
    assignTeacherSelection($this->load, $status);
    $short = Teacher::factory()->create();
    TeacherPosition::factory()->for($short)->asignatura(1)->create();

    $third = assignTeacher($this->group, $this->teachers[2], $this->actor);
    $outsider = assignTeacher($this->group, $short, $this->actor);

    expect($third)->ranking_position_at_assignment->toBe(3)->reason->toBe(AssignTeacher::SELECTION_REASON)
        ->and($outsider)->ranking_position_at_assignment->toBeNull()->reason->toBe(AssignTeacher::SELECTION_REASON)
        ->and($this->group->fresh()->teacher_id)->toBe($short->id);
})->with([
    'publicada' => [SelectionStatus::Published],
    'en curso' => [SelectionStatus::Running],
    'ronda extra' => [SelectionStatus::ExtraRound],
]);

it('con selección viva HC-01 sigue siendo duro para el jefe', function () {
    assignTeacherSelection($this->load, SelectionStatus::Running);
    $busy = Group::factory()->create(['term_id' => $this->group->term_id, 'campus_id' => $this->group->campus_id, 'teacher_id' => $this->teachers[0]->id, 'code' => 'F']);
    GroupSession::factory()->for($busy)->on(1, '11:00', '13:00')->create();

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors)->toHaveKey('teacher')
        ->and($this->group->fresh()->teacher_id)->toBeNull();
});

it('con selección viva HC-09 sigue siendo duro para el jefe', function () {
    assignTeacherSelection($this->load, SelectionStatus::Running);
    TeacherAvailability::factory()->create(['teacher_id' => $this->teachers[0]->id, 'term_id' => $this->group->term_id, 'day' => 1, 'starts_at' => '10:00', 'ends_at' => '11:00']);

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors)->toHaveKey('teacher')
        ->and($this->group->fresh()->teacher_id)->toBeNull()
        ->and(GroupTeacherAssignment::query()->count())->toBe(0);
});

it('HC-08: sin selección viva HC-16 se exige, pero pasar la banda de horas ya no veta: asigna con el aviso del oficio pendiente', function (SelectionStatus $status) {
    assignTeacherSelection($this->load, $status);
    $short = Teacher::factory()->create();
    TeacherPosition::factory()->for($short)->asignatura(1)->create();

    $reason = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[2], $this->actor));
    [$assignment, $notice] = app(AssignTeacher::class)->handleWithNotice($this->group, $short, $this->actor, 'Es el único disponible.');
    $validator = app(ScheduleValidator::class);
    $validator->forget();
    $term = $this->group->term;

    expect($reason)->toHaveKey('reason')
        ->and($assignment->teacher_id)->toBe($short->id)
        ->and($this->group->fresh()->teacher_id)->toBe($short->id)
        ->and($validator->validateTeacher($short, $term)->hasHard())->toBeFalse()
        ->and($validator->teacherHoursNotice($short, $term))->toStartWith('Pasa su banda de horas frente a grupo (1 h, de 0 a 3): lleva ')
        ->and($validator->teacherHoursNotice($short, $term))->toEndWith('h extra · honorarios por autorizar (jefe de depto).')
        ->and($notice)->toBe($short->name.' '.lcfirst((string) $validator->teacherHoursNotice($short, $term)));
})->with([
    'borrador' => [SelectionStatus::Draft],
    'cancelada' => [SelectionStatus::Cancelled],
]);

it('HC-16 con la selección de la carga terminada: el jefe asigna sin motivo (el orden reemplaza al ranking) y HC-08 ya no veta (tarea 1.50)', function () {
    assignTeacherSelection($this->load, SelectionStatus::Finished);
    $short = Teacher::factory()->create();
    TeacherPosition::factory()->for($short)->asignatura(1)->create();

    $third = assignTeacher($this->group, $this->teachers[2], $this->actor);
    $hours = assignTeacher($this->group, $short, $this->actor, 'Es el único disponible.');

    expect($third)->ranking_position_at_assignment->toBe(3)->reason->toBe(AssignTeacher::SELECTION_REASON)
        ->and($hours->teacher_id)->toBe($short->id)
        ->and($this->group->fresh()->teacher_id)->toBe($short->id);
});

it('una selección viva de otra carga no cambia las reglas del grupo', function () {
    $other = AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create(['term_id' => $this->group->term_id, 'modality_id' => $this->group->modality_id]);
    assignTeacherSelection($other, SelectionStatus::Running);

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[2], $this->actor));

    expect($errors)->toHaveKey('reason');
});

it('1.62: con la carga en borrador NO se asigna docente aunque sí se editen horarios y salones (confirmado el 26 de noviembre de 2026)', function () {
    $this->load->update(['status' => LoadStatus::Draft]);

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors['group'])->toBe(['La carga está en Borrador: los docentes se asignan en Asignación, Ajustes o Re-análisis.'])
        ->and($this->group->fresh()->teacher_id)->toBeNull();
});

it('RC-01: HC-09 en Avisa deja asignar a un docente no disponible y lo reporta como aviso', function () {
    TeacherAvailability::factory()->create(['teacher_id' => $this->teachers[0]->id, 'term_id' => $this->group->term_id, 'day' => 1, 'starts_at' => '10:00', 'ends_at' => '11:00']);
    RuleSetting::factory()->create(['rule' => 'HC-09', 'state' => RuleState::Warns]);
    app()->forgetInstance(RuleConfig::class);

    $assignment = assignTeacher($this->group, $this->teachers[0], $this->actor);
    $validator = app(ScheduleValidator::class);
    $validator->forget();
    $soft = $validator->checkTeacher($this->group->fresh(), $this->teachers[0])->forRule('HC-09');

    expect($assignment->teacher_id)->toBe($this->teachers[0]->id)
        ->and($this->group->fresh()->teacher_id)->toBe($this->teachers[0]->id)
        ->and($soft)->not->toBeEmpty();
});

it('HC-09 en Bloquea (de fábrica) impide asignarlo', function () {
    TeacherAvailability::factory()->create(['teacher_id' => $this->teachers[0]->id, 'term_id' => $this->group->term_id, 'day' => 1, 'starts_at' => '10:00', 'ends_at' => '11:00']);

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors)->toHaveKey('teacher')
        ->and($this->group->fresh()->teacher_id)->toBeNull();
});

it('RC-03 y HC-01: SetRuleState rechaza poner HC-01 en Avisa y la asignación sigue vetando el empalme', function () {
    $rejected = assignmentErrors(fn () => app(SetRuleState::class)->handle($this->actor, 'HC-01', null, RuleState::Warns, 'Quiero probar que se puede.'));
    app()->forgetInstance(RuleConfig::class);
    $busy = Group::factory()->create(['term_id' => $this->group->term_id, 'campus_id' => $this->group->campus_id, 'teacher_id' => $this->teachers[0]->id, 'code' => 'F']);
    GroupSession::factory()->for($busy)->on(1, '11:00', '13:00')->create();

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($rejected)->not->toBeEmpty()
        ->and(RuleSetting::query()->where('rule', 'HC-01')->exists())->toBeFalse()
        ->and($errors)->toHaveKey('teacher')
        ->and($this->group->fresh()->teacher_id)->toBeNull();
});

/** Tres grupos de otras tantas materias distintas del docente en el periodo del grupo de la prueba. */
function assignWithThreeSubjects(Teacher $teacher): void
{
    foreach (range(1, 3) as $ignored) {
        Group::factory()->create(['term_id' => test()->group->term_id, 'campus_id' => test()->group->campus_id, 'teacher_id' => $teacher->id]);
    }
}

it('HC-24: asignar un cuarto grupo de otra materia avisa y no impide asignar', function () {
    assignWithThreeSubjects($this->teachers[0]);

    [$assignment, $notice] = app(AssignTeacher::class)->handleWithNotice($this->group, $this->teachers[0], $this->actor);

    expect($assignment->teacher_id)->toBe($this->teachers[0]->id)
        ->and($notice)->toContain('4 materias distintas')->toContain('arts. 155 y 156')
        ->and($this->group->fresh()->teacher_id)->toBe($this->teachers[0]->id);
});

it('HC-24: con la regla en Bloquea la asignación del cuarto grupo de otra materia se rechaza', function () {
    assignWithThreeSubjects($this->teachers[0]);
    app(SetRuleState::class)->handle($this->actor, 'HC-24', null, RuleState::Blocks, 'Prueba de la regla en Bloquea.');
    app()->forgetInstance(RuleConfig::class);

    $errors = assignmentErrors(fn () => assignTeacher($this->group, $this->teachers[0], $this->actor));

    expect($errors)->toHaveKey('teacher')
        ->and($this->group->fresh()->teacher_id)->toBeNull();
});

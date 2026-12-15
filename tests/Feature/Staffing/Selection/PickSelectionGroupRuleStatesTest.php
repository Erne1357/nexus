<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
use App\Modules\Staffing\Actions\Selection\ReleaseSelectionGroup;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use Illuminate\Validation\ValidationException;
use Tests\Support\Staffing\SelectionWorld;

/*
| PickSelectionGroup obedece los estados de las reglas del docente (RC-01): veta con toda violación dura de
| checkTeacher() según la configuración, no con una lista fija de ids. HC-08 de fábrica avisa (SEL-05).
*/

beforeEach(function () {
    $this->freezeTime();
    $this->world = SelectionWorld::create();
});

function ruleStatePickErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

function ruleStateRuleSet(string $rule, RuleState $state): void
{
    RuleSetting::factory()->create(['rule' => $rule, 'state' => $state]);
    app()->forgetInstance(RuleConfig::class);
}

/** Un docente en la cola cuya única plaza es de apoyo y asistencia de 36 h. */
function ruleStateAdministrativeTeacher(SelectionWorld $world): Teacher
{
    $teacher = $world->teacher(base: 20);
    TeacherPosition::query()->where('teacher_id', $teacher->id)->delete();
    TeacherPosition::factory()->for($teacher)->create(['kind' => PositionKind::Apoyo, 'base_hours' => 36, 'category' => 'IA08']);

    return $teacher;
}

it('RC-01: HC-22 en Avisa deja elegir un grupo que pasa el tope de la plaza administrativa', function () {
    $teacher = ruleStateAdministrativeTeacher($this->world);
    $room = $this->world->room('A1');
    $over = $this->world->group('A', [[1, '09:00', '10:00']], theory: 8, practice: 0);

    $blocked = ruleStatePickErrors(fn () => app(PickSelectionGroup::class)->handle($this->world->selection, $teacher, $over, $room, $teacher->user));
    ruleStateRuleSet('HC-22', RuleState::Warns);
    $picked = app(PickSelectionGroup::class)->handle($this->world->selection, $teacher, $over, $room, $teacher->user);

    expect($blocked)->toHaveKey('teacher')
        ->and($picked)->toBeInstanceOf(GroupTeacherAssignment::class)
        ->and($over->fresh()->teacher_id)->toBe($teacher->id);
});

it('SEL-05 y HC-08: en Bloquea (configurado por el admin) veta la elección que pasa su banda de horas; en Avisa (de fábrica) no (supuesto por confirmar)', function () {
    $teacher = $this->world->teacher(base: 5);
    $room = $this->world->room('A1');
    $over = $this->world->group('A', [[1, '09:00', '10:00']], theory: 9, practice: 0);

    $allowed = app(PickSelectionGroup::class)->handle($this->world->selection, $teacher, $over, $room, $teacher->user);
    app(ReleaseSelectionGroup::class)->handle($this->world->selection, $teacher, $over, $teacher->user);
    ruleStateRuleSet('HC-08', RuleState::Blocks);
    $errors = ruleStatePickErrors(fn () => app(PickSelectionGroup::class)->handle($this->world->selection, $teacher, $over->fresh(), $room, $teacher->user));

    expect($allowed)->toBeInstanceOf(GroupTeacherAssignment::class)
        ->and($errors)->toHaveKey('teacher')
        ->and($over->fresh()->teacher_id)->toBeNull();
});

/** Un docente con tres grupos de otras tantas materias distintas ya elegidos y un cuarto grupo libre. */
function ruleStateSubjectsWorld(SelectionWorld $world): array
{
    $teacher = $world->teacher(base: 40);
    $room = $world->room('A1');

    foreach (['A', 'B', 'C'] as $index => $code) {
        $world->group($code, [[$index + 1, '09:00', '10:00']], theory: 1, practice: 0)->forceFill(['teacher_id' => $teacher->id])->save();
    }

    return [$teacher, $room, $world->group('D', [[5, '09:00', '10:00']], theory: 1, practice: 0)];
}

it('HC-24: elegir un cuarto grupo de materia distinta en la selección avisa y no lo impide', function () {
    [$teacher, $room, $fourth] = ruleStateSubjectsWorld($this->world);

    $picked = app(PickSelectionGroup::class)->handle($this->world->selection, $teacher, $fourth, $room, $teacher->user);

    expect($picked)->toBeInstanceOf(GroupTeacherAssignment::class)
        ->and($fourth->fresh()->teacher_id)->toBe($teacher->id);
});

it('HC-24: con la regla en Bloquea la selección no deja elegir el grupo de la cuarta materia', function () {
    [$teacher, $room, $fourth] = ruleStateSubjectsWorld($this->world);
    ruleStateRuleSet('HC-24', RuleState::Blocks);

    $errors = ruleStatePickErrors(fn () => app(PickSelectionGroup::class)->handle($this->world->selection, $teacher, $fourth, $room, $teacher->user));

    expect($errors)->toHaveKey('teacher')
        ->and($fourth->fresh()->teacher_id)->toBeNull();
});

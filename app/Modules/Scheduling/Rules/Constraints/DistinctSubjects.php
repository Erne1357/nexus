<?php

namespace App\Modules\Scheduling\Rules\Constraints;

use App\Modules\Core\Enums\RuleState;
use App\Modules\Scheduling\Validation\ScheduleState;
use App\Modules\Scheduling\Validation\State\StateGroup;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Scheduling\Validation\Violation;

/**
 * HC-24: un docente con plaza de carrera o de asignatura no imparte más de 3 materias distintas en el periodo
 * (arts. 155 y 156 del Reglamento docente; confirmado el 14 de diciembre de 2026, C6; el tope no se edita, S7).
 *
 * Se cuenta por clave TecNM (`subjects.code`), de todos los campus y modalidades, sin las materias que no suman horas
 * (PL-02, C11). No aplica a honorarios solos, apoyo solo ni a quien no tiene plaza (C10). De fábrica avisa; el estado
 * es el más estricto entre los departamentos de sus grupos (C5), así que la severidad sale ya resuelta y el gate de
 * reglas no la vuelve a decidir (`locked`). Se reporta una vez por grupo activo del docente, de una materia que cuenta,
 * que toca el alcance (como HC-08; supuesto por confirmar).
 */
final class DistinctSubjects implements Constraint, IndependentOfPlacement
{
    /** Arts. 155 y 156 del Reglamento docente: no editable (S7). */
    public const int MAX_SUBJECTS = 3;

    public function rule(): string
    {
        return 'HC-24';
    }

    public function check(ScheduleState $state, ValidationScope $scope): iterable
    {
        foreach ($scope->teacherIds($state) as $teacherId) {
            $teacher = $state->teacher($teacherId);

            if ($teacher === null || ! $teacher->limitsDistinctSubjects) {
                continue;
            }

            /** @var array<string, StateGroup> $groups */
            $groups = [];
            $codes = [];

            foreach ($state->groups() as $group) {
                $subject = $state->subject($group->subjectId);

                if ($group->isActive && $group->teacherId === $teacherId && $subject !== null && $subject->countsTeacherHours) {
                    $groups[$group->id] = $group;
                    $codes[strtoupper(trim($subject->code))] = true;
                }
            }

            $codes = array_keys($codes);
            sort($codes);

            if (count($codes) <= self::MAX_SUBJECTS) {
                continue;
            }

            $ruleState = $state->ruleStateOf($this->rule(), ...array_values($groups));

            if ($ruleState === RuleState::Off) {
                continue;
            }

            $groupIds = array_keys($groups);
            sort($groupIds);
            $count = count($codes);
            $message = "{$teacher->name} imparte {$count} materias distintas y el Reglamento docente fija un máximo de ".self::MAX_SUBJECTS.' (arts. 155 y 156): '.implode(', ', $codes);

            foreach ($groupIds as $groupId) {
                if (! $scope->hasTeacher($teacherId) && ! $scope->hasGroup($groupId)) {
                    continue;
                }

                $related = [
                    'distinct_subjects' => $count,
                    'max' => self::MAX_SUBJECTS,
                    'subject_codes' => $codes,
                    'group_ids' => $groupIds,
                    'locked' => true,
                ];

                yield $ruleState === RuleState::Blocks
                    ? Violation::hard($this->rule(), $message, 'teacher', $teacherId, $groupId, $related)
                    : Violation::soft($this->rule(), $message, 'teacher', $teacherId, $groupId, $related);
            }
        }
    }
}

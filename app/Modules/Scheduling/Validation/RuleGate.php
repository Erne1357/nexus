<?php

namespace App\Modules\Scheduling\Validation;

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Scheduling\Enums\ConflictSeverity;

/**
 * RC-01 y RC-02: el único punto donde el estado de una regla (Bloquea, Avisa, Apagado) decide la severidad de lo que
 * una Constraint encontró. Cada Constraint emite con su severidad nativa; el gate la resuelve con la configuración de
 * la carga de cada grupo involucrado (publicada = foto congelada, RC-05) y toma el estado más estricto (C5). En las
 * reglas de salón cuenta también el departamento dueño del salón (S8).
 */
final class RuleGate
{
    public static function stateOf(ScheduleState $state, Violation $violation): ?RuleState
    {
        if (! ConflictRuleCatalog::has($violation->rule)) {
            return null;
        }

        $groupIds = array_values(array_filter([$violation->groupId, $violation->related['other_group_id'] ?? null]));
        $owner = $violation->related['owner_department_id'] ?? null;

        return $state->ruleStateForGroups($violation->rule, $groupIds, $owner === null ? [] : [(string) $owner]);
    }

    /**
     * @param  iterable<Violation>  $violations
     * @return iterable<Violation>
     */
    public static function apply(ScheduleState $state, iterable $violations): iterable
    {
        foreach ($violations as $violation) {
            if (($violation->related['locked'] ?? false) === true) {
                yield $violation;

                continue;
            }

            $resolved = self::stateOf($state, $violation);

            if ($resolved === null) {
                yield $violation;
            } elseif ($resolved === RuleState::Warns) {
                yield $violation->withSeverity(ConflictSeverity::Soft);
            } elseif ($resolved === RuleState::Blocks) {
                yield $violation->withSeverity(ConflictSeverity::Hard);
            }
        }
    }
}

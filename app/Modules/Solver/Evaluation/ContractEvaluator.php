<?php

namespace App\Modules\Solver\Evaluation;

use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Rules\Evaluator\HardRuleEvaluator;
use App\Modules\Scheduling\Rules\Soft\SoftScorer;
use App\Modules\Scheduling\Validation\ValidationResult;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Solver\Contract\HardViolation;
use App\Modules\Solver\Contract\ProposedSession;
use App\Modules\Solver\Contract\RuleWarning;
use App\Modules\Solver\Contract\SoftScore;
use App\Modules\Solver\Contract\SolverInput;

/**
 * Evalúa una solución candidata del motor con las reglas de Scheduling, en memoria (tarea 6.5): las duras de HC-01 a HC-13 con
 * el estado de cada una (RC-01: Bloquea es violación, Avisa es aviso, Apagado no se evalúa) con HardRuleEvaluator y el puntaje blando con los pesos de la entrada (`soft_weights`) con
 * SoftScorer, sobre la foto de ContractState. Lo usan la heurística en PHP, la pantalla de corridas y el benchmark.
 *
 * Cada choque sale una vez como HardViolation: los de dos grupos (empalmes de docente, salón o alumno tipo) llevan los
 * dos grupos de la entrada que chocan, y nunca un grupo de contexto. Si una de las dos sesiones es una candidata sin id
 * (de withSession()), el choque sale una vez por cada grupo: así dos choques distintos entre los mismos grupos nunca se
 * juntan. El puntaje cuenta lo que toca a los grupos
 * movibles. Sin estado entre llamadas.
 */
final class ContractEvaluator
{
    /** @var list<string>|null */
    private static ?array $rules = null;

    private readonly HardRuleEvaluator $hard;

    private readonly SoftScorer $soft;

    public function __construct()
    {
        $this->hard = new HardRuleEvaluator;
        $this->soft = new SoftScorer;
    }

    /**
     * @param  list<ProposedSession>  $sessions  las sesiones propuestas de los grupos movibles
     */
    public function evaluate(SolverInput $input, array $sessions): ContractEvaluation
    {
        return $this->evaluateState(ContractState::from($input, $sessions));
    }

    /**
     * El veredicto sobre una foto ya armada (la de withState() tras un «¿y si…?»), de los grupos movibles o del alcance
     * indicado.
     */
    public function evaluateState(ContractState $state, ?ValidationScope $scope = null): ContractEvaluation
    {
        [$hard, $soft] = $this->hard->evaluateAll($state->state, $scope ?? $state->scope, self::rulesOfTheContract());

        return new ContractEvaluation(
            self::toContract($state, $hard, ConflictSeverity::Hard, HardViolation::class),
            $this->softScore($state, $scope),
            $state,
            self::toContract($state, $soft, ConflictSeverity::Soft, RuleWarning::class),
        );
    }

    /**
     * @return list<HardViolation>
     */
    public function hardViolations(ContractState $state, ?ValidationScope $scope = null): array
    {
        return self::toContract($state, $this->hard->evaluate($state->state, $scope ?? $state->scope, self::rulesOfTheContract()), ConflictSeverity::Hard, HardViolation::class);
    }

    /**
     * RC-01: los choques en estado Avisa, con la misma forma y la misma deduplicación que las violaciones duras.
     *
     * @return list<RuleWarning>
     */
    public function warnings(ContractState $state, ?ValidationScope $scope = null): array
    {
        return self::toContract($state, $this->hard->warnings($state->state, $scope ?? $state->scope, self::rulesOfTheContract()), ConflictSeverity::Soft, RuleWarning::class);
    }

    /**
     * Las reglas duras que el contrato puede evaluar: las del catálogo que aplican al motor (HC-01 a HC-13). El estado de
     * cada una lo da la configuración de la foto.
     *
     * @return list<string>
     */
    private static function rulesOfTheContract(): array
    {
        return self::$rules ??= array_keys(array_filter(
            ConflictRuleCatalog::all(),
            fn (ConflictRuleDefinition $definition): bool => $definition->kind === ConflictRuleKind::Hard && in_array('motor', $definition->appliesTo, true),
        ));
    }

    public function softScore(ContractState $state, ?ValidationScope $scope = null): SoftScore
    {
        $result = $this->soft->score($state->state, $scope ?? $state->scope, $state->context, $state->softWeights);

        return new SoftScore($result->total, $result->byRule);
    }

    /**
     * @param  class-string<HardViolation|RuleWarning>  $class
     * @return list<HardViolation|RuleWarning>
     */
    private static function toContract(ContractState $state, ValidationResult $result, ConflictSeverity $severity, string $class): array
    {
        $violations = [];

        foreach ($result->violations() as $violation) {
            if ($violation->severity !== $severity || $violation->groupId === null || ! $state->isInputGroup($violation->groupId)) {
                continue;
            }

            $groupIds = [$violation->groupId];
            $other = $violation->related['other_group_id'] ?? null;

            if (is_string($other) && $other !== $violation->groupId && $state->isInputGroup($other)) {
                $groupIds[] = $other;
            }

            $sorted = $groupIds;
            sort($sorted);
            $sessions = [$violation->related['session_id'] ?? null, $violation->related['other_session_id'] ?? null];
            $isPair = count($groupIds) === 2 && is_string($sessions[0]) && is_string($sessions[1]);
            sort($sessions);
            $key = implode('|', [$violation->rule, ...$sorted, ...array_map('strval', $sessions), $isPair ? '' : $violation->message]);

            $violations[$key] ??= new $class(
                $violation->rule,
                $groupIds,
                $violation->message,
                $violation->subjectType === 'teacher' ? $violation->subjectId : ($violation->related['teacher_id'] ?? null),
                $violation->subjectType === 'room' ? $violation->subjectId : ($violation->related['room_id'] ?? null),
            );
        }

        return array_values($violations);
    }
}

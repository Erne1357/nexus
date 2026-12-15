<?php

namespace App\Modules\Solver\Contract;

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Support\RuleConfig;

/**
 * RC-01 a RC-03: los estados de los choques y sus parámetros ya resueltos, contrato v2. `ruleStates` es la base;
 * `departmentRuleStates` trae el estado efectivo de cada departamento (su excepción). HC-01 y HC-02 son físicos y no
 * admiten Avisa.
 */
final readonly class RuleSettings
{
    public const int DEFAULT_WARN_WEIGHT = 50;

    public const int MAX_WARN_WEIGHT = 100;

    /** Choques físicos (RC-03): solo Bloquea. */
    public const PHYSICAL_RULES = ['HC-01', 'HC-02'];

    public const DEFAULT_PRACTICE_SPACE_TYPES = ['laboratorio', 'taller', 'sala_computo'];

    /**
     * @param  array<string, RuleState>  $ruleStates  `HC-nn` => estado de la base
     * @param  array<string, array<string, RuleState>>  $departmentRuleStates  departamento => `HC-nn` => estado
     * @param  array<string, int>  $warnWeights  `HC-nn` => 0 a 100
     * @param  list<string>  $practiceSpaceTypes
     */
    public function __construct(
        public array $ruleStates = [],
        public array $departmentRuleStates = [],
        public array $warnWeights = [],
        public int $capacityOveragePercent = 0,
        public array $practiceSpaceTypes = self::DEFAULT_PRACTICE_SPACE_TYPES,
    ) {}

    /**
     * Una entrada v1 no trae estados: cada HC es Bloquea si está en `hard_rules` y Apagado si no.
     *
     * @param  list<string>  $hardRules
     */
    public static function derivedFromHardRules(array $hardRules): self
    {
        $states = [];
        for ($n = 1; $n <= 13; $n++) {
            $id = sprintf('HC-%02d', $n);
            $states[$id] = in_array($id, $hardRules, true) ? RuleState::Blocks : RuleState::Off;
        }

        return new self($states);
    }

    /**
     * @param  array<string, mixed>  $data  La entrada completa (las llaves v2 viven en su raíz).
     */
    public static function fromArray(array $data, string $path = ''): self
    {
        $states = self::states($data['rule_states'] ?? [], ContractFields::path($path, 'rule_states'));

        $departments = [];
        $byDepartment = $data['department_rule_states'] ?? [];
        if (! is_array($byDepartment) || ($byDepartment !== [] && array_is_list($byDepartment))) {
            throw ContractException::at(ContractFields::path($path, 'department_rule_states'), 'debe ser un objeto');
        }
        foreach ($byDepartment as $department => $rules) {
            $at = ContractFields::path(ContractFields::path($path, 'department_rule_states'), (string) $department);
            $departments[(string) $department] = self::states($rules, $at);
        }

        $weights = [];
        $rawWeights = $data['warn_weights'] ?? [];
        if (! is_array($rawWeights) || ($rawWeights !== [] && array_is_list($rawWeights))) {
            throw ContractException::at(ContractFields::path($path, 'warn_weights'), 'debe ser un objeto');
        }
        foreach ($rawWeights as $rule => $weight) {
            $at = ContractFields::path(ContractFields::path($path, 'warn_weights'), (string) $rule);
            self::assertRuleId((string) $rule, $at);
            if (! is_int($weight) || $weight < 0 || $weight > self::MAX_WARN_WEIGHT) {
                throw ContractException::at($at, 'debe ser un entero entre 0 y '.self::MAX_WARN_WEIGHT);
            }
            $weights[(string) $rule] = $weight;
        }

        $params = $data['rule_params'] ?? [];
        if (! is_array($params) || ($params !== [] && array_is_list($params))) {
            throw ContractException::at(ContractFields::path($path, 'rule_params'), 'debe ser un objeto');
        }
        $paramsAt = ContractFields::path($path, 'rule_params');
        $types = ContractFields::has($params, 'practice_space_types')
            ? ContractFields::strings($params, 'practice_space_types', $paramsAt)
            : self::DEFAULT_PRACTICE_SPACE_TYPES;

        return new self(
            $states,
            $departments,
            $weights,
            ContractFields::int($params, 'capacity_overage_percent', $paramsAt, 0, 100, false) ?? 0,
            $types,
        );
    }

    /**
     * @return array<string, RuleState>
     */
    private static function states(mixed $raw, string $path): array
    {
        if (! is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            throw ContractException::at($path, 'debe ser un objeto');
        }

        $states = [];
        foreach ($raw as $rule => $value) {
            $at = ContractFields::path($path, (string) $rule);
            self::assertRuleId((string) $rule, $at);
            $state = is_string($value) ? RuleState::tryFrom($value) : null;
            if ($state === null) {
                throw ContractException::at($at, 'debe ser uno de: blocks, warns, off');
            }
            if ($state === RuleState::Warns && in_array((string) $rule, self::PHYSICAL_RULES, true)) {
                throw ContractException::at($at, 'es un choque físico: solo admite blocks');
            }
            $states[(string) $rule] = $state;
        }

        return $states;
    }

    private static function assertRuleId(string $rule, string $path): void
    {
        if (! preg_match('/^HC-\d{2}$/', $rule)) {
            throw ContractException::at($path, 'debe tener la forma HC-NN');
        }
    }

    /**
     * RC-02: sin departamentos, la base; con ellos, el más estricto entre el estado efectivo de cada uno (su excepción o,
     * si no tiene, la base). Una regla sin estado es Apagado.
     *
     * @param  list<string>  $departmentIds
     */
    public function stateOf(string $rule, array $departmentIds = []): RuleState
    {
        $base = $this->ruleStates[$rule] ?? RuleState::Off;
        if ($departmentIds === []) {
            return $base;
        }

        return RuleState::strictest(...array_map(
            fn (string $department): RuleState => $this->departmentRuleStates[$department][$rule] ?? $base,
            array_values(array_unique($departmentIds)),
        ));
    }

    public function warnWeight(string $rule): int
    {
        return $this->warnWeights[$rule] ?? self::DEFAULT_WARN_WEIGHT;
    }

    /**
     * Las llaves del contrato, sin las vacías o de fábrica.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [];
        $values = fn (array $states): array => array_map(fn (RuleState $s): string => $s->value, $states);

        if ($this->ruleStates !== []) {
            $out['rule_states'] = $values($this->ruleStates);
        }
        if ($this->departmentRuleStates !== []) {
            $out['department_rule_states'] = array_map($values, $this->departmentRuleStates);
        }
        if ($this->warnWeights !== []) {
            $out['warn_weights'] = $this->warnWeights;
        }
        if ($this->capacityOveragePercent !== 0 || $this->practiceSpaceTypes !== self::DEFAULT_PRACTICE_SPACE_TYPES) {
            $out['rule_params'] = [
                'capacity_overage_percent' => $this->capacityOveragePercent,
                'practice_space_types' => $this->practiceSpaceTypes,
            ];
        }

        return $out;
    }

    /**
     * RC-01: la configuración de choques que lee el evaluador en memoria. Todo id con candado presente en `hard_rules`
     * sube a Bloquea (HC-08 sigue siendo tope del motor aunque avise a las personas, spec §5.4; las demás reglas ya
     * traen su estado en `rule_states`; supuesto por confirmar), y lo que un candado no admite vuelve a su estado de
     * fábrica (RuleConfig::fromSnapshot). Lo que el contrato no trae va de fábrica.
     *
     * @param  list<string>  $hardRules
     */
    public function toRuleConfig(array $hardRules = []): RuleConfig
    {
        $base = array_map(fn (RuleState $state): string => $state->value, $this->ruleStates);
        $departments = array_map(fn (array $states): array => array_map(fn (RuleState $state): string => $state->value, $states), $this->departmentRuleStates);

        foreach ($hardRules as $rule) {
            if (! ConflictRuleCatalog::has($rule) || ConflictRuleCatalog::get($rule)->lock === null) {
                continue;
            }

            $base[$rule] = RuleState::Blocks->value;

            foreach (array_keys($departments) as $department) {
                unset($departments[$department][$rule]);
            }
        }

        $weights = [];
        foreach ($this->warnWeights as $rule => $weight) {
            $weights[strtolower(str_replace('-', '_', $rule))] = $weight;
        }

        $practice = [];
        foreach (['laboratorio', 'taller', 'sala_computo', 'aula', 'auditorio'] as $type) {
            $practice[$type] = in_array($type, $this->practiceSpaceTypes, true);
        }

        return RuleConfig::fromSnapshot([
            'version' => RuleConfig::SNAPSHOT_VERSION,
            'base' => $base,
            'departments' => array_filter($departments),
            'params' => [
                'scheduling.room_capacity_overbooking_pct' => $this->capacityOveragePercent,
                'scheduling.lab_space_types' => $practice,
                'scheduling.warn_weights' => $weights,
            ],
            'soft_weights' => [],
        ]);
    }
}

<?php

namespace App\Modules\Solver\Engines\PhpHeuristic;

use App\Modules\Core\Enums\RuleState;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Solver\Contract\GroupInput;
use App\Modules\Solver\Contract\RuleSettings;

/**
 * RC-01 y RC-02: el estado de cada choque por instancia para la heurística en PHP, la contraparte de `ModelData` del
 * servicio de CP-SAT (services/solver/app/model/data.py): deben dar los mismos estados. Bloquea descarta el candidato,
 * Avisa lo deja y lo cuesta (`weight`), Apagado no se consulta.
 *
 * - Por grupo (departamento del grupo): HC-04, HC-05, HC-06, HC-09 y HC-12 (`forGroup`).
 * - Por salón: HC-10 y HC-11 con el departamento del grupo y el dueño del salón, el más estricto (S8, `forRoom`).
 * - Por cohorte: HC-03, el más estricto entre los grupos que comparten la clave (`forCohort`).
 * - Base: HC-01 y HC-02, que son físicos, y HC-08, que limita al motor con `remaining_hours` en cualquier estado (R4:
 *   si viene en `hard_rules` es Bloquea).
 *
 * Una entrada v1 trae los estados derivados de `hard_rules` (Bloquea o Apagado), así que sin Avisa todo se comporta como
 * antes. Sin estado mutable más allá de la construcción.
 */
final class InstanceRules
{
    /** Las reglas que se deciden por el departamento del grupo. */
    public const array GROUP_RULES = ['HC-04', 'HC-05', 'HC-06', 'HC-09', 'HC-12'];

    /** @var array<string, list<string>> clave de cohorte => departamentos de los grupos que la comparten */
    private array $cohortDepartments = [];

    /** @var array<string, RuleState> */
    private array $locked = [];

    /** @var list<string> */
    private array $hardRules;

    private bool $anyWarns;

    /**
     * @param  list<string>  $hardRules  las reglas con candado que vienen aquí son Bloquea (HC-08 siempre limita al motor)
     * @param  list<GroupInput>  $groups  todos los grupos de la entrada (para las cohortes)
     */
    public function __construct(private readonly RuleSettings $settings, array $hardRules = [], array $groups = [])
    {
        $this->hardRules = $hardRules;

        foreach (['HC-08'] as $rule) {
            if (in_array($rule, $hardRules, true)) {
                $this->locked[$rule] = RuleState::Blocks;
            }
        }

        foreach ($groups as $group) {
            foreach ($group->cohorts as $key) {
                $this->cohortDepartments[$key][$group->departmentId] = $group->departmentId;
            }
        }

        $this->cohortDepartments = array_map('array_values', $this->cohortDepartments);
        $this->anyWarns = $this->detectWarns();
    }

    /**
     * Si alguna instancia tiene una regla en Avisa: sin ninguna, la búsqueda ni calcula costos de aviso.
     */
    public function anyWarns(): bool
    {
        return $this->anyWarns;
    }

    /**
     * @param  list<string>  $departmentIds
     */
    public function state(string $rule, array $departmentIds = []): RuleState
    {
        if (isset($this->locked[$rule])) {
            return $this->locked[$rule];
        }

        // Como `SolverInput.state_of` del servicio: una regla que `rule_states` no trae es Bloquea si está en `hard_rules`.
        $base = $this->settings->ruleStates[$rule] ?? (in_array($rule, $this->hardRules, true) ? RuleState::Blocks : RuleState::Off);

        if ($departmentIds === []) {
            return $base;
        }

        return RuleState::strictest(...array_map(
            fn (string $department): RuleState => $this->settings->departmentRuleStates[$department][$rule] ?? $base,
            array_values(array_unique($departmentIds)),
        ));
    }

    /**
     * @param  list<string>  $departmentIds
     */
    public function blocks(string $rule, array $departmentIds = []): bool
    {
        return $this->state($rule, $departmentIds) === RuleState::Blocks;
    }

    /**
     * @param  list<string>  $departmentIds
     */
    public function warns(string $rule, array $departmentIds = []): bool
    {
        return $this->state($rule, $departmentIds) === RuleState::Warns;
    }

    /**
     * Bloquea o Avisa: la regla se evalúa.
     *
     * @param  list<string>  $departmentIds
     */
    public function enabled(string $rule, array $departmentIds = []): bool
    {
        return $this->state($rule, $departmentIds) !== RuleState::Off;
    }

    /** El costo de cometer la regla en Avisa. */
    public function weight(string $rule): int
    {
        return $this->settings->warnWeight($rule);
    }

    /**
     * @return array<string, RuleState> HC-04, HC-05, HC-06, HC-09 y HC-12 del departamento del grupo
     */
    public function forGroup(GroupInput $group): array
    {
        $states = [];

        foreach (self::GROUP_RULES as $rule) {
            $states[$rule] = $this->state($rule, [$group->departmentId]);
        }

        return $states;
    }

    /**
     * S8: HC-10 y HC-11 con el departamento del grupo y, si el salón tiene dueño, el dueño; el más estricto.
     *
     * @return array<string, RuleState>
     */
    public function forRoom(GroupInput $group, ?string $ownerDepartmentId): array
    {
        $departments = $ownerDepartmentId === null ? [$group->departmentId] : [$group->departmentId, $ownerDepartmentId];

        return ['HC-10' => $this->state('HC-10', $departments), 'HC-11' => $this->state('HC-11', $departments)];
    }

    /**
     * HC-03: el estado más estricto entre los grupos que comparten la clave de cohorte.
     */
    public function forCohort(string $key): RuleState
    {
        return $this->state('HC-03', $this->cohortDepartments[$key] ?? []);
    }

    /**
     * HC-05 con sobrecupo: la capacidad mínima de un salón para `capacity` alumnos (`cupo / (1 + %)`, hacia arriba).
     */
    public function minCapacity(int $capacity): int
    {
        return intdiv($capacity * 100 + 100 + $this->settings->capacityOveragePercent - 1, 100 + $this->settings->capacityOveragePercent);
    }

    public function isPracticeSpace(RoomType $type): bool
    {
        return in_array($type->value, $this->settings->practiceSpaceTypes, true);
    }

    private function detectWarns(): bool
    {
        if (in_array(RuleState::Warns, $this->settings->ruleStates, true)) {
            return true;
        }

        foreach ($this->settings->departmentRuleStates as $states) {
            if (in_array(RuleState::Warns, $states, true)) {
                return true;
            }
        }

        return false;
    }
}

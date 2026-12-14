<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Settings\SettingRegistry;
use Illuminate\Container\Container;
use InvalidArgumentException;
use OutOfBoundsException;

/**
 * RC-01 a RC-03: la configuración de los choques vista por quien los consume (validador, editor, escrituras, Staffing y
 * los motores). Inmutable: es un valor, no consulta la base. RuleConfigQuery la arma (una por petición o por trabajo) y
 * una carga publicada la reconstruye de su foto con fromSnapshot().
 *
 * Una regla HC sin fila en `base` toma el estado de fábrica del catálogo. Las SC no tienen estado propio (S11): su peso
 * decide, 0 es Apagado y cualquier otro (o sin peso conocido) es Avisa.
 */
final readonly class RuleConfig
{
    public const int SNAPSHOT_VERSION = 1;

    /**
     * @param  array<string, RuleState>  $base  regla => estado de la base global
     * @param  array<string, array<string, RuleState>>  $byDepartment  departamento => regla => estado de su excepción (RC-02)
     * @param  array<string, mixed>  $params  llave de parámetro => valor ya resuelto
     * @param  array<string, int>  $softWeights  `SC-01` => peso
     */
    public function __construct(
        private array $base,
        private array $byDepartment,
        private array $params,
        private array $softWeights,
    ) {}

    /**
     * RC-02 (C5 y S8): sin departamentos, la base; con ellos, el más estricto entre el estado efectivo de cada uno, que
     * es su excepción o, si no tiene, la base. Las SC no admiten excepción por departamento.
     *
     * @param  list<string>  $departmentIds
     *
     * @throws OutOfBoundsException si la regla no está en el catálogo
     */
    public function stateFor(string $rule, array $departmentIds = []): RuleState
    {
        $definition = ConflictRuleCatalog::get($rule);

        if ($definition->kind === ConflictRuleKind::Soft) {
            return ($this->softWeights[$rule] ?? 1) === 0 ? RuleState::Off : RuleState::Warns;
        }

        $base = $this->base[$rule] ?? $definition->defaultState;

        if ($departmentIds === []) {
            return $base;
        }

        return RuleState::strictest(...array_map(
            fn (string $department): RuleState => $this->byDepartment[$department][$rule] ?? $base,
            array_values(array_unique($departmentIds)),
        ));
    }

    /**
     * @param  list<string>  $departmentIds
     */
    public function isOn(string $rule, array $departmentIds = []): bool
    {
        return $this->stateFor($rule, $departmentIds) !== RuleState::Off;
    }

    /**
     * @param  list<string>  $departmentIds
     */
    public function blocks(string $rule, array $departmentIds = []): bool
    {
        return $this->stateFor($rule, $departmentIds) === RuleState::Blocks;
    }

    /**
     * Los ids de la base que no están Apagados, en el orden del catálogo.
     *
     * @return list<string>
     */
    public function activeRules(): array
    {
        return array_values(array_filter(array_keys(ConflictRuleCatalog::all()), $this->isOn(...)));
    }

    /**
     * @throws OutOfBoundsException si ningún módulo declaró la llave
     */
    public function param(string $key): mixed
    {
        if (! array_key_exists($key, $this->params)) {
            throw new OutOfBoundsException("El parámetro «{$key}» no está en la configuración de choques.");
        }

        return $this->params[$key];
    }

    /**
     * Solo escalares y arreglos: cabe en jsonb y en el contrato del motor.
     *
     * @return array{version: int, base: array<string, string>, departments: array<string, array<string, string>>, params: array<string, mixed>, soft_weights: array<string, int>}
     */
    public function snapshot(): array
    {
        $base = [];
        foreach (ConflictRuleCatalog::all() as $id => $definition) {
            if ($definition->kind === ConflictRuleKind::Hard) {
                $base[$id] = $this->stateFor($id)->value;
            }
        }

        $departments = [];
        foreach ($this->byDepartment as $department => $states) {
            foreach (ConflictRuleCatalog::all() as $id => $definition) {
                if (isset($states[$id]) && $definition->kind === ConflictRuleKind::Hard) {
                    $departments[$department][$id] = $states[$id]->value;
                }
            }
        }

        $params = $this->params;
        ksort($params);

        return [
            'version' => self::SNAPSHOT_VERSION,
            'base' => $base,
            'departments' => $departments,
            'params' => $params,
            'soft_weights' => $this->softWeights,
        ];
    }

    /**
     * Ignora las reglas que ya no están en el catálogo y rellena con lo de fábrica las que faltan.
     *
     * @param  array<string, mixed>  $snapshot
     *
     * @throws InvalidArgumentException si la versión no es la 1
     */
    public static function fromSnapshot(array $snapshot): self
    {
        if (($snapshot['version'] ?? null) !== self::SNAPSHOT_VERSION) {
            throw new InvalidArgumentException('La foto de configuración de choques no es de la versión '.self::SNAPSHOT_VERSION.'.');
        }

        $base = [];
        foreach (ConflictRuleCatalog::all() as $id => $definition) {
            $state = RuleState::tryFrom((string) ($snapshot['base'][$id] ?? ''));
            $base[$id] = $state !== null && in_array($state, $definition->allowedStates, true) ? $state : $definition->defaultState;
        }

        $departments = [];
        foreach ((array) ($snapshot['departments'] ?? []) as $department => $states) {
            foreach ((array) $states as $id => $value) {
                $state = RuleState::tryFrom((string) $value);
                $definition = ConflictRuleCatalog::has($id) ? ConflictRuleCatalog::get($id) : null;
                if ($state !== null && $definition !== null
                    && $definition->kind === ConflictRuleKind::Hard
                    && in_array($state, $definition->allowedStates, true)) {
                    $departments[(string) $department][$id] = $state;
                }
            }
        }

        $weights = [];
        foreach ((array) ($snapshot['soft_weights'] ?? []) as $id => $weight) {
            if (ConflictRuleCatalog::has($id)) {
                $weights[$id] = (int) $weight;
            }
        }

        return new self($base, $departments, (array) ($snapshot['params'] ?? []), $weights);
    }

    /**
     * Todo en estado de fábrica y sin excepciones. Los parámetros salen del registro si la aplicación lo tiene.
     */
    public static function factory(?SettingRegistry $registry = null): self
    {
        $container = Container::getInstance();
        $registry ??= $container->bound(SettingRegistry::class) ? $container->make(SettingRegistry::class) : null;

        $params = [];
        $weights = [];

        if ($registry !== null) {
            foreach (self::parameterKeys() as $key) {
                $definition = $registry->find($key);
                if ($definition !== null) {
                    $params[$key] = $definition->default;
                }
            }

            $weights = self::weightsFrom($registry->find(self::SOFT_WEIGHTS_KEY)?->default);
        }

        return new self([], [], $params, $weights);
    }

    public const string SOFT_WEIGHTS_KEY = 'solver.soft_weights';

    /**
     * Las llaves de parámetro del catálogo, sin los pesos de las SC (van aparte).
     *
     * @return list<string>
     */
    public static function parameterKeys(): array
    {
        $keys = [];
        foreach (ConflictRuleCatalog::all() as $definition) {
            foreach ($definition->parameters as $key) {
                if ($key !== self::SOFT_WEIGHTS_KEY) {
                    $keys[$key] = true;
                }
            }
        }

        return array_keys($keys);
    }

    /**
     * La tabla de pesos (`sc_01` => peso) como `SC-01` => peso, solo de las SC del catálogo.
     *
     * @return array<string, int>
     */
    public static function weightsFrom(mixed $table): array
    {
        $weights = [];
        foreach (is_array($table) ? $table : [] as $field => $weight) {
            $id = strtoupper(str_replace('_', '-', (string) $field));
            if (ConflictRuleCatalog::has($id)) {
                $weights[$id] = (int) $weight;
            }
        }

        return $weights;
    }
}

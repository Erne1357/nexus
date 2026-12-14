<?php

namespace App\Modules\Core\Rules\Conflicts;

use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\RuleState;
use InvalidArgumentException;

/**
 * Un choque del catálogo (RC-01, RC-03). Valida sus invariantes al construirse.
 */
final readonly class ConflictRuleDefinition
{
    /**
     * @param  list<RuleState>  $allowedStates
     * @param  list<string>  $parameters  llaves de SettingDefinition
     * @param  list<string>  $appliesTo  editor, tablero, asignacion, seleccion, motor
     */
    public function __construct(
        public string $id,
        public ConflictRuleKind $kind,
        public ConflictRuleFamily $family,
        public string $label,
        public string $summary,
        public array $allowedStates,
        public RuleState $defaultState,
        public ?ConflictRuleLock $lock,
        public array $parameters,
        public string $origin,
        public array $appliesTo,
    ) {
        if (! in_array($defaultState, $allowedStates, true)) {
            throw new InvalidArgumentException("{$id}: el estado de fábrica no está entre los permitidos.");
        }
        if ($lock !== null && in_array(RuleState::Off, $allowedStates, true)) {
            throw new InvalidArgumentException("{$id}: una regla con candado no admite Apagado.");
        }
        if ($lock?->isPhysical() && $allowedStates !== [RuleState::Blocks]) {
            throw new InvalidArgumentException("{$id}: un candado físico solo admite Bloquea.");
        }
        if ($kind === ConflictRuleKind::Soft && $allowedStates !== [RuleState::Warns, RuleState::Off]) {
            throw new InvalidArgumentException("{$id}: una preferencia solo admite Avisa y Apagado.");
        }
    }

    public function allows(RuleState $state): bool
    {
        return in_array($state, $this->allowedStates, true);
    }

    public function isLocked(): bool
    {
        return $this->lock !== null;
    }
}

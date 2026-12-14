<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Rules\Conflicts\ConflictRuleLock;

/**
 * Una fila de la lista de choques de «Reglas de la carga» (RC-01).
 */
final readonly class ConflictRuleRow
{
    public function __construct(
        public string $id,
        public string $label,
        public ConflictRuleKind $kind,
        public ConflictRuleFamily $family,
        public RuleState $state,
        public ?ConflictRuleLock $lock,
        public int $exceptions,
        public string $parameterSummary,
        public bool $isNew,
    ) {}
}

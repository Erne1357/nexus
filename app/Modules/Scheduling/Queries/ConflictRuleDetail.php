<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Rules\Conflicts\ConflictRuleLock;
use Carbon\CarbonImmutable;

/**
 * El detalle de un choque (RC-01 a RC-03): lo que la pantalla pinta a la derecha de la lista.
 */
final readonly class ConflictRuleDetail
{
    /**
     * @param  list<RuleState>  $allowedStates
     * @param  list<string>  $appliesTo
     * @param  list<array{key: string, label: string, type: string, unit: ?string, value: mixed, default: mixed, help: string, readOnly: bool, field: ?string}>  $parameters  `field` es el campo de la tabla de pesos cuando es una SC
     * @param  list<array{departmentId: string, departmentName: string, state: RuleState, reason: ?string, updatedAt: ?CarbonImmutable, updatedBy: ?string}>  $exceptions
     * @param  list<array{articleId: string, label: string}>  $articles
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $summary,
        public ConflictRuleKind $kind,
        public ConflictRuleFamily $family,
        public RuleState $state,
        public RuleState $defaultState,
        public array $allowedStates,
        public ?ConflictRuleLock $lock,
        public string $effect,
        public array $parameters,
        public array $exceptions,
        public string $origin,
        public array $appliesTo,
        public array $articles,
    ) {}
}

<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Scheduling\Enums\SiiDifference;

/**
 * El resultado de SiiComparisonQuery: las cifras y, por tipo de diferencia, sus renglones.
 */
final readonly class SiiComparison
{
    /**
     * @param  int  $groups  grupos de la carga en Nexus
     * @param  int  $different  grupos de Nexus con al menos una diferencia
     * @param  array<string, list<array{key: string, subject: string, code: string, nexus: string, sii: string}>>  $rows  por valor de SiiDifference
     */
    public function __construct(public int $groups, public int $different, public array $rows) {}

    public function same(): int
    {
        return $this->groups - $this->different;
    }

    public function count(SiiDifference $difference): int
    {
        return count($this->rows[$difference->value]);
    }

    /** El primer tipo que trae algo, para abrir ahí. */
    public function first(): SiiDifference
    {
        return collect(SiiDifference::cases())->first(fn (SiiDifference $difference): bool => $this->count($difference) > 0) ?? SiiDifference::Missing;
    }
}

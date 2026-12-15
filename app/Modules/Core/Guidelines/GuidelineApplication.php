<?php

namespace App\Modules\Core\Guidelines;

/**
 * Cómo aplica Nexus un artículo: qué reglas lo citan y con qué veredicto.
 */
final readonly class GuidelineApplication
{
    /** @param list<string> $rules ids de reglas (HC-08, PL-04, TP-01…) */
    public function __construct(
        public array $rules,
        public string $explanation,
        public GuidelineVerdict $verdict,
        public ?string $decidedOn = null,
        public ?string $decision = null,
        public ?int $issue = null,
    ) {}
}

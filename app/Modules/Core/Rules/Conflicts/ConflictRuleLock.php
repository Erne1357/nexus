<?php

namespace App\Modules\Core\Rules\Conflicts;

use InvalidArgumentException;

/**
 * RC-03: candado de un choque. Físico (la base lo impone) o de lineamiento (un artículo oficial del catálogo).
 */
final readonly class ConflictRuleLock
{
    public const PHYSICAL = 'physical';

    public const GUIDELINE = 'guideline';

    public function __construct(public string $kind, public ?string $guidelineArticle = null)
    {
        if (! in_array($kind, [self::PHYSICAL, self::GUIDELINE], true)) {
            throw new InvalidArgumentException("Tipo de candado desconocido: «{$kind}».");
        }
        if ($kind === self::GUIDELINE && ($guidelineArticle === null || $guidelineArticle === '')) {
            throw new InvalidArgumentException('Un candado de lineamiento exige el artículo.');
        }
        if ($kind === self::PHYSICAL && $guidelineArticle !== null) {
            throw new InvalidArgumentException('Un candado físico no lleva artículo.');
        }
    }

    public static function physical(): self
    {
        return new self(self::PHYSICAL);
    }

    public static function guideline(string $article): self
    {
        return new self(self::GUIDELINE, $article);
    }

    public function isPhysical(): bool
    {
        return $this->kind === self::PHYSICAL;
    }
}

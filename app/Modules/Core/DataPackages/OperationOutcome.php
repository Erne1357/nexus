<?php

namespace App\Modules\Core\DataPackages;

/**
 * Lo que hizo (o, en el simulacro, haría) una operación: si cambió algo y una línea legible para la consola y la bitácora
 * de corridas.
 */
final readonly class OperationOutcome
{
    private function __construct(public bool $changed, public string $line) {}

    public static function changed(string $line): self
    {
        return new self(true, $line);
    }

    public static function unchanged(string $line): self
    {
        return new self(false, $line);
    }
}

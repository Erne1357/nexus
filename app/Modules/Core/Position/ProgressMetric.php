<?php

namespace App\Modules\Core\Position;

/**
 * Un medidor de avance de «Mi puesto» («Avance de…»): `value` de `total`. Lo declaran los módulos en positionPanels().
 */
final readonly class ProgressMetric
{
    public function __construct(
        public string $label,
        public int $value,
        public int $total,
    ) {}
}

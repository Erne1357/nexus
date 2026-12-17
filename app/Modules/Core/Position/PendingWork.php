<?php

namespace App\Modules\Core\Position;

use InvalidArgumentException;

/**
 * Un pendiente de «Mi puesto»: lo que a la persona le toca hoy, con la cifra y la pantalla a la que lleva. Lo declaran
 * los módulos en positionPanels() sin que Core conozca sus pantallas. `primary` marca el pendiente principal (el del
 * botón relleno); `tone` es `warning` o `info`.
 */
final readonly class PendingWork
{
    public const array TONES = ['warning', 'info'];

    /**
     * @param  array<string, mixed>  $params  parámetros de la ruta
     */
    public function __construct(
        public string $label,
        public int $count,
        public string $route,
        public array $params = [],
        public string $tone = 'info',
        public bool $primary = false,
    ) {
        if (! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException("Tono de pendiente desconocido: {$tone}.");
        }
    }
}

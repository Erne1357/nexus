<?php

namespace App\Modules\Core\DataPackages;

use RuntimeException;
use Throwable;

/**
 * Un paquete de datos que no se puede aplicar: el archivo no se lee, un campo no pasa su validación, una clave no existe o
 * es ambigua, o una operación falló al aplicarse. El mensaje va en español y nombra la operación
 * («operación 4 (staffing.group_teacher): no existe el docente XAXX010101000»); `$operationIndex` es su número (desde 1),
 * o null si el error es del archivo completo.
 */
final class InvalidDataPackage extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $operationIndex = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * El mismo error con el número y el tipo de la operación al frente.
     */
    public static function inOperation(int $index, string $type, string $message, ?Throwable $previous = null): self
    {
        return new self("operación {$index} ({$type}): {$message}", $index, $previous);
    }
}

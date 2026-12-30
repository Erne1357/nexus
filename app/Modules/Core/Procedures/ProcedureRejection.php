<?php

namespace App\Modules\Core\Procedures;

use Illuminate\Database\QueryException;

/**
 * Lo que un procedimiento de una carga masiva (ADR-0044) rechaza a propósito y la persona puede resolver: sale con el SQLSTATE
 * `NX001` y su motivo en el mensaje.
 */
final class ProcedureRejection
{
    private const string SQLSTATE = 'NX001';

    /** El motivo, o null si la consulta falló por otra cosa. */
    public static function reason(QueryException $exception): ?string
    {
        if ($exception->getCode() !== self::SQLSTATE) {
            return null;
        }

        // «ERROR:  motivo» en la primera línea del mensaje de PostgreSQL.
        return trim((string) preg_replace('/^.*?ERROR:\s*/', '', strtok((string) ($exception->errorInfo[2] ?? ''), "\n") ?: ''));
    }
}

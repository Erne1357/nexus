<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Facades\DB;
use LogicException;
use Pdo\Pgsql;

/**
 * Sube renglones a una tabla con `COPY` de PostgreSQL, por bloques, dentro de la transacción de quien lo llama. Para las
 * cargas masivas (ADR-0044): el procedimiento lee después esa tabla.
 */
final class PostgresCopy
{
    private const int CHUNK = 5000;

    /**
     * @param  list<string>  $columns
     * @param  iterable<list<string|int|null>>  $rows  los valores en el orden de `$columns`
     */
    public static function into(string $table, array $columns, iterable $rows): int
    {
        $pdo = DB::getPdo();

        if (! $pdo instanceof Pgsql) {
            throw new LogicException('COPY solo funciona con PostgreSQL.');
        }

        $total = 0;
        $lines = [];
        $flush = function () use ($pdo, $table, $columns, &$lines): void {
            if ($lines !== []) {
                $pdo->copyFromArray($table, $lines, "\t", '\\\\N', implode(',', $columns));
                $lines = [];
            }
        };

        foreach ($rows as $row) {
            $lines[] = implode("\t", array_map(self::escape(...), $row));
            $total++;

            if (count($lines) >= self::CHUNK) {
                $flush();
            }
        }

        $flush();

        return $total;
    }

    private static function escape(string|int|null $value): string
    {
        return $value === null ? '\N' : strtr((string) $value, ['\\' => '\\\\', "\t" => '\t', "\n" => '\n', "\r" => '\r']);
    }
}

<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\DataPackages\DataOperationRegistry;
use Illuminate\Console\Command;

/**
 * Lista los tipos de operación de los paquetes de datos (ADR-0042) que declaran los módulos: tipo, qué hace y sus campos
 * (las llaves de sus reglas). Es la tabla que copia docs/operacion/datos-produccion.md.
 */
final class ListDataOperationsCommand extends Command
{
    protected $signature = 'data:operations';

    protected $description = 'Lista los tipos de operación de los paquetes de datos con sus campos';

    public function handle(DataOperationRegistry $registry): int
    {
        $rows = [];

        foreach ($registry->all() as $type => $class) {
            $fields = array_values(array_unique(array_map(fn (string $key): string => explode('.', $key)[0], array_keys($class::rules()))));
            $rows[] = [$type, $class::summary(), $fields === [] ? '—' : implode(', ', $fields)];
        }

        $this->table(['Tipo', 'Qué hace', 'Campos'], $rows);

        return self::SUCCESS;
    }
}

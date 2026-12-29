<?php

namespace App\Modules\Core\DataOperations;

use App\Modules\Core\Actions\Procedures\InstallStoredProcedure;
use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Procedures\StoredProcedure;

/**
 * `core.stored_procedure` (paquetes de datos, ADR-0042 y ADR-0044; tarea 1.230): deja instalado un procedimiento
 * almacenado de las cargas masivas. El paquete lo arma el repositorio privado nexus-sp. No es SQL libre: solo entra el
 * código cuya huella está en el catálogo de este release.
 */
final class StoredProcedureCode implements DataOperation
{
    public function __construct(private readonly ProcedureRegistry $registry, private readonly InstallStoredProcedure $install) {}

    public static function type(): string
    {
        return 'core.stored_procedure';
    }

    public static function summary(): string
    {
        return 'Instala o actualiza un procedimiento almacenado de las cargas masivas; solo acepta el código con la huella del catálogo.';
    }

    public static function rules(): array
    {
        return [
            'nombre' => ['required', 'string'],
            'sql' => ['required', 'string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $procedure = $this->registry->find($fields['nombre'])
            ?? throw new InvalidDataPackage("el procedimiento {$fields['nombre']} no está en el catálogo de este release");

        return new readonly class($this->install, $procedure, $fields['sql']) implements PreparedOperation
        {
            public function __construct(private InstallStoredProcedure $install, private StoredProcedure $procedure, private string $sql) {}

            public function apply(User $actor): OperationOutcome
            {
                $label = StoredProcedure::SCHEMA.".{$this->procedure->name}, versión {$this->procedure->version}";

                return $this->install->handle($this->procedure, $this->sql)
                    ? OperationOutcome::changed("{$label}: queda instalado")
                    : OperationOutcome::unchanged("{$label}: ya estaba al día");
            }
        };
    }
}

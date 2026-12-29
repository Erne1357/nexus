<?php

namespace App\Modules\Core\Procedures;

use App\Modules\Core\ModuleServiceProvider;
use LogicException;

/**
 * Catálogo de los procedimientos almacenados que declaran los módulos en `procedures()` de su provider (ADR-0044). Es
 * inmutable y Core lo comparte (Octane). Un nombre repetido o inválido, o una huella que no es sha256, falla al arrancar.
 */
final class ProcedureRegistry
{
    /** @var array<string, StoredProcedure> */
    private array $byName = [];

    /**
     * @param  list<StoredProcedure>  $procedures
     */
    private function __construct(array $procedures)
    {
        foreach ($procedures as $procedure) {
            if (preg_match('/^[a-z][a-z0-9_]{0,62}$/', $procedure->name) !== 1) {
                throw new LogicException("«{$procedure->name}» no es un nombre de procedimiento válido.");
            }

            if (preg_match('/^[0-9a-f]{64}$/', $procedure->sha256) !== 1) {
                throw new LogicException("La huella del procedimiento «{$procedure->name}» no es un sha256.");
            }

            if (isset($this->byName[$procedure->name])) {
                throw new LogicException("El procedimiento «{$procedure->name}» está repetido.");
            }

            $this->byName[$procedure->name] = $procedure;
        }
    }

    /**
     * @param  iterable<ModuleServiceProvider>  $modules
     */
    public static function fromModules(iterable $modules): self
    {
        $procedures = [];

        foreach ($modules as $module) {
            array_push($procedures, ...$module->procedures());
        }

        return new self($procedures);
    }

    /**
     * @param  list<StoredProcedure>  $procedures
     */
    public static function fromList(array $procedures): self
    {
        return new self($procedures);
    }

    public function find(string $name): ?StoredProcedure
    {
        return $this->byName[$name] ?? null;
    }

    /**
     * @return list<StoredProcedure>
     */
    public function all(): array
    {
        return array_values($this->byName);
    }
}

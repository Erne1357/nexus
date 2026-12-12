<?php

namespace App\Modules\Core\Mail\Dispatch;

use App\Modules\Core\ModuleServiceProvider;
use LogicException;

/**
 * Catálogo de los envíos de correo que declaran los módulos en mailDispatches() de su provider. Se valida al armarlo:
 * una llave repetida o que no cumple `/^[a-z_]+\.[a-z_]+$/` es un LogicException, así que un catálogo mal armado falla
 * al arrancar.
 *
 * Core lo arma una vez y lo comparte entre peticiones (Octane): es inmutable y no guarda el estado de los interruptores,
 * que viven en la base. El orden es el de los módulos y, dentro, el de su declaración.
 */
final class MailDispatchRegistry
{
    /** @var array<string, MailDispatch> */
    private array $byKey = [];

    /**
     * @param  list<MailDispatch>  $definitions
     */
    private function __construct(array $definitions)
    {
        foreach ($definitions as $definition) {
            if (preg_match('/^[a-z_]+\.[a-z_]+$/', $definition->key) !== 1) {
                throw new LogicException("La llave de envío «{$definition->key}» no tiene el formato modulo.nombre en minúsculas.");
            }

            if (isset($this->byKey[$definition->key])) {
                throw new LogicException("La llave de envío «{$definition->key}» está repetida (módulos {$this->byKey[$definition->key]->module} y {$definition->module}).");
            }

            $this->byKey[$definition->key] = $definition;
        }
    }

    /**
     * @param  iterable<ModuleServiceProvider>  $modules
     */
    public static function fromModules(iterable $modules): self
    {
        $definitions = [];

        foreach ($modules as $module) {
            array_push($definitions, ...$module->mailDispatches());
        }

        return new self($definitions);
    }

    /**
     * @param  list<MailDispatch>  $definitions
     */
    public static function fromDefinitions(array $definitions): self
    {
        return new self($definitions);
    }

    public function find(string $key): ?MailDispatch
    {
        return $this->byKey[$key] ?? null;
    }

    /**
     * @throws LogicException si ningún módulo declaró la llave
     */
    public function get(string $key): MailDispatch
    {
        return $this->byKey[$key] ?? throw new LogicException("El envío «{$key}» no lo declaró ningún módulo.");
    }

    /**
     * @return list<MailDispatch>
     */
    public function all(): array
    {
        return array_values($this->byKey);
    }

    /**
     * Los envíos por área, en el orden de declaración: área => envíos.
     *
     * @return array<string, list<MailDispatch>>
     */
    public function areas(): array
    {
        $groups = [];

        foreach ($this->byKey as $definition) {
            $groups[$definition->area][] = $definition;
        }

        return $groups;
    }
}

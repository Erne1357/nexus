<?php

namespace App\Modules\Core\DataPackages;

use App\Modules\Core\ModuleServiceProvider;
use Illuminate\Container\Container;
use LogicException;

/**
 * Catálogo de los tipos de operación de los paquetes de datos (ADR-0042) que declaran los módulos en `dataOperations()`
 * de su provider. Se valida al armarlo: un tipo repetido, un nombre que no sea `modulo.recurso` o una clase que no
 * implemente DataOperation es un LogicException, así que un catálogo mal armado falla al arrancar.
 *
 * Core lo arma una vez y lo comparte (Octane): es inmutable y solo guarda nombres de clase. El orden es el de los módulos
 * y, dentro, el de su declaración. make() resuelve con el contenedor una instancia nueva cada vez.
 */
final class DataOperationRegistry
{
    private const string TYPE_PATTERN = '/^[a-z_]+\.[a-z_.]+$/';

    /** @var array<string, class-string<DataOperation>> */
    private array $byType = [];

    /**
     * @param  list<class-string>  $classes
     */
    private function __construct(array $classes)
    {
        foreach ($classes as $class) {
            if (! is_subclass_of($class, DataOperation::class)) {
                throw new LogicException("{$class} no implementa DataOperation.");
            }

            $type = $class::type();

            if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
                throw new LogicException("El tipo de operación «{$type}» ({$class}) no tiene la forma modulo.recurso.");
            }

            if (isset($this->byType[$type])) {
                throw new LogicException("El tipo de operación «{$type}» está repetido ({$this->byType[$type]} y {$class}).");
            }

            $this->byType[$type] = $class;
        }
    }

    /**
     * @param  iterable<ModuleServiceProvider>  $modules
     */
    public static function fromModules(iterable $modules): self
    {
        $classes = [];

        foreach ($modules as $module) {
            array_push($classes, ...$module->dataOperations());
        }

        return new self($classes);
    }

    /**
     * @param  list<class-string>  $classes
     */
    public static function fromClasses(array $classes): self
    {
        return new self($classes);
    }

    public function has(string $type): bool
    {
        return isset($this->byType[$type]);
    }

    /**
     * @throws LogicException si ningún módulo declaró el tipo
     */
    public function make(string $type): DataOperation
    {
        $class = $this->byType[$type] ?? throw new LogicException("El tipo de operación «{$type}» no lo declaró ningún módulo.");

        return Container::getInstance()->make($class);
    }

    /**
     * Los tipos con su clase, en el orden de los módulos.
     *
     * @return array<string, class-string<DataOperation>>
     */
    public function all(): array
    {
        return $this->byType;
    }
}

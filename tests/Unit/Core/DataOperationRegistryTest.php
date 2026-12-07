<?php

use App\Modules\Core\DataPackages\DataOperationRegistry;
use App\Modules\Core\ModuleServiceProvider;
use Illuminate\Container\Container;
use Tests\Fixtures\DataPackages\DuplicateNoopOperation;
use Tests\Fixtures\DataPackages\MalformedTypeOperation;
use Tests\Fixtures\DataPackages\NoopOperation;
use Tests\Fixtures\DataPackages\OtherNoopOperation;

/*
| El registro de tipos de operación de los paquetes de datos (ADR-0041): junta los que declara cada módulo en
| `dataOperations()` y rechaza tipos repetidos o con un nombre que no sea `modulo.recurso`.
*/

/**
 * Un módulo de prueba que declara los tipos dados.
 *
 * @param  list<class-string>  $types
 */
function dataOperationsModule(array $types): ModuleServiceProvider
{
    return new class(new Container, $types) extends ModuleServiceProvider
    {
        /** @param list<class-string> $types */
        public function __construct($app, private readonly array $types)
        {
            parent::__construct($app);
        }

        public function dataOperations(): array
        {
            return $this->types;
        }
    };
}

it('junta los tipos de todos los módulos y los resuelve por nombre', function () {
    $registry = DataOperationRegistry::fromModules([
        dataOperationsModule([NoopOperation::class]),
        dataOperationsModule([]),
        dataOperationsModule([OtherNoopOperation::class]),
    ]);

    expect($registry->has('fixture.noop'))->toBeTrue()
        ->and($registry->has('fixture.other_noop'))->toBeTrue()
        ->and($registry->has('fixture.desconocido'))->toBeFalse()
        ->and($registry->all())->toBe(['fixture.noop' => NoopOperation::class, 'fixture.other_noop' => OtherNoopOperation::class])
        ->and($registry->make('fixture.other_noop'))->toBeInstanceOf(OtherNoopOperation::class);
});

it('por omisión un módulo no declara tipos', function () {
    $module = new class(new Container) extends ModuleServiceProvider {};

    expect($module->dataOperations())->toBe([]);
});

it('rechaza un tipo repetido', function () {
    DataOperationRegistry::fromModules([
        dataOperationsModule([NoopOperation::class]),
        dataOperationsModule([DuplicateNoopOperation::class]),
    ]);
})->throws(LogicException::class, 'fixture.noop');

it('rechaza un nombre que no sea modulo.recurso', function () {
    DataOperationRegistry::fromModules([dataOperationsModule([MalformedTypeOperation::class])]);
})->throws(LogicException::class, 'Fixture-Noop');

it('rechaza una clase que no es un tipo de operación', function () {
    DataOperationRegistry::fromModules([dataOperationsModule([stdClass::class])]);
})->throws(LogicException::class, 'stdClass');

it('un tipo desconocido no se puede resolver', function () {
    DataOperationRegistry::fromModules([])->make('fixture.noop');
})->throws(LogicException::class, 'fixture.noop');

<?php

use App\Modules\Core\Mail\Dispatch\MailDispatch;
use App\Modules\Core\Mail\Dispatch\MailDispatchKind;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\ModuleServiceProvider;

/*
| El registro de envíos de correo (1.158): inmutable, se valida al armarlo.
*/

function probeDispatch(string $key, string $area = 'Accesos'): MailDispatch
{
    return new MailDispatch($key, 'core', $area, 'Envío de prueba', MailDispatchKind::Manual, 'Un botón', 'Quien lo pide', 'No sale nada');
}

it('rechaza una llave de envío repetida', function () {
    MailDispatchRegistry::fromDefinitions([probeDispatch('core.mail_test'), probeDispatch('core.mail_test')]);
})->throws(LogicException::class, 'repetida');

it('agrupa los envíos por área en el orden de declaración', function () {
    $registry = MailDispatchRegistry::fromDefinitions([
        probeDispatch('core.uno', 'Accesos'),
        probeDispatch('core.dos', 'Selección'),
        probeDispatch('core.tres', 'Accesos'),
    ]);

    expect(array_keys($registry->areas()))->toBe(['Accesos', 'Selección'])
        ->and(array_map(fn (MailDispatch $d) => $d->key, $registry->areas()['Accesos']))->toBe(['core.uno', 'core.tres'])
        ->and($registry->find('core.dos')?->area)->toBe('Selección')
        ->and($registry->find('core.nada'))->toBeNull()
        ->and($registry->all())->toHaveCount(3);
});

it('rechaza una llave con formato inválido', function (string $key) {
    MailDispatchRegistry::fromDefinitions([probeDispatch($key)]);
})->with(['sin punto' => 'core', 'mayúsculas' => 'Core.mail', 'dígitos' => 'core.mail2', 'dos puntos' => 'core.a.b'])
    ->throws(LogicException::class, 'formato');

it('get falla con una llave que nadie declaró', function () {
    MailDispatchRegistry::fromDefinitions([])->get('core.nada');
})->throws(LogicException::class);

it('las etiquetas de la clase del envío', function () {
    expect(MailDispatchKind::Manual->label())->toBe('Manual')
        ->and(MailDispatchKind::Automatic->label())->toBe('Automático')
        ->and(MailDispatchKind::Scheduled->label())->toBe('Programado');
});

it('fromModules junta los envíos que declaran los providers', function () {
    $provider = new class(app()) extends ModuleServiceProvider
    {
        public function mailDispatches(): array
        {
            return [probeDispatch('core.uno'), probeDispatch('core.dos')];
        }
    };

    $registry = MailDispatchRegistry::fromModules([$provider, new class(app()) extends ModuleServiceProvider {}]);

    expect(array_map(fn (MailDispatch $d) => $d->key, $registry->all()))->toBe(['core.uno', 'core.dos']);
});

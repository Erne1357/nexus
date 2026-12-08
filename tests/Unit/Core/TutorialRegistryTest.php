<?php

use App\Modules\Core\Tutorials\Tutorial;
use App\Modules\Core\Tutorials\TutorialRegistry;

/*
| El registro de tutoriales (TU-01): cada módulo declara los suyos; una llave repetida, inválida o la del aviso del
| primer ingreso no arranca.
*/

function registryTutorial(string $key): Tutorial
{
    return new Tutorial(key: $key, title: 'T', summary: 'S', route: 'home', permission: null, script: '/x.json');
}

it('TU-01: junta los tutoriales y los encuentra por llave', function () {
    $registry = TutorialRegistry::of([registryTutorial('uno'), registryTutorial('dos')]);

    expect(array_map(fn (Tutorial $tutorial): string => $tutorial->key, $registry->all()))->toBe(['uno', 'dos'])
        ->and($registry->find('dos')?->key)->toBe('dos')
        ->and($registry->find('tres'))->toBeNull();
});

it('TU-01: rechaza una llave repetida', function () {
    TutorialRegistry::of([registryTutorial('uno'), registryTutorial('uno')]);
})->throws(LogicException::class, 'declarado dos veces');

it('TU-01: rechaza una llave inválida o la del aviso del primer ingreso', function (string $key) {
    TutorialRegistry::of([registryTutorial($key)]);
})->with(['Mayúsculas', 'con espacio', 'invitacion'])->throws(LogicException::class);

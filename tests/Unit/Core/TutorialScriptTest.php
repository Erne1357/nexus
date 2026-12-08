<?php

use App\Modules\Core\Tutorials\TutorialScript;

/*
| Los pasos de un tutorial viven en JSON (TU-04) y se revisan al cargarlos: una llave desconocida, un paso sin texto o
| sin las reglas que lo respaldan no se cargan a medias.
*/

function tutorialStep(array $overrides = []): array
{
    return array_merge(['id' => 'uno', 'title' => 'Título', 'body' => 'Texto', 'rules' => ['SEL-05']], $overrides);
}

it('TU-04: acepta un guion completo', function () {
    expect(TutorialScript::errors(['title' => 'T', 'who' => 'Quién', 'steps' => [
        tutorialStep(),
        tutorialStep(['id' => 'dos', 'target' => '[data-tour=x]', 'targetPhone' => '#y', 'scene' => ['stage' => 'turno'], 'await' => ['selector' => '#b', 'label' => 'Toca', 'then' => '#c'], 'real' => true, 'variant' => 'docente', 'shell' => ['menu' => true], 'rules' => ['CO-S2', 'TU-01']]),
    ]]))->toBe([]);
});

it('TU-04: rechaza llaves desconocidas, ids repetidos, pasos sin texto y sin reglas', function () {
    $errors = TutorialScript::errors(['title' => 'T', 'who' => 'Q', 'steps' => [
        tutorialStep(['extra' => 1]),
        tutorialStep(['body' => '']),
        tutorialStep(['id' => 'tres', 'rules' => []]),
        tutorialStep(['id' => 'cuatro', 'await' => ['selector' => '#a']]),
        tutorialStep(['id' => 'cinco', 'shell' => ['bell' => true]]),
        tutorialStep(['id' => 'seis', 'scene' => ['a', 'b']]),
    ]]);

    expect($errors)->toContain('Paso 1: llave desconocida «extra».')
        ->toContain('Paso 2: «id» repetido (uno).')
        ->toContain('Paso 2: falta «body».')
        ->toContain('Paso 3: «rules» lista las reglas que lo respaldan (SEL-05, TU-01…).')
        ->toContain('Paso 4: «await» lleva «selector» y «label» (y, si acaso, «labelPhone» y «then»).')
        ->toContain('Paso 5: «shell» solo lleva «menu», «menuAuto» y «card», sí o no.')
        ->toContain('Paso 6: «scene» debe ser un objeto.');
});

it('TU-04: sin pasos, sin título o con llaves de más, no es un guion', function () {
    expect(TutorialScript::errors(['steps' => [], 'otra' => 1]))
        ->toContain('Falta «title».')
        ->toContain('Falta «who».')
        ->toContain('Faltan los pasos.');
});

it('TU-04: un perfil ve los pasos comunes y los suyos, sin las reglas', function () {
    $path = tempnam(sys_get_temp_dir(), 'guion');
    file_put_contents($path, json_encode(['title' => 'T', 'who' => 'Q', 'steps' => [
        tutorialStep(),
        tutorialStep(['id' => 'docente', 'variant' => 'docente']),
        tutorialStep(['id' => 'alumno', 'variant' => 'alumno']),
    ]]));

    $script = TutorialScript::load($path);
    unlink($path);

    expect(array_column($script->steps('docente'), 'id'))->toBe(['uno', 'docente'])
        ->and(array_column($script->steps('alumno'), 'id'))->toBe(['uno', 'alumno'])
        ->and(array_column($script->steps(null), 'id'))->toBe(['uno'])
        ->and($script->steps('docente')[0])->not->toHaveKey('rules');
});

it('TU-04: un guion con errores no se carga', function () {
    $path = tempnam(sys_get_temp_dir(), 'guion');
    file_put_contents($path, json_encode(['title' => 'T', 'who' => 'Q', 'steps' => [['id' => 'x']]]));

    expect(fn () => TutorialScript::load($path))->toThrow(InvalidArgumentException::class);
    unlink($path);
});

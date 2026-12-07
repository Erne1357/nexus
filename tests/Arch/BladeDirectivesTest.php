<?php

use Symfony\Component\Finder\Finder;

/*
| Blade solo compila una directiva que no va pegada a una palabra ni a otra directiva: en «asignado@endif» o
| «@endif@if» la segunda sale tal cual en la página («Este grupo ya fue asignado@if (…)», QA de tutoriales, 7 de
| diciembre de 2026). Ninguna directiva de control va pegada a una letra, un número o un guion bajo.
*/
it('no pega una directiva de Blade a una palabra ni a otra directiva', function () {
    $offenders = [];

    foreach (Finder::create()->files()->in([dirname(__DIR__, 2).'/app', dirname(__DIR__, 2).'/resources/views'])->name('*.blade.php') as $file) {
        $source = preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());

        foreach (explode("\n", $source) as $index => $line) {
            if (preg_match('/\w@(if|elseif|else|endif|unless|endunless|isset|endisset|foreach|endforeach|forelse|endforelse|php|endphp|error|enderror)\b/', $line) === 1) {
                $offenders[] = $file->getRelativePathname().':'.($index + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});

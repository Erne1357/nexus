<?php

use Symfony\Component\Finder\Finder;

/*
| LV-01: la superficie «asignado» sale de AssignedSurface (relleno, riel, borde y clave); una vista que copia sus clases
| como texto se queda atrás cuando el helper cambia.
*/
it('ninguna vista Blade copia el riel de AssignedSurface como texto', function () {
    $offenders = [];

    foreach (Finder::create()->files()->in([dirname(__DIR__, 2).'/app', dirname(__DIR__, 2).'/resources/views'])->name('*.blade.php') as $file) {
        if (str_contains($file->getContents(), 'var(--color-assigned-border)')) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

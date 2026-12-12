<?php

use Symfony\Component\Finder\Finder;

/*
| Todo correo sale por una notificación con su envío (CE-03, 1.159 y 1.161): un Mailable o la fachada Mail dejarían pasar
| un correo sin su interruptor. Solo se permiten el registro del transporte `microsoft-graph` (Mail::extend en
| CoreServiceProvider) y el simulacro de los paquetes de datos (Mail::fake en DryRunSandbox).
*/
it('ningún módulo usa la fachada Mail ni Mailable fuera de las dos excepciones', function () {
    $allowed = ['Core/CoreServiceProvider.php', 'Core/DataPackages/DryRunSandbox.php'];
    $offenders = [];

    foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app/Modules')->name('*.php') as $file) {
        $relative = $file->getRelativePathname();

        if (in_array($relative, $allowed, true)) {
            continue;
        }

        if (preg_match('/^use\s+Illuminate\\\\(Support\\\\Facades\\\\Mail|Mail\\\\Mailable);/m', $file->getContents()) === 1
            || preg_match('/extends\s+\\\\?Illuminate\\\\Mail\\\\Mailable|\\\\Illuminate\\\\Support\\\\Facades\\\\Mail::/', $file->getContents()) === 1) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([]);
});

it('las dos excepciones existen, para que el permiso no sobreviva a un archivo movido', function () {
    foreach (['Core/CoreServiceProvider.php', 'Core/DataPackages/DryRunSandbox.php'] as $path) {
        expect(is_file(dirname(__DIR__, 2).'/app/Modules/'.$path))->toBeTrue();
    }
});

<?php

use App\Modules\Core\Notifications\HasMailDispatch;
use Symfony\Component\Finder\Finder;

/*
| Todo aviso que sale por correo dice de cuál envío es (1.159): implementa HasMailDispatch y cada llave que puede
| devolver está declarada en mailDispatches() de algún provider.
*/

/**
 * Las clases de app/Modules/<Modulo>/Notifications que definen toMail().
 *
 * @return array<class-string, string> clase => código fuente
 */
function mailNotificationSources(): array
{
    $classes = [];

    foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app/Modules')->path('/\/Notifications\//')->name('*.php') as $file) {
        $source = $file->getContents();

        if (! str_contains($source, 'function toMail(')) {
            continue;
        }

        $module = explode('/', str_replace(dirname(__DIR__, 2).'/app/Modules/', '', $file->getRealPath()))[0];
        $classes["App\\Modules\\{$module}\\Notifications\\".$file->getBasename('.php')] = $source;
    }

    return $classes;
}

arch('toda notificación con toMail implementa HasMailDispatch')
    ->expect(fn () => array_keys(mailNotificationSources()))
    ->each->toImplement(HasMailDispatch::class);

it('los 18 avisos con correo son los que se conocen', function () {
    expect(mailNotificationSources())->toHaveCount(18);
});

/**
 * Las llaves que declaran los providers en mailDispatches().
 *
 * @return list<string>
 */
function declaredMailDispatchKeys(): array
{
    $keys = [];

    foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app/Modules')->depth(1)->name('*ServiceProvider.php') as $file) {
        preg_match_all("/key: '([a-z_]+\\.[a-z_]+)'/", $file->getContents(), $matches);
        array_push($keys, ...$matches[1]);
    }

    return $keys;
}

it('cada llave que devuelve un aviso está registrada', function () {
    $declared = declaredMailDispatchKeys();
    $found = [];

    foreach (mailNotificationSources() as $class => $source) {
        // Solo donde el aviso nombra su llave: la constante, la propiedad o el `reminder ? … : …`; no sus nombres de ruta.
        $lines = implode("\n", array_filter(explode("\n", $source), fn (string $line): bool => preg_match('/const string|\$dispatch\s*=|reminder \?/', $line) === 1));
        preg_match_all("/'((?:core|catalog_validation|students|academic_load|staffing|faculty)\\.[a-z_]+)'/", $lines, $matches);

        expect($matches[1])->not->toBeEmpty("{$class} no lleva su llave");

        foreach ($matches[1] as $key) {
            expect(in_array($key, $declared, true))->toBeTrue("{$class} usa «{$key}», que ningún módulo declaró");
            $found[$key] = true;
        }
    }

    // Y al revés: ningún envío declarado se queda sin quien lo mande (los de AccessInvitation los pasan sus emisores).
    $senders = collect(['Core/Actions', 'Faculty/Actions', 'CatalogValidation/Actions', 'Staffing/Actions'])
        ->flatMap(fn (string $dir) => iterator_to_array((new Finder)->files()->in(dirname(__DIR__, 2)."/app/Modules/{$dir}")->name('*.php'), false))
        ->map(fn ($file) => $file->getContents())
        ->implode("\n");

    foreach ($declared as $key) {
        expect(isset($found[$key]) || str_contains($senders, "'{$key}'"))->toBeTrue("«{$key}» no lo manda nadie");
    }
});

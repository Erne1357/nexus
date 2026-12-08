<?php

use Symfony\Component\Finder\Finder;

/*
| Contraste del texto secundario (tarea 1.121, QA; DESIGN.md, «Colors»). El texto secundario va en `text-neutral`
| (5.8:1 sobre blanco, 4.9:1 sobre el lila de «asignado»); con una opacidad (`text-neutral/70`) baja de 4.5:1. Y el
| subtítulo de `x-header` de MaryUI es `text-base-content/50` si llega como atributo: va como `<x-slot:subtitle
| class="text-neutral!">`.
*/

/**
 * @return list<string> las vistas Blade de los módulos que cumplen el patrón
 */
function contrastViewsMatching(string $pattern): array
{
    $root = dirname(__DIR__, 2);
    $matches = [];

    foreach (Finder::create()->files()->in("{$root}/app/Modules")->name('*.blade.php') as $file) {
        $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());

        if (preg_match($pattern, $source) === 1) {
            $matches[] = str_replace("{$root}/", '', $file->getPathname());
        }
    }

    sort($matches);

    return $matches;
}

it('secondary text never uses text-neutral with an opacity', function () {
    expect(contrastViewsMatching('/(?<![\w-])text-neutral\/\d+/'))->toBe([]);
});

it('page headers pass the subtitle as a slot in text-neutral, never as an attribute (MaryUI default is 50% opacity)', function () {
    expect(contrastViewsMatching('/<x-header\b[^>]*\ssubtitle=/'))->toBe([]);
});

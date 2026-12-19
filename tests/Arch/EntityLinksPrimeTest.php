<?php

use Symfony\Component\Finder\Finder;

/*
| LV-02: los enlaces a entidades se precargan en el componente (with()), no en la vista: una vista que llama a
| EntityLinkUrls hace consultas desde Blade (CLAUDE.md §4.4).
*/
it('ninguna vista Blade llama a EntityLinkUrls', function () {
    $offenders = [];

    foreach (Finder::create()->files()->in([dirname(__DIR__, 2).'/app', dirname(__DIR__, 2).'/resources/views'])->name('*.blade.php') as $file) {
        if (str_contains($file->getContents(), 'EntityLinkUrls')) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

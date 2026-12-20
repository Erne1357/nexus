<?php

use Symfony\Component\Finder\Finder;

/*
| Toda llamada saliente va por la fachada Http: `external_ms` (ADR-0041) se mide con un middleware global de ese cliente,
| y lo que saliera por otro lado no se contaría en la línea de la petición ni en la del job.
*/
it('ningún módulo llama por HTTP sin la fachada Http', function () {
    $offenders = [];

    foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
        // Sin comentarios: nombrar una de estas funciones en uno no es llamarla.
        if (preg_match('/\b(curl_init|curl_multi_init|fsockopen|stream_socket_client|SoapClient)\b|GuzzleHttp\\\\Client\b|Symfony\\\\Component\\\\HttpClient\b|\b(file_get_contents|fopen)\(\s*[\'"]https?:/', php_strip_whitespace($file->getRealPath())) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

<?php

use Illuminate\Support\Facades\Route;

// Solo en la variante del smoke: una excepción con traza larga, para comprobar que llega entera a los registros.
Route::get('/smoke/error', function () {
    $dig = function (int $depth) use (&$dig): never {
        throw_if($depth === 0, RuntimeException::class, 'smoke-error');
        $dig($depth - 1);
    };

    $dig(60);
});

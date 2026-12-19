<?php

use App\Modules\Core\Actions\ResetUserPasswordToDefault;

/*
| CF-10 (confirmado el 8 de diciembre de 2026): «Restablecer sin correo» nunca intenta mandar correo, para que sirva
| cuando no hay cuenta de envío conectada. Su Action no toca Notification, Mail ni la cola.
*/

arch('the reset-to-default action never uses notifications, mail or queues')
    ->expect(ResetUserPasswordToDefault::class)
    ->not->toUse([
        'Illuminate\Support\Facades\Notification',
        'Illuminate\Support\Facades\Mail',
        'Illuminate\Support\Facades\Queue',
        'Illuminate\Notifications',
        'Illuminate\Mail',
        'Illuminate\Contracts\Mail',
        'Illuminate\Contracts\Queue',
        'App\Modules\Core\Notifications',
    ]);

test('the reset-to-default action does not call notify or mail anywhere in its source', function () {
    $source = (string) file_get_contents((new ReflectionClass(ResetUserPasswordToDefault::class))->getFileName());

    expect($source)->not->toMatch('/->notify(Now)?\(|Mail::|Notification::|dispatch\(/');
});

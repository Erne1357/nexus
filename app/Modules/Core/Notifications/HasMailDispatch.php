<?php

namespace App\Modules\Core\Notifications;

/**
 * Un aviso que sale por correo y sabe de cuál envío es (llave `modulo.nombre`, declarada en `mailDispatches()` de un
 * provider): cada correo lleva esa llave en la cabecera `nexus_dispatch` (MailDispatches::HEADER).
 */
interface HasMailDispatch
{
    public function mailDispatch(): string;
}

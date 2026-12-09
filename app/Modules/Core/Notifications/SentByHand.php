<?php

namespace App\Modules\Core\Notifications;

/**
 * Un correo que alguien manda a propósito (CE-03): un botón del administrador (invitación, reenvío, credenciales
 * temporales, la prueba de la cuenta de correo) o el enlace que la persona pide en «¿Olvidaste tu contraseña?».
 * sentByHand() dice si esta instancia lo es: la misma invitación de acceso sale sola al publicar una selección (SEL-13)
 * y a mano desde la ficha o el monitor. Con «Correos automáticos» apagado solo estos salen por correo
 * (SkipAutomaticMail).
 */
interface SentByHand
{
    public function sentByHand(): bool;
}

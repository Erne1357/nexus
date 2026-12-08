<?php

namespace App\Modules\Core\Enums;

/**
 * De dónde salió la contraseña de un usuario (`users.password_origin`, AC-12); nulo si no tiene (sin acceso, AC-01).
 *
 * - **Por defecto**: la contraseña por defecto, que ponían «Dar acceso» o el
 *   reinicio del admin antes de 1.22-C2; obliga a cambiarla. El panel ya no da acceso con ella: invita por enlace (CF-07);
 *   solo la pone «Restablecer sin correo» (ResetUserPasswordToDefault, CF-10) y el comando `core:provision-staff`.
 * - **NIP del SII**: la del alumno, que trae la migración del SII (AC-10). Solo con este origen el login completa con
 *   ceros un NIP corto (AC-11) y una nueva corrida la pone al día.
 * - **Propia**: la eligió el usuario al cambiarla (UpdateUserPassword), al restablecerla por correo
 *   (ResetForgottenPassword) o al activar su acceso con la invitación (AcceptAccessInvitation, AC-08); nadie la pisa
 *   salvo «Enviar credenciales» (CF-11), que avisa que la reemplazó.
 * - **Temporal**: la generó Nexus para esa persona y se la mandó por correo con su usuario (SendTemporaryCredentials,
 *   CF-11); siempre con `must_change_password`, que obliga a cambiarla al entrar.
 */
enum PasswordOrigin: string
{
    case Default = 'default';
    case SiiNip = 'sii_nip';
    case User = 'user';
    case Temporary = 'temporary';

    public function label(): string
    {
        return match ($this) {
            self::Default => 'Por defecto',
            self::SiiNip => 'NIP del SII',
            self::User => 'Propia',
            self::Temporary => 'Temporal',
        };
    }
}

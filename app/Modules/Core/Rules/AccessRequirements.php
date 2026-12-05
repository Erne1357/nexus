<?php

namespace App\Modules\Core\Rules;

use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\PrivacyNotice;

/**
 * Lo que un usuario que ya entró tiene que hacer antes de usar Nexus. Lo preguntan los middleware del grupo `web`
 * (EnsurePasswordIsChanged y EnsurePrivacyNoticeAccepted), la pantalla de cambio de contraseña, la del aviso de
 * privacidad, UpdateUserPassword y la respuesta del login. Solo lee el usuario: no guarda estado (Octane).
 */
final class AccessRequirements
{
    /**
     * Si debe cambiar su contraseña antes de seguir: la tiene marcada para cambiarla (`must_change_password`, supuesto 2
     * de PROJECT.md) o entra con su NIP del SII (AC-12: el cambio del NIP es obligatorio desde el 26 de noviembre de
     * 2026). Lo segundo sale del origen de la contraseña, así que no hubo que marcar a nadie en la base.
     */
    public static function mustChangePassword(User $user): bool
    {
        return $user->must_change_password || $user->password_origin === PasswordOrigin::SiiNip;
    }

    /**
     * AC-22: si debe aceptar el aviso de privacidad antes de seguir: no ha aceptado la versión vigente
     * (PrivacyNotice::VERSION). Vale para todo usuario, alumno o personal, el admin incluido (decisión del usuario del 4
     * de diciembre de 2026: el aviso es el general del TecNM).
     */
    public static function mustAcceptPrivacyNotice(User $user): bool
    {
        return $user->privacy_notice_version !== PrivacyNotice::VERSION;
    }
}

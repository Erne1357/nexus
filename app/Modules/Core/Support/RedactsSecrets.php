<?php

namespace App\Modules\Core\Support;

/**
 * Oculta lo que parece un secreto en un texto que se guarda o se muestra (errores de correos y de trabajos fallidos, CF-S8):
 * `token=` y `signature=` en una URL, aunque lleven prefijo (`reset_token=`, `access_token=`); esas claves dentro de un
 * JSON (`"token":"…"`); el token de la ruta de restablecer contraseña (`/restablecer-contrasena/{token}`) y la huella de la
 * ruta de la invitación de acceso (`/acceso/{user}/{hash}`), y los de sus URL de antes (`/reset-password/`, `/access/`,
 * ADR-0044). Hoy el token del restablecimiento va en la consulta (`?token=`), que tapa la primera regla. La bitácora y el registro de correos no se editan, así que
 * esto va antes de escribir.
 */
final class RedactsSecrets
{
    public const string MASK = '[oculto]';

    public static function redact(string $text): string
    {
        $mask = self::MASK;

        return (string) preg_replace(
            [
                '/([A-Za-z0-9_]*(?:token|signature)=)[^&\s"\')\]]+/i',
                '/(\\\\?"[A-Za-z0-9_]*(?:token|signature)\\\\?"\s*:\s*\\\\?")[^"\\\\]*/i',
                '#(/(?:reset-password|restablecer-contrasena)/)[^/\s?"\')\]]+#i',
                '#(/(?:access|acceso)/[^/\s?"\')\]]+/)[^/\s?"\')\]]+#i',
            ],
            ['$1'.$mask, '$1'.$mask, '$1'.$mask, '$1'.$mask],
            $text,
        );
    }
}

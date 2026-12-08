<?php

namespace App\Modules\Core\Support;

/**
 * La forma de un correo en Nexus, la misma en todos los módulos (AC-06, confirmado el 8 de diciembre de 2026): letras con
 * acento y «ñ» valen en la parte local (`FILTER_FLAG_EMAIL_UNICODE`; los apellidos de Juárez los llevan: «muñoz»,
 * «peña»), y los espacios y los caracteres de otro tipo no. Los correos institucionales se capturan solo con la parte
 * antes de la arroba: el dominio institucional lo pone el sistema (`complete()`).
 */
final class EmailAddress
{
    public static function isValid(?string $email): bool
    {
        $email = trim((string) $email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false;
    }

    /**
     * Lo capturado sin espacios y en minúsculas (con `mb_strtolower`, que respeta la «ñ»), con `@dominio` si solo trae la
     * parte local; si trae arroba se deja como viene, para que quien valida vea el otro dominio. Vacío sigue vacío.
     */
    public static function complete(?string $input, string $domain): string
    {
        $input = mb_strtolower(trim((string) $input));

        if ($input === '' || str_contains($input, '@')) {
            return $input;
        }

        return $input.'@'.mb_strtolower($domain);
    }

    /**
     * Lo que se muestra en el campo con el dominio fijo: el correo sin su `@dominio` si es del dominio; cualquier otra
     * cosa se deja igual, para que el error lo diga.
     */
    public static function localPart(?string $email, string $domain): string
    {
        $email = trim((string) $email);
        $suffix = '@'.mb_strtolower($domain);

        return $suffix !== '@' && str_ends_with(mb_strtolower($email), $suffix)
            ? mb_substr($email, 0, mb_strlen($email) - mb_strlen($suffix))
            : $email;
    }
}

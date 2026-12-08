<?php

namespace App\Modules\Core\Support;

use Closure;
use Normalizer;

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
        $email = self::composed(trim((string) $email));

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false;
    }

    /**
     * Lo capturado sin espacios, con las letras compuestas (una «ñ» pegada como `n` + tilde queda «ñ») y en minúsculas (con `mb_strtolower`, que respeta la «ñ»), con `@dominio` si solo trae la
     * parte local (el dominio puede ser un Closure, que solo se llama entonces); si trae arroba se deja como viene, para que quien valida vea el otro dominio. Vacío sigue vacío.
     */
    public static function complete(?string $input, string|Closure $domain): string
    {
        $input = mb_strtolower(self::composed(trim((string) $input)));

        if ($input === '' || str_contains($input, '@')) {
            return $input;
        }

        return $input.'@'.mb_strtolower($domain instanceof Closure ? $domain() : $domain);
    }

    /**
     * Por qué un correo ya completado (`complete()`) no vale como institucional; nulo si vale. Si es de otro dominio, que
     * debe terminar en el institucional; si es del dominio pero la parte local no es de un correo, qué se escribe antes de la
     * arroba (quien capturó solo esa parte no escribió ningún dominio).
     */
    public static function institutionalProblem(string $email, string $domain): ?string
    {
        $domain = mb_strtolower($domain);
        $suffix = '@'.$domain;

        if ($domain === '' || ! str_ends_with($email, $suffix)) {
            return "El correo institucional debe terminar en {$suffix}.";
        }

        return self::isValid($email) ? null : "Antes de {$suffix} solo van letras (con acento y «ñ»), números y . _ - +.";
    }

    /**
     * El texto en forma NFC: la «ñ» de un copiado de otra fuente puede venir como `n` y una tilde aparte, que el filtro de
     * correo rechaza y que la unicidad tomaría por otra dirección.
     */
    private static function composed(string $text): string
    {
        $composed = class_exists(Normalizer::class) ? Normalizer::normalize($text, Normalizer::FORM_C) : $text;

        return $composed === false ? $text : $composed;
    }

    /**
     * Lo que se muestra en el campo con el dominio fijo: el correo sin su `@dominio` si es del dominio; cualquier otra
     * cosa se deja igual, para que el error lo diga; también si solo se pegó el dominio (sin parte local), para que no se
     * vacíe el campo y se guarde como «sin correo».
     */
    public static function localPart(?string $email, string $domain): string
    {
        $email = self::composed(trim((string) $email));
        $suffix = '@'.mb_strtolower($domain);

        if ($suffix === '@' || ! str_ends_with(mb_strtolower($email), $suffix)) {
            return $email;
        }

        $local = mb_substr($email, 0, mb_strlen($email) - mb_strlen($suffix));

        return $local === '' ? $email : $local;
    }
}

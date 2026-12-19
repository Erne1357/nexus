<?php

namespace App\Modules\Core\Support;

/**
 * El usuario (`users.username`) siempre va en mayúsculas (AC-26). Este es el único lugar donde se normaliza: lo usan el
 * mutador de `User::username`, el login, el restablecimiento de contraseña y toda búsqueda por usuario que parta de
 * un texto escrito (`User::whereUsername()`), porque el mutador no actúa en un `where`.
 */
final class Username
{
    public static function normalize(?string $value): string
    {
        return mb_strtoupper(trim((string) $value));
    }
}

<?php

namespace App\Modules\Academic\Rules;

use Normalizer;

/**
 * EXP-02: la llave del nombre normalizado de una materia, con la que casan las materias que se llaman igual en otras
 * retículas (`subjects.name_key`). Mayúsculas y sin acentos; la puntuación separa palabras; los romanos sueltos de la I
 * a la X pasan a dígitos («Cálculo II» = «Cálculo 2»); se quitan los artículos y las preposiciones; y se quita la «s»
 * final de las palabras de 4 letras o más, así el plural casa con el singular («Bases de Datos» = «Base de Dato»).
 * «Sistemas Operativos» no casa con «Sistemas Operativos II» ni con «Taller de Sistemas Operativos»: cuenta cada
 * palabra que queda. similarity() es la semejanza por palabras de las sugerencias (EXP-03): Jaccard sobre las llaves.
 *
 * Vive en Academic para que Faculty y Staffing no dependan de Imports; SubjectName (Imports) es la llave más débil con
 * que la migración del SII junta las variantes de una misma retícula, y no cambia.
 */
final class SubjectNameKey
{
    /** @var list<string> */
    private const array STOP_WORDS = ['DE', 'DEL', 'LA', 'LAS', 'LOS', 'EL', 'Y', 'E', 'EN', 'A', 'AL', 'PARA', 'POR', 'CON'];

    /** @var array<string, string> */
    private const array ROMAN = ['I' => '1', 'II' => '2', 'III' => '3', 'IV' => '4', 'V' => '5', 'VI' => '6', 'VII' => '7', 'VIII' => '8', 'IX' => '9', 'X' => '10'];

    public static function of(string $name): string
    {
        return implode(' ', self::words($name));
    }

    /**
     * Jaccard de las palabras de las dos llaves: las comunes entre todas las distintas; 0 si ninguna tiene palabras.
     */
    public static function similarity(string $a, string $b): float
    {
        $left = array_unique(self::words($a));
        $right = array_unique(self::words($b));
        $union = count(array_unique([...$left, ...$right]));

        return $union === 0 ? 0.0 : count(array_intersect($left, $right)) / $union;
    }

    /**
     * @return list<string>
     */
    private static function words(string $name): array
    {
        $decomposed = Normalizer::normalize($name, Normalizer::FORM_D);
        $plain = mb_strtoupper((string) preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $name : $decomposed));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $plain, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $kept = [];

        foreach ($words as $word) {
            if (in_array($word, self::STOP_WORDS, true)) {
                continue;
            }

            $kept[] = self::ROMAN[$word] ?? (mb_strlen($word) >= 4 && str_ends_with($word, 'S') ? mb_substr($word, 0, -1) : $word);
        }

        return $kept;
    }
}

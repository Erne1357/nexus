<?php

namespace App\Modules\Students\Queries;

use App\Modules\Students\Enums\KardexResult;
use App\Modules\Students\Models\KardexRecord;
use Illuminate\Support\Facades\Cache;

/**
 * El periodo en curso de cada campus para la retícula del alumno: el más reciente del kardex de sus alumnos, sin
 * contar verano, que solo cursan algunos (reglas-de-negocio.md, "Retícula del alumno"). Si al menos la mitad de sus
 * materias ya tiene resultado, ese periodo está cerrado y el que está en curso es el ordinario que sigue: lo que quedó
 * cursando en él (una residencia sin calificar) está sin calificar. El periodo de captura
 * (`terms.is_current`) no sirve: es el que se planea, no el que se cursa. Se calcula una vez por importación,
 * al recalcular el avance, para que abrir una ficha no recorra todo el kardex.
 */
final class TermInProgressQuery
{
    private const string CACHE_KEY = 'students.terms-in-progress';

    public function forCampus(string $campusId): ?string
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => $this->compute())[$campusId] ?? null;
    }

    /**
     * Vuelve a calcularlo para todos los campus; lo llama RefreshStudentProgress al terminar.
     */
    public function refresh(): void
    {
        Cache::forever(self::CACHE_KEY, $this->compute());
    }

    /**
     * @return array<string, string> id de campus → código del periodo
     */
    private function compute(): array
    {
        $terms = KardexRecord::query()
            ->join('students', 'students.id', '=', 'kardex_records.student_id')
            ->whereNull('students.deleted_at')
            ->where('kardex_records.term_code', 'not like', '____2')
            ->groupBy('students.campus_id', 'kardex_records.term_code')
            ->orderBy('kardex_records.term_code')
            ->toBase()
            ->selectRaw('students.campus_id, kardex_records.term_code, count(*) filter (where kardex_records.result = ?) * 2 <= count(*) as closed', [KardexResult::Cursando->value])
            ->get();

        // En orden de periodo: el último de cada campus es el que queda.
        return $terms->mapWithKeys(fn (object $row): array => [
            $row->campus_id => $row->closed ? self::nextOrdinary($row->term_code) : $row->term_code,
        ])->all();
    }

    /**
     * El periodo ordinario que sigue: de Ene-Jun (1) a Ago-Dic (3) del mismo año, y de Ago-Dic a Ene-Jun del siguiente.
     */
    private static function nextOrdinary(string $code): string
    {
        $year = (int) substr($code, 0, 4);

        return str_ends_with($code, '3') ? ($year + 1).'1' : $year.'3';
    }
}

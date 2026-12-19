<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Rules\SubjectNameKey;
use Illuminate\Support\Facades\DB;

/**
 * Pone a cada materia (también las inactivas y las borradas) la llave de su nombre normalizado (EXP-02) cuando falta o
 * no coincide con SubjectNameKey: las que existían antes de la columna o antes de un cambio del normalizador. Es un dato
 * derivado del nombre, así que no deja bitácora ni avisa. Idempotente; con `$dryRun` solo cuenta. Todo o nada.
 */
final class RefreshSubjectNameKeys
{
    /**
     * @return int cuántas materias cambian
     */
    public function handle(bool $dryRun = false): int
    {
        return DB::transaction(function () use ($dryRun): int {
            $changed = 0;

            Subject::query()->withTrashed()->select(['id', 'name', 'name_key'])->orderBy('id')->chunkById(500, function ($subjects) use ($dryRun, &$changed): void {
                foreach ($subjects as $subject) {
                    $key = SubjectNameKey::of((string) $subject->name);

                    if ($subject->name_key === $key) {
                        continue;
                    }

                    $changed++;

                    if (! $dryRun) {
                        Subject::query()->withTrashed()->whereKey($subject->id)->toBase()->update(['name_key' => $key]);
                    }
                }
            });

            return $changed;
        });
    }
}

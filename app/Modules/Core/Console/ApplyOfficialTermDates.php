<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Actions\UpdateTerm;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Rules\TermRules;
use Illuminate\Console\Command;

/**
 * Corrige, con UpdateTerm (bitácora), las fechas de los periodos que ya existen y tienen calendario oficial del
 * TecNM (TP-01, A6 confirmado el 14 de diciembre de 2026). Es de una sola vez y no mete datos en migraciones.
 * Idempotente. Con `--dry-run` solo informa.
 *
 *     docker compose exec app php artisan core:apply-official-term-dates --dry-run
 */
final class ApplyOfficialTermDates extends Command
{
    protected $signature = 'core:apply-official-term-dates {--dry-run : Solo informa lo que cambiaría, sin escribir}';

    protected $description = 'Aplica las fechas del calendario oficial a los periodos que ya existen';

    public function handle(TermRules $rules, UpdateTerm $update): int
    {
        $dry = (bool) $this->option('dry-run');
        $changed = 0;

        foreach ($rules->officialDates() as $code => [$startsOn, $endsOn]) {
            $term = Term::query()->where('code', $code)->first();

            if ($term === null || ($term->starts_on->toDateString() === $startsOn && $term->ends_on->toDateString() === $endsOn)) {
                continue;
            }

            $this->line(sprintf('%s: %s a %s pasa a %s a %s', $code, $term->starts_on->toDateString(), $term->ends_on->toDateString(), $startsOn, $endsOn));

            if (! $dry) {
                $update->handle($term, ['starts_on' => $startsOn, 'ends_on' => $endsOn]);
            }

            $changed++;
        }

        $this->line(sprintf('%s: %d periodos %s.', $dry ? 'Simulación' : 'Listo', $changed, $dry ? 'cambiarían' : 'corregidos'));

        return self::SUCCESS;
    }
}

<?php

namespace App\Modules\Academic\Console;

use App\Modules\Academic\Actions\FillPlanFactsFromSii;
use App\Modules\Academic\Console\Concerns\ReadsCuratedSiiPlans;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comando de una sola vez (1.163, cierra #281): llena inicio, término, semestres, créditos y carga de cada plan y el
 * nivel de cada carrera desde el archivo del SII (`sii_archivo.carreras` y `sii_archivo.materias_carreras`), con el
 * curado de planes (`planes.csv`). Solo llena lo vacío (FillPlanFactsFromSii). Con `--dry-run` solo cuenta. Idempotente.
 *
 *     docker compose exec app php artisan academic:fill-plan-facts-from-sii --dry-run --no-interaction
 */
final class FillPlanFactsFromSiiCommand extends Command
{
    use ReadsCuratedSiiPlans;

    protected $signature = 'academic:fill-plan-facts-from-sii {--dry-run : Solo cuenta lo que llenaría}';

    protected $description = 'Llena los datos de planes y carreras (fechas, carga, créditos, semestres, nivel) desde el archivo del SII';

    public function handle(FillPlanFactsFromSii $fill): int
    {
        if (! Schema::hasTable('sii_archivo.carreras')) {
            $this->error('No hay archivo del SII en esta base (sii_archivo.carreras): corre antes imports:migrate-sii.');

            return self::FAILURE;
        }

        $curated = $this->curatedPlans();

        if ($curated === []) {
            $this->error('No se encontró el curado de planes (planes.csv).');

            return self::FAILURE;
        }

        $rows = DB::table('sii_archivo.carreras')
            ->orderBy('_linea')
            ->get(['carrera', 'reticula', 'clave_oficial', 'nivel_escolar', 'carga_minima', 'carga_maxima', 'fecha_inicio', 'fecha_termino', 'creditos_totales'])
            ->map(fn (object $row): array => array_map(fn ($value): string => (string) $value, (array) $row))
            ->all();

        $dryRun = (bool) $this->option('dry-run');
        $result = $fill->handle($rows, $curated, $this->semesters(), $dryRun);

        $table = [];

        foreach ($result['plans'] as $code => $fields) {
            $table[] = [$code, implode(', ', $fields), 'carreras'];
        }

        foreach ($result['careers'] as $code => $fields) {
            $table[] = [$code, implode(', ', $fields), 'carreras (nivel_escolar)'];
        }

        $this->table(['Plan', 'Campos', 'Fuente'], $table);

        foreach (['differs' => 'Difiere de lo que ya tiene Nexus (no se tocó)', 'conflicts' => 'Contradicción en el SII', 'unmatched_rows' => 'Renglones del SII sin plan en Nexus', 'plans_without_row' => 'Planes de Nexus sin renglón en el SII', 'unreadable_dates' => 'Fecha que no se entiende (no se escribió)'] as $key => $title) {
            if ($result[$key] !== []) {
                $this->warn($title.' ('.count($result[$key]).'): '.implode('; ', $result[$key]));
            }
        }

        $this->line(($dryRun ? 'Simulación: no se escribió nada. ' : '').count($result['plans']).' plan(es) y '.count($result['careers']).' carrera(s) con datos por llenar.');

        return self::SUCCESS;
    }

    /**
     * «carrera/retícula» → el mayor semestre de su retícula en el SII; vacío si no hay `materias_carreras`.
     *
     * @return array<string, int>
     */
    private function semesters(): array
    {
        if (! Schema::hasTable('sii_archivo.materias_carreras')) {
            return [];
        }

        $semesters = [];

        foreach (DB::select("select carrera, reticula, max(nullif(regexp_replace(semestre_reticula, '\\D', '', 'g'), '')::int) as semesters from sii_archivo.materias_carreras group by 1, 2") as $row) {
            if ($row->semesters !== null) {
                $semesters[trim($row->carrera).'/'.trim($row->reticula)] = (int) $row->semesters;
            }
        }

        return $semesters;
    }
}

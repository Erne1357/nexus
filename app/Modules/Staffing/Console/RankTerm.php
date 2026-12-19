<?php

namespace App\Modules\Staffing\Console;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Staffing\Actions\RankTermGroups;
use Illuminate\Console\Command;

/**
 * Calcula en el momento, sin la cola, el ranking docente de un periodo (RankTermGroups): cada departamento con grupos en
 * cada modalidad, con los grupos de todos sus campus (M1), o solo la modalidad y el departamento indicados. Lo usan los
 * seeders y los operadores.
 */
final class RankTerm extends Command
{
    protected $signature = 'staffing:rank
        {term : Código SII del periodo (p. ej. 20271)}
        {--modality= : Clave de la modalidad (p. ej. PRES)}
        {--department= : Código del departamento}';

    protected $description = 'Calcula el ranking docente de los grupos de un periodo';

    public function handle(RankTermGroups $rank): int
    {
        $term = Term::query()->where('code', $this->argument('term'))->first();

        if ($term === null) {
            return $this->refuse("No existe el periodo {$this->argument('term')}.");
        }

        $modality = null;

        if (($code = $this->option('modality')) !== null && ($modality = Modality::query()->where('code', $code)->first()) === null) {
            return $this->refuse("No existe la modalidad {$code}.");
        }

        $department = null;

        if (($code = $this->option('department')) !== null && ($department = Department::query()->where('code', $code)->first()) === null) {
            return $this->refuse("No existe el departamento {$code}.");
        }

        $total = $rank->handle($term, $modality, $department);

        $this->components->info("Ranking docente calculado para {$total} ".($total === 1 ? 'grupo' : 'grupos').'.');

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}

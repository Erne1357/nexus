<?php

namespace App\Modules\Academic\Console;

use App\Modules\Academic\Actions\RefreshSubjectNameKeys;
use Illuminate\Console\Command;

/**
 * Comando de una sola vez (docs/operacion/despliegue.md, EXP-02, tarea 1.118): llena `subjects.name_key` de las
 * materias que ya existían, con RefreshSubjectNameKeys. Idempotente; con `--dry-run` solo dice cuántas cambiaría.
 */
final class SubjectNameKeysCommand extends Command
{
    protected $signature = 'academic:subject-name-keys
        {--dry-run : Solo dice cuántas materias cambiaría, sin escribir}';

    protected $description = 'Llena la llave del nombre normalizado de las materias (EXP-02)';

    public function handle(RefreshSubjectNameKeys $refresh): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $count = $refresh->handle($dryRun);

        $this->info(($dryRun ? 'Cambiaría' : 'Cambió').' la llave de '.$count.' '.($count === 1 ? 'materia' : 'materias').'.');

        return self::SUCCESS;
    }
}

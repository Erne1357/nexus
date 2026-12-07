<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Actions\DataPackages\ApplyDataPackage;
use App\Modules\Core\DataPackages\DataPackageFile;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\Models\User;
use Illuminate\Console\Command;

/**
 * Aplica un paquete de datos (ADR-0042): un YAML del servidor con un motivo y operaciones tipificadas que pasan por las
 * Actions (ApplyDataPackage). Todo o nada, con bitácora de corridas. Con `--dry-run` lo aplica dentro de una transacción
 * que revierte, sin dejar salir avisos, correos ni trabajos, y dice qué cambiaría. Las Actions dejan su bitácora a nombre
 * de `--user` (o de `usuario:` del archivo). Guía, formato y tipos: docs/operacion/datos-produccion.md.
 *
 *     php artisan data:apply storage/app/imports/paquetes/correccion.yaml --user=admin --dry-run
 */
final class ApplyDataPackageCommand extends Command
{
    protected $signature = 'data:apply
        {file : Ruta del paquete YAML (en el servidor, storage/app/imports/paquetes/)}
        {--user= : Usuario a cuyo nombre queda la bitácora; manda sobre «usuario» del archivo}
        {--dry-run : Simulacro: aplica dentro de una transacción que revierte y dice qué cambiaría}';

    protected $description = 'Aplica un paquete de datos (YAML con operaciones tipificadas) con simulacro y bitácora de corridas';

    public function handle(ApplyDataPackage $apply): int
    {
        $path = (string) $this->argument('file');
        $path = is_file($path) || ! is_file(base_path($path)) ? $path : base_path($path);
        $dryRun = (bool) $this->option('dry-run');

        try {
            $package = DataPackageFile::read($path);
        } catch (InvalidDataPackage $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $username = $this->option('user') ?? $package->user;

        if ($username === null || trim((string) $username) === '') {
            $this->components->error('Falta el usuario a cuyo nombre queda la bitácora: usa --user=<usuario> o «usuario:» en el archivo.');

            return self::FAILURE;
        }

        $actor = User::query()->whereRaw('lower(username) = ?', [mb_strtolower(trim((string) $username))])->first();

        if ($actor === null) {
            $this->components->error("No existe el usuario {$username}.");

            return self::FAILURE;
        }

        $this->line("Paquete {$package->name} (sha256 ".substr($package->sha256, 0, 12).'…), '.count($package->operations).' operaciones, a nombre de '.$actor->username.'.');
        $this->line("Motivo: {$package->reason}");

        try {
            $result = $apply->handle($path, $actor, $dryRun);
        } catch (InvalidDataPackage $e) {
            $this->components->error(($dryRun ? 'Simulacro fallido' : 'No se aplicó nada').": {$e->getMessage()}");

            return self::FAILURE;
        }

        foreach ($result->run->outcomes as $outcome) {
            $this->line(sprintf('  %d. %s %s: %s', $outcome['index'], $outcome['changed'] ? '[cambia]' : '[sin cambios]', $outcome['type'], $outcome['line']));
        }

        $changed = count(array_filter($result->outcomes, fn ($outcome): bool => $outcome->changed));
        $summary = "{$changed} de ".count($result->outcomes).' operaciones '.($dryRun ? 'cambiarían algo' : 'cambiaron algo').'.';

        $dryRun
            ? $this->components->warn("Simulacro: no se guardó nada. {$summary}")
            : $this->components->info("Aplicado. {$summary}");

        if ($result->warning !== null) {
            $this->components->warn($result->warning);
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Modules\Core\Actions\DataPackages;

use App\Modules\Core\DataPackages\DataOperationRegistry;
use App\Modules\Core\DataPackages\DataPackageFile;
use App\Modules\Core\DataPackages\DataPackageResult;
use App\Modules\Core\DataPackages\DeferredEffects;
use App\Modules\Core\DataPackages\DryRunSandbox;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\DataPackageRun;
use App\Modules\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Aplica un paquete de datos (`php artisan data:apply`, ADR-0041; guía en docs/operacion/datos-produccion.md): un archivo
 * del servidor con operaciones tipificadas que pasan por las Actions de su módulo.
 *
 * 1. Lee el archivo y su huella (DataPackageFile). Un archivo que no es un paquete no registra corrida.
 * 2. Valida los campos de cada operación con las reglas de su tipo (rechaza campos que el tipo no tiene) y resuelve sus
 *    claves con prepare(), en orden, antes de escribir nada. Un error dice «operación N (tipo): …» y no registra corrida.
 * 3. Abre una transacción, toma el candado de los paquetes (uno a la vez) y aplica cada operación a nombre de `$actor`.
 * 4. Real: commit, con DeferredEffects para que los avisos y los trabajos que encolen las Actions salgan solo después del
 *    commit del paquete completo (y se descarten si se revierte). Simulacro: rollBack, con DryRunSandbox para que nada
 *    salga del proceso mientras corre.
 * 5. Ya fuera de la transacción registra la corrida en `data_package_runs` (inmutable) y en la bitácora
 *    (`data_package_applied` o `data_package_simulated`), también si falló.
 *
 * Todo o nada: si una operación lanza, se revierte el paquete completo, la corrida queda `failed` con el error y el número
 * de la operación, y se relanza como InvalidDataPackage con el mensaje de la regla.
 */
final class ApplyDataPackage
{
    public function __construct(private readonly DataOperationRegistry $registry) {}

    /**
     * @throws InvalidDataPackage
     */
    public function handle(string $path, User $actor, bool $dryRun): DataPackageResult
    {
        $package = DataPackageFile::read($path);
        $prepared = $this->prepare($package);

        $startedAt = CarbonImmutable::now();
        $outcomes = [];
        $failure = null;
        $effects = $dryRun ? DryRunSandbox::enter() : DeferredEffects::enter();

        try {
            DB::beginTransaction();

            try {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['data_package']);

                foreach ($prepared as $item) {
                    try {
                        $outcomes[$item['index']] = [...$item, 'outcome' => $item['operation']->apply($actor)];
                    } catch (Throwable $e) {
                        $failure = [$item, $e];

                        break;
                    }
                }
            } catch (Throwable $e) {
                DB::rollBack();

                throw $e;
            }

            if ($failure === null && ! $dryRun) {
                DB::commit();
            } else {
                DB::rollBack();
            }
        } finally {
            $effects->leave();
        }

        $run = $this->record($package, $actor, $dryRun, $startedAt, $outcomes, $failure);

        if ($failure !== null) {
            [$item, $e] = $failure;

            throw InvalidDataPackage::inOperation($item['index'], $item['type'], self::messageOf($e), $e);
        }

        return new DataPackageResult($run, array_values(array_map(fn (array $item): OperationOutcome => $item['outcome'], $outcomes)), true);
    }

    /**
     * Valida y resuelve cada operación, en orden, sin escribir.
     *
     * @return list<array{index: int, type: string, operation: PreparedOperation}>
     *
     * @throws InvalidDataPackage
     */
    private function prepare(DataPackageFile $package): array
    {
        $prepared = [];

        foreach ($package->operations as $i => $fields) {
            $index = $i + 1;
            $type = $fields['tipo'];
            unset($fields['tipo']);

            if (! $this->registry->has($type)) {
                throw InvalidDataPackage::inOperation($index, $type, 'tipo desconocido; los tipos están en `php artisan data:operations`.');
            }

            $operation = $this->registry->make($type);
            $rules = $operation::rules();
            $known = array_unique(array_map(fn (string $key): string => explode('.', $key)[0], array_keys($rules)));
            $unknown = array_diff(array_keys($fields), $known);

            if ($unknown !== []) {
                throw InvalidDataPackage::inOperation($index, $type, 'campo desconocido «'.implode('», «', $unknown).'».');
            }

            $validator = Validator::make($fields, $rules);

            if ($validator->fails()) {
                throw InvalidDataPackage::inOperation($index, $type, implode(' ', $validator->errors()->all()));
            }

            try {
                $prepared[] = ['index' => $index, 'type' => $type, 'operation' => $operation->prepare($validator->validated())];
            } catch (InvalidDataPackage|ValidationException $e) {
                throw InvalidDataPackage::inOperation($index, $type, self::messageOf($e), $e);
            }
        }

        return $prepared;
    }

    /**
     * @param  array<int, array{index: int, type: string, outcome: OperationOutcome}>  $outcomes
     * @param  array{0: array{index: int, type: string}, 1: Throwable}|null  $failure
     */
    private function record(DataPackageFile $package, User $actor, bool $dryRun, CarbonImmutable $startedAt, array $outcomes, ?array $failure): DataPackageRun
    {
        $run = DataPackageRun::query()->create([
            'file_name' => $package->name,
            'file_sha256' => $package->sha256,
            'reason' => $package->reason,
            'user_id' => $actor->getKey(),
            'dry_run' => $dryRun,
            'status' => $failure === null ? DataPackageRun::SUCCEEDED : DataPackageRun::FAILED,
            'started_at' => $startedAt,
            'finished_at' => CarbonImmutable::now(),
            'outcomes' => array_values(array_map(fn (array $item): array => [
                'index' => $item['index'], 'type' => $item['type'], 'changed' => $item['outcome']->changed, 'line' => $item['outcome']->line,
            ], $outcomes)),
            'error' => $failure === null ? null : self::messageOf($failure[1]),
            'failed_index' => $failure[0]['index'] ?? null,
        ]);

        $changed = count(array_filter($outcomes, fn (array $item): bool => $item['outcome']->changed));
        $mode = $dryRun ? 'Simuló' : 'Aplicó';

        activity()
            ->performedOn($run)
            ->causedBy($actor)
            ->event($dryRun ? 'data_package_simulated' : 'data_package_applied')
            ->withProperties([
                'file' => $package->name,
                'sha256' => $package->sha256,
                'status' => $run->status,
                'operations' => count($package->operations),
                'changed' => $changed,
                'failed_index' => $run->failed_index,
            ])
            ->log($failure === null
                ? "{$mode} el paquete de datos {$package->name}: {$changed} de ".count($package->operations).' operaciones con cambios'
                : "{$mode} el paquete de datos {$package->name} y falló en la operación {$run->failed_index}");

        return $run;
    }

    /**
     * El mensaje de la regla que bloqueó, sin el «(and N more errors)» de Laravel.
     */
    private static function messageOf(Throwable $e): string
    {
        return $e instanceof ValidationException ? implode(' ', $e->validator->errors()->all()) : $e->getMessage();
    }
}

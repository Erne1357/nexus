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
 * Aplica un paquete de datos (`php artisan data:apply`, ADR-0042; guía en docs/operacion/datos-produccion.md): un archivo
 * del servidor con operaciones tipificadas que pasan por las Actions de su módulo.
 *
 * 1. Lee el archivo y su huella (DataPackageFile). Un archivo que no es un paquete no registra corrida.
 * 2. Valida los campos de cada operación con las reglas de su tipo (rechaza campos que el tipo no tiene) y resuelve sus
 *    claves con prepare(), en orden, antes de escribir nada. Un error dice «operación N (tipo): …» y no registra corrida.
 * 3. Abre una transacción, toma el candado de los paquetes (uno a la vez) y aplica cada operación a nombre de `$actor`.
 *    El simulacro y el diferido de efectos empiezan antes del paso 2.
 * 4. Real: commit, con DeferredEffects para que los avisos y los trabajos que encolen las Actions salgan solo después del
 *    commit del paquete completo (y se descarten si se revierte). Simulacro: rollBack, con DryRunSandbox para que nada
 *    salga del proceso mientras corre.
 * 5. Registra la corrida en `data_package_runs` (inmutable) y en la bitácora (`data_package_applied` o
 *    `data_package_simulated`): la aplicada, dentro de la transacción, justo antes del commit; el simulacro y la fallida,
 *    ya fuera. Si algo que sale después del commit falla, los datos ya quedaron: se reporta y la corrida cuenta como
 *    aplicada, con un aviso.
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

        $startedAt = CarbonImmutable::now();
        $outcomes = [];
        $failure = null;
        $run = null;
        $warning = null;
        // Desde antes de resolver las claves: un tipo que, por error, escribiera al resolver tampoco deja salir nada.
        $effects = $dryRun ? DryRunSandbox::enter() : DeferredEffects::enter();

        try {
            $prepared = $this->prepare($package);
            $baseline = DB::transactionLevel();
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

                // La corrida que se aplica se registra dentro de la transacción: queda junto con los datos, o no queda.
                if ($failure === null && ! $dryRun) {
                    $run = $this->record($package, $actor, false, $startedAt, $outcomes, null);
                }
            } catch (Throwable $e) {
                DB::rollBack();

                throw $e;
            }

            if ($failure !== null || $dryRun) {
                DB::rollBack();
            } else {
                $warning = $this->commit($baseline, $run, $failure);
            }
        } finally {
            $effects->leave();
        }

        if ($failure !== null) {
            [$item, $e] = $failure;
            $this->record($package, $actor, $dryRun, $startedAt, $outcomes, $failure);

            throw $item === null
                ? new InvalidDataPackage('No se guardó nada: la base rechazó el commit: '.self::messageOf($e), previous: $e)
                : InvalidDataPackage::inOperation($item['index'], $item['type'], self::messageOf($e), $e);
        }

        $run ??= $this->record($package, $actor, $dryRun, $startedAt, $outcomes, null);

        return new DataPackageResult($run, array_values(array_map(fn (array $item): OperationOutcome => $item['outcome'], $outcomes)), true, $warning);
    }

    /**
     * El commit del paquete. Los efectos para después del commit corren dentro de DB::commit(): si uno falla (la cola no
     * responde), los datos y la corrida ya quedaron guardados, así que se reporta y la corrida cuenta como aplicada, con el
     * aviso que devuelve. Si el que falla es el commit mismo, no quedó nada: se revierte y `$failure` lo dice.
     *
     * @param  array{0: array{index: int, type: string}|null, 1: Throwable}|null  $failure
     */
    private function commit(int $baseline, ?DataPackageRun &$run, ?array &$failure): ?string
    {
        try {
            DB::commit();

            return null;
        } catch (Throwable $e) {
            if (DB::transactionLevel() === $baseline) {
                report($e);

                return 'Los datos quedaron guardados, pero algo que sale después del commit falló y puede que algún aviso o trabajo no haya salido: '.self::messageOf($e);
            }

            try {
                DB::rollBack();
            } catch (Throwable) {
                // La base ya terminó la transacción al rechazar el commit.
            }

            $run = null;
            $failure = [null, $e];

            return null;
        }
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
            $unknown = [...array_diff(array_keys($fields), $known), ...self::unknownNestedFields($fields, $rules)];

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
     * @param  array{0: array{index: int, type: string}|null, 1: Throwable}|null  $failure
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
                : "{$mode} el paquete de datos {$package->name} y falló ".($run->failed_index === null ? 'al guardar' : "en la operación {$run->failed_index}"));

        return $run;
    }

    /**
     * Los campos anidados que no declara su regla `array:llave,llave` (`grupo.codgo`, `grupos.0.campo`): una errata en un
     * mapa no se ignora en silencio.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $rules
     * @return list<string>
     */
    private static function unknownNestedFields(array $fields, array $rules): array
    {
        $unknown = [];

        foreach ($rules as $key => $ruleList) {
            foreach ((array) $ruleList as $rule) {
                if (! is_string($rule) || ! str_starts_with($rule, 'array:')) {
                    continue;
                }

                $allowed = explode(',', substr($rule, strlen('array:')));

                foreach (self::valuesAt($fields, explode('.', (string) $key), '') as $path => $value) {
                    foreach (is_array($value) ? array_diff(array_keys($value), $allowed) : [] as $extra) {
                        $unknown[] = "{$path}.{$extra}";
                    }
                }
            }
        }

        return $unknown;
    }

    /**
     * Los valores en una ruta de reglas (`grupos.*`), por su ruta real (`grupos.0`).
     *
     * @param  list<string>  $segments
     * @return array<string, mixed>
     */
    private static function valuesAt(mixed $data, array $segments, string $path): array
    {
        if ($segments === []) {
            return [$path => $data];
        }

        if (! is_array($data)) {
            return [];
        }

        $segment = array_shift($segments);
        $join = fn (string|int $key): string => $path === '' ? (string) $key : "{$path}.{$key}";

        if ($segment !== '*') {
            return array_key_exists($segment, $data) ? self::valuesAt($data[$segment], $segments, $join($segment)) : [];
        }

        $values = [];

        foreach ($data as $key => $value) {
            $values += self::valuesAt($value, $segments, $join($key));
        }

        return $values;
    }

    /**
     * El mensaje de la regla que bloqueó, sin el «(and N more errors)» de Laravel.
     */
    private static function messageOf(Throwable $e): string
    {
        return $e instanceof ValidationException ? implode(' ', $e->validator->errors()->all()) : $e->getMessage();
    }
}

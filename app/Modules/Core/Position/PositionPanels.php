<?php

namespace App\Modules\Core\Position;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\ModuleServiceProvider;
use Closure;

/**
 * Registro de los paneles de «Mi puesto»: las closures que cada módulo declara en positionPanels() de su provider,
 * en el orden de bootstrap/providers.php. Core las llama con el Actor del puesto activo; cada closure aplica el
 * alcance del puesto y devuelve una lista vacía si no le toca.
 *
 * Los pendientes salen primero el principal, luego las advertencias y luego los informativos (estable: dentro de cada
 * grupo, el orden de registro), sin cifras en cero y como máximo MAX_PENDING; los medidores, como máximo MAX_PROGRESS.
 *
 * Inmutable, como Navigation: guarda solo las closures, nunca resultados, para compartirse entre peticiones (Octane).
 */
final readonly class PositionPanels
{
    public const int MAX_PENDING = 5;

    public const int MAX_PROGRESS = 4;

    /**
     * @param  list<Closure(Actor): iterable<PendingWork>>  $pending
     * @param  list<Closure(Actor): iterable<ProgressMetric>>  $progress
     */
    public function __construct(private array $pending, private array $progress) {}

    /**
     * @param  iterable<ModuleServiceProvider>  $modules
     */
    public static function fromModules(iterable $modules): self
    {
        $pending = [];
        $progress = [];

        foreach ($modules as $module) {
            $panels = $module->positionPanels();
            array_push($pending, ...$panels['pending']);
            array_push($progress, ...$panels['progress']);
        }

        return new self($pending, $progress);
    }

    /**
     * @return list<PendingWork>
     */
    public function pendingFor(Actor $actor): array
    {
        $keyed = [];
        $order = 0;

        foreach ($this->pending as $closure) {
            foreach ($closure($actor) as $work) {
                if ($work->count <= 0) {
                    continue;
                }

                $keyed[] = [$work->primary ? 0 : 1, $work->tone === 'warning' ? 0 : 1, $order++, $work];
            }
        }

        usort($keyed, fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        return array_slice(array_map(fn (array $entry): PendingWork => $entry[3], $keyed), 0, self::MAX_PENDING);
    }

    /**
     * @return list<ProgressMetric>
     */
    public function progressFor(Actor $actor): array
    {
        $metrics = [];

        foreach ($this->progress as $closure) {
            foreach ($closure($actor) as $metric) {
                $metrics[] = $metric;
            }
        }

        return array_slice($metrics, 0, self::MAX_PROGRESS);
    }
}

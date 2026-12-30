<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Position\PendingWork;
use App\Modules\Core\Position\PositionPanels;
use App\Modules\Core\Position\ProgressMetric;

/*
| El contrato de «Mi puesto» (1.200): los módulos declaran pendientes y medidores; Core los junta, los ordena y
| los topa. Inmutable: no guarda resultados entre peticiones (Octane).
*/

function panelActor(): Actor
{
    return (new ReflectionClass(Actor::class))->newInstanceWithoutConstructor();
}

/**
 * @param  list<Closure>  $pending
 * @param  list<Closure>  $progress
 */
function panelModule(array $pending = [], array $progress = []): ModuleServiceProvider
{
    return new class($pending, $progress) extends ModuleServiceProvider
    {
        public function __construct(private array $pending, private array $progress) {}

        public function positionPanels(): array
        {
            return ['pending' => $this->pending, 'progress' => $this->progress];
        }
    };
}

function probePending(string $label, string $tone = 'info', bool $primary = false, int $count = 1): PendingWork
{
    return new PendingWork($label, $count, 'home', [], $tone, $primary);
}

it('junta los pendientes de todos los módulos y los ordena primero el principal, luego advertencias, luego informativos', function () {
    $panels = PositionPanels::fromModules([
        panelModule(pending: [fn (Actor $actor) => [probePending('info')]]),
        panelModule(pending: [fn (Actor $actor) => [probePending('warning', 'warning')]]),
        panelModule(pending: [fn (Actor $actor) => [probePending('primary', 'info', true)]]),
    ]);

    expect(array_map(fn (PendingWork $work) => $work->label, $panels->pendingFor(panelActor())))
        ->toBe(['primary', 'warning', 'info']);
});

it('no muestra más de cinco pendientes ni más de cuatro medidores', function () {
    $panels = PositionPanels::fromModules([panelModule(
        pending: [fn (Actor $actor) => array_map(fn (int $n) => probePending("p{$n}"), range(1, 8))],
        progress: [fn (Actor $actor) => array_map(fn (int $n) => new ProgressMetric("m{$n}", $n, 10), range(1, 7))],
    )]);

    expect($panels->pendingFor(panelActor()))->toHaveCount(PositionPanels::MAX_PENDING)
        ->and($panels->progressFor(panelActor()))->toHaveCount(PositionPanels::MAX_PROGRESS)
        ->and(PositionPanels::MAX_PENDING)->toBe(5)
        ->and(PositionPanels::MAX_PROGRESS)->toBe(4);
});

it('descarta pendientes con cifra cero', function () {
    $panels = PositionPanels::fromModules([panelModule(
        pending: [fn (Actor $actor) => [probePending('vacío', count: 0), probePending('con trabajo', count: 3)]],
    )]);

    expect(array_map(fn (PendingWork $work) => $work->label, $panels->pendingFor(panelActor())))->toBe(['con trabajo']);
});

it('rechaza un tono desconocido', function () {
    new PendingWork('Algo', 1, 'home', [], tone: 'error');
})->throws(InvalidArgumentException::class);

it('con módulos sin paneles devuelve listas vacías', function () {
    $bare = new class(null) extends ModuleServiceProvider {};
    $panels = PositionPanels::fromModules([$bare, panelModule()]);

    expect($panels->pendingFor(panelActor()))->toBe([])
        ->and($panels->progressFor(panelActor()))->toBe([]);
});

it('conserva el orden de registro entre pendientes del mismo tipo', function () {
    $panels = PositionPanels::fromModules([panelModule(
        pending: [fn (Actor $actor) => [probePending('a'), probePending('b'), probePending('c')]],
    )]);

    expect(array_map(fn (PendingWork $work) => $work->label, $panels->pendingFor(panelActor())))->toBe(['a', 'b', 'c']);
});

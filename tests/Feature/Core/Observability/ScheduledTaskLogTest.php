<?php

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Observability\CanonicalLog;
use App\Modules\Core\Observability\ScheduledCommand;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule as Schedules;

/*
| Lo programado deja una línea `task.<resultado>` (ADR-0041) y, si falla, su error completo. Con `Schedule::command()`
| Laravel corre el comando en otro proceso con la salida en /dev/null: ni su error ni sus registros llegarían a Docker.
*/

/** Deja en el scheduler solo lo que programe la prueba, sin los latidos ni las selecciones de verdad. */
function onlySchedule(Closure $tasks): void
{
    app()->instance(Schedule::class, new Schedule);
    Schedules::clearResolvedInstance(Schedule::class);
    $tasks();
}

function taskLines(): ArrayObject
{
    $calls = new ArrayObject;
    Log::spy()->shouldReceive('log')->andReturnUsing(function (string $level, string $message, array $context = []) use ($calls): void {
        if (str_starts_with($message, 'task.')) {
            $calls[] = compact('level', 'message', 'context');
        }
    });

    return $calls;
}

it('escribe task.done con la lista blanca, el módulo del comando y un request_id propio', function () {
    $calls = taskLines();
    $seen = [];
    Artisan::command('staffing:obs-probe', function () use (&$seen): void {
        $seen[] = Context::get('request_id');
        DB::select('select 1');
    });
    onlySchedule(function (): void {
        ScheduledCommand::named('staffing:obs-probe')->everyMinute();
        Schedules::call(fn () => null)->everyMinute()->name('obs-heartbeat');
    });

    $this->artisan('schedule:run')->assertSuccessful();

    expect($calls)->toHaveCount(2)
        ->and($calls[0]['level'])->toBe('info')
        ->and($calls[0]['message'])->toBe('task.done')
        ->and(array_keys($calls[0]['context']))->toBe(CanonicalLog::TASK_KEYS)
        ->and($calls[0]['context']['task'])->toBe('staffing:obs-probe')
        ->and($calls[0]['context']['module'])->toBe('staffing')
        ->and($calls[0]['context']['outcome'])->toBe('done')
        ->and($calls[0]['context']['db_ms'])->toBeGreaterThan(0)
        // Lo que la tarea encole o registre lleva este id: así se sigue desde su línea.
        ->and($calls[0]['context']['request_id'])->toBe($seen[0])->not->toBeNull()
        ->and($calls[1]['context']['task'])->toBe('obs-heartbeat')
        ->and($calls[1]['context']['module'])->toBe('core')
        ->and($calls[1]['context']['db_ms'])->toEqual(0)
        ->and($calls[1]['context']['request_id'])->not->toBe($seen[0]);
});

it('escribe task.failed como error y reporta la excepción del comando, no solo su código de salida', function () {
    Exceptions::fake();
    $calls = taskLines();
    Artisan::command('staffing:obs-boom', fn () => throw new RuntimeException('boom'));
    onlySchedule(fn () => ScheduledCommand::named('staffing:obs-boom')->everyMinute()->withoutOverlapping(5));

    $this->artisan('schedule:run');

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'boom');
    expect($calls)->toHaveCount(1)
        ->and($calls[0]['level'])->toBe('error')
        ->and($calls[0]['message'])->toBe('task.failed')
        ->and($calls[0]['context']['task'])->toBe('staffing:obs-boom')
        ->and($calls[0]['context']['outcome'])->toBe('failed');
});

it('un comando que termina con código de error deja una sola línea, task.failed, y reporta cuál fue', function () {
    Exceptions::fake();
    $calls = taskLines();
    Artisan::command('staffing:obs-exit', fn (): int => 3);
    onlySchedule(fn () => ScheduledCommand::named('staffing:obs-exit')->everyMinute());

    $this->artisan('schedule:run');

    expect(array_column($calls->getArrayCopy(), 'message'))->toBe(['task.failed']);
    Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'staffing:obs-exit terminó con código 3'));
});

it('un comando que falla suelta su candado y no impide que corran los demás', function () {
    Exceptions::fake();
    $calls = taskLines();
    Artisan::command('staffing:obs-boom', fn () => throw new RuntimeException('boom'));
    onlySchedule(function (): void {
        ScheduledCommand::named('staffing:obs-boom')->everyMinute()->withoutOverlapping(5);
        Schedules::call(fn () => null)->everyMinute()->name('obs-next');
    });

    $this->artisan('schedule:run');
    $this->artisan('schedule:run');

    expect(array_column($calls->getArrayCopy(), 'message'))->toBe(['task.failed', 'task.done', 'task.failed', 'task.done']);
});

it('cada tarea empieza con su propio estado de petición, aunque compartan proceso', function () {
    $calls = taskLines();
    app()->scoped('obs.state', fn (): stdClass => new stdClass);
    $seen = [];
    Artisan::command('staffing:obs-first', function () use (&$seen): void {
        $seen[] = app('obs.state');
        Context::add('obs_leak', 'x');
        Http::get('https://solver.test/health');
    });
    Artisan::command('staffing:obs-second', function () use (&$seen): void {
        $seen[] = app('obs.state');
        $seen[] = Context::get('obs_leak');
    });
    Http::fake(function () {
        usleep(1000);

        return Http::response();
    });
    onlySchedule(function (): void {
        ScheduledCommand::named('staffing:obs-first')->everyMinute();
        ScheduledCommand::named('staffing:obs-second')->everyMinute();
    });

    $this->artisan('schedule:run');

    expect($seen[1])->not->toBe($seen[0])
        ->and($seen[2])->toBeNull()
        ->and($calls[0]['context']['external_ms'])->toBeGreaterThan(0)
        ->and($calls[1]['context']['external_ms'])->toEqual(0);
});

it('lo que se salta por traslape no dice que corrió', function () {
    $calls = taskLines();
    Artisan::command('staffing:obs-probe', fn () => null);
    onlySchedule(fn () => ScheduledCommand::named('staffing:obs-probe')->everyMinute()->withoutOverlapping(5));
    $event = app(Schedule::class)->events()[0];
    $event->mutex->create($event);

    $this->artisan('schedule:run');

    expect($calls)->toBeEmpty();
});

it('corre todo lo programado dentro del proceso del scheduler, con nombre y módulo', function () {
    $modules = array_map(
        fn (ModuleServiceProvider $provider): string => CanonicalLog::moduleOf($provider::class),
        app()->getProviders(ModuleServiceProvider::class),
    );
    $events = app(Schedule::class)->events();

    $outside = array_filter($events, fn (ScheduledEvent $event): bool => ! $event instanceof CallbackEvent);
    $unnamed = array_filter($events, fn (ScheduledEvent $event): bool => ! is_string($event->description)
        || ! in_array(CanonicalLog::moduleOfTask($event->description), $modules, true));

    expect(array_map(fn (ScheduledEvent $event): string => (string) $event->command, $outside))->toBe([], 'usa ScheduledCommand::named() en vez de Schedule::command()')
        ->and($unnamed)->toBe([])
        ->and(count($events))->toBeGreaterThanOrEqual(4);
});

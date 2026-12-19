<?php

namespace App\Modules\Core\Observability;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use RuntimeException;

/**
 * Programa un comando de Artisan para que corra dentro del proceso de `schedule:run`.
 *
 * `Schedule::command()` lo lanza en otro proceso con la salida en `/dev/null`: en producción, donde los registros salen
 * por `stderr`, se perdían todos los del comando, y de un fallo solo quedaba «failed with exit code [1]». Aquí la
 * excepción llega al scheduler, que la reporta completa, y LogScheduledTask puede medir sus consultas. `schedule:run` es
 * un proceso nuevo cada minuto, así que nada pasa de una corrida a otra.
 */
final class ScheduledCommand
{
    public static function named(string $command): CallbackEvent
    {
        // El nombre es también la llave del candado de withoutOverlapping().
        return Schedule::call(function () use ($command): void {
            // Con `return false` el scheduler reportaría «Scheduled command [] failed», sin decir cuál.
            if (($code = Artisan::call($command)) !== 0) {
                throw new RuntimeException("El comando programado {$command} terminó con código {$code}.");
            }
        })->name($command);
    }
}

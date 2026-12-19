<?php

namespace App\Modules\Core\Observability;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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
        // El nombre es también la llave del candado de withoutOverlapping(); `false` es para el scheduler un código de error.
        return Schedule::call(fn (): bool => Artisan::call($command) === 0)->name($command);
    }
}

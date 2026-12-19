<?php

use App\Modules\Core\Observability\ScheduledCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Se programan con ScheduledCommand y no con Schedule::command(), que manda a /dev/null los registros y el error del comando.

// Borra los exportes de lo publicado que una versión nueva dejó sin uso y los temporales a medias (tarea 4.5).
ScheduledCommand::named('academic-load:prune-exports')->dailyAt('03:30');

// Avanza las selecciones de carga por turnos: estados, avisos, ronda extra y cierre (tarea 1.33). El candado de
// withoutOverlapping vence a los 5 minutos: si el proceso muere a la mitad (SIGKILL), el reloj no se queda parado 24 h.
ScheduledCommand::named('staffing:advance-selections')->everyMinute()->withoutOverlapping(5);

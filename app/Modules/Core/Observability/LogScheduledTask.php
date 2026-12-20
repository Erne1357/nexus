<?php

namespace App\Modules\Core\Observability;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;

/**
 * Escucha al scheduler y deja una línea canónica por tarea programada: `task.done` | `task.failed`.
 */
final class LogScheduledTask
{
    public function starting(ScheduledTaskStarting $event): void
    {
        // Las tareas de un minuto comparten proceso: cada una empieza sin los `scoped` de la anterior (RuleConfig,
        // RoleAccess…), como hace el worker de la cola entre jobs. Context también es `scoped`, así que esto va primero.
        app()->forgetScopedInstances();
        Facade::clearResolvedInstances();

        // Un id por corrida: el Context viaja con los jobs que encole, que sin él salían sin `request_id`.
        Context::add('request_id', (string) Str::uuid7());
        Context::add('module', CanonicalLog::moduleOfTask($this->name($event->task)));
        app(OperationMetrics::class)->start();
    }

    public function finished(ScheduledTaskFinished $event): void
    {
        // Laravel también avisa que «terminó» lo que se saltó por traslape y lo que salió con código de error; de esto
        // último avisa enseguida con ScheduledTaskFailed, así que queda una sola línea.
        if (! $event->task->skippedBecauseOverlapping && $event->task->exitCode === 0) {
            app(CanonicalLog::class)->task($this->name($event->task), 'done');
        }
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        app(CanonicalLog::class)->task($this->name($event->task), 'failed');
    }

    private function name(Event $task): string
    {
        return $task->description ?? 'sin-nombre';
    }
}

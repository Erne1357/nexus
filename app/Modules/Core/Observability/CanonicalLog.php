<?php

namespace App\Modules\Core\Observability;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una línea por petición (`request.done`), una por intento de job (`job.done` | `job.released` | `job.retry` |
 * `job.failed`) y una por tarea programada (`task.done` | `task.failed`).
 *
 * Regla: sin datos personales, solo ids. Ni la URI con valores, ni la query, ni nombres, ni correos: la ruta sale por
 * su nombre o su plantilla, y las claves son las de estas listas y ninguna más.
 */
final class CanonicalLog
{
    /** @var list<string> */
    public const array REQUEST_KEYS = [
        'request_id', 'method', 'route', 'module', 'livewire', 'status', 'duration_ms', 'db_ms', 'db_queries', 'external_ms', 'user_id', 'role', 'release',
    ];

    /** @var list<string> */
    public const array JOB_KEYS = [
        'request_id', 'job', 'queue', 'attempt', 'queue_wait_ms', 'duration_ms', 'db_ms', 'external_ms', 'module', 'outcome',
    ];

    /** @var list<string> */
    public const array TASK_KEYS = [
        'request_id', 'task', 'duration_ms', 'db_ms', 'external_ms', 'module', 'outcome',
    ];

    public static function levelFor(int $status, float $durationMs): string
    {
        return match (true) {
            $status >= 500 => 'error',
            $durationMs > 1000 => 'warning',
            default => 'info',
        };
    }

    public function request(Request $request, Response $response): void
    {
        $metrics = app(OperationMetrics::class);
        $route = $request->route();
        $status = $response->getStatusCode();
        $duration = round($metrics->elapsedMs(), 2);

        Log::log(self::levelFor($status, $duration), 'request.done', [
            'request_id' => Context::get('request_id'),
            'method' => $request->method(),
            'route' => $route?->getName() ?? $route?->uri(),
            'module' => Context::get('module', 'core'),
            'livewire' => Context::get('livewire'),
            'status' => $status,
            'duration_ms' => $duration,
            'db_ms' => round($metrics->dbMs(), 2),
            'db_queries' => $metrics->dbQueries(),
            'external_ms' => round($metrics->externalMs(), 2),
            // Sin `hasUser()`, `id()` carga al usuario con una consulta tras la respuesta si nadie lo resolvió.
            'user_id' => auth()->hasUser() ? auth()->id() : null,
            // Directo de la sesión: Actor::activeRole() consulta la base y escribe la sesión.
            'role' => $request->hasSession() ? $request->session()->get('core.active_role') : null,
            'release' => config('health.release'),
        ]);
    }

    /**
     * cualquier clase bajo `App\Modules\<Modulo>\…` → el alias kebab del módulo; cualquier otra clase → `core`. Misma regla kebab que
     * ModuleServiceProvider::moduleAlias() (que es protegido y de instancia, por eso no se llama de aquí).
     */
    public static function moduleOf(string $class): string
    {
        return str_starts_with($class, 'App\\Modules\\') ? Str::kebab(explode('\\', $class)[2]) : 'core';
    }

    /**
     * `queue_wait_ms` es la espera hasta que un worker tomó el job (se mide en `processing()`, no aquí: al terminar
     * incluiría la ejecución). Sale del `createdAt` del payload, que Laravel guarda en segundos: resolución de 1 s, y
     * `null` si el payload no lo trae. En un reintento incluye el retraso o backoff que esperó el job.
     */
    public function job(Job $job, string $outcome): void
    {
        $metrics = app(OperationMetrics::class);
        $duration = round($metrics->elapsedMs(), 2);

        // El nivel sale solo del resultado: la regla de más de 1 s es de las peticiones, un job lento no es una alerta.
        Log::log(['failed' => 'error', 'retry' => 'warning'][$outcome] ?? 'info', 'job.'.$outcome, [
            'request_id' => Context::get('request_id'),
            'job' => $job->resolveName(),
            'queue' => $job->getQueue(),
            'attempt' => $job->attempts(),
            'queue_wait_ms' => $metrics->queueWaitMs(),
            'duration_ms' => $duration,
            'db_ms' => round($metrics->dbMs(), 2),
            // El motor y el correo por Microsoft Graph solo corren en la cola: su tiempo externo solo se ve aquí.
            'external_ms' => round($metrics->externalMs(), 2),
            'module' => Context::get('module', 'core'),
            'outcome' => $outcome,
        ]);
    }

    /** `staffing:advance-selections` → `staffing`; lo que no lleva prefijo (los latidos de `/health`) es de Core. */
    public static function moduleOfTask(string $task): string
    {
        return str_contains($task, ':') ? strstr($task, ':', true) : 'core';
    }

    public function task(string $task, string $outcome): void
    {
        $metrics = app(OperationMetrics::class);

        Log::log($outcome === 'failed' ? 'error' : 'info', 'task.'.$outcome, [
            'request_id' => Context::get('request_id'),
            'task' => $task,
            'duration_ms' => round($metrics->elapsedMs(), 2),
            'db_ms' => round($metrics->dbMs(), 2),
            'external_ms' => round($metrics->externalMs(), 2),
            'module' => Context::get('module', 'core'),
            'outcome' => $outcome,
        ]);
    }
}

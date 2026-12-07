<?php

namespace App\Modules\Core\DataPackages;

use Closure;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Queue as BaseQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Los efectos de la corrida real de un paquete de datos (ADR-0042) salen después del commit del paquete completo y se
 * descartan si se revierte: todo o nada también para lo que sale del proceso. `queue.after_commit` es falso en todas las
 * conexiones, así que sin esto un trabajo que encola una Action al terminar su propia transacción saldría antes del commit
 * del paquete, que la envuelve, y quedaría en Valkey aunque una operación posterior fallara. Mientras dura la corrida:
 *
 * - las colas encolan después del commit (`after_commit` en la configuración y en cada conexión ya abierta);
 * - los avisos van por DeferredNotifications.
 *
 * Los eventos `ShouldDispatchAfterCommit` (los del dominio) ya esperan al commit sin ayuda. leave() lo deja todo como
 * estaba. Solo lo usa la consola (`data:apply`).
 */
final class DeferredEffects
{
    /**
     * @param  array<string, mixed>  $connections  la configuración de `queue.connections` antes de la corrida
     */
    private function __construct(private readonly mixed $notifications, private readonly array $connections) {}

    public static function enter(): self
    {
        $connections = (array) config('queue.connections');
        $effects = new self(Notification::getFacadeRoot(), $connections);

        foreach (array_keys($connections) as $name) {
            config(["queue.connections.{$name}.after_commit" => true]);
        }

        // La conexión por omisión se abre ya, para que también ella encole después del commit.
        Queue::connection();
        $effects->stampOpenConnections(fn (string $name): bool => true);

        Notification::swap(new DeferredNotifications($effects->notifications));

        return $effects;
    }

    public function leave(): void
    {
        Notification::swap($this->notifications);
        config(['queue.connections' => $this->connections]);
        $this->stampOpenConnections(fn (string $name): bool => (bool) ($this->connections[$name]['after_commit'] ?? false));
    }

    /**
     * @param  Closure(string): bool  $afterCommit
     */
    private function stampOpenConnections(Closure $afterCommit): void
    {
        $manager = Queue::getFacadeRoot();

        foreach (array_keys($this->connections) as $name) {
            if (! method_exists($manager, 'connected') || ! $manager->connected($name)) {
                continue;
            }

            $connection = $manager->connection($name);

            if ($connection instanceof BaseQueue && $connection instanceof QueueContract) {
                (fn (bool $value) => $this->dispatchAfterCommit = $value)->call($connection, $afterCommit($name));
            }
        }
    }
}

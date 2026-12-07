<?php

namespace App\Modules\Core\DataPackages;

use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Contracts\Notifications\Factory;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * El despachador de avisos durante la corrida real de un paquete de datos (DeferredEffects): cada aviso sale después del
 * commit del paquete completo y se descarta si el paquete se revierte. Una Action que avisa al terminar su propia
 * transacción lo haría antes del commit del paquete, que la envuelve. Un aviso que falla al salir se reporta y no detiene
 * a los demás, como en las Actions.
 */
final class DeferredNotifications implements Dispatcher, Factory
{
    public function __construct(private readonly Dispatcher&Factory $notifications) {}

    /**
     * @param  mixed  $notifiables
     * @param  mixed  $notification
     */
    public function send($notifiables, $notification): void
    {
        DB::afterCommit(fn () => $this->deliver(fn () => $this->notifications->send($notifiables, $notification)));
    }

    /**
     * @param  mixed  $notifiables
     * @param  mixed  $notification
     */
    public function sendNow($notifiables, $notification, ?array $channels = null): void
    {
        DB::afterCommit(fn () => $this->deliver(fn () => $this->notifications->sendNow($notifiables, $notification, $channels)));
    }

    /**
     * @param  string|null  $name
     */
    public function channel($name = null): mixed
    {
        return $this->notifications->channel($name);
    }

    /**
     * Lo demás del ChannelManager (locale, deliverVia, extend…) va directo.
     *
     * @param  array<int, mixed>  $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        return $this->notifications->{$method}(...$parameters);
    }

    private function deliver(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }
}

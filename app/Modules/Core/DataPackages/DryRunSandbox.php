<?php

namespace App\Modules\Core\DataPackages;

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * El aislamiento del simulacro de un paquete de datos (ADR-0042): mientras corre, nada sale del proceso. Revertir la
 * transacción no basta, porque `queue.after_commit` es falso y una Action puede encolar, avisar o escribir en la caché
 * antes del commit. Así que, solo durante el simulacro:
 *
 * - la cola, el despachador de trabajos, los avisos y el correo son receptores que solo cuentan (los fakes de Laravel):
 *   no llega nada a Valkey, a la tabla `notifications`, a `mail_log` ni al buzón de nadie. Los listeners en cola de los
 *   eventos también pasan por la cola. Los listeners síncronos sí corren, para que el simulacro sea fiel;
 * - la caché por omisión es un almacén en memoria nuevo (`data_package_dry_run`): lo que se calcule con datos que después
 *   se revierten (la hora del último recálculo de choques, los candados de los trabajos únicos) no queda en la caché que
 *   comparten las peticiones.
 *
 * leave() lo deja todo como estaba, también si el paquete falló. Solo lo usa la consola (`data:apply`): Octane no corre en
 * el CLI, así que el cambio no alcanza a ninguna petición.
 */
final class DryRunSandbox
{
    public const string CACHE_STORE = 'data_package_dry_run';

    /**
     * @param  array<class-string<Facade>, mixed>  $roots  la instancia real detrás de cada fachada
     */
    private function __construct(private readonly array $roots, private readonly ?string $cacheDefault) {}

    public static function enter(): self
    {
        $sandbox = new self([
            Queue::class => Queue::getFacadeRoot(),
            Bus::class => Bus::getFacadeRoot(),
            Notification::class => Notification::getFacadeRoot(),
            Mail::class => Mail::getFacadeRoot(),
        ], config('cache.default'));

        Queue::fake();
        Bus::fake();
        Notification::fake();
        Mail::fake();

        config([
            'cache.stores.'.self::CACHE_STORE => ['driver' => 'array', 'serialize' => false],
            'cache.default' => self::CACHE_STORE,
        ]);
        self::forgetDefaultStore();

        return $sandbox;
    }

    public function leave(): void
    {
        foreach ($this->roots as $facade => $root) {
            $facade::swap($root);
        }

        config(['cache.default' => $this->cacheDefault]);
        Cache::forgetDriver(self::CACHE_STORE);
        self::forgetDefaultStore();
    }

    /**
     * Que `cache.store` (la caché por omisión que reciben las clases por inyección y los candados de los trabajos únicos)
     * se vuelva a resolver con el almacén por omisión de ahora.
     */
    private static function forgetDefaultStore(): void
    {
        Container::getInstance()->forgetInstance('cache.store');
        Facade::clearResolvedInstance('cache.store');
    }
}

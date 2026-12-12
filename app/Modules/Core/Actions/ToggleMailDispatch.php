<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\MailDispatchState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enciende o apaga el interruptor de un envío de correo (1.158). Solo acepta llaves que un módulo declaró. En una
 * transacción relee el renglón con `lockForUpdate`, lo escribe (sin renglón estaba apagado) y deja la bitácora
 * `mail_dispatch_toggled` con el valor anterior y el nuevo. Si no cambia nada, no escribe ni registra. La autorización
 * es de la pantalla.
 */
final class ToggleMailDispatch
{
    public function __construct(private readonly MailDispatchRegistry $registry) {}

    /**
     * @return bool si el interruptor cambió
     *
     * @throws ValidationException
     */
    public function handle(string $key, bool $enabled): bool
    {
        $definition = $this->registry->find($key);

        if ($definition === null) {
            throw ValidationException::withMessages(['key' => 'Ese envío no existe.']);
        }

        return DB::transaction(function () use ($key, $enabled, $definition): bool {
            $state = MailDispatchState::query()->where('key', $key)->lockForUpdate()->first();
            $previous = (bool) $state?->enabled;

            if ($previous === $enabled) {
                return false;
            }

            $state ??= new MailDispatchState(['key' => $key]);
            $state->enabled = $enabled;
            $state->updated_by = auth()->id();
            $state->save();

            activity()
                ->performedOn($state)
                ->event('mail_dispatch_toggled')
                ->withProperties(['key' => $key, 'old' => $previous, 'new' => $enabled])
                ->log(($enabled ? 'Encendió' : 'Apagó')." el envío «{$definition->name}»");

            return true;
        });
    }
}

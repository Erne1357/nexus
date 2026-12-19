<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Core\Support\DefaultPassword;
use App\Modules\Core\Support\PasswordResetTokens;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * «Restablecer sin correo» desde el panel (CF-10, confirmado el 8 de diciembre de 2026): el admin pone la contraseña por
 * defecto de la institución (DefaultPassword, NEXUS_DEFAULT_PASSWORD) con cambio obligatorio (`password_origin =
 * default`, AC-12) y sin mandar ningún correo: no usa Notification ni Mail, y así sirve cuando no hay cuenta de envío
 * conectada. El admin no ve la contraseña. Sirve a toda cuenta activa salvo la propia (UserAccountRules::
 * defaultResetBlocker()); a una que nunca tuvo contraseña le da acceso con la por defecto (supuesto por confirmar).
 *
 * En una transacción con el usuario bloqueado: cambia la contraseña, rota el `remember_token` (cierra sus demás
 * sesiones) y borra los enlaces de restablecimiento pendientes. La bitácora lleva al admin como causante y
 * `mail_sent = false`; nunca la contraseña.
 */
final class ResetUserPasswordToDefault
{
    public function __construct(
        private readonly UserAccountRules $rules,
        private readonly DefaultPassword $defaultPassword,
        private readonly PasswordResetTokens $tokens,
    ) {}

    /**
     * @throws ValidationException sobre `user`
     */
    public function handle(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if (($blocker = $this->rules->defaultResetBlocker($locked, $actor)) !== null) {
                throw ValidationException::withMessages(['user' => $blocker]);
            }

            $locked->forceFill([
                'password' => $this->defaultPassword->hash(),
                'password_origin' => PasswordOrigin::Default,
                'must_change_password' => true,
            ]);
            $locked->setRememberToken(Str::random(60));
            $locked->save();

            $this->tokens->delete($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('password-reset-to-default')
                ->withProperties(['mail_sent' => false])
                ->log("Restableció a la contraseña por defecto la de {$locked->username}, sin correo");

            $user->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }
}

<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Queries\MailConnectionQuery;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Core\Support\DefaultPassword;
use App\Modules\Core\Support\PasswordResetTokens;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Random\Randomizer;

/**
 * «Enviar credenciales» (CF-11, decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): el admin le
 * manda a una persona, en ese momento, su usuario y una contraseña temporal propia de ella, con cambio obligatorio al
 * entrar. Nunca la por defecto de la institución (DefaultPassword): es la misma para todos y, escrita en un correo, con
 * el usuario de un colega daría su cuenta.
 *
 * Solo quien puede invitar a esa persona (UserPolicy, `invite`, el candado `core.user.invite`), y con las condiciones de
 * la invitación del admin salvo la contraseña (UserAccountRules::credentialsBlocker(): cuenta activa, no de alumno, no la
 * propia, correo institucional), al mismo correo al que iría la invitación (el suyo, o `$email`, el institucional del
 * docente). A una cuenta que ya se usa (con contraseña propia o correo confirmado), solo al correo de su cuenta: así un
 * correo de ficha mal capturado o cambiado no se lleva una cuenta viva. No escribe nada si el correo no saldría de verdad:
 * con un transporte que lo deja en claro en el log o en memoria (ADR-0024, MailConnectionQuery::keepsMailInClear()) o sin
 * cuenta de envío conectada (MailConnectionQuery::sendingBlocker(), CF-08). Una contraseña que la persona ya eligió se
 * reemplaza igual: quien llama decide si pide confirmación.
 *
 * En una transacción con el usuario bloqueado: contraseña temporal de 12 letras y dígitos sin los ambiguos, con hash
 * (`password_origin = temporary`, `must_change_password`), `credentials_sent_at`, `remember_token` nuevo (cierra sus demás
 * sesiones, como CF-10), sin enlaces de restablecimiento pendientes, y la bitácora con el admin, el usuario y el correo,
 * nunca la contraseña. El correo (TemporaryCredentials, cifrado en la cola) se encola dentro de la misma transacción: si
 * no se puede encolar (o, con la cola síncrona, mandar), nada de lo anterior queda y la persona sigue entrando como
 * antes. Si se encola pero después la cola no lo puede entregar, la contraseña nueva ya quedó: el admin reintenta el
 * correo fallido en «Correos y colas» (llega la misma contraseña) o vuelve a mandar las credenciales (otra). Devuelve el
 * correo al que fue y si reemplazó una contraseña propia.
 *
 * D2 (confirmada el 11 de diciembre de 2026): con su envío (`core.temporary_credentials`) apagado la rechaza antes de tocar
 * nada, porque la contraseña nueva solo le llega a la persona por ese correo y sin él quedaría fuera de su cuenta.
 */
final class SendTemporaryCredentials
{
    public const string MAIL_NOT_REAL = 'Este servidor no manda correos de verdad: los escribe en su registro o los guarda en memoria, y ahí quedaría la contraseña. Configura el envío de correo.';

    /** Letras y dígitos sin los que se confunden al leer: 0 O o 1 l I. */
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';

    private const int LENGTH = 12;

    public function __construct(
        private readonly UserAccountRules $rules,
        private readonly MailConnectionQuery $mail,
        private readonly DefaultPassword $defaultPassword,
        private readonly PasswordResetTokens $tokens,
    ) {}

    /**
     * @return array{email: string, replacedOwnPassword: bool}
     *
     * @throws AuthorizationException si `$actor` no puede invitar a `$user`
     * @throws ValidationException sobre `user`
     */
    public function handle(User $user, User $actor, ?string $email = null): array
    {
        Gate::forUser($actor)->authorize('invite', $user);
        MailDispatches::ensureEnabled(TemporaryCredentials::DISPATCH);

        return DB::transaction(function () use ($user, $actor, $email): array {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $email = mb_strtolower(trim($email ?? (string) $locked->email));

            $blocker = $this->rules->credentialsBlocker($locked, $actor, $email)
                ?? (MailConnectionQuery::keepsMailInClear() ? self::MAIL_NOT_REAL : $this->mail->sendingBlocker());

            if ($blocker !== null) {
                throw ValidationException::withMessages(['user' => $blocker]);
            }

            $replaced = $locked->password !== null && $locked->password_origin === PasswordOrigin::User;
            $password = $this->temporaryPassword();

            $locked->forceFill([
                'password' => Hash::make($password),
                'password_origin' => PasswordOrigin::Temporary,
                'must_change_password' => true,
                'credentials_sent_at' => now(),
            ]);
            $locked->setRememberToken(Str::random(60));
            $locked->save();

            $this->tokens->delete($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('user_temporary_credentials_sent')
                ->withProperties(['email' => $email, 'replaced_own_password' => $replaced])
                ->log("Mandó a {$locked->username} su usuario y una contraseña temporal a {$email}");

            Notification::route('mail', $email)->notify(new TemporaryCredentials($locked->username, $locked->name, $password));

            $user->setRawAttributes($locked->getAttributes(), sync: true);

            return ['email' => $email, 'replacedOwnPassword' => $replaced];
        });
    }

    /**
     * Con el generador seguro de PHP; con al menos una letra y un dígito (Password::defaults()) y nunca la por defecto.
     */
    private function temporaryPassword(): string
    {
        $randomizer = new Randomizer;

        do {
            $password = $randomizer->getBytesFromString(self::ALPHABET, self::LENGTH);
        } while (! preg_match('/\d/', $password) || ! preg_match('/[a-z]/i', $password) || $this->defaultPassword->matches($password));

        return $password;
    }
}

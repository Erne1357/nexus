<?php

use App\Modules\Core\Actions\RevokeUserAccess;
use App\Modules\Core\Actions\SendTemporaryCredentials;
use App\Modules\Core\Enums\MailStatus;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Core\Support\DefaultPassword;
use App\Modules\Core\Support\PasswordResetTokens;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
| SendTemporaryCredentials, «Enviar credenciales» (CF-11, decisión delegada por el usuario el 8 de diciembre de 2026): el
| admin manda al correo institucional del usuario su usuario y una contraseña temporal propia de esa persona, generada al
| momento, con cambio obligatorio al entrar. Nunca la contraseña por defecto de la institución: es la misma para todos y
| con el usuario de un colega daría su cuenta. La contraseña solo viaja en el correo (cifrado en la cola); ni la bitácora
| ni el registro de correos la guardan. Si el correo no sale, no cambia nada.
*/

beforeEach(function () {
    $this->travelTo('2026-12-08 10:00:00');
    // CE-03: su envío nace apagado; con él apagado el botón se deshabilita (tarea 1.161).
    mailDispatchOn('core.temporary_credentials');
    // Un transporte que manda de verdad: con `log` o `array` las credenciales no salen (ADR-0024).
    config(['mail.default' => 'smtp']);

    $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    $this->rosa = User::factory()->create([
        'name' => 'Rosa Ruiz',
        'username' => 'RURR800101AB1',
        'email' => 'rosa.ruiz@cdjuarez.tecnm.mx',
        'password' => 'Clave-propia-2026',
        'password_origin' => PasswordOrigin::User,
        'must_change_password' => false,
        'remember_token' => 'token-anterior',
    ]);

    $this->activityBase = (int) Activity::max('id');
});

/**
 * @return array{email: string, replacedOwnPassword: bool}
 */
function sendCredentials(User $user, ?User $actor = null, ?string $email = null): array
{
    return app(SendTemporaryCredentials::class)->handle($user, $actor ?? test()->admin, $email);
}

/**
 * La contraseña temporal que dice el correo.
 */
function temporaryPasswordIn(TemporaryCredentials $mail): string
{
    foreach ($mail->toMail(new AnonymousNotifiable)->introLines as $line) {
        if (str_starts_with((string) $line, 'Tu contraseña temporal es: ')) {
            return substr((string) $line, strlen('Tu contraseña temporal es: '));
        }
    }

    throw new RuntimeException('El correo no dice la contraseña temporal.');
}

/**
 * Las credenciales que se mandaron con el correo falso, en orden.
 *
 * @return list<TemporaryCredentials>
 */
function sentCredentials(): array
{
    return Notification::sent(new AnonymousNotifiable, TemporaryCredentials::class)->all();
}

/**
 * Un transporte propio que guarda en memoria lo que manda, para leer el correo de verdad sin que su nombre sea `array`
 * (con `array` o `log` las credenciales no salen, ADR-0024). Devuelve el texto del correo que salió.
 */
function capturedCredentialsMail(): Closure
{
    Mail::extend('credentials-capture', fn () => new ArrayTransport);
    config(['mail.mailers.credentials-capture' => ['transport' => 'credentials-capture'], 'mail.default' => 'credentials-capture']);
    Mail::purge();

    return fn (): string => (string) Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getTextBody();
}

/**
 * Un transporte de correo que siempre falla, para que el envío lance de verdad.
 */
function credentialsMailFails(): void
{
    Mail::extend('credentials-boom', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Conexión rechazada por el servidor');
        }

        public function __toString(): string
        {
            return 'credentials-boom';
        }
    });

    config(['mail.mailers.credentials-boom' => ['transport' => 'credentials-boom'], 'mail.default' => 'credentials-boom']);
    Mail::purge();
}

it('CF-11: manda al correo institucional su usuario, una contraseña temporal y el enlace a la pantalla de acceso, solo por correo y en cola cifrada', function () {
    Notification::fake();

    expect(sendCredentials($this->rosa))->toBe(['email' => 'rosa.ruiz@cdjuarez.tecnm.mx', 'replacedOwnPassword' => true]);

    Notification::assertSentOnDemand(TemporaryCredentials::class, function (TemporaryCredentials $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        $message = $mail->toMail($notifiable);
        $text = implode(' ', [$message->subject, ...$message->introLines, ...$message->outroLines]);

        return $notifiable->routes['mail'] === 'rosa.ruiz@cdjuarez.tecnm.mx'
            && $channels === ['mail']
            && $message->greeting === 'Hola, Rosa Ruiz'
            && str_contains($text, 'Tu usuario es: RURR800101AB1')
            && str_contains($text, 'Tu contraseña temporal es: '.temporaryPasswordIn($mail))
            && str_contains($text, 'te pedirá cambiarla')
            && $message->actionUrl === route('login');
    });

    expect(sentCredentials()[0])->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('CF-11: en la cola la contraseña va cifrada, y la del correo es la que quedó guardada', function () {
    config(['queue.default' => 'database']);

    sendCredentials($this->rosa);

    $payload = (string) DB::table('jobs')->sole()->payload;
    $job = unserialize(decrypt(json_decode($payload, true)['data']['command']));
    $password = temporaryPasswordIn($job->notification);

    expect($job->notification)->toBeInstanceOf(TemporaryCredentials::class)
        ->and($payload)->not->toContain($password)
        ->and(Hash::check($password, $this->rosa->fresh()->password))->toBeTrue();
});

it('CF-11: con la contraseña del correo entra por la pantalla de acceso y debe cambiarla; la anterior deja de servir y sus demás sesiones se cierran', function () {
    app(PasswordResetTokens::class)->create($this->rosa, issuedBy: $this->admin);
    $mailText = capturedCredentialsMail();

    sendCredentials($this->rosa);

    $text = $mailText();
    preg_match('/Tu contraseña temporal es: (\S+)/u', $text, $match);
    $rosa = $this->rosa->fresh();

    expect($match)->toHaveCount(2)
        ->and($rosa->password_origin)->toBe(PasswordOrigin::Temporary)
        ->and($rosa->must_change_password)->toBeTrue()
        ->and($rosa->credentials_sent_at?->toDateTimeString())->toBe('2026-12-08 10:00:00')
        ->and($rosa->remember_token)->not->toBe('token-anterior')
        ->and(DB::table('password_reset_tokens')->where('email', $rosa->email)->count())->toBe(0);

    $this->from('/login')
        ->post('/login', ['username' => 'RURR800101AB1', 'password' => 'Clave-propia-2026'])
        ->assertSessionHasErrors(['username' => __('auth.failed')]);
    $this->assertGuest();

    $this->followingRedirects()
        ->post('/login', ['username' => 'rurr800101ab1', 'password' => $match[1]])
        ->assertSee('Cambia tu contraseña');
    $this->assertAuthenticatedAs($rosa);

    $this->get('/')->assertRedirect(route('user-password.edit'));
});

it('CF-11: cada envío da otra contraseña de 12 letras y dígitos sin los ambiguos, que cumple las reglas y no es la por defecto', function () {
    Notification::fake();

    sendCredentials($this->rosa);
    sendCredentials($this->rosa->fresh());

    [$first, $second] = array_map(temporaryPasswordIn(...), sentCredentials());
    $default = app(DefaultPassword::class)->value();

    expect($first)->not->toBe($second);

    foreach ([$first, $second] as $password) {
        expect($password)->toMatch('/^[A-HJ-NP-Za-km-np-z2-9]{12}$/')
            ->and(Validator::make(['password' => $password], ['password' => [Password::defaults()]])->passes())->toBeTrue()
            ->and($password)->not->toBe($default);
    }

    $rosa = $this->rosa->fresh();

    expect(Hash::check($second, $rosa->password))->toBeTrue()
        ->and(Hash::check($first, $rosa->password))->toBeFalse()
        ->and(Hash::check($default, $rosa->password))->toBeFalse();
});

it('CF-11: la bitácora lleva al admin, al usuario y el correo de destino, nunca la contraseña', function () {
    Notification::fake();

    sendCredentials($this->rosa);

    $password = temporaryPasswordIn(sentCredentials()[0]);
    $entry = activitySince()->sole();

    expect($entry->event)->toBe('user_temporary_credentials_sent')
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->subject_id)->toBe($this->rosa->id)
        ->and($entry->properties->get('email'))->toBe('rosa.ruiz@cdjuarez.tecnm.mx')
        ->and($entry->properties->get('replaced_own_password'))->toBeTrue()
        ->and(json_encode($entry->toArray()))->not->toContain($password);
});

it('CF-11: el registro de correos anota el envío con su tipo y destino, sin la contraseña', function () {
    $mailText = capturedCredentialsMail();

    sendCredentials($this->rosa);

    $text = $mailText();
    preg_match('/Tu contraseña temporal es: (\S+)/u', $text, $match);
    $log = MailLog::query()->sole();

    expect($log->kind)->toBe('TemporaryCredentials')
        ->and($log->to)->toBe('rosa.ruiz@cdjuarez.tecnm.mx')
        ->and($log->status)->toBe(MailStatus::Sent)
        ->and($log->user_id)->toBe($this->rosa->id)
        ->and(json_encode($log->getAttributes()))->not->toContain($match[1]);
});

it('CF-11: si el correo no sale, no cambia nada: la contraseña anterior sigue sirviendo, sin bitácora ni hora de envío', function () {
    credentialsMailFails();

    expect(fn () => sendCredentials($this->rosa))->toThrow(TransportException::class, 'Conexión rechazada por el servidor');

    $rosa = $this->rosa->fresh();

    expect(Hash::check('Clave-propia-2026', $rosa->password))->toBeTrue()
        ->and($rosa->password_origin)->toBe(PasswordOrigin::User)
        ->and($rosa->must_change_password)->toBeFalse()
        ->and($rosa->remember_token)->toBe('token-anterior')
        ->and($rosa->credentials_sent_at)->toBeNull()
        ->and(activitySince()->count())->toBe(0);
});

it('CF-11: sin cuenta de envío conectada no cambia nada y lo dice', function () {
    Notification::fake();
    config(['mail.default' => 'microsoft-graph']);

    expect(fn () => sendCredentials($this->rosa))->toThrow(ValidationException::class, 'No hay cuenta de envío conectada');

    expect(Hash::check('Clave-propia-2026', $this->rosa->fresh()->password))->toBeTrue()
        ->and(activitySince()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('CF-11: no las manda, y dice por qué, a una cuenta que no puede recibirlas', function (Closure $arrange, string $reason) {
    Notification::fake();
    $user = $arrange($this->rosa, $this->admin);
    $before = $user->fresh()->password;

    try {
        sendCredentials($user->fresh());
        $this->fail('Debió rechazarse.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['user'][0])->toBe($reason);
    }

    expect($user->fresh()->password)->toBe($before)
        ->and($user->fresh()->credentials_sent_at)->toBeNull()
        ->and(activitySince()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'dada de baja' => [fn (User $rosa) => tap($rosa, fn (User $user) => $user->forceFill(['is_active' => false])->save()), UserAccountRules::INVITE_INACTIVE],
    'sin correo' => [fn (User $rosa) => tap($rosa, fn (User $user) => $user->forceFill(['email' => null])->save()), UserAccountRules::INVITE_NO_EMAIL],
    'con correo personal' => [fn (User $rosa) => tap($rosa, fn (User $user) => $user->forceFill(['email' => 'rosa@gmail.com'])->save()), UserAccountRules::INVITE_NO_EMAIL],
    'alumno' => [fn () => User::factory()->withRole(Role::Alumno)->create(['email' => 'l19110001@cdjuarez.tecnm.mx']), UserAccountRules::STUDENT],
    'la propia' => [fn (User $rosa, User $admin) => $admin, UserAccountRules::DEFAULT_RESET_SELF],
]);

it('CF-11: dice si reemplazó una contraseña que la persona eligió', function (array $state, bool $replaced) {
    Notification::fake();
    $this->rosa->forceFill($state)->save();

    expect(sendCredentials($this->rosa->fresh())['replacedOwnPassword'])->toBe($replaced);
})->with([
    'propia' => [['password_origin' => PasswordOrigin::User], true],
    'sin contraseña' => [['password' => null, 'password_origin' => null, 'must_change_password' => true], false],
    'la por defecto' => [['password_origin' => PasswordOrigin::Default, 'must_change_password' => true], false],
    'temporal' => [['password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true], false],
]);

it('CF-11: quien no puede invitar no manda credenciales', function (Closure $who) {
    Notification::fake();

    expect(fn () => sendCredentials($this->rosa, $who()))->toThrow(AuthorizationException::class);

    expect(Hash::check('Clave-propia-2026', $this->rosa->fresh()->password))->toBeTrue()
        ->and(activitySince()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'sin puesto' => [fn () => User::factory()->create()],
    'subdirección' => [fn () => User::factory()->withRole(Role::Subdireccion)->create()],
    'directivo' => [fn () => User::factory()->withRole(Role::Directivo)->create()],
]);

it('CF-11 y ADR-0024: con un transporte que no manda de verdad (log o array) no cambia nada, no escribe la contraseña en ningún lado y lo dice', function (string $mailer) {
    config(['mail.default' => $mailer]);
    Log::spy();

    expect(fn () => sendCredentials($this->rosa))->toThrow(ValidationException::class, SendTemporaryCredentials::MAIL_NOT_REAL);

    $rosa = $this->rosa->fresh();

    expect(Hash::check('Clave-propia-2026', $rosa->password))->toBeTrue()
        ->and($rosa->credentials_sent_at)->toBeNull()
        ->and(MailLog::query()->count())->toBe(0)
        ->and(activitySince()->count())->toBe(0);
    Log::shouldNotHaveReceived('channel');
    Log::shouldNotHaveReceived('debug');
})->with(['log', 'array']);

it('CF-11: a una cuenta que ya se usa no las manda a un correo distinto del de su cuenta, y dice qué hacer', function (array $state) {
    Notification::fake();
    $this->rosa->forceFill($state)->save();
    $before = $this->rosa->fresh()->password;

    expect(fn () => sendCredentials($this->rosa->fresh(), email: 'otra.persona@cdjuarez.tecnm.mx'))
        ->toThrow(ValidationException::class, UserAccountRules::CREDENTIALS_OTHER_EMAIL);

    expect($this->rosa->fresh()->password)->toBe($before)
        ->and(activitySince()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'con su contraseña propia' => [['password_origin' => PasswordOrigin::User, 'email_verified_at' => null]],
    'con su correo confirmado' => [['password_origin' => PasswordOrigin::Default, 'must_change_password' => true, 'email_verified_at' => '2026-12-01 09:00:00']],
]);

it('CF-11: a una cuenta que ya se usa sí las manda si el correo es el de su cuenta, sin importar mayúsculas', function () {
    Notification::fake();

    expect(sendCredentials($this->rosa, email: 'Rosa.Ruiz@CDJuarez.tecnm.mx'))->toBe(['email' => 'rosa.ruiz@cdjuarez.tecnm.mx', 'replacedOwnPassword' => true]);

    Notification::assertSentOnDemandTimes(TemporaryCredentials::class, 1);
});

it('CF-11: a una cuenta que nunca se usó las manda al correo que se dio, aunque el de su cuenta sea otro', function () {
    Notification::fake();
    $this->rosa->forceFill(['password' => null, 'password_origin' => null, 'must_change_password' => true, 'email' => 'rosa.personal@cdjuarez.tecnm.mx', 'email_verified_at' => null])->save();

    expect(sendCredentials($this->rosa->fresh(), email: 'rosa.ruiz@cdjuarez.tecnm.mx'))->toBe(['email' => 'rosa.ruiz@cdjuarez.tecnm.mx', 'replacedOwnPassword' => false]);

    Notification::assertSentOnDemand(TemporaryCredentials::class, fn (TemporaryCredentials $mail, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'rosa.ruiz@cdjuarez.tecnm.mx');
});

it('CF-11: quitar el acceso (RevokeUserAccess) también borra cuándo se le mandaron credenciales: ya no tiene ninguna', function () {
    $this->rosa->forceFill(['password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, 'credentials_sent_at' => now()->subHour()])->save();

    app(RevokeUserAccess::class)->handle($this->rosa, $this->admin);

    expect($this->rosa->fresh())->password->toBeNull()->credentials_sent_at->toBeNull();
});

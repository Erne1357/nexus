<?php

use App\Modules\Core\Actions\ResetUserPasswordToDefault;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\MailConnection;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\MailConnectionQuery;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Core\Support\DefaultPassword;
use App\Modules\Core\Support\PasswordResetTokens;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| ResetUserPasswordToDefault, «Restablecer sin correo» (CF-10, confirmado el 8 de diciembre de 2026): el admin pone la
| contraseña por defecto de la institución con cambio obligatorio y sin mandar ningún correo; no la ve. Sirve a toda
| cuenta activa menos la propia; la bitácora lleva al admin y `mail_sent = false`, nunca la contraseña.
*/

beforeEach(function () {
    $this->travelTo('2026-12-08 10:00:00');
    Notification::fake();
    Mail::fake();
    Queue::fake();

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

    $this->actingAs($this->admin);
    $this->activityBase = (int) Activity::max('id');
});

function resetToDefault(User $user, ?User $actor = null): void
{
    app(ResetUserPasswordToDefault::class)->handle($user, $actor ?? test()->admin);
}

it('CF-10: pone la contraseña por defecto con cambio obligatorio, origen por defecto y cierra sus demás sesiones', function () {
    resetToDefault($this->rosa);

    $rosa = $this->rosa->fresh();

    expect(Hash::check(app(DefaultPassword::class)->value(), $rosa->password))->toBeTrue()
        ->and($rosa->password_origin)->toBe(PasswordOrigin::Default)
        ->and($rosa->must_change_password)->toBeTrue()
        ->and($rosa->remember_token)->not->toBe('token-anterior');
});

it('CF-10: nunca manda correo: ni notificación, ni Mail, ni trabajo en cola', function () {
    resetToDefault($this->rosa);

    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Queue::assertNothingPushed();
});

it('CF-10: deja la bitácora con el admin como causante y mail_sent falso, sin la contraseña', function () {
    resetToDefault($this->rosa);

    $entry = activitySince()->sole();

    expect($entry->event)->toBe('password-reset-to-default')
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->subject_id)->toBe($this->rosa->id)
        ->and($entry->properties->get('mail_sent'))->toBeFalse()
        ->and(json_encode($entry->toArray()))->not->toContain(app(DefaultPassword::class)->value());
});

it('CF-10: borra los enlaces de restablecimiento pendientes', function () {
    app(PasswordResetTokens::class)->create($this->rosa, issuedBy: $this->admin);

    expect(DB::table('password_reset_tokens')->where('email', $this->rosa->email)->count())->toBe(1);

    resetToDefault($this->rosa);

    expect(DB::table('password_reset_tokens')->where('email', $this->rosa->email)->count())->toBe(0);
});

it('CF-10: sirve aunque no tenga correo institucional ni correo confirmado', function () {
    $this->rosa->forceFill(['email' => null, 'email_verified_at' => null])->save();

    resetToDefault($this->rosa);

    expect($this->rosa->fresh()->must_change_password)->toBeTrue();
    Notification::assertNothingSent();
});

it('CF-10: a una cuenta activa que nunca tuvo contraseña le da acceso con la por defecto (supuesto por confirmar)', function () {
    $this->rosa->forceFill(['password' => null, 'password_origin' => null, 'must_change_password' => true])->save();

    resetToDefault($this->rosa);

    $rosa = $this->rosa->fresh();

    expect(Hash::check(app(DefaultPassword::class)->value(), $rosa->password))->toBeTrue()
        ->and($rosa->password_origin)->toBe(PasswordOrigin::Default);
});

it('CF-10: no restablece a una cuenta dada de baja ni la propia, y dice por qué', function (Closure $arrange, string $reason) {
    $arrange($this->rosa, $this->admin);
    $before = $this->rosa->fresh()->password;

    try {
        resetToDefault($this->rosa->fresh(), $this->admin);
        $this->fail('Debió rechazarse.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['user'][0])->toBe($reason);
    }

    expect($this->rosa->fresh()->password)->toBe($before)
        ->and(activitySince()->count())->toBe(0);
})->with([
    'dada de baja' => [fn (User $rosa) => $rosa->forceFill(['is_active' => false])->save(), UserAccountRules::RESET_INACTIVE],
]);

it('CF-10: el admin no restablece su propia contraseña', function () {
    $before = $this->admin->fresh()->password;

    expect(fn () => resetToDefault($this->admin))->toThrow(ValidationException::class, UserAccountRules::DEFAULT_RESET_SELF);
    expect($this->admin->fresh()->password)->toBe($before);
});

it('CF-10: al entrar con la contraseña por defecto el usuario llega a cambiarla', function () {
    $this->rosa->forceFill(['password_origin' => PasswordOrigin::User])->save();
    resetToDefault($this->rosa);

    auth()->logout();

    $this->followingRedirects()
        ->post('/login', ['username' => 'RURR800101AB1', 'password' => app(DefaultPassword::class)->value()])
        ->assertSee('Cambia tu contraseña');
});

it('CF-08: «sendingBlocker» dice que no hay cuenta de envío solo con el transporte microsoft-graph', function () {
    config(['mail.default' => 'log']);
    expect(app(MailConnectionQuery::class)->sendingBlocker())->toBeNull();

    config(['mail.default' => 'microsoft-graph']);
    expect(app(MailConnectionQuery::class)->sendingBlocker())->toBe('No hay cuenta de envío conectada');

    $connection = MailConnection::factory()->create();
    expect(app(MailConnectionQuery::class)->sendingBlocker())->toBeNull();

    $connection->forceFill(['expired_at' => now()])->save();
    expect(app(MailConnectionQuery::class)->sendingBlocker())->toBe('No hay cuenta de envío conectada');
});

it('CF-10: a cualquier alumno activo también le sirve', function () {
    $student = User::factory()->withRole(Role::Alumno)->create(['email' => 'l19110001@cdjuarez.tecnm.mx']);

    resetToDefault($student);

    expect($student->fresh()->must_change_password)->toBeTrue();
});

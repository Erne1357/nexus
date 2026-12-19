<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Faculty\Actions\SendTeacherCredentials;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/*
| «Enviar credenciales» a un docente (CF-11): la de Core (SendTemporaryCredentials) al correo institucional del docente,
| con lo mismo que revisa la invitación del admin desde su ficha (InviteTeacherAccess::byAdmin): docente activo y sin
| borrar, con usuario y correo institucional. Solo quien puede mandar esa invitación (`core.user.invite`, el admin).
*/

beforeEach(function () {
    // D2 (1.161): su botón solo manda ese correo; apagado se deshabilita.
    mailDispatchOn('core.temporary_credentials');
    Notification::fake();
    config(['mail.default' => 'smtp']);
    $this->sc = Department::factory()->create(['code' => 'SC']);
    $this->user = User::factory()->withRole(Role::Docente)->create(['username' => 'PEAA800101XX1', 'email' => null, 'email_verified_at' => null, 'password' => null, 'must_change_password' => true]);
    $this->teacher = Teacher::factory()->adscribedTo($this->sc)->create(['rfc' => 'PEAA800101XX1', 'name' => 'Ana Pérez', 'user_id' => $this->user->id, 'institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
    $this->admin = User::factory()->admin()->create();
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
});

function sendTeacherCredentials(Teacher $teacher, User $actor): array
{
    return app(SendTeacherCredentials::class)->byAdmin($teacher, $actor);
}

it('CF-11: el admin manda al correo institucional del docente su usuario y una contraseña temporal con cambio obligatorio', function () {
    expect(sendTeacherCredentials($this->teacher, $this->admin))->toBe(['email' => 'ana.perez@cdjuarez.tecnm.mx', 'replacedOwnPassword' => false]);

    Notification::assertSentOnDemand(TemporaryCredentials::class, function (TemporaryCredentials $mail, array $channels, AnonymousNotifiable $notifiable): bool {
        return $notifiable->routes['mail'] === 'ana.perez@cdjuarez.tecnm.mx'
            && in_array('Tu usuario es: PEAA800101XX1', $mail->toMail($notifiable)->introLines, true);
    });

    $user = $this->user->fresh();

    expect($user->password)->not->toBeNull()
        ->and($user->password_origin)->toBe(PasswordOrigin::Temporary)
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->credentials_sent_at)->not->toBeNull();
});

it('CF-11: no las manda, y dice por qué, a un docente que no las puede recibir', function (Closure $arrange, string $reason) {
    $arrange($this);

    try {
        sendTeacherCredentials($this->teacher->fresh(), $this->admin);
        $this->fail('Debió rechazarse.');
    } catch (ValidationException $exception) {
        expect(collect($exception->errors())->flatten()->first())->toBe($reason);
    }

    expect($this->user->fresh()->password)->toBeNull()
        ->and($this->user->fresh()->credentials_sent_at)->toBeNull();
    Notification::assertNothingSent();
})->with([
    'inactivo' => [fn ($test) => $test->teacher->forceFill(['is_active' => false])->save(), 'El docente está inactivo.'],
    'borrado' => [fn ($test) => $test->teacher->delete(), 'El docente está inactivo.'],
    'sin usuario' => [fn ($test) => $test->teacher->forceFill(['user_id' => null])->save(), 'El docente no tiene usuario.'],
    'sin correo institucional' => [fn ($test) => $test->teacher->forceFill(['institutional_email' => null])->save(), 'Falta su correo institucional.'],
    'usuario inactivo' => [fn ($test) => $test->user->forceFill(['is_active' => false])->save(), UserAccountRules::INVITE_INACTIVE],
]);

it('CF-11: el jefe de su departamento, que reenvía su invitación, no le manda credenciales', function () {
    expect(fn () => sendTeacherCredentials($this->teacher, $this->jefe))->toThrow(AuthorizationException::class);

    expect($this->user->fresh()->password)->toBeNull();
    Notification::assertNothingSent();
});

it('CF-11: si el docente ya usa su cuenta con otro correo, no se las manda al institucional de su ficha', function () {
    $this->user->forceFill(['email' => 'ana.p@cdjuarez.tecnm.mx', 'email_verified_at' => now(), 'password' => Hash::make('Propia-clave-2027'), 'password_origin' => PasswordOrigin::User, 'must_change_password' => false])->save();

    expect(fn () => sendTeacherCredentials($this->teacher, $this->admin))->toThrow(ValidationException::class, UserAccountRules::CREDENTIALS_OTHER_EMAIL);

    expect(Hash::check('Propia-clave-2027', $this->user->fresh()->password))->toBeTrue();
    Notification::assertNothingSent();
});

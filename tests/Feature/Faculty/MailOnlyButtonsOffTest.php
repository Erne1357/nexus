<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\SendAccessInvitation;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\UserAccess;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Faculty\Actions\SendTeacherCredentials;
use App\Modules\Faculty\Actions\UpdateTeacher;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| D2 (1.161) en la ficha del docente: «Enviar/Reenviar invitación», «Restablecer y enviar por correo» y las credenciales
| solo mandan un correo; con su envío apagado salen deshabilitadas y las Actions las rechazan sin escribir. AC-07: con
| `faculty.invitation_on_email_change` apagado, cambiar el correo deja sin efecto la invitación pendiente.
*/

beforeEach(function () {
    Notification::fake();
    $this->sc = Department::factory()->create(['code' => 'SC']);
    $this->user = User::factory()->withRole(Role::Docente)->create(['username' => 'PEAA800101XX1', 'email' => null, 'password' => null, 'must_change_password' => true]);
    $this->teacher = Teacher::factory()->adscribedTo($this->sc)->create(['rfc' => 'PEAA800101XX1', 'name' => 'Ana Pérez', 'user_id' => $this->user->id, 'institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
    $this->admin = User::factory()->admin()->create();
    $this->activityBase = (int) Activity::max('id');
});

it('la ficha deshabilita «Enviar invitación» con su envío apagado y las Actions la rechazan sin invitar', function () {
    $dom = domOf($this->actingAs($this->admin)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk());
    $item = $dom->querySelector('[data-testid="resend-invitation"]');

    expect(textOf($item))->toBe('Enviar invitación')
        ->and($item->getAttribute('aria-disabled'))->toBe('true')
        ->and($item->hasAttribute('wire:click'))->toBeFalse()
        ->and(textOf($dom->querySelector('[data-testid="resend-invitation-off"]')))->toStartWith('Envío apagado en Correos y colas');

    $page = Livewire::actingAs($this->admin)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

    expect(lastToastOf($page))->type->toBe('error')
        ->and($this->user->fresh()->access_invited_at)->toBeNull();

    foreach ([
        fn () => app(InviteTeacherAccess::class)->byAdmin($this->teacher, $this->admin),
        fn () => app(InviteTeacherAccess::class)->resend($this->teacher, $this->admin),
        fn () => app(InviteTeacherAccess::class)->resendToPersonal($this->teacher, $this->admin),
        fn () => app(InviteTeacherAccess::class)->handle($this->teacher, $this->admin),
    ] as $call) {
        expect($call)->toThrow(ValidationException::class, 'está apagado en Correos y colas');
    }

    expect($this->user->fresh()->access_invited_at)->toBeNull()
        ->and(Activity::query()->where('id', '>', $this->activityBase)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('la ficha deshabilita «Restablecer y enviar por correo» con su envío apagado', function () {
    $this->user->forceFill(['password' => 'Clave-propia-2026', 'email' => 'ana.perez@cdjuarez.tecnm.mx', 'must_change_password' => false])->save();

    $dom = domOf($this->actingAs($this->admin)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk());
    $item = $dom->querySelector('[data-testid="reset-password"]');

    expect($item->getAttribute('aria-disabled'))->toBe('true')
        ->and($item->hasAttribute('wire:click'))->toBeFalse()
        ->and(textOf($dom->querySelector('[data-testid="reset-password-off"]')))->toStartWith('Envío apagado en Correos y colas');

    $page = Livewire::actingAs($this->admin)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resetPassword');

    expect(lastToastOf($page))->type->toBe('error')
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
    Notification::assertNothingSent();
});

it('las credenciales del docente con su envío apagado no cambian su contraseña', function () {
    config(['mail.default' => 'smtp']);
    $this->user->forceFill(['password' => 'Clave-propia-2026', 'password_origin' => PasswordOrigin::User, 'email' => 'ana.perez@cdjuarez.tecnm.mx'])->save();
    $hash = $this->user->fresh()->password;

    expect(fn () => app(SendTeacherCredentials::class)->byAdmin($this->teacher, $this->admin))->toThrow(ValidationException::class);
    expect($this->user->fresh()->password)->toBe($hash)->and($this->user->fresh()->credentials_sent_at)->toBeNull();
});

it('quien no puede invitar no ve la acción en la ficha (alcance)', function () {
    $other = User::factory()->withRole(Role::Docente)->create();

    $this->actingAs($other)->get(route('faculty.teachers.show', $this->teacher->id))->assertForbidden();
});

it('AC-07 y D2: con su envío apagado, cambiar el correo deja sin efecto la invitación pendiente y el docente queda «Pendiente»', function () {
    mailDispatchOn('core.access_invitation');
    app(SendAccessInvitation::class)->handle($this->user, 'ana.perez@cdjuarez.tecnm.mx', $this->admin);
    expect(UserAccess::of($this->user->fresh()))->toBe(UserAccess::Invited);
    mailDispatchOff('core.access_invitation');
    $activity = (int) Activity::max('id');

    app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'ana.perez2@cdjuarez.tecnm.mx']);

    expect($this->user->fresh()->access_invited_at)->toBeNull()
        ->and(UserAccess::of($this->user->fresh()))->toBe(UserAccess::None)
        ->and(Activity::query()->where('id', '>', $activity)->where('description', 'like', 'Invitó%')->count())->toBe(0);
});

it('AC-07: con su envío encendido, cambiar el correo la vuelve a mandar al correo nuevo', function () {
    mailDispatchOn('core.access_invitation', 'faculty.invitation_on_email_change');
    app(SendAccessInvitation::class)->handle($this->user, 'ana.perez@cdjuarez.tecnm.mx', $this->admin);

    app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'ana.perez2@cdjuarez.tecnm.mx']);

    expect($this->user->fresh()->email)->toBe('ana.perez2@cdjuarez.tecnm.mx')
        ->and(UserAccess::of($this->user->fresh()))->toBe(UserAccess::Invited);
});

<?php

use App\Modules\Core\Actions\SendAccessInvitation;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\MailAccountTest;
use App\Modules\Core\Notifications\PasswordResetLink;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Rules\AutomaticMail;
use App\Modules\Core\Settings\SettingRegistry;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notify;
use Symfony\Component\Mailer\SentMessage;

/*
| CE-03 (tarea 1.140; decisión del usuario del 8 de diciembre de 2026: «que en toda la app no haya ni un solo correo
| automático, todo tenga que ser manual»): con «Correos automáticos» (`core.mail_automatic`) apagado, ningún aviso sale
| por correo salvo los que alguien manda a propósito: los botones del administrador y «¿Olvidaste tu contraseña?». La
| campana sigue igual. Nombres y correos ficticios.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx']);
});

function automaticMail(bool $on): void
{
    Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => AutomaticMail::SETTING], ['value' => $on]);
}

function automaticMailsTo(string $address): int
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->filter(fn (SentMessage $message): bool => $message->getOriginalMessage()->getTo()[0]->getAddress() === $address)
        ->count();
}

/**
 * Un aviso cualquiera de la app, por campana y correo.
 */
function automaticMailNotice(): Notification
{
    return new class extends Notification
    {
        public function via(object $notifiable): array
        {
            return ['database', 'mail'];
        }

        public function toMail(object $notifiable): MailMessage
        {
            return (new MailMessage)->subject('Aviso de prueba')->line('Algo cambió.');
        }

        public function toArray(object $notifiable): array
        {
            return ['title' => 'Aviso de prueba'];
        }
    };
}

it('CE-03: el parámetro es «Correos automáticos» de «Parámetros › Correo», encendido por omisión, y lo cambia quien administra la cuenta de correo', function () {
    $definition = app(SettingRegistry::class)->get(AutomaticMail::SETTING);

    expect($definition->moduleLabel)->toBe('Correo')
        ->and($definition->label)->toBe('Correos automáticos')
        ->and($definition->default)->toBeTrue()
        ->and($definition->permission?->value)->toBe('core.mail.connect')
        ->and(AutomaticMail::enabled())->toBeTrue()
        ->and(User::factory()->admin()->create()->can('update', [Setting::class, $definition]))->toBeTrue();
});

it('CE-03: encendido, un aviso sale por campana y por correo', function () {
    $user = User::factory()->create(['email' => 'docente.uno@cdjuarez.tecnm.mx']);

    $user->notify(automaticMailNotice());

    expect(automaticMailsTo('docente.uno@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(DatabaseNotification::query()->where('notifiable_id', $user->id)->count())->toBe(1);
});

it('CE-03: apagado, el aviso llega a la campana pero no sale por correo', function () {
    automaticMail(false);
    $user = User::factory()->create(['email' => 'docente.uno@cdjuarez.tecnm.mx']);

    $user->notify(automaticMailNotice());

    expect(automaticMailsTo('docente.uno@cdjuarez.tecnm.mx'))->toBe(0)
        ->and(DatabaseNotification::query()->where('notifiable_id', $user->id)->count())->toBe(1);
});

it('CE-03: apagado, siguen saliendo las credenciales temporales, la prueba de la cuenta y «¿Olvidaste tu contraseña?»', function () {
    automaticMail(false);

    Notify::route('mail', 'uno@cdjuarez.tecnm.mx')->notify(new TemporaryCredentials('XAXX010101000', 'Docente Uno', 'abcDEF234567'));
    Notify::route('mail', 'tres@cdjuarez.tecnm.mx')->notify(new PasswordResetLink('XAXX010101001', 'Docente Tres', 'https://nexus.test/restablecer', 60));

    expect(automaticMailsTo('uno@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(automaticMailsTo('tres@cdjuarez.tecnm.mx'))->toBe(1)
        // La prueba de la cuenta va por su propio transporte (Microsoft Graph): basta con que cuente como manual.
        ->and((new MailAccountTest('ADMIN', 'nexus@cdjuarez.tecnm.mx'))->sentByHand())->toBeTrue();
});

it('CE-03: apagado, la invitación de acceso sale si la manda el admin o un botón de reenvío, y no si sale sola', function () {
    automaticMail(false);
    $admin = User::factory()->admin()->create();
    $byAdmin = User::factory()->create(['password' => null]);
    $byButton = User::factory()->create(['password' => null]);
    $automatic = User::factory()->create(['password' => null]);
    $send = app(SendAccessInvitation::class);

    $send->handle($byAdmin, 'admin.manda@cdjuarez.tecnm.mx', $admin, byAdmin: true);
    $send->handle($byButton, 'reenvio@cdjuarez.tecnm.mx', $admin);
    $send->handle($automatic, 'sola@cdjuarez.tecnm.mx', $admin, dispatch: 'faculty.invitation_on_email_change');

    expect(automaticMailsTo('admin.manda@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(automaticMailsTo('reenvio@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(automaticMailsTo('sola@cdjuarez.tecnm.mx'))->toBe(0)
        ->and($automatic->fresh()->access_invited_at)->not->toBeNull();
});

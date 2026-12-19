<?php

use App\Modules\Core\Actions\InviteUser;
use App\Modules\Core\Actions\ReactivateUser;
use App\Modules\Core\Actions\SendAccessInvitation;
use App\Modules\Core\Actions\SendPasswordResetLink;
use App\Modules\Core\Actions\SendTemporaryCredentials;
use App\Modules\Core\Actions\SendTestMail;
use App\Modules\Core\Actions\SendUserPasswordReset;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\UserAccess;
use App\Modules\Core\Jobs\SendPasswordResetLinkJob;
use App\Modules\Core\Models\MailConnection;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\AccessInvitation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| D2 (confirmada el 11 de diciembre de 2026, tarea 1.161): un botón cuyo único fin es mandar el correo de un envío apagado
| (CE-03) se ve deshabilitado con «Envío apagado en Correos y colas» y su Action lo rechaza sin cambiar nada: ni la
| contraseña, ni un token, ni la invitación, ni la bitácora. Una acción que hace más cosas (Dar de alta, Reactivar) sí se
| hace y avisa que el correo no salió. Todos los envíos nacen apagados (D1): aquí no se enciende ninguno.
*/

const OFF_HINT = 'Envío apagado en Correos y colas';

beforeEach(function () {
    Notification::fake();

    $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'username' => 'ada', 'email' => 'ada@cdjuarez.tecnm.mx']);
    // Sin contraseña: «Sin acceso», para invitarla.
    $this->nora = User::factory()->create([
        'name' => 'Nora Ficticia',
        'username' => 'NOFI800101AB1',
        'email' => 'nora.ficticia@cdjuarez.tecnm.mx',
        'password' => null,
        'must_change_password' => true,
    ]);
    // Con su contraseña, para restablecerla o mandarle credenciales.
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
 * Lo que no debe cambiar cuando un botón de envío apagado se rechaza.
 */
function untouched(): void
{
    expect(Activity::query()->where('id', '>', test()->activityBase)->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
    Notification::assertNothingSent();
}

function accountPageOf(User $person, ?User $as = null)
{
    return Livewire::actingAs($as ?? test()->admin)->test('core::pages.person', ['user' => $person->id]);
}

describe('el menú de la cuenta', function () {
    it('«Enviar invitación» se ve deshabilitado con su envío apagado y la Action lo rechaza sin invitar', function () {
        $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->nora->id))->assertOk());
        $item = $dom->querySelector('[data-testid="account-invite"]');

        expect(textOf($item))->toBe('Enviar invitación')
            ->and($item->getAttribute('aria-disabled'))->toBe('true')
            ->and($item->hasAttribute('wire:click'))->toBeFalse()
            ->and($item->hasAttribute('x-confirm'))->toBeFalse()
            ->and(textOf($dom->querySelector('[data-testid="account-invite-off"]')))->toStartWith(OFF_HINT)
            ->and($dom->querySelector('[data-testid="account-invite-off"] a')->getAttribute('href'))->toBe(route('core.mail-and-queues', ['tab' => 'dispatches']));

        $page = accountPageOf($this->nora)->call('invite');

        expect(lastToastOf($page))->type->toBe('error')->title->toBe('No se mandó la invitación')
            ->description->toBe('El envío «Invitación de acceso a mano» está apagado en Correos y colas.')
            ->and($this->nora->fresh()->access_invited_at)->toBeNull()
            ->and($this->nora->fresh()->access_invited_by)->toBeNull();
        untouched();

        expect(fn () => app(InviteUser::class)->handle($this->nora, $this->admin))->toThrow(ValidationException::class);
    });

    it('«Restablecer y enviar por correo» se ve deshabilitado con su envío apagado y la Action no crea token', function () {
        $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id))->assertOk());
        $item = $dom->querySelector('[data-testid="account-reset"]');

        expect(textOf($item))->toBe('Restablecer y enviar por correo')
            ->and($item->getAttribute('aria-disabled'))->toBe('true')
            ->and($item->hasAttribute('wire:click'))->toBeFalse()
            ->and(textOf($dom->querySelector('[data-testid="account-reset-off"]')))->toStartWith(OFF_HINT);

        $page = accountPageOf($this->rosa)->call('sendPasswordReset');

        expect(lastToastOf($page))->type->toBe('error')->title->toBe('No se mandó el enlace')
            ->description->toBe('El envío «Restablecer y enviar por correo» está apagado en Correos y colas.');
        untouched();

        expect(fn () => app(SendUserPasswordReset::class)->handle($this->rosa, $this->admin))->toThrow(ValidationException::class);
        untouched();
    });

    it('con los envíos encendidos los dos botones siguen siendo acciones', function () {
        mailDispatchOn('core.access_invitation', 'core.password_reset_admin');

        $nora = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->nora->id)));
        $rosa = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id)));

        expect($nora->querySelector('[data-testid="account-invite"]')->getAttribute('wire:click'))->toBe('invite')
            ->and($nora->querySelector('[data-testid="account-invite-off"]'))->toBeNull()
            ->and($rosa->querySelector('[data-testid="account-reset"]')->getAttribute('wire:click'))->toBe('sendPasswordReset')
            ->and($rosa->querySelector('[data-testid="account-reset-off"]'))->toBeNull();
    });
});

describe('Dar de alta y Reactivar', function () {
    it('Dar de alta con la invitación apagada crea la cuenta sin invitación pendiente y avisa', function () {
        $page = Livewire::actingAs($this->admin)->test('core::pages.people')
            ->call('openCreate')
            ->set('newUsername', 'PEAA800101XX1')
            ->set('newName', 'Pedro Alta')
            ->set('newEmail', 'pedro.alta@cdjuarez.tecnm.mx')
            ->call('createUser')
            ->assertHasNoErrors();

        $user = User::where('username', 'PEAA800101XX1')->sole();

        expect($user->is_active)->toBeTrue()
            ->and($user->email)->toBe('pedro.alta@cdjuarez.tecnm.mx')
            ->and($user->access_invited_at)->toBeNull()
            ->and(UserAccess::of($user))->toBe(UserAccess::None)
            ->and(lastToastOf($page))->title->toBe('Usuario dado de alta')
            ->description->toContain('la invitación no se mandó porque su envío está apagado en Correos y colas');
        Notification::assertNothingSent();
        expect(Activity::query()->where('event', 'access-invited')->count())->toBe(0);
    });

    it('Reactivar con la invitación apagada reactiva y avisa que la invitación no salió', function () {
        $this->nora->forceFill(['is_active' => false, 'deactivated_at' => now(), 'deactivated_by' => $this->admin->id])->save();

        $page = accountPageOf($this->nora);
        $menu = domOf($page)->querySelector('[data-testid="account-reactivate"]');

        expect($menu->getAttribute('x-confirm'))->toContain('La invitación no sale: su envío está apagado en Correos y colas.');

        $page->call('reactivate');

        expect($this->nora->fresh()->is_active)->toBeTrue()
            ->and($this->nora->fresh()->access_invited_at)->toBeNull()
            ->and(lastToastOf($page))->title->toBe('Cuenta reactivada')
            ->description->toContain('la invitación no salió porque su envío está apagado en Correos y colas');
        Notification::assertNothingSent();
        expect(Activity::query()->where('event', 'access-invited')->count())->toBe(0);
    });

    it('la Action de Reactivar tampoco deja una invitación pendiente con el envío apagado', function () {
        $this->nora->forceFill(['is_active' => false, 'deactivated_at' => now(), 'deactivated_by' => $this->admin->id])->save();

        expect(app(ReactivateUser::class)->handle($this->nora, $this->admin))->toBeNull()
            ->and($this->nora->fresh()->access_invited_at)->toBeNull();
    });
});

describe('Enviar credenciales', function () {
    it('Enviar credenciales se ve deshabilitado con su envío apagado y la Action lo rechaza sin cambiar la contraseña', function () {
        config(['mail.default' => 'smtp']);
        $hash = $this->rosa->password;

        expect(fn () => app(SendTemporaryCredentials::class)->handle($this->rosa, $this->admin))
            ->toThrow(ValidationException::class, 'El envío «Enviar credenciales» está apagado en Correos y colas.');

        $rosa = $this->rosa->fresh();
        expect($rosa->password)->toBe($hash)
            ->and($rosa->password_origin)->toBe(PasswordOrigin::User)
            ->and($rosa->must_change_password)->toBeFalse()
            ->and($rosa->credentials_sent_at)->toBeNull()
            ->and($rosa->remember_token)->toBe('token-anterior');
        untouched();
    });
});

describe('«Correos y colas»', function () {
    beforeEach(function () {
        $this->invited = User::factory()->create(['name' => 'Ines Invitada', 'username' => 'ININ800101AB1', 'email' => 'ines.invitada@cdjuarez.tecnm.mx', 'password' => null, 'access_invited_at' => now()->subDay()]);
        $this->activityBase = (int) Activity::max('id');
    });

    it('«Reenviar» se ve deshabilitado con su envío apagado y no reenvía la invitación', function () {
        $page = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')->call('showTab', 'invitations');
        $dom = domOf($page);
        $button = $dom->querySelector('[data-testid="resend-ININ800101AB1"]');

        expect($button->hasAttribute('disabled'))->toBeTrue()
            ->and($button->hasAttribute('wire:click'))->toBeFalse()
            ->and(textOf($dom->querySelector('[data-testid="resend-off-ININ800101AB1"]')))->toStartWith(OFF_HINT);

        $invitedAt = $this->invited->fresh()->access_invited_at;
        $page->call('resend', $this->invited->id);

        expect(lastToastOf($page))->type->toBe('error')->title->toBe('No se reenvió la invitación')
            ->description->toBe('El envío «Invitación de acceso a mano» está apagado en Correos y colas.')
            ->and($this->invited->fresh()->access_invited_at->equalTo($invitedAt))->toBeTrue();
        untouched();
    });

    it('el correo de prueba con su envío apagado no se manda', function () {
        Http::fake();
        config(['services.microsoft_graph' => ['tenant_id' => 'tenant-prueba', 'client_id' => 'cliente-prueba', 'client_secret' => 'secreto-prueba']]);
        MailConnection::factory()->create(['account_email' => 'nexus@cdjuarez.tecnm.mx']);

        $page = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues');
        $dom = domOf($page);

        expect($dom->querySelector('[data-testid="sending-test"]')->hasAttribute('disabled'))->toBeTrue()
            ->and($dom->querySelector('[data-testid="sending-test"]')->hasAttribute('wire:click'))->toBeFalse()
            ->and(textOf($dom->querySelector('[data-testid="sending-test-off"]')))->toStartWith(OFF_HINT);

        $page->call('sendTestMail');

        expect(lastToastOf($page))->type->toBe('error')->title->toBe('No salió el correo de prueba')
            ->description->toBe('El envío «Correo de prueba de la cuenta de envío» está apagado en Correos y colas.')
            ->and(MailLog::query()->count())->toBe(0);
        Http::assertNothingSent();

        expect(fn () => app(SendTestMail::class)->handle($this->admin, MailConnection::query()->firstOrFail()))->toThrow(ValidationException::class);
        Http::assertNothingSent();
    });

    it('encendidos sus envíos, «Reenviar» y la prueba vuelven a ser acciones', function () {
        mailDispatchOn('core.access_invitation', 'core.mail_test');
        config(['services.microsoft_graph' => ['tenant_id' => 'tenant-prueba', 'client_id' => 'cliente-prueba', 'client_secret' => 'secreto-prueba']]);
        MailConnection::factory()->create();

        $dom = domOf(Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')->call('showTab', 'invitations'));

        expect($dom->querySelector('[data-testid="resend-ININ800101AB1"]')->hasAttribute('wire:click'))->toBeTrue()
            ->and($dom->querySelector('[data-testid="resend-off-ININ800101AB1"]'))->toBeNull()
            ->and($dom->querySelector('[data-testid="sending-test-off"]'))->toBeNull();
    });
});

describe('«¿Olvidaste tu contraseña?»', function () {
    it('¿Olvidaste tu contraseña? con su envío apagado no genera token', function () {
        config(['mail.default' => 'smtp']);
        Queue::fake();

        $this->from(route('password.request'))->post(route('password.email'), ['username' => 'RURR800101AB1'])->assertRedirect(route('password.request'));

        Queue::assertNothingPushed();
        expect(app(SendPasswordResetLink::class)->handle('RURR800101AB1'))->toBeFalse();
        untouched();

        (new SendPasswordResetLinkJob('RURR800101AB1'))->handle(app(SendPasswordResetLink::class));
        untouched();
    });

    it('el inicio de sesión deshabilita el enlace y la pantalla de restablecer dice que por ahora no se puede', function () {
        $message = 'Por ahora no se puede restablecer por correo; pide ayuda a tu administrador.';

        $login = domOf($this->get(route('login'))->assertOk());
        $forgot = domOf($this->get(route('password.request'))->assertOk());

        expect(textOf($login->querySelector('[data-testid="forgot-unavailable"]')))->toContain($message)
            ->and($login->querySelector('a[href="'.route('password.request').'"]'))->toBeNull()
            ->and(textOf($forgot->querySelector('[data-testid="forgot-unavailable"]')))->toBe($message)
            ->and($forgot->querySelector('form[action="'.route('password.email').'"]'))->toBeNull()
            ->and(textOf($login->querySelector('[data-testid="forgot-unavailable"]')))->not->toContain('Correos y colas');
    });

    it('encendido su envío, el enlace y el formulario vuelven', function () {
        mailDispatchOn('core.password_reset_self');

        $this->get(route('login'))->assertOk()->assertSee(route('password.request'))->assertDontSee('Por ahora no se puede restablecer por correo');
        $this->get(route('password.request'))->assertOk()->assertSee('Mandar enlace');
    });
});

describe('el aviso de envío apagado', function () {
    it('el administrador, que ve la pestaña, lo lee con el enlace a «Correos y colas»', function () {
        $this->actingAs($this->admin);

        $dom = domOf(Blade::render('<x-core::dispatch-off-hint :can-see-log="true" />'));

        expect(textOf($dom->querySelector('[data-dispatch-off]')))->toStartWith(OFF_HINT)
            ->and($dom->querySelector('[data-dispatch-off] a')->getAttribute('href'))->toBe(route('core.mail-and-queues', ['tab' => 'dispatches']));
    });

    it('quien no ve la pestaña lee el aviso sin enlace', function () {
        $coordinator = User::factory()->withRole(Role::Subdireccion)->create();
        $this->actingAs($coordinator);

        $dom = domOf(Blade::render('<x-core::dispatch-off-hint />'));

        expect(textOf($dom->querySelector('[data-dispatch-off]')))->toBe(OFF_HINT)
            ->and($dom->querySelector('[data-dispatch-off] a'))->toBeNull();
    });

    it('la pantalla pública nunca lleva el enlace, ni al administrador', function () {
        $this->actingAs($this->admin);

        $dom = domOf(Blade::render('<x-core::dispatch-off-hint text="Por ahora no" public />'));

        expect(textOf($dom->querySelector('[data-dispatch-off]')))->toBe('Por ahora no')
            ->and($dom->querySelector('[data-dispatch-off] a'))->toBeNull();
    });
});

it('una invitación automática no se rechaza como un botón: su envío corta el correo al mandar', function () {
    // Solo la del botón (`core.access_invitation`) es «solo un correo»: la que sale al validar o publicar no pasa por D2.
    expect(app(SendAccessInvitation::class)->handle($this->nora, 'nora.ficticia@cdjuarez.tecnm.mx', dispatch: 'catalog_validation.teacher_invitation'))->toBeTrue();
    Notification::assertSentOnDemand(AccessInvitation::class);
});

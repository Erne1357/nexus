<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\DeactivateUser;
use App\Modules\Core\Enums\DeactivationReason;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\MailConnection;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\PasswordResetLink;
use App\Modules\Core\Rules\UserAccountRules;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| La cuenta en la ficha de la persona (1.22-C1): el bloque «Cuenta» (usuario, correo, estado, acceso y último acceso) y
| el menú «Acciones» con Editar datos (modal), Restablecer y enviar por correo (CF-08), Restablecer sin correo (CF-10), Dar de baja (cajón con la vista previa,
| CF-05 y CF-09) y Reactivar (CF-06), según el estado. Lo que no se puede queda deshabilitado con su motivo; la cuenta
| de un alumno es de solo lectura salvo Restablecer (CF-S4). Solo el admin.
*/

beforeEach(function () {
    // D2 (1.161): su botón solo manda ese correo; apagado se deshabilita.
    mailDispatchOn('core.access_invitation', 'core.password_reset_admin');
    $this->travelTo('2026-11-14 10:00:00');
    Notification::fake();

    $this->c2 = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    $this->isc = Career::factory()->create(['code' => 'ISC']);
    CareerCampus::factory()->create(['career_id' => $this->isc->id, 'campus_id' => $this->c2->id]);
    $this->systems = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);

    $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'username' => 'ada']);
    $this->rosa = User::factory()->create([
        'name' => 'Rosa Ruiz',
        'username' => 'RURR800101AB1',
        'email' => 'rosa.ruiz@cdjuarez.tecnm.mx',
        'password' => 'Clave-propia-2026',
        'last_login_at' => '2026-11-10 08:30:00',
    ]);
    $this->coordination = RoleAssignment::factory()->create(['user_id' => $this->rosa->id, 'role' => Role::Coordinador, 'campus_id' => $this->c2->id, 'career_id' => $this->isc->id, 'valid_from' => '2026-08-01']);

    $this->activityBase = (int) Activity::max('id');
});

function accountPage(User $person, ?User $as = null)
{
    return Livewire::actingAs($as ?? test()->admin)->test('core::pages.person', ['user' => $person->id]);
}

it('muestra el bloque «Cuenta» y, con la cuenta activa, Editar datos, los dos Restablecer y Dar de baja', function () {
    $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id))->assertOk());

    expect(textOf($dom->querySelector('[data-testid="account-username"]')))->toBe('RURR800101AB1')
        ->and(textOf($dom->querySelector('[data-testid="account-email"]')))->toBe('rosa.ruiz@cdjuarez.tecnm.mx')
        ->and(textOf($dom->querySelector('[data-testid="account-status"]')))->toBe('Activa')
        ->and(textOf($dom->querySelector('[data-testid="account-access"]')))->toBe('Con acceso')
        ->and(textOf($dom->querySelector('[data-testid="account-last-login"]')))->toBe('10/11/2026 08:30')
        ->and($dom->querySelector('[data-testid="account-edit"]'))->not->toBeNull()
        ->and($dom->querySelector('[data-testid="account-reset"]')?->getAttribute('data-confirm-title'))->toBe('¿Mandar el enlace a RURR800101AB1?')
        ->and($dom->querySelector('[data-testid="account-deactivate"]'))->not->toBeNull()
        ->and($dom->querySelector('[data-testid="account-reactivate"]'))->toBeNull();
});

it('Editar datos: el modal trae nombre y correo, guarda con UpdateUserProfile y los errores salen junto al campo', function () {
    $page = accountPage($this->rosa)
        ->call('openProfile')
        ->assertSet('showProfile', true)
        ->assertSet('profileName', 'Rosa Ruiz')
        ->assertSet('profileEmail', 'rosa.ruiz');

    $page->set('profileEmail', 'rosa@gmail.com')->call('saveProfile')
        ->assertHasErrors(['profileEmail'])
        ->assertSee('El correo institucional debe terminar en @cdjuarez.tecnm.mx.');

    $page->set('profileName', 'Rosa Ruiz Almanza')->set('profileEmail', 'Rosa.Almanza@cdjuarez.tecnm.mx')->call('saveProfile')
        ->assertHasNoErrors()
        ->assertSet('showProfile', false);

    expect($this->rosa->fresh()->only(['name', 'email']))->toBe(['name' => 'Rosa Ruiz Almanza', 'email' => 'rosa.almanza@cdjuarez.tecnm.mx'])
        ->and(lastToastOf($page))->title->toBe('Datos guardados');
});

it('1.123: «Editar datos» lleva el dominio fijo, carga el correo sin dominio, quita el dominio pegado y acepta la «ñ»', function () {
    $page = accountPage($this->rosa)
        ->call('openProfile')
        ->assertSeeHtml('@cdjuarez.tecnm.mx')
        ->assertSet('profileEmail', 'rosa.ruiz');

    $html = $page->html();

    expect(preg_match('/<input\b[^>]*name="profileEmail"[^>]*>/', $html, $found))->toBe(1)
        ->and($found[0])->not->toContain('type="email"');

    $page->set('profileEmail', 'Peña@CDJuarez.tecnm.mx')
        ->assertSet('profileEmail', 'Peña')
        ->call('saveProfile')
        ->assertHasNoErrors();

    expect($this->rosa->fresh()->email)->toBe('peña@cdjuarez.tecnm.mx');

    $page->call('openProfile')->assertSet('profileEmail', 'peña');
});

it('1.123: «Editar datos» sin correo guarda solo la parte local con el dominio y otro dominio da error una vez', function () {
    $page = accountPage($this->rosa)->call('openProfile')->set('profileEmail', 'ana@gmail.com')->call('saveProfile')
        ->assertHasErrors(['profileEmail']);

    expect(substr_count($page->html(), 'El correo institucional debe terminar en @cdjuarez.tecnm.mx.'))->toBe(1)
        ->and($this->rosa->fresh()->email)->toBe('rosa.ruiz@cdjuarez.tecnm.mx');
});

it('CF-08: Restablecer y enviar por correo manda el enlace y dice a qué correo', function () {
    $page = accountPage($this->rosa)->call('sendPasswordReset');

    Notification::assertSentTo($this->rosa, PasswordResetLink::class);
    expect(lastToastOf($page))->type->toBe('success')->description->toBe('Enlace enviado a rosa.ruiz@cdjuarez.tecnm.mx. Vale 60 minutos.');

    $page->call('sendPasswordReset');

    expect(lastToastOf($page))->type->toBe('error')->description->toBe(UserAccountRules::RESET_RECENT);
});

it('CF-08: sin correo institucional, Restablecer sale deshabilitado con su motivo y la llamada no manda nada', function () {
    $this->rosa->forceFill(['email' => null])->save();

    $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id)));
    $item = collect($dom->querySelectorAll('[role="menuitem"]'))->first(fn ($node): bool => str_starts_with(textOf($node), 'Restablecer y enviar por correo'));

    expect($item->getAttribute('aria-disabled'))->toBe('true')
        ->and(textOf($item))->toContain(UserAccountRules::RESET_NO_EMAIL)
        ->and(textOf($dom->querySelector('[data-testid="account-email"]')))->toBe('Sin correo institucional');

    $page = accountPage($this->rosa)->call('sendPasswordReset');

    Notification::assertNothingSent();
    expect(lastToastOf($page))->type->toBe('error')->description->toBe(UserAccountRules::RESET_NO_EMAIL);
});

it('CF-05 y CF-09: el cajón «Dar de baja» muestra la vista previa y da de baja con el motivo', function () {
    RoleAssignment::factory()->create(['user_id' => $this->rosa->id, 'role' => Role::Docente, 'valid_from' => '2026-08-01']);

    $page = accountPage($this->rosa)->call('openDeactivate')->assertSet('showDeactivate', true);
    $dom = domOf($page);

    expect(textOf($dom->querySelector('[data-testid="deactivate-assignments"]')))->toContain('Coordinador de carrera · ISC · Presencial · Campus II')
        ->and(textOf($dom->querySelector('[data-testid="deactivate-teacher"]')))->toContain('Sigue en el catálogo de docentes.');

    $page->call('deactivate')->assertHasErrors(['deactivationReason' => 'required']);

    expect($this->rosa->fresh()->is_active)->toBeTrue();

    $page->set('deactivationReason', 'fin_de_nombramiento')->set('deactivationNote', 'Terminó su periodo')->call('deactivate')
        ->assertHasNoErrors()
        ->assertSet('showDeactivate', false);

    expect($this->rosa->fresh()->is_active)->toBeFalse()
        ->and($this->coordination->fresh()->valid_to->toDateString())->toBe('2026-11-14')
        ->and(lastToastOf($page))->title->toBe('Cuenta dada de baja')->description->toBe('Terminó 1 nombramiento.')
        ->and(activitySince()->where('event', 'deactivated')->sole()->properties->get('reason'))->toBe('fin_de_nombramiento');
});

it('CF-05: el admin no se da de baja a sí mismo: sale deshabilitado con su motivo y la llamada lo rechaza', function () {
    User::factory()->admin()->create();

    $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->admin->id)));
    $item = collect($dom->querySelectorAll('[role="menuitem"]'))->first(fn ($node): bool => str_starts_with(textOf($node), 'Dar de baja'));

    expect($item->getAttribute('aria-disabled'))->toBe('true')
        ->and(textOf($item))->toContain(UserAccountRules::SELF);

    accountPage($this->admin)->call('openDeactivate')->set('deactivationReason', 'otro')->call('deactivate')
        ->assertHasErrors(['user'])
        ->assertSee(UserAccountRules::SELF);

    expect($this->admin->fresh()->is_active)->toBeTrue();
});

it('CF-06: una cuenta dada de baja ofrece Reactivar y Editar datos; al reactivar queda sin acceso', function () {
    $this->actingAs($this->admin);
    app(DeactivateUser::class)->handle($this->rosa, DeactivationReason::Renuncia, null, $this->admin);

    $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id)));

    $reactivate = $dom->querySelector('[data-testid="account-reactivate"]');

    expect($reactivate?->getAttribute('data-confirm-title'))->toBe('¿Reactivar la cuenta de RURR800101AB1?')
        ->and($reactivate->tagName)->toBe('BUTTON')
        ->and($reactivate->getAttribute('role'))->toBe('menuitem')
        ->and($reactivate->getAttribute('x-confirm'))->toStartWith('La cuenta vuelve activa y sin puestos')
        ->and($dom->querySelector('[data-testid="account-edit"]'))->not->toBeNull()
        ->and($dom->querySelector('[data-testid="account-deactivate"]'))->toBeNull()
        ->and($dom->querySelector('[data-testid="account-reset"]'))->toBeNull()
        ->and(textOf($dom->querySelector('[data-testid="account-status"]')))->toBe('Dada de baja');

    $page = accountPage($this->rosa)->call('reactivate');

    expect($this->rosa->fresh()->is_active)->toBeTrue()
        ->and($this->rosa->fresh()->password)->toBeNull()
        ->and(lastToastOf($page))->title->toBe('Cuenta reactivada');
});

it('CF-06: la cuenta de un docente inactivo no se reactiva aquí: el menú dice que se reactiva desde Docentes', function () {
    RoleAssignment::factory()->create(['user_id' => $this->rosa->id, 'role' => Role::Docente, 'valid_from' => '2026-08-01']);
    $this->rosa->forceFill(['is_active' => false])->save();

    $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id)));
    $item = collect($dom->querySelectorAll('[role="menuitem"]'))->first(fn ($node): bool => str_starts_with(textOf($node), 'Reactivar'));

    expect($item->getAttribute('aria-disabled'))->toBe('true')
        ->and(textOf($item))->toContain(UserAccountRules::FROM_TEACHERS);

    $page = accountPage($this->rosa)->call('reactivate');

    expect($this->rosa->fresh()->is_active)->toBeFalse()
        ->and(lastToastOf($page))->type->toBe('error')->description->toBe(UserAccountRules::FROM_TEACHERS);
});

it('CF-S4: la cuenta de un alumno es de solo lectura, salvo los dos Restablecer', function () {
    $student = User::factory()->withRole(Role::Alumno)->create(['email' => 'l19110001@cdjuarez.tecnm.mx', 'email_verified_at' => null]);

    $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $student->id)));
    $items = collect($dom->querySelectorAll('[role="menuitem"]'))->mapWithKeys(fn ($node): array => [trim(explode(UserAccountRules::STUDENT, textOf($node))[0]) => $node->getAttribute('aria-disabled')]);

    expect(textOf($dom->querySelector('[data-testid="account-student"]')))->toBe(UserAccountRules::STUDENT)
        ->and($items->map(fn (?string $disabled): bool => $disabled === 'true')->all())->toBe([
            'Editar datos' => true,
            'Restablecer y enviar por correo' => false,
            'Restablecer sin correo' => false,
            'Dar de baja' => true,
        ]);

    $page = accountPage($student);
    $page->call('openProfile')->set('profileName', 'Otro')->call('saveProfile')->assertHasErrors(['profileName']);
    $page->call('sendPasswordReset');

    expect($student->fresh()->name)->not->toBe('Otro');
    Notification::assertSentTo($student, PasswordResetLink::class);
});

describe('otros puestos', function () {
    it('no ven el bloque ni hacen nada de la cuenta, aunque llamen los métodos sobre una ficha que abrió el admin', function (string $method) {
        $other = User::factory()->withRole(Role::Docente)->create();

        $this->actingAs($other)->get(route('core.people.show', $this->rosa->id))->assertForbidden();

        $page = accountPage($this->rosa)->set('deactivationReason', 'renuncia')->set('profileName', 'Colado');
        $this->actingAs($other);
        $page->call($method)->assertForbidden();

        expect($this->rosa->fresh()->is_active)->toBeTrue()
            ->and($this->rosa->fresh()->name)->toBe('Rosa Ruiz')
            ->and(activitySince()->count())->toBe(0);
        Notification::assertNothingSent();
    })->with(['openProfile', 'saveProfile', 'sendPasswordReset', 'resetPasswordToDefault', 'openDeactivate', 'deactivate', 'reactivate']);

    it('el admin con Coordinación activa no entra a la ficha', function () {
        $both = User::factory()->admin()->withRole(Role::Coordinador, ['campus_id' => $this->c2->id, 'career_id' => $this->isc->id])->create();

        actingAsRole($both, Role::Coordinador)->get(route('core.people.show', $this->rosa->id))->assertForbidden();
    });
});

describe('Restablecer sin correo (CF-10)', function () {
    it('CF-10: el menú ofrece «Restablecer sin correo» con su confirmación y la llamada pone la contraseña por defecto sin mandar nada', function () {
        $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id))->assertOk());
        $item = $dom->querySelector('[data-testid="account-reset-default"]');

        expect(textOf($item))->toBe('Restablecer sin correo')
            ->and($item->getAttribute('data-confirm-title'))->toBe('¿Restablecer la contraseña de RURR800101AB1 sin correo?')
            ->and($item->getAttribute('x-confirm'))->toContain('No se manda ningún correo');

        $page = accountPage($this->rosa)->call('resetPasswordToDefault');

        $rosa = $this->rosa->fresh();

        expect(lastToastOf($page))->type->toBe('success')->title->toBe('Contraseña restablecida')->description->toBe('Se puso la contraseña por defecto; deberá cambiarla al entrar.')
            ->and($rosa->must_change_password)->toBeTrue()
            ->and($rosa->password_origin->value)->toBe('default')
            ->and(activitySince()->sole()->event)->toBe('password-reset-to-default');
        Notification::assertNothingSent();
    });

    it('CF-10: sin correo institucional sigue disponible: «Restablecer y enviar por correo» sale deshabilitado y «sin correo» no', function () {
        $this->rosa->forceFill(['email' => null])->save();

        $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id)));

        expect($dom->querySelector('[data-testid="account-reset-default"]')->getAttribute('aria-disabled'))->not->toBe('true');
    });

    it('CF-08 y CF-10: sin cuenta de envío conectada, «Restablecer y enviar por correo» sale deshabilitado con «No hay cuenta de envío conectada» y «sin correo» sigue disponible', function () {
        config(['mail.default' => 'microsoft-graph']);

        $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id)));
        $mail = collect($dom->querySelectorAll('[role="menuitem"]'))->first(fn ($node): bool => str_starts_with(textOf($node), 'Restablecer y enviar por correo'));

        expect($mail->getAttribute('aria-disabled'))->toBe('true')
            ->and(textOf($mail))->toContain('No hay cuenta de envío conectada')
            ->and($dom->querySelector('[data-testid="account-reset-default"]')->getAttribute('aria-disabled'))->not->toBe('true');
    });

    it('CF-08: si el envío falla y no hay cuenta de envío, el aviso lo dice en vez de pedir reintentar', function () {
        config(['mail.default' => 'microsoft-graph']);
        Notification::shouldReceive('send')->andThrow(new RuntimeException('transporte'));
        Notification::makePartial();

        $page = accountPage($this->rosa)->call('sendPasswordReset');

        expect(lastToastOf($page))->type->toBe('error')->title->toBe('No se mandó el enlace')
            ->description->toBe('No hay cuenta de envío conectada. Usa «Restablecer sin correo».');
    });

    it('CF-10: un fallo pasajero del envío con cuenta conectada sigue pidiendo reintentar', function () {
        config(['mail.default' => 'microsoft-graph']);
        MailConnection::factory()->create();
        Notification::shouldReceive('send')->andThrow(new RuntimeException('transporte'));
        Notification::makePartial();

        $page = accountPage($this->rosa)->call('sendPasswordReset');

        expect(lastToastOf($page))->description->toBe('El correo no salió. Inténtalo otra vez en unos minutos.');
    });

    it('CF-10: no se ofrece ni se puede sobre la propia cuenta', function () {
        $dom = domOf($this->actingAs($this->admin)->get(route('core.people.show', $this->admin->id)));
        $item = $dom->querySelector('[data-testid="account-reset-default"]');

        expect($item->getAttribute('aria-disabled'))->toBe('true')
            ->and(textOf($item))->toContain(UserAccountRules::DEFAULT_RESET_SELF);

        $before = $this->admin->fresh()->password;
        $page = accountPage($this->admin)->call('resetPasswordToDefault');

        expect(lastToastOf($page))->type->toBe('error')->description->toBe(UserAccountRules::DEFAULT_RESET_SELF)
            ->and($this->admin->fresh()->password)->toBe($before);
    });

    it('CF-10: una cuenta sin contraseña también se restablece (supuesto por confirmar) y una dada de baja no', function () {
        $this->rosa->forceFill(['password' => null, 'password_origin' => null])->save();

        accountPage($this->rosa)->call('resetPasswordToDefault');

        expect($this->rosa->fresh()->password)->not->toBeNull();

        $this->rosa->forceFill(['is_active' => false, 'password' => 'Clave-propia-2026'])->save();
        $before = $this->rosa->fresh()->password;
        $page = accountPage($this->rosa)->call('resetPasswordToDefault');

        expect(lastToastOf($page))->type->toBe('error')->description->toBe(UserAccountRules::RESET_INACTIVE)
            ->and($this->rosa->fresh()->password)->toBe($before);
    });
});

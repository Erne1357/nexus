<?php

use App\Modules\Core\Actions\SendTemporaryCredentials;
use App\Modules\Core\Enums\MailStatus;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-30 «Turnos del día» (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): la pestaña de
| Administración › Orden de selección donde el admin opera el día. Ve los turnos del día en una línea de tiempo (pueden
| encimarse, decisión del usuario del 8 de diciembre de 2026), da más tiempo (SEL-28), cambia (SEL-25) o intercambia
| (SEL-29) un turno y manda credenciales temporales (CF-11). Es un componente propio que se autoriza por sí mismo
| (`manage` de la selección) en cada acción. Nombres ficticios.
*/

beforeEach(function () {
    // D2 (1.161): su botón solo manda ese correo; apagado se deshabilita.
    mailDispatchOn('core.temporary_credentials');
    CarbonImmutable::setTestNow(dayTabClock('09:05'));
    Notification::fake();
    // Un transporte que manda de verdad: con `log` o `array` las credenciales no salen (CF-11).
    config(['mail.default' => 'smtp']);
    $this->world = SelectionWorld::create(SelectionStatus::Running);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Esa hora del lunes 4 de enero de 2027 (u otro día), en la zona de la selección. */
function dayTabClock(string $time, string $date = '2027-01-04'): CarbonImmutable
{
    return CarbonImmutable::parse("{$date} {$time}", 'America/Ciudad_Juarez');
}

/**
 * Un docente de la cola con correo institucional (el mismo de su cuenta) y sin contraseña (nunca ha entrado).
 *
 * @param  array<string, mixed>  $entry
 */
function dayTabTeacher(SelectionWorld $world, CarbonImmutable $startsAt, int $position, string $name, array $entry = []): Teacher
{
    $teacher = $world->teacher(slotStartsAt: $startsAt, position: $position, name: $name, entry: $entry);
    $email = Str::slug($name, '.').'@cdjuarez.tecnm.mx';
    $teacher->forceFill(['institutional_email' => $email])->save();
    $teacher->user->forceFill(['password' => null, 'email' => $email])->save();

    return $teacher;
}

function dayTab(SelectionWorld $world, ?User $as = null): Testable
{
    return Livewire::actingAs($as ?? $world->admin)->test('staffing::components.selection-day', ['selectionId' => $world->selection->id]);
}

it('SEL-30: la pestaña muestra los turnos del día elegido en orden, con su hora, su duración, sus docentes y su estado, y cambia de día', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Dos Ficticio');
    dayTabTeacher($this->world, dayTabClock('09:00', '2027-01-05'), 3, 'Docente Mañana Ficticio');
    $this->world->group('G1')->update(['teacher_id' => $uno->id]);

    dayTab($this->world)
        ->assertSet('day', '2027-01-04')
        ->assertSeeHtml('wire:poll.10s')
        ->assertSeeInOrder(['09:00', '09:30', 'Docente Uno Ficticio', 'En su turno', '1 grupo', '5 h', '09:30', '10:00', 'Docente Dos Ficticio', 'Espera su turno'])
        ->assertSee('30 min')
        ->assertSee('Ahora')
        ->assertSee('Sin acceso')
        ->assertDontSee('Docente Mañana Ficticio')
        ->set('day', '2027-01-05')
        ->assertSee('Docente Mañana Ficticio')
        ->assertDontSee('Docente Uno Ficticio');
});

it('SEL-30: dos turnos encimados marcan a los dos docentes «En su turno» y el bloque lo dice en texto, sin tratarlo como error', function () {
    CarbonImmutable::setTestNow(dayTabClock('09:40'));
    dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Alargado Ficticio', ['slot_ends_at' => dayTabClock('09:50')]);
    dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Siguiente Ficticio');

    $html = dayTab($this->world)
        ->assertSee('50 min')
        ->assertSee('Se encima con el turno de Docente Siguiente Ficticio')
        ->assertSee('Se encima con el turno de Docente Alargado Ficticio')
        ->html();

    expect(substr_count($html, 'En su turno'))->toBe(2)
        ->and($html)->not->toContain('alert-error');
});

it('SEL-30: la línea de acceso dice si ya entró, cuándo se le mandaron credenciales o la invitación y si falta cambiar su contraseña', function () {
    $entered = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Entró Ficticio');
    $entered->user->forceFill(['password' => 'secreta-ficticia', 'password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, 'credentials_sent_at' => dayTabClock('08:00'), 'last_login_at' => dayTabClock('08:15')])->save();
    $invited = dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Invitado Ficticio');
    $invited->user->forceFill(['access_invited_at' => dayTabClock('10:00', '2027-01-03')])->save();

    dayTab($this->world)
        ->assertSee('Credenciales enviadas el 4 de enero a las 8:00')
        ->assertSee('Entró el 4 de enero a las 8:15')
        ->assertSee('Falta cambiar su contraseña')
        ->assertSee('Invitación enviada el 3 de enero a las 10:00');
});

it('SEL-28: «Dar más tiempo» alarga solo ese turno y el aviso dice a qué hora termina ahora; el siguiente no se mueve', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $dos = dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Dos Ficticio');
    $entry = $this->world->entryOf($uno);

    $tab = dayTab($this->world)
        ->assertSeeHtml('data-testid="day-extend-'.$entry->id.'"')
        ->call('openExtend', $entry->id)
        ->assertSet('showExtend', true)
        ->assertSee('Dar más tiempo')
        ->call('extend', 10)
        ->assertSet('showExtend', false);

    expect($this->world->entryOf($uno)->slot_ends_at->equalTo(dayTabClock('09:40')))->toBeTrue()
        ->and($this->world->entryOf($dos)->slot_starts_at->equalTo(dayTabClock('09:30')))->toBeTrue()
        ->and(lastToastOf($tab))->type->toBe('success')
        ->and(lastToastOf($tab)['description'])->toContain('09:40');

    $tab->call('openExtend', $entry->id)->set('minutes', '15')->call('extend');

    expect($this->world->entryOf($uno)->slot_ends_at->equalTo(dayTabClock('09:55')))->toBeTrue();
});

it('SEL-28: un rechazo de «Dar más tiempo» sale en el campo y no cambia nada', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');

    dayTab($this->world)
        ->call('openExtend', $this->world->entryOf($uno)->id)
        ->set('minutes', '500')
        ->call('extend')
        ->assertHasErrors('minutes')
        ->assertSee('Los minutos de más van de 1 a 120.')
        ->assertSet('showExtend', true);

    expect($this->world->entryOf($uno)->slot_ends_at->equalTo(dayTabClock('09:30')))->toBeTrue();
});

it('SEL-25: «Cambiar turno» a quien se le pasó el turno, con «Al final de hoy», lo pone al terminar el último turno del día', function () {
    CarbonImmutable::setTestNow(dayTabClock('09:40'));
    $missed = dayTabTeacher($this->world, dayTabClock('08:00'), 1, 'Docente Faltó Ficticio', ['status' => SelectionEntryStatus::PendingExtra]);
    dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Dos Ficticio');
    dayTabTeacher($this->world, dayTabClock('10:00'), 3, 'Docente Tres Ficticio');
    $entry = $this->world->entryOf($missed);

    dayTab($this->world)
        ->assertSee('Se le pasó el turno (ronda extra)')
        ->assertDontSeeHtml('data-testid="day-swap-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="day-extend-'.$entry->id.'"')
        ->call('openMove', $entry->id)
        ->assertSet('showMove', true)
        ->assertSee('Al final de hoy')
        ->call('endOfDay')
        ->assertSet('moveOn', '2027-01-04')
        ->assertSet('moveAt', '10:30')
        ->call('moveTurn')
        ->assertHasNoErrors()
        ->assertSet('showMove', false);

    expect($this->world->entryOf($missed))
        ->status->toBe(SelectionEntryStatus::Waiting)
        ->and($this->world->entryOf($missed)->slot_starts_at->equalTo(dayTabClock('10:30')))->toBeTrue();
});

it('SEL-25: si la hora elegida es antes del inicio de la selección, el cajón dice que la selección empezará a esa hora y deja guardar', function () {
    $this->world->selection->update(['status' => SelectionStatus::Published, 'starts_at' => dayTabClock('08:00', '2027-01-05')]);
    $uno = dayTabTeacher($this->world, dayTabClock('08:00', '2027-01-05'), 1, 'Docente Uno Ficticio');

    dayTab($this->world)
        ->set('day', '2027-01-05')
        ->call('openMove', $this->world->entryOf($uno)->id)
        ->assertDontSee('la selección empezará a esa hora')
        ->set('moveOn', '2027-01-04')
        ->set('moveAt', '11:00')
        ->assertSee('Es antes del inicio de la selección: la selección empezará a esa hora.')
        // Una hora que ya pasó no se acepta: el aviso no sale encima del rechazo.
        ->set('moveAt', '09:00')
        ->assertDontSee('la selección empezará a esa hora')
        ->set('moveAt', '11:00')
        ->call('moveTurn')
        ->assertHasNoErrors();

    expect($this->world->selection->fresh()->starts_at->equalTo(dayTabClock('11:00')))->toBeTrue();
});

it('SEL-30: en un día que ya pasó el atajo dice «Lo antes posible» y pone el minuto siguiente', function () {
    $falto = dayTabTeacher($this->world, dayTabClock('10:00', '2027-01-03'), 1, 'Docente Ayer Ficticio', ['status' => SelectionEntryStatus::PendingExtra]);

    dayTab($this->world)
        ->set('day', '2027-01-03')
        ->call('openMove', $this->world->entryOf($falto)->id)
        ->assertSee('Lo antes posible')
        ->assertDontSee('Al final de este día')
        ->call('endOfDay')
        ->assertSet('moveOn', '2027-01-04')
        ->assertSet('moveAt', '09:06');
});

it('SEL-25: si la hora elegida se encima con otro turno, el cajón lo avisa y deja guardar', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');
    dayTabTeacher($this->world, dayTabClock('11:00'), 2, 'Docente Dos Ficticio');
    $entry = $this->world->entryOf($uno);

    dayTab($this->world)
        ->call('openMove', $entry->id)
        ->assertDontSee('Se encimaría con el turno de')
        ->set('moveAt', '10:45')
        ->assertSee('Se encimaría con el turno de Docente Dos Ficticio')
        ->call('moveTurn')
        ->assertHasNoErrors();

    expect($this->world->entryOf($uno)->slot_starts_at->equalTo(dayTabClock('10:45')))->toBeTrue();
});

it('SEL-29: «Intercambiar con…» ofrece a los demás que se pueden mover, de cualquier día y sin quien ya empezó o terminó, e intercambia', function () {
    $now = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Ahora Ficticio');
    $dos = dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Dos Ficticio');
    $tomorrow = dayTabTeacher($this->world, dayTabClock('09:00', '2027-01-05'), 3, 'Docente Mañana Ficticio');
    $missed = dayTabTeacher($this->world, dayTabClock('08:00'), 4, 'Docente Faltó Ficticio', ['status' => SelectionEntryStatus::PendingExtra]);
    $done = dayTabTeacher($this->world, dayTabClock('10:00'), 5, 'Docente Terminó Ficticio', ['status' => SelectionEntryStatus::Done]);
    [$nowEntry, $dosEntry, $tomorrowEntry] = [$this->world->entryOf($now), $this->world->entryOf($dos), $this->world->entryOf($tomorrow)];

    dayTab($this->world)
        ->assertDontSeeHtml('data-testid="day-swap-'.$nowEntry->id.'"')
        ->call('openSwap', $dosEntry->id)
        ->assertSet('showSwap', true)
        ->assertSeeHtml('data-testid="swap-option-'.$tomorrowEntry->id.'"')
        ->assertDontSeeHtml('data-testid="swap-option-'.$nowEntry->id.'"')
        ->assertDontSeeHtml('data-testid="swap-option-'.$this->world->entryOf($missed)->id.'"')
        ->assertDontSeeHtml('data-testid="swap-option-'.$this->world->entryOf($done)->id.'"')
        ->assertDontSeeHtml('data-testid="swap-option-'.$dosEntry->id.'"')
        ->set('swapWith', $tomorrowEntry->id)
        ->call('swap')
        ->assertHasNoErrors()
        ->assertSet('showSwap', false);

    expect($this->world->entryOf($dos)->slot_starts_at->equalTo(dayTabClock('09:00', '2027-01-05')))->toBeTrue()
        ->and($this->world->entryOf($tomorrow)->slot_starts_at->equalTo(dayTabClock('09:30')))->toBeTrue();
});

it('SEL-29: sin elegir a otro docente, el intercambio lo pide en el campo y no cambia nada', function () {
    $dos = dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Dos Ficticio');

    dayTab($this->world)
        ->call('openSwap', $this->world->entryOf($dos)->id)
        ->call('swap')
        ->assertHasErrors('swapWith');

    expect($this->world->entryOf($dos)->slot_starts_at->equalTo(dayTabClock('09:30')))->toBeTrue();
});

it('CF-11: «Enviar credenciales» primero dice a qué correo van; al confirmar las manda y el aviso dice que el correo quedó en la cola', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');

    $tab = dayTab($this->world)
        ->call('askCredentials', $uno->id)
        ->assertSet('showCredentials', true)
        ->assertSee('Se enviará a docente.uno.ficticio@cdjuarez.tecnm.mx')
        ->assertDontSee('ya eligió su contraseña');

    Notification::assertNothingSent();

    $tab->call('sendCredentials')->assertSet('showCredentials', false);

    $password = null;
    Notification::assertSentOnDemand(TemporaryCredentials::class, function (TemporaryCredentials $mail, array $channels, AnonymousNotifiable $notifiable) use (&$password): bool {
        $password = Str::after(collect($mail->toMail($notifiable)->introLines)->first(fn (string $line): bool => str_starts_with($line, 'Tu contraseña temporal es: ')), ': ');

        return $notifiable->routes['mail'] === 'docente.uno.ficticio@cdjuarez.tecnm.mx';
    });

    expect($uno->user->fresh()->credentials_sent_at)->not->toBeNull()
        ->and(lastToastOf($tab))->type->toBe('success')
        ->and(lastToastOf($tab)['description'])->toContain('docente.uno.ficticio@cdjuarez.tecnm.mx')->toContain('cola')
        ->and($password)->not->toBeEmpty()
        ->and($tab->html())->not->toContain($password)
        ->and(json_encode($tab->snapshot))->not->toContain($password);

    $tab->assertSee('Credenciales enviadas el 4 de enero a las 9:05');
});

it('CF-11: si la cuenta ya tiene una contraseña que eligió el docente, el modal avisa que se reemplaza', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $uno->user->forceFill(['password' => 'propia-ficticia', 'password_origin' => PasswordOrigin::User, 'last_login_at' => dayTabClock('12:00', '2027-01-02')])->save();

    dayTab($this->world)
        ->call('askCredentials', $uno->id)
        ->assertSee('ya eligió su contraseña')
        ->call('sendCredentials');

    expect($uno->user->fresh()->password_origin)->toBe(PasswordOrigin::Temporary);
});

it('CF-11: sin correo institucional el botón sale deshabilitado con el motivo, y si se llama igual el motivo sale en el modal y no cambia nada', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $uno->forceFill(['institutional_email' => null])->save();

    $tab = dayTab($this->world)->assertSee('Falta su correo institucional.');

    expect($tab->html())->toMatch('/<button(?=[^>]*\\bdisabled\\b)[^>]*data-testid="day-credentials-'.$uno->id.'"/');

    $tab->call('askCredentials', $uno->id)
        ->call('sendCredentials')
        ->assertHasErrors('credentials')
        ->assertSee('No cambió nada.')
        ->assertSet('showCredentials', true);

    expect($uno->user->fresh()->credentials_sent_at)->toBeNull();
    Notification::assertNothingSent();
});

it('CF-11: si el correo no se puede encolar, la pantalla lo dice y nada cambia', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('send')->andThrow(new RuntimeException('cola caída'));
    app()->instance(Dispatcher::class, $dispatcher);

    dayTab($this->world)
        ->call('askCredentials', $uno->id)
        ->call('sendCredentials')
        ->assertHasErrors('credentials')
        ->assertSee('No cambió nada.');

    expect($uno->user->fresh())->password->toBeNull()->credentials_sent_at->toBeNull();
});

it('CF-11: si el correo se quedaría en claro (transporte `log` o `array`), los botones salen deshabilitados con el motivo, y si se llama igual nada cambia', function () {
    config(['mail.default' => 'array']);
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');

    $tab = dayTab($this->world)->assertSee(SendTemporaryCredentials::MAIL_NOT_REAL);

    expect($tab->html())->toMatch('/<button(?=[^>]*\\bdisabled\\b)[^>]*data-testid="day-credentials-'.$uno->id.'"/');

    $tab->call('askDayCredentials')
        ->assertDontSeeHtml('data-testid="day-credentials-all-confirm"')
        ->call('askCredentials', $uno->id)
        ->call('sendCredentials')
        ->assertHasErrors('credentials')
        ->assertSee(SendTemporaryCredentials::MAIL_NOT_REAL)
        ->assertSee('No cambió nada.');

    expect($uno->user->fresh())->password->toBeNull()->credentials_sent_at->toBeNull();
    Notification::assertNothingSent();
});

it('CF-11: «Enviar credenciales a los de este día» se las manda a los del día que nunca han entrado ni las recibieron, deja aparte a quien ya las recibió y dice cuántas y cuáles no, con su motivo', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $sinCorreo = dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Sin Correo Ficticio');
    $sinCorreo->forceFill(['institutional_email' => null])->save();
    $entro = dayTabTeacher($this->world, dayTabClock('10:00'), 3, 'Docente Entró Ficticio');
    $entro->user->forceFill(['password' => 'propia-ficticia', 'last_login_at' => dayTabClock('12:00', '2027-01-02')])->save();
    $manana = dayTabTeacher($this->world, dayTabClock('09:00', '2027-01-05'), 4, 'Docente Mañana Ficticio');
    $yaRecibio = dayTabTeacher($this->world, dayTabClock('10:30'), 5, 'Docente Ya Recibió Ficticio');
    $yaRecibio->user->forceFill(['password' => 'temporal-ficticia', 'password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, 'credentials_sent_at' => dayTabClock('18:00', '2027-01-03')])->save();

    $tab = dayTab($this->world)
        ->call('askDayCredentials')
        ->assertSet('showDayCredentials', true)
        ->assertSee('1 docente')
        ->assertSeeInOrder(['No se les puede enviar', 'Docente Sin Correo Ficticio', 'Falta su correo institucional.'])
        ->assertSee('docente.uno.ficticio@cdjuarez.tecnm.mx')
        ->assertDontSee('docente.entro.ficticio@cdjuarez.tecnm.mx')
        ->assertSee('No se les vuelven a enviar');

    expect($tab->html())->toMatch('/No se les vuelven a enviar.*Docente Ya Recibió Ficticio.*el 3 de enero a las 18:00/s');

    $tab->call('sendDayCredentials')
        ->assertSee('Se mandaron a la cola 1 de 1.')
        ->assertSee('Docente Sin Correo Ficticio')
        ->assertSee('Falta su correo institucional.');

    expect($uno->user->fresh()->credentials_sent_at)->not->toBeNull()
        ->and($sinCorreo->user->fresh()->credentials_sent_at)->toBeNull()
        ->and($entro->user->fresh()->credentials_sent_at)->toBeNull()
        ->and($manana->user->fresh()->credentials_sent_at)->toBeNull()
        ->and($yaRecibio->user->fresh()->credentials_sent_at->equalTo(dayTabClock('18:00', '2027-01-03')))->toBeTrue();
});

it('CF-11: si ya se le mandaron credenciales, el modal dice cuándo y que la contraseña de ese correo deja de servir', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $uno->user->forceFill(['password' => 'temporal-ficticia', 'password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, 'credentials_sent_at' => dayTabClock('18:00', '2027-01-03')])->save();

    dayTab($this->world)
        ->call('askCredentials', $uno->id)
        ->assertSee('Ya se le mandaron credenciales el 3 de enero a las 18:00')
        ->assertSee('la contraseña de ese correo deja de servir')
        ->assertDontSee('ya eligió su contraseña');
});

it('CF-11: si el último correo de credenciales no salió, la línea de acceso lo dice, el modal también y las del día lo vuelven a incluir', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $uno->user->forceFill(['password' => 'temporal-ficticia', 'password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, 'credentials_sent_at' => dayTabClock('08:00')])->save();
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'docente.uno.ficticio@cdjuarez.tecnm.mx', 'user_id' => $uno->user_id, 'status' => MailStatus::Failed, 'error' => 'Unsupported mail transport []', 'sent_at' => dayTabClock('08:03')]);

    $tab = dayTab($this->world)
        ->assertSee('El correo de credenciales no salió: vuelve a enviarlas')
        ->assertDontSee('Credenciales enviadas el')
        ->assertDontSee('Unsupported mail transport')
        ->assertSeeHtml('data-testid="day-credentials-'.$uno->id.'"')
        ->call('askCredentials', $uno->id)
        ->assertSee('El correo anterior de credenciales no salió')
        ->assertDontSee('Ya se le mandaron credenciales el')
        ->call('askDayCredentials')
        ->assertSee('1 docente');

    expect($tab->html())->not->toContain('No se les vuelven a enviar');

    // Ya entró con otra contraseña (la cambió o la restableció): el aviso se va.
    $uno->user->forceFill(['last_login_at' => dayTabClock('08:30'), 'password_origin' => PasswordOrigin::User, 'must_change_password' => false])->save();

    $tab->call('$refresh')
        ->assertDontSee('El correo de credenciales no salió')
        ->call('askCredentials', $uno->id)
        ->assertDontSee('Nadie tiene esa contraseña');
});

it('CF-11 y CE-03: credenciales en cola cuyo envío se apaga antes de salir dejan el correo fallido y Turnos del día avisa que hay que volver a enviarlas', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $uno->user->forceFill(['password' => 'temporal-ficticia', 'password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, 'credentials_sent_at' => now()->subMinute()])->save();
    mailDispatchOff('core.temporary_credentials');

    // Las notificaciones están simuladas en este archivo: se dispara el evento que el canal de correo preguntaría al salir de la cola.
    event(new NotificationSending(
        (new AnonymousNotifiable)->route('mail', 'docente.uno.ficticio@cdjuarez.tecnm.mx'),
        new TemporaryCredentials('XAXX010101000', 'Docente Uno', 'abcDEF234567'),
        'mail',
    ));

    expect(MailLog::query()->where('kind', 'TemporaryCredentials')->sole()->status)->toBe(MailStatus::Failed);

    dayTab($this->world)->assertSee('El correo de credenciales no salió: vuelve a enviarlas');
});

it('CF-11: si ya usa su cuenta con otro correo, el modal dice el motivo de Core y que no cambió nada', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $uno->user->forceFill(['email' => 'otro.correo@cdjuarez.tecnm.mx', 'email_verified_at' => now()])->save();

    dayTab($this->world)
        ->call('askCredentials', $uno->id)
        ->call('sendCredentials')
        ->assertHasErrors('credentials')
        ->assertSee(UserAccountRules::CREDENTIALS_OTHER_EMAIL)
        ->assertSee('No cambió nada.');

    expect($uno->user->fresh())->password->toBeNull()->credentials_sent_at->toBeNull();
    Notification::assertNothingSent();
});

it('CF-11: el modal de credenciales solo confirma para un docente de la pestaña: uno de elección previa (sin turno) no se encuentra', function () {
    $previa = $this->world->teacher(name: 'Docente Previa Ficticia', entry: ['prior_choice_at' => now(), 'status' => SelectionEntryStatus::Done, 'slot_starts_at' => null, 'slot_ends_at' => null, 'position' => 9]);

    dayTab($this->world)->call('askCredentials', $previa->id)->assertNotFound();

    expect($previa->user->fresh()->credentials_sent_at)->toBeNull();
});

it('SEL-30: dice por qué no aplica una acción de turno: a quien está en su turno, y a quien ya se le acabó el turno sin que corra el reloj', function () {
    CarbonImmutable::setTestNow(dayTabClock('09:40'));
    $ahora = dayTabTeacher($this->world, dayTabClock('09:30'), 1, 'Docente Ahora Ficticio');
    $vencido = dayTabTeacher($this->world, dayTabClock('09:00'), 2, 'Docente Vencido Ficticio');
    [$ahoraEntry, $vencidoEntry] = [$this->world->entryOf($ahora), $this->world->entryOf($vencido)];

    dayTab($this->world)
        ->assertSeeInOrder(['Docente Vencido Ficticio', 'Se acabó su turno', 'Su turno ya terminó: para darle otro, usa «Cambiar turno».'])
        ->assertSeeHtml('data-testid="day-move-'.$vencidoEntry->id.'"')
        ->assertDontSeeHtml('data-testid="day-extend-'.$vencidoEntry->id.'"')
        ->assertSeeInOrder(['Docente Ahora Ficticio', 'En su turno', 'Su turno ya empezó: ya no se intercambia.'])
        ->assertSeeHtml('data-testid="day-reasons-'.$ahoraEntry->id.'"')
        ->assertSeeHtml('data-testid="day-reasons-'.$vencidoEntry->id.'"');
});

it('SEL-29: un intercambio con quien ya se le pasó el turno, llamado directo, sale como error y no cambia nada', function () {
    $dos = dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Dos Ficticio');
    $falto = dayTabTeacher($this->world, dayTabClock('08:00'), 2, 'Docente Faltó Ficticio', ['status' => SelectionEntryStatus::PendingExtra]);

    dayTab($this->world)
        ->call('openSwap', $this->world->entryOf($dos)->id)
        ->set('swapWith', $this->world->entryOf($falto)->id)
        ->call('swap')
        ->assertHasErrors('swapWith')
        ->assertSee('Su turno ya empezó: ya no se intercambia.');

    expect($this->world->entryOf($dos)->slot_starts_at->equalTo(dayTabClock('10:00')))->toBeTrue()
        ->and($this->world->entryOf($falto)->slot_starts_at->equalTo(dayTabClock('08:00')))->toBeTrue();
});

it('SEL-25: «Al final de hoy» no propone una hora que ya pasó: si el último turno del día ya terminó, propone el minuto siguiente', function () {
    CarbonImmutable::setTestNow(dayTabClock('10:40:30'));
    $falto = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Faltó Ficticio', ['status' => SelectionEntryStatus::PendingExtra]);
    dayTabTeacher($this->world, dayTabClock('10:00'), 2, 'Docente Dos Ficticio', ['status' => SelectionEntryStatus::Done]);

    dayTab($this->world)
        ->call('openMove', $this->world->entryOf($falto)->id)
        ->call('endOfDay')
        ->assertSet('moveOn', '2027-01-04')
        ->assertSet('moveAt', '10:41');
});

it('SEL-30: el día elegido se queda aunque se mueva su último turno: dice que no tiene turnos', function () {
    $manana = dayTabTeacher($this->world, dayTabClock('09:00', '2027-01-05'), 1, 'Docente Mañana Ficticio');
    dayTabTeacher($this->world, dayTabClock('09:00'), 2, 'Docente Hoy Ficticio');

    dayTab($this->world)
        ->set('day', '2027-01-05')
        ->call('openMove', $this->world->entryOf($manana)->id)
        ->set('moveOn', '2027-01-04')
        ->set('moveAt', '12:00')
        ->call('moveTurn')
        ->assertHasNoErrors()
        ->call('$refresh')
        ->assertSet('day', '2027-01-05')
        ->assertSee('Sin turnos este día.')
        ->assertDontSee('Docente Hoy Ficticio');
});

it('SEL-30: cada botón de la fila lleva en su nombre accesible al docente, y el motivo de uno deshabilitado está ligado a él', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');
    $sinCorreo = dayTabTeacher($this->world, dayTabClock('10:30'), 2, 'Docente Sin Correo Ficticio');
    $sinCorreo->forceFill(['institutional_email' => null])->save();

    $html = dayTab($this->world)
        ->assertSeeHtml('aria-label="Dar más tiempo a Docente Uno Ficticio"')
        ->assertSeeHtml('aria-label="Cambiar turno de Docente Uno Ficticio"')
        ->assertSeeHtml('aria-label="Intercambiar el turno de Docente Uno Ficticio"')
        ->assertSeeHtml('aria-label="Enviar credenciales a Docente Uno Ficticio"')
        ->html();

    $entryId = $this->world->entryOf($sinCorreo)->id;

    expect($html)->toMatch('/<button(?=[^>]*aria-describedby="credentials-reason-'.$entryId.'")[^>]*data-testid="day-credentials-'.$sinCorreo->id.'"/')
        ->toContain('id="credentials-reason-'.$entryId.'"');
});

it('SEL-30: en borrador la pestaña muestra los turnos propuestos de solo lectura: sin acciones de turno, sin «Ahora» ni «En su turno», con credenciales', function () {
    $this->world->selection->update(['status' => SelectionStatus::Draft]);
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Dos Ficticio');
    $entry = $this->world->entryOf($uno);

    Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
        ->assertSeeHtml('data-testid="tab-day"')
        ->call('setTab', 'dia')
        ->assertSeeLivewire('staffing::components.selection-day');

    dayTab($this->world)
        ->assertSee('Es un borrador: estos son los turnos que propone.')
        ->assertSeeInOrder(['09:00', '09:30', 'Docente Uno Ficticio', 'Turno propuesto', '09:30', '10:00', 'Docente Dos Ficticio', 'Turno propuesto'])
        ->assertDontSee('Ahora')
        ->assertDontSee('En su turno')
        ->assertDontSeeHtml('data-testid="day-extend-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="day-move-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="day-swap-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="day-reasons-'.$entry->id.'"')
        ->assertSeeHtml('data-testid="day-credentials-'.$uno->id.'"')
        ->assertSeeHtml('data-testid="day-credentials-all"');
});

it('SEL-30: en borrador, «Dar más tiempo», «Cambiar turno» e «Intercambiar con…» llamados directo se niegan con su motivo y no cambian nada', function () {
    $this->world->selection->update(['status' => SelectionStatus::Draft]);
    $uno = dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');
    $dos = dayTabTeacher($this->world, dayTabClock('10:30'), 2, 'Docente Dos Ficticio');
    [$unoEntry, $dosEntry] = [$this->world->entryOf($uno), $this->world->entryOf($dos)];

    dayTab($this->world)
        ->call('openExtend', $unoEntry->id)
        ->call('extend', 10)
        ->assertHasErrors('minutes')
        ->assertSee('La selección está en borrador')
        ->call('openMove', $unoEntry->id)
        ->set('moveAt', '12:00')
        ->call('moveTurn')
        ->assertHasErrors('moveOn')
        ->call('openSwap', $unoEntry->id)
        ->set('swapWith', $dosEntry->id)
        ->call('swap')
        ->assertHasErrors('swapWith');

    expect($this->world->entryOf($uno))
        ->slot_starts_at->equalTo(dayTabClock('10:00'))->toBeTrue()
        ->slot_ends_at->equalTo(dayTabClock('10:30'))->toBeTrue()
        ->and($this->world->entryOf($dos)->slot_starts_at->equalTo(dayTabClock('10:30')))->toBeTrue();
    Notification::assertNothingSent();
});

it('CF-11: en borrador las credenciales sí se mandan, una por una y a los del día', function () {
    $this->world->selection->update(['status' => SelectionStatus::Draft]);
    $uno = dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');
    $dos = dayTabTeacher($this->world, dayTabClock('10:30'), 2, 'Docente Dos Ficticio');

    dayTab($this->world)
        ->call('askCredentials', $uno->id)
        ->call('sendCredentials')
        ->assertHasNoErrors()
        ->call('askDayCredentials')
        ->assertSee('1 docente')
        ->call('sendDayCredentials')
        ->assertSee('Se mandaron a la cola 1 de 1.');

    expect($uno->user->fresh()->credentials_sent_at)->not->toBeNull()
        ->and($dos->user->fresh()->credentials_sent_at)->not->toBeNull();
});

it('SEL-30: una selección sin ningún turno (todos traen elección previa: al publicarse queda terminada) dice solo que no tiene turnos', function () {
    $this->world->selection->update(['status' => SelectionStatus::Finished, 'starts_at' => null]);
    $this->world->teacher(name: 'Docente Previa Ficticia', entry: ['prior_choice_at' => now(), 'status' => SelectionEntryStatus::Done, 'slot_starts_at' => null, 'slot_ends_at' => null]);

    dayTab($this->world)
        ->assertSee('Esta selección no tiene turnos.')
        ->assertDontSee('Todavía no hay horario de turnos')
        ->assertDontSee('Sin turnos este día.');
});

it('SEL-30: los ids de la fila salen del renglón: dos renglones sin docente de un borrador no repiten id', function () {
    $this->world->selection->update(['status' => SelectionStatus::Draft]);
    $first = SelectionEntry::factory()->for($this->world->selection)->create(['teacher_id' => null, 'csv_name' => 'Renglón Uno Ficticio', 'position' => 1, 'slot_index' => 0, 'slot_starts_at' => dayTabClock('10:00'), 'slot_ends_at' => dayTabClock('10:30')]);
    $second = SelectionEntry::factory()->for($this->world->selection)->create(['teacher_id' => null, 'csv_name' => 'Renglón Dos Ficticio', 'position' => 2, 'slot_index' => 1, 'slot_starts_at' => dayTabClock('10:30'), 'slot_ends_at' => dayTabClock('11:00')]);

    $html = dayTab($this->world)->assertSee('Renglón Uno Ficticio')->html();

    expect($html)->toContain('id="credentials-reason-'.$first->id.'"')
        ->toContain('id="credentials-reason-'.$second->id.'"')
        ->not->toContain('id="credentials-reason-"')
        ->not->toContain('data-testid="day-access-"');
});

it('SEL-30: un borrador sin horario de turnos lo dice en lugar de una línea de tiempo vacía', function () {
    $this->world->selection->update(['status' => SelectionStatus::Draft, 'starts_at' => null]);
    $this->world->teacher(name: 'Docente Sin Turno Ficticio', entry: ['slot_starts_at' => null, 'slot_ends_at' => null]);

    dayTab($this->world)
        ->assertSee('Todavía no hay horario de turnos')
        ->assertDontSee('Docente Sin Turno Ficticio')
        ->assertDontSee('Sin turnos este día.');
});

it('SEL-30: el refresco de cada 10 s no cierra un cajón abierto ni pierde lo escrito', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');
    $entry = $this->world->entryOf($uno);

    dayTab($this->world)
        ->call('openMove', $entry->id)
        ->set('moveAt', '12:15')
        ->call('$refresh')
        ->assertSet('showMove', true)
        ->assertSet('moveAt', '12:15')
        ->assertSee('Cambiar turno')
        ->call('openExtend', $entry->id)
        ->set('minutes', '25')
        ->call('$refresh')
        ->assertSet('showExtend', true)
        ->assertSet('minutes', '25');
});

it('SEL-33: «Lo carga el jefe» pide confirmar con el nombre y lo que pasa; al confirmar el docente pierde su turno, sale de la pestaña y el aviso lo dice', function () {
    dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $dos = dayTabTeacher($this->world, dayTabClock('10:00'), 2, 'Docente Cargado Ficticio');
    $entry = $this->world->entryOf($dos);

    $tab = dayTab($this->world)
        ->assertSeeHtml('data-testid="day-head-'.$entry->id.'"')
        ->call('askLoadedByHead', $entry->id)
        ->assertSet('showLoadedByHead', true)
        ->assertSee('pierde su turno')
        ->assertSee('Enviar invitación');

    expect($this->world->entryOf($dos)->hasTurn())->toBeTrue();

    $tab->call('markLoadedByHead')
        ->assertSet('showLoadedByHead', false)
        ->assertDontSeeHtml('data-testid="day-row-'.$entry->id.'"');

    expect($this->world->entryOf($dos)->isLoadedByHead())->toBeTrue()
        ->and($this->world->entryOf($dos)->slot_starts_at)->toBeNull()
        ->and(lastToastOf($tab))->type->toBe('success')
        ->and(lastToastOf($tab)['description'])->toContain('Docente Cargado Ficticio');
    Notification::assertNothingSent();
});

it('SEL-33: «Lo carga el jefe» sale solo en quien todavía no cierra su carga, y un rechazo de la Action sale en el modal sin cambiar nada', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio', ['status' => SelectionEntryStatus::Done, 'closed_at' => now()]);
    $done = $this->world->entryOf($uno);

    $tab = dayTab($this->world)
        ->assertDontSeeHtml('data-testid="day-head-'.$done->id.'"')
        ->call('askLoadedByHead', $done->id)
        ->call('markLoadedByHead')
        ->assertSet('showLoadedByHead', true)
        ->assertSeeHtml('data-testid="head-error"')
        ->assertSee('Ya terminó su carga');

    expect($this->world->entryOf($uno)->isLoadedByHead())->toBeFalse()
        ->and(lastToastOf($tab))->toBeNull();
});

it('SEL-30: con la selección terminada o en ronda extra es de solo lectura: sin acciones de turno, pero con «Enviar credenciales»', function (SelectionStatus $status) {
    $this->world->selection->update(['status' => $status]);
    $uno = dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');
    $entry = $this->world->entryOf($uno);

    dayTab($this->world)
        ->assertSee('Docente Uno Ficticio')
        ->assertSee('los turnos ya no se mueven')
        ->assertDontSeeHtml('data-testid="day-extend-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="day-move-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="day-swap-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="day-head-'.$entry->id.'"')
        ->assertSeeHtml('data-testid="day-credentials-'.$uno->id.'"')
        ->assertSeeHtml('data-testid="day-credentials-all"');
})->with([
    'terminada' => SelectionStatus::Finished,
    'ronda extra' => SelectionStatus::ExtraRound,
]);

it('SEL-30: un jefe de departamento o un docente no abren la pestaña', function (Closure $who) {
    dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');

    dayTab($this->world, $who($this->world))->assertForbidden();
})->with([
    'jefe de departamento' => [fn (SelectionWorld $world) => User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create()],
    'docente' => [fn (SelectionWorld $world) => User::factory()->withRole(Role::Docente)->create()],
]);

it('SEL-30: si quien llama ya no administra la selección, cada acción da 403 y no cambia nada', function (string $method, Closure $arguments) {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $dos = dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Dos Ficticio');
    $tab = dayTab($this->world)->call('openSwap', $this->world->entryOf($dos)->id);
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();

    $this->actingAs($jefe);
    $tab->call($method, ...$arguments($this->world, $uno, $dos))->assertForbidden();

    expect($this->world->entryOf($dos)->slot_starts_at->equalTo(dayTabClock('09:30')))->toBeTrue()
        ->and($this->world->entryOf($dos)->slot_ends_at->equalTo(dayTabClock('10:00')))->toBeTrue()
        ->and($this->world->entryOf($dos)->isLoadedByHead())->toBeFalse()
        ->and($uno->user->fresh()->credentials_sent_at)->toBeNull();
    Notification::assertNothingSent();
})->with([
    'openExtend' => ['openExtend', fn ($world, $uno, $dos) => [$world->entryOf($dos)->id]],
    'extend' => ['extend', fn () => [10]],
    'openMove' => ['openMove', fn ($world, $uno, $dos) => [$world->entryOf($dos)->id]],
    'endOfDay' => ['endOfDay', fn () => []],
    'moveTurn' => ['moveTurn', fn () => []],
    'openSwap' => ['openSwap', fn ($world, $uno, $dos) => [$world->entryOf($dos)->id]],
    'swap' => ['swap', fn () => []],
    'askLoadedByHead' => ['askLoadedByHead', fn ($world, $uno, $dos) => [$world->entryOf($dos)->id]],
    'markLoadedByHead' => ['markLoadedByHead', fn () => []],
    'askCredentials' => ['askCredentials', fn ($world, $uno) => [$uno->id]],
    'sendCredentials' => ['sendCredentials', fn () => []],
    'askDayCredentials' => ['askDayCredentials', fn () => []],
    'sendDayCredentials' => ['sendDayCredentials', fn () => []],
]);

it('SEL-30: un renglón o un docente de otra selección no se encuentra', function (string $method) {
    $other = SelectionWorld::create(SelectionStatus::Running);
    $foreign = $other->teacher(slotStartsAt: dayTabClock('10:00'), name: 'Docente Ajeno Ficticio');
    $id = $method === 'askCredentials' ? $foreign->id : $other->entryOf($foreign)->id;

    dayTab($this->world)->call($method, $id)->assertNotFound();
})->with(['openExtend', 'openMove', 'openSwap', 'askLoadedByHead', 'askCredentials']);

it('SEL-30: el admin ve la pestaña «Turnos del día» con la selección publicada, no con una cancelada', function () {
    $this->world->selection->update(['status' => SelectionStatus::Published, 'starts_at' => dayTabClock('10:00')]);
    dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');

    Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
        ->assertSee('Turnos del día')
        ->call('setTab', 'dia')
        ->assertSet('tab', 'dia')
        ->assertSeeLivewire('staffing::components.selection-day');

    $this->world->selection->update(['status' => SelectionStatus::Cancelled]);

    Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
        ->assertDontSee('Turnos del día')
        ->call('setTab', 'dia')
        ->assertDontSeeLivewire('staffing::components.selection-day');
});

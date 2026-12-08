<?php

use App\Modules\Core\Actions\SendTemporaryCredentials;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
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

it('CF-11: «Enviar credenciales a los de este día» se las manda a los del día que nunca han entrado y dice cuántas y cuáles no, con su motivo', function () {
    $uno = dayTabTeacher($this->world, dayTabClock('09:00'), 1, 'Docente Uno Ficticio');
    $sinCorreo = dayTabTeacher($this->world, dayTabClock('09:30'), 2, 'Docente Sin Correo Ficticio');
    $sinCorreo->forceFill(['institutional_email' => null])->save();
    $entro = dayTabTeacher($this->world, dayTabClock('10:00'), 3, 'Docente Entró Ficticio');
    $entro->user->forceFill(['password' => 'propia-ficticia', 'last_login_at' => dayTabClock('12:00', '2027-01-02')])->save();
    $manana = dayTabTeacher($this->world, dayTabClock('09:00', '2027-01-05'), 4, 'Docente Mañana Ficticio');

    $tab = dayTab($this->world)
        ->call('askDayCredentials')
        ->assertSet('showDayCredentials', true)
        ->assertSee('2 docentes')
        ->assertSee('docente.uno.ficticio@cdjuarez.tecnm.mx')
        ->assertDontSee('docente.entro.ficticio@cdjuarez.tecnm.mx')
        ->call('sendDayCredentials')
        ->assertSee('Se mandaron a la cola 1 de 2.')
        ->assertSee('Docente Sin Correo Ficticio')
        ->assertSee('Falta su correo institucional.');

    expect($uno->user->fresh()->credentials_sent_at)->not->toBeNull()
        ->and($sinCorreo->user->fresh()->credentials_sent_at)->toBeNull()
        ->and($entro->user->fresh()->credentials_sent_at)->toBeNull()
        ->and($manana->user->fresh()->credentials_sent_at)->toBeNull();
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
})->with(['openExtend', 'openMove', 'openSwap', 'askCredentials']);

it('SEL-30: el admin ve la pestaña «Turnos del día» con la selección publicada, no en borrador', function () {
    $this->world->selection->update(['status' => SelectionStatus::Published, 'starts_at' => dayTabClock('10:00')]);
    dayTabTeacher($this->world, dayTabClock('10:00'), 1, 'Docente Uno Ficticio');

    Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
        ->assertSee('Turnos del día')
        ->call('setTab', 'dia')
        ->assertSet('tab', 'dia')
        ->assertSeeLivewire('staffing::components.selection-day');

    $this->world->selection->update(['status' => SelectionStatus::Draft]);

    Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
        ->assertDontSee('Turnos del día')
        ->call('setTab', 'dia')
        ->assertDontSeeLivewire('staffing::components.selection-day');
});

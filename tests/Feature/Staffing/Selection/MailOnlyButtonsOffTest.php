<?php

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\SendTeacherCredentials;
use App\Modules\Staffing\Enums\SelectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| D2 (1.161): en la orden de selección, «Enviar/Reenviar invitación» del monitor, «Enviar credenciales» y «… a los de este
| día» solo mandan un correo; con su envío apagado salen deshabilitados con el aviso y no cambian nada. Nombres ficticios.
*/

beforeEach(function () {
    Notification::fake();
    config(['mail.default' => 'smtp', 'nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx']);
    $this->world = SelectionWorld::create(SelectionStatus::Running);
    $this->ana = $this->world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1, name: 'Ana Apagada Ficticia');
    $this->ana->forceFill(['institutional_email' => 'ana.apagada@cdjuarez.tecnm.mx'])->save();
    $this->ana->user->forceFill(['password' => null, 'email' => 'ana.apagada@cdjuarez.tecnm.mx', 'access_invited_at' => null])->save();
    $this->activityBase = (int) Activity::max('id');
});

it('el monitor deshabilita «Enviar invitación» con su envío apagado y la llamada directa no invita', function () {
    $page = Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id]);
    $dom = domOf($page);
    $button = $dom->querySelector('[data-testid="monitor-resend-'.$this->ana->id.'"]');

    expect($button->hasAttribute('disabled'))->toBeTrue()
        ->and($button->hasAttribute('wire:click'))->toBeFalse()
        ->and(textOf($dom->querySelector('[data-testid="monitor-resend-off-'.$this->ana->id.'"]')))->toStartWith('Envío apagado en Correos y colas');

    $page->call('resendInvitation', $this->ana->id);

    expect(lastToastOf($page))->type->toBe('error')->description->toBe('El envío «Invitación de acceso a mano» está apagado en Correos y colas.')
        ->and($this->ana->user->fresh()->access_invited_at)->toBeNull()
        ->and(Activity::query()->where('id', '>', $this->activityBase)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('con su envío encendido el botón del monitor sigue siendo una acción', function () {
    mailDispatchOn('core.access_invitation');

    $dom = domOf(Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id]));

    expect($dom->querySelector('[data-testid="monitor-resend-'.$this->ana->id.'"]')->hasAttribute('wire:click'))->toBeTrue();
});

it('Turnos del día deshabilita «Enviar credenciales» con su envío apagado y no cambia la contraseña', function () {
    $this->ana->user->forceFill(['password' => 'Clave-propia-2026'])->save();
    $hash = $this->ana->user->fresh()->password;
    $day = Livewire::actingAs($this->world->admin)->test('staffing::components.selection-day', ['selectionId' => $this->world->selection->id]);
    $dom = domOf($day);

    expect($dom->querySelector('[data-testid="day-credentials-'.$this->ana->id.'"]')->hasAttribute('disabled'))->toBeTrue()
        ->and($dom->querySelector('[data-testid="day-credentials-all"]')->hasAttribute('disabled'))->toBeTrue()
        ->and(textOf($dom->querySelector('[data-testid="day-credentials-all"]')))->toBe('Enviar credenciales a los de este día')
        ->and(textOf($dom->querySelector('[data-testid="day-credentials-off"]')))->toStartWith('Envío apagado en Correos y colas');

    $day->call('askCredentials', $this->ana->id)->assertSet('showCredentials', false)
        ->call('askDayCredentials')->assertSet('showDayCredentials', false)
        ->call('sendDayCredentials');

    expect(fn () => app(SendTeacherCredentials::class)->byAdmin($this->ana, $this->world->admin))->toThrow(ValidationException::class);
    expect($this->ana->user->fresh()->password)->toBe($hash)
        ->and($this->ana->user->fresh()->credentials_sent_at)->toBeNull()
        ->and(Activity::query()->where('id', '>', $this->activityBase)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('las acciones de la selección las ve solo quien administra: otro usuario no abre ni el monitor ni el día', function () {
    $other = User::factory()->create();

    Livewire::actingAs($other)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])->assertForbidden();
});

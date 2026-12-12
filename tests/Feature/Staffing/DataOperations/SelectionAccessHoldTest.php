<?php

use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\DataOperations\SelectionAccessHold;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Notifications\SelectionAccessHeld;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\SentMessage;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-32 (decisión del usuario del 9 de diciembre de 2026): `staffing.selection_access_hold` quita el acceso a los
| docentes de la cola con turno en los días dados y les manda la corrección «tu acceso llega 15 minutos antes de tu
| turno» por la campana y, con su envío `staffing.selection_access_held` encendido (CE-03), por correo. No toca a los de
| otros días y no repite el correo. Nombres y correos ficticios.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx']);
    $this->world = SelectionWorld::create(SelectionStatus::Published);
    $at = fn (string $day, string $time): CarbonImmutable => CarbonImmutable::parse("{$day} {$time}", 'America/Ciudad_Juarez');
    $this->thursday = $this->world->teacher(slotStartsAt: $at('2030-01-10', '09:00'), position: 2, name: 'Docente Jueves');
    $this->wednesday = $this->world->teacher(slotStartsAt: $at('2030-01-09', '10:30'), position: 1, name: 'Docente Miércoles');
    $this->friday = $this->world->teacher(slotStartsAt: $at('2030-01-11', '08:00'), position: 3, name: 'Docente Viernes');
    Teacher::query()->whereKey($this->thursday->id)->update(['institutional_email' => 'jueves@cdjuarez.tecnm.mx']);
    $this->friday->user->forceFill(['password' => null, 'access_invited_at' => now()])->save();
    Teacher::query()->whereKey($this->friday->id)->update(['institutional_email' => null, 'email' => null]);
});

function accessHoldApply(): OperationOutcome
{
    $world = test()->world;

    return app(SelectionAccessHold::class)
        ->prepare(['periodo' => $world->term->code, 'modalidad' => $world->selection->modality->code, 'departamento' => $world->department->code, 'dias' => ['2030-01-10', '2030-01-11'], 'minutos_antes' => '15'])
        ->apply($world->admin);
}

function accessHoldMailsTo(string $address): int
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->filter(fn (SentMessage $message): bool => $message->getOriginalMessage()->getTo()[0]->getAddress() === $address)
        ->count();
}

it('SEL-32 y CE-03: con su envío encendido, quita el acceso a los de jueves y viernes y le manda la corrección por correo a quien tiene correo', function () {
    mailDispatchOn('staffing.selection_access_held');

    $outcome = accessHoldApply();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toContain('2 docentes; acceso quitado a 2 (1 ya habían entrado); corrección por correo a 1, sin correo 1')
        ->and($this->thursday->user->fresh()->password)->toBeNull()
        ->and($this->friday->user->fresh()->access_invited_at)->toBeNull()
        ->and($this->wednesday->user->fresh()->password)->not->toBeNull()
        ->and(Activity::query()->where('event', 'selection_access_held')->count())->toBe(2)
        ->and(accessHoldMailsTo('jueves@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(DatabaseNotification::query()->where('notifiable_id', $this->thursday->user_id)->where('type', SelectionAccessHeld::class)->count())->toBe(1)
        ->and(DatabaseNotification::query()->where('notifiable_id', $this->wednesday->user_id)->where('type', SelectionAccessHeld::class)->count())->toBe(0);
});

it('SEL-32 y CE-03: con su envío apagado, quita el acceso igual y la corrección llega solo a la campana', function () {
    $outcome = accessHoldApply();

    expect($outcome->changed)->toBeTrue()
        ->and($this->thursday->user->fresh()->password)->toBeNull()
        ->and($this->friday->user->fresh()->access_invited_at)->toBeNull()
        ->and(accessHoldMailsTo('jueves@cdjuarez.tecnm.mx'))->toBe(0)
        ->and(DatabaseNotification::query()->where('notifiable_id', $this->thursday->user_id)->where('type', SelectionAccessHeld::class)->count())->toBe(1);
});

it('SEL-32: la corrección dice desde qué hora tendrá acceso, 15 minutos antes de su turno', function () {
    $notice = new SelectionAccessHeld($this->world->term->id, $this->world->selection->modality_id, 'Sistemas', CarbonImmutable::parse('2030-01-10 09:00', 'America/Ciudad_Juarez'), 15);

    expect(implode(' ', $notice->toMail($this->thursday->user)->introLines))->toContain('podrás entrar desde las 8:45')
        ->and($notice->mailDispatch())->toBe('staffing.selection_access_held');
});

it('SEL-32: correrla otra vez no repite el correo ni cambia nada', function () {
    accessHoldApply();
    Notification::fake();

    $outcome = accessHoldApply();

    expect($outcome->changed)->toBeFalse();
    Notification::assertNothingSent();
});

it('SEL-32 y D2: con su envío apagado, el reporte dice que la corrección llegó solo por la campana', function () {
    $outcome = accessHoldApply();

    expect($outcome->line)->toContain('corrección solo por la campana a 1: el correo no salió porque el envío «Corrección del acceso a la selección» está apagado en Correos y colas')
        ->and($outcome->line)->not->toContain('corrección por correo a');
});

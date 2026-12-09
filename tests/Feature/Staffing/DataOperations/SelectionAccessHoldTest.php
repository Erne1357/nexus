<?php

use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Rules\AutomaticMail;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\DataOperations\SelectionAccessHold;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Notifications\SelectionAccessHeld;
use App\Modules\Staffing\Rules\SelectionMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-32 (decisión del usuario del 9 de diciembre de 2026): `staffing.selection_access_hold` quita el acceso a los
| docentes de la cola con turno en los días dados y les manda la corrección «tu acceso llega 15 minutos antes de tu
| turno», aunque los correos automáticos estén apagados (CE-03, SEL-24), porque la manda el admin a propósito. No toca a
| los de otros días y no repite el correo. Nombres y correos ficticios.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx']);
    foreach ([AutomaticMail::SETTING, SelectionMail::SETTING] as $key) {
        Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => $key], ['value' => false]);
    }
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

it('SEL-32: quita el acceso a los de jueves y viernes y le manda la corrección por correo a quien tiene correo, aunque los correos automáticos estén apagados', function () {
    Notification::fake();

    $outcome = accessHoldApply();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toContain('2 docentes; acceso quitado a 2 (1 ya habían entrado); corrección por correo a 1, sin correo 1')
        ->and($this->thursday->user->fresh()->password)->toBeNull()
        ->and($this->friday->user->fresh()->access_invited_at)->toBeNull()
        ->and($this->wednesday->user->fresh()->password)->not->toBeNull()
        ->and(Activity::query()->where('event', 'selection_access_held')->count())->toBe(2);

    Notification::assertSentTo($this->thursday->user, SelectionAccessHeld::class, fn (SelectionAccessHeld $notice, array $channels): bool => in_array('mail', $channels, true));
    Notification::assertNotSentTo($this->wednesday->user, SelectionAccessHeld::class);
});

it('SEL-32: la corrección dice desde qué hora tendrá acceso, 15 minutos antes de su turno', function () {
    $notice = new SelectionAccessHeld($this->world->term->id, $this->world->selection->modality_id, 'Sistemas', CarbonImmutable::parse('2030-01-10 09:00', 'America/Ciudad_Juarez'), 15);

    expect(implode(' ', $notice->toMail($this->thursday->user)->introLines))->toContain('podrás entrar desde las 8:45')
        ->and($notice->sentByHand())->toBeTrue();
});

it('SEL-32: correrla otra vez no repite el correo ni cambia nada', function () {
    accessHoldApply();
    Notification::fake();

    $outcome = accessHoldApply();

    expect($outcome->changed)->toBeFalse();
    Notification::assertNothingSent();
});

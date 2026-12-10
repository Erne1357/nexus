<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\FinishMyLoad;
use App\Modules\Staffing\Actions\Selection\MarkSelectionEntryLoadedByHead;
use App\Modules\Staffing\Actions\Selection\RecomputeSelectionOrder;
use App\Modules\Staffing\Actions\Selection\ResetSelectionToDraft;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-33 (decisión del usuario del 10 de diciembre de 2026): con la selección publicada o en curso, y antes de la ronda
| extra, el administrador pasa a «Lo carga el jefe» (SEL-27) a un docente que todavía no cierra su carga, porque la
| jefatura ya eligió por él: pierde su lugar y su turno y ya no elige. Nombres ficticios.
*/

afterEach(fn () => CarbonImmutable::setTestNow());

/** El lunes 4 de enero de 2027 a esa hora, para el reloj congelado. */
function headLoadClock(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-01-04 {$time}", 'America/Ciudad_Juarez');
}

it('SEL-33: el docente queda como «Lo carga el jefe», sin lugar ni turno ni avisos; los demás recorren su lugar, el fin de la primera ronda se recalcula y queda en bitácora', function () {
    Notification::fake();
    CarbonImmutable::setTestNow(headLoadClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['first_round_ends_at' => headLoadClock('10:30')]);
    $first = $world->teacher(slotStartsAt: headLoadClock('09:00'), position: 1, name: 'Docente Uno Ficticio');
    $middle = $world->teacher(slotStartsAt: headLoadClock('09:30'), position: 2, name: 'Docente Dos Ficticio');
    $last = $world->teacher(slotStartsAt: headLoadClock('10:00'), position: 3, name: 'Docente Cargado Ficticio', entry: ['notified_soon_at' => now()]);
    $before = $world->entryOf($last);

    app(MarkSelectionEntryLoadedByHead::class)->handle($before, $world->admin);

    $entry = $before->fresh();
    expect($entry->isLoadedByHead())->toBeTrue()
        ->and($entry->hasTurn())->toBeFalse()
        ->and($entry->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($entry->position)->toBe(0)
        ->and($entry->slot_starts_at)->toBeNull()
        ->and($entry->slot_ends_at)->toBeNull()
        ->and($entry->notified_soon_at)->toBeNull()
        ->and($world->entryOf($first)->position)->toBe(1)
        ->and($world->entryOf($middle)->position)->toBe(2)
        ->and($world->selection->fresh()->first_round_ends_at->equalTo(headLoadClock('10:00')))->toBeTrue();

    $log = Activity::query()->where('event', 'selection_entry_loaded_by_head')->sole();
    expect($log->causer_id)->toBe($world->admin->id)
        ->and($log->subject_id)->toBe($world->selection->id)
        ->and($log->properties['teacher_id'])->toBe($last->id)
        ->and($log->properties['from'])->toBe(['position' => 3, 'starts_at' => headLoadClock('10:00')->toIso8601String(), 'ends_at' => headLoadClock('10:30')->toIso8601String()]);

    Notification::assertNothingSent();
});

it('SEL-33: quien iba antes en el orden deja su lugar a los que seguían', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $first = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1, name: 'Docente Cargado Ficticio');
    $second = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHours(2), position: 2, name: 'Docente Dos Ficticio');
    $third = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHours(3), position: 3, name: 'Docente Tres Ficticio');

    app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($first), $world->admin);

    expect($world->entryOf($second)->position)->toBe(1)
        ->and($world->entryOf($third)->position)->toBe(2);
});

it('SEL-33: en lo que era su turno ya no termina su carga, y el reloj no lo manda a la ronda extra', function () {
    CarbonImmutable::setTestNow(headLoadClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $loaded = $world->teacher(slotStartsAt: headLoadClock('09:00'), position: 1, name: 'Docente Cargado Ficticio');
    $world->teacher(slotStartsAt: headLoadClock('09:30'), position: 2, name: 'Docente Dos Ficticio');

    app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($loaded), $world->admin);

    CarbonImmutable::setTestNow(headLoadClock('09:10'));
    expect(fn () => app(FinishMyLoad::class)->handle($world->selection, $loaded, true, $loaded->user))
        ->toThrow(ValidationException::class, 'no tienes turno (SEL-27)');

    app(AdvanceSelections::class)->handle(headLoadClock('09:31'));
    expect($world->entryOf($loaded)->status)->toBe(SelectionEntryStatus::Waiting);
});

it('SEL-33: a quien se le pasó el turno también se le pasa a «Lo carga el jefe»: vuelve a esperar y no entra a la ronda extra', function () {
    CarbonImmutable::setTestNow(headLoadClock('09:40'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $late = $world->teacher(slotStartsAt: headLoadClock('09:00'), position: 1, name: 'Docente Cargado Ficticio', entry: ['status' => SelectionEntryStatus::PendingExtra]);
    $world->teacher(slotStartsAt: headLoadClock('09:30'), position: 2, name: 'Docente Dos Ficticio', entry: ['status' => SelectionEntryStatus::Done, 'closed_at' => now()]);

    app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($late), $world->admin);
    app(AdvanceSelections::class)->handle(headLoadClock('10:01'));

    expect($world->entryOf($late)->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($world->entryOf($late)->extra_slot_starts_at)->toBeNull()
        ->and($world->selection->fresh()->status)->toBe(SelectionStatus::Finished);
});

it('SEL-33: con la selección publicada, si tenía el primer turno, la selección empieza en el primer turno que queda', function () {
    CarbonImmutable::setTestNow(headLoadClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => headLoadClock('09:00'), 'first_round_ends_at' => headLoadClock('10:00')]);
    $first = $world->teacher(slotStartsAt: headLoadClock('09:00'), position: 1, name: 'Docente Cargado Ficticio');
    $world->teacher(slotStartsAt: headLoadClock('09:30'), position: 2, name: 'Docente Dos Ficticio');

    app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($first), $world->admin);

    expect($world->selection->fresh()->starts_at->equalTo(headLoadClock('09:30')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_entry_loaded_by_head')->sole()->properties['selection_starts_at'])
        ->toBe(['from' => headLoadClock('09:00')->toIso8601String(), 'to' => headLoadClock('09:30')->toIso8601String()]);
});

it('SEL-33: la marca es de la selección publicada: si regresa a borrador, la cola se arma otra vez sin ella', function (SelectionOrderMode $mode, bool $inQueue) {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['order_mode' => $mode, 'published_at' => now()]);
    $loaded = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1, name: 'Docente Cargado Ficticio');
    $world->teacher(slotStartsAt: CarbonImmutable::now()->addHours(2), position: 2, name: 'Docente Dos Ficticio');
    $entries = fn () => $world->selection->entries()->where('teacher_id', $loaded->id);

    app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($loaded), $world->admin);
    app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);
    app(RecomputeSelectionOrder::class)->handle($world->selection->fresh());

    expect($entries()->exists())->toBe($inQueue)
        ->and($entries()->where('loaded_by_head', true)->exists())->toBeFalse();
})->with([
    'por criterios: vuelve a la fila' => [SelectionOrderMode::Criteria, true],
    'con el orden fijo (SEL-22): ya no tiene turno en el orden y sale de la cola' => [SelectionOrderMode::Fixed, false],
]);

it('SEL-33: no aplica en borrador, terminada, cancelada ni con la ronda extra ya iniciada', function (SelectionStatus $status, string $why) {
    $world = SelectionWorld::create($status);
    $teacher = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1);
    $world->teacher(slotStartsAt: CarbonImmutable::now()->addHours(2), position: 2, name: 'Docente Dos Ficticio');

    expect(fn () => app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($teacher), $world->admin))
        ->toThrow(ValidationException::class, $why);

    expect($world->entryOf($teacher)->hasTurn())->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_entry_loaded_by_head')->exists())->toBeFalse();
})->with([
    'borrador' => [SelectionStatus::Draft, 'está en borrador'],
    'terminada' => [SelectionStatus::Finished, 'está terminada'],
    'cancelada' => [SelectionStatus::Cancelled, 'está cancelada'],
    'ronda extra' => [SelectionStatus::ExtraRound, 'Ya empezó la ronda extra'],
]);

it('SEL-33: no aplica a quien ya terminó, quedó sin resolver, trae elección previa, ya lo carga el jefe o ya cerró su carga en la primera ronda', function (array $entry, string $why) {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1, entry: $entry);
    $world->teacher(slotStartsAt: CarbonImmutable::now()->addHours(2), position: 2, name: 'Docente Dos Ficticio');

    expect(fn () => app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($teacher), $world->admin))
        ->toThrow(ValidationException::class, $why);

    expect(Activity::query()->where('event', 'selection_entry_loaded_by_head')->exists())->toBeFalse();
})->with([
    'terminó' => [['status' => SelectionEntryStatus::Done], 'Ya terminó su carga'],
    'sin resolver' => [['status' => SelectionEntryStatus::Unresolved], 'sin resolver'],
    'elección previa' => [['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'slot_starts_at' => null, 'slot_ends_at' => null], 'elección previa'],
    'ya lo carga el jefe' => [['loaded_by_head' => true, 'position' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null], 'Lo carga el jefe'],
    'cerró con menos horas' => [['status' => SelectionEntryStatus::PendingExtra, 'closed_at' => now()], 'Ya cerró su carga en esta ronda'],
]);

it('SEL-33: no aplica al único docente con turno: la selección se quedaría sin turnos y el reloj no la terminaría', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $only = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1);
    $world->teacher(position: 0, name: 'Docente Previo Ficticio', entry: ['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'slot_starts_at' => null, 'slot_ends_at' => null]);

    expect(fn () => app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($only), $world->admin))
        ->toThrow(ValidationException::class, 'Es el único docente con turno');

    expect($world->entryOf($only)->hasTurn())->toBeTrue();
});

it('SEL-33: solo quien administra la selección; un jefe de departamento no', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1);
    $world->teacher(slotStartsAt: CarbonImmutable::now()->addHours(2), position: 2, name: 'Docente Dos Ficticio');
    $head = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();

    expect(fn () => app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($teacher), $head))
        ->toThrow(AuthorizationException::class);

    expect($world->entryOf($teacher)->hasTurn())->toBeTrue();
});

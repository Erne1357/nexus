<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\ExtendSelectionTurn;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Notifications\SelectionTurnStarting;
use App\Modules\Staffing\Queries\SelectionTurnQuery;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-28 (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): con la selección publicada o en
| curso, y antes de la ronda extra, el administrador le da de 1 a 120 minutos más al turno de un docente que espera y
| cuyo turno no ha terminado. Solo se recorre el fin de ese turno: los demás se quedan a su hora aunque se encimen
| (decisión del usuario del 8 de diciembre de 2026). Nombres ficticios.
*/

beforeEach(fn () => CarbonImmutable::setTestNow(extendTurnClock('09:05')));

afterEach(fn () => CarbonImmutable::setTestNow());

/** El lunes 4 de enero de 2027 a esa hora, en la zona de la selección. */
function extendTurnClock(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-01-04 {$time}", 'America/Ciudad_Juarez');
}

it('SEL-28: alarga solo el turno de quien está eligiendo, aunque se encime con el siguiente; recalcula el fin de la primera ronda, deja bitácora y le avisa', function (SelectionOrderMode $mode) {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['order_mode' => $mode, 'first_round_ends_at' => extendTurnClock('10:00')]);
    $stuck = $world->teacher(slotStartsAt: extendTurnClock('09:00'), position: 1, name: 'Docente Atorado Ficticio', entry: [
        'notified_soon_at' => extendTurnClock('08:50'), 'notified_start_at' => extendTurnClock('09:00'),
    ]);
    $next = $world->teacher(slotStartsAt: extendTurnClock('09:30'), position: 2, name: 'Docente Siguiente Ficticio');

    $extended = app(ExtendSelectionTurn::class)->handle($world->entryOf($stuck), 40, $world->admin);

    $entry = $world->entryOf($stuck);
    expect($extended->slot_ends_at->equalTo(extendTurnClock('10:10')))->toBeTrue()
        ->and($entry->slot_starts_at->equalTo(extendTurnClock('09:00')))->toBeTrue()
        ->and($entry->slot_ends_at->equalTo(extendTurnClock('10:10')))->toBeTrue()
        ->and($entry->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($entry->notified_start_at->equalTo(extendTurnClock('09:00')))->toBeTrue()
        ->and($world->entryOf($next)->slot_starts_at->equalTo(extendTurnClock('09:30')))->toBeTrue()
        ->and($world->entryOf($next)->slot_ends_at->equalTo(extendTurnClock('10:00')))->toBeTrue()
        ->and($world->selection->fresh()->first_round_ends_at->equalTo(extendTurnClock('10:10')))->toBeTrue();

    $log = Activity::query()->where('event', 'selection_turn_extended')->sole();
    expect($log->causer_id)->toBe($world->admin->id)
        ->and($log->subject_id)->toBe($world->selection->id)
        ->and($log->properties['entry_id'])->toBe($entry->id)
        ->and($log->properties['teacher_id'])->toBe($stuck->id)
        ->and($log->properties['minutes'])->toBe(40)
        ->and($log->properties['from'])->toBe(['ends_at' => extendTurnClock('09:30')->toIso8601String()])
        ->and($log->properties['to'])->toBe(['ends_at' => extendTurnClock('10:10')->toIso8601String()]);

    Notification::assertSentTo($stuck->user, SelectionTurnPublished::class, fn (SelectionTurnPublished $notice): bool => str_contains($notice->message($stuck->user)->body, 'de 09:00 a 10:10'));
    Notification::assertNotSentTo($next->user, SelectionTurnPublished::class);
})->with(['por criterios' => SelectionOrderMode::Criteria, 'con el orden fijo (SEL-22)' => SelectionOrderMode::Fixed]);

it('SEL-28: a quien comparte el turno (empate) no se le alarga', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $stuck = $world->teacher(slotStartsAt: extendTurnClock('09:00'), position: 1, name: 'Docente Atorado Ficticio');
    $tied = $world->teacher(slotStartsAt: extendTurnClock('09:00'), position: 2, name: 'Docente Empatado Ficticio', entry: ['slot_index' => 0]);

    app(ExtendSelectionTurn::class)->handle($world->entryOf($stuck), 15, $world->admin);

    expect($world->entryOf($stuck)->slot_ends_at->equalTo(extendTurnClock('09:45')))->toBeTrue()
        ->and($world->entryOf($tied)->slot_ends_at->equalTo(extendTurnClock('09:30')))->toBeTrue();
    Notification::assertNotSentTo($tied->user, SelectionTurnPublished::class);
});

it('SEL-28: alarga el turno de quien todavía no empieza; su inicio no cambia', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Published);
    $later = $world->teacher(slotStartsAt: extendTurnClock('10:00'), name: 'Docente Después Ficticio');

    app(ExtendSelectionTurn::class)->handle($world->entryOf($later), 120, $world->admin);

    expect($world->entryOf($later)->slot_starts_at->equalTo(extendTurnClock('10:00')))->toBeTrue()
        ->and($world->entryOf($later)->slot_ends_at->equalTo(extendTurnClock('12:30')))->toBeTrue();
});

it('SEL-28: no se alarga un turno en borrador, terminada, cancelada ni con la ronda extra ya iniciada', function (SelectionStatus $status, string $why) {
    Notification::fake();
    $world = SelectionWorld::create($status);
    $teacher = $world->teacher(slotStartsAt: extendTurnClock('09:00'));

    expect(fn () => app(ExtendSelectionTurn::class)->handle($world->entryOf($teacher), 30, $world->admin))
        ->toThrow(ValidationException::class, $why);

    expect($world->entryOf($teacher)->slot_ends_at->equalTo(extendTurnClock('09:30')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_extended')->exists())->toBeFalse();
    Notification::assertNothingSent();
})->with([
    'borrador' => [SelectionStatus::Draft, 'paso «Horario de turnos»'],
    'terminada' => [SelectionStatus::Finished, 'está terminada'],
    'cancelada' => [SelectionStatus::Cancelled, 'está cancelada'],
    'ronda extra' => [SelectionStatus::ExtraRound, 'Ya empezó la ronda extra'],
]);

it('SEL-28: no se alarga el turno de quien no tiene turno, ya terminó o ya se le venció', function (string $startsAt, array $entry, string $why) {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: extendTurnClock($startsAt), entry: $entry);
    $before = $world->entryOf($teacher);

    expect(fn () => app(ExtendSelectionTurn::class)->handle($before, 30, $world->admin))
        ->toThrow(ValidationException::class, $why);

    expect($before->fresh()->slot_ends_at?->toIso8601String())->toBe($before->slot_ends_at?->toIso8601String())
        ->and(Activity::query()->where('event', 'selection_turn_extended')->exists())->toBeFalse();
    Notification::assertNothingSent();
})->with([
    'sin turno' => ['09:00', ['slot_starts_at' => null, 'slot_ends_at' => null], 'No tiene turno'],
    'terminó' => ['09:00', ['status' => SelectionEntryStatus::Done], 'Ya terminó su carga'],
    'vencido sin que corra el reloj' => ['08:00', [], 'Su turno ya terminó'],
    'vencido por el reloj' => ['08:00', ['status' => SelectionEntryStatus::PendingExtra], 'Su turno ya terminó'],
]);

it('SEL-28: los minutos van de 1 a 120', function (int $minutes) {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: extendTurnClock('09:00'));

    expect(fn () => app(ExtendSelectionTurn::class)->handle($world->entryOf($teacher), $minutes, $world->admin))
        ->toThrow(ValidationException::class, 'de 1 a 120');

    expect($world->entryOf($teacher)->slot_ends_at->equalTo(extendTurnClock('09:30')))->toBeTrue();
})->with([0, -5, 121]);

it('SEL-28: con el reloj, el alargado no vence a su hora anterior y el siguiente empieza a la suya: los dos en turno a la vez', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['first_round_ends_at' => extendTurnClock('10:00')]);
    $stuck = $world->teacher(slotStartsAt: extendTurnClock('09:00'), position: 1, name: 'Docente Atorado Ficticio', entry: [
        'notified_soon_at' => extendTurnClock('08:50'), 'notified_start_at' => extendTurnClock('09:00'),
    ]);
    $next = $world->teacher(slotStartsAt: extendTurnClock('09:30'), position: 2, name: 'Docente Siguiente Ficticio');

    app(ExtendSelectionTurn::class)->handle($world->entryOf($stuck), 20, $world->admin);

    foreach (['09:20', '09:30', '09:49'] as $time) {
        CarbonImmutable::setTestNow(extendTurnClock($time));
        app(AdvanceSelections::class)->handle(extendTurnClock($time));
    }

    expect($world->entryOf($stuck)->status)->toBe(SelectionEntryStatus::Waiting)
        ->and(app(SelectionTurnQuery::class)->entriesInTurn($world->selection->fresh(), extendTurnClock('09:49'))->pluck('teacher_id')->all())->toBe([$stuck->id, $next->id]);
    Notification::assertSentToTimes($next->user, SelectionTurnStarting::class, 2);
    Notification::assertNotSentTo($stuck->user, SelectionTurnStarting::class);

    CarbonImmutable::setTestNow(extendTurnClock('09:50'));
    app(AdvanceSelections::class)->handle(extendTurnClock('09:50'));

    expect($world->entryOf($stuck)->status)->toBe(SelectionEntryStatus::PendingExtra)
        ->and($world->entryOf($next)->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($world->selection->fresh()->status)->toBe(SelectionStatus::Running);
});

it('SEL-28: alargar el último turno: el reloj a la hora anterior no cierra la primera ronda', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['first_round_ends_at' => extendTurnClock('09:30')]);
    $last = $world->teacher(slotStartsAt: extendTurnClock('09:00'), name: 'Docente Último Ficticio');

    app(ExtendSelectionTurn::class)->handle($world->entryOf($last), 20, $world->admin);

    CarbonImmutable::setTestNow(extendTurnClock('09:30'));
    app(AdvanceSelections::class)->handle(extendTurnClock('09:30'));

    expect($world->selection->fresh()->status)->toBe(SelectionStatus::Running)
        ->and($world->selection->fresh()->first_round_ends_at->equalTo(extendTurnClock('09:50')))->toBeTrue()
        ->and($world->entryOf($last)->status)->toBe(SelectionEntryStatus::Waiting);
});

it('SEL-28: con el turno alargado encimado al siguiente, los dos docentes toman grupos a la vez', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $stuck = $world->teacher(base: 5, slotStartsAt: extendTurnClock('09:00'), position: 1, name: 'Docente Atorado Ficticio');
    $next = $world->teacher(base: 5, slotStartsAt: extendTurnClock('09:30'), position: 2, name: 'Docente Siguiente Ficticio');
    $groupA = $world->group('A');
    $groupB = $world->group('B');
    $roomA = $world->room('A1');
    $roomB = $world->room('B1');

    app(ExtendSelectionTurn::class)->handle($world->entryOf($stuck), 20, $world->admin);
    CarbonImmutable::setTestNow(extendTurnClock('09:40'));

    app(PickSelectionGroup::class)->handle($world->selection, $next, $groupB, $roomB, $next->user);
    app(PickSelectionGroup::class)->handle($world->selection, $stuck, $groupA, $roomA, $stuck->user);

    expect($groupA->fresh()->teacher_id)->toBe($stuck->id)
        ->and($groupB->fresh()->teacher_id)->toBe($next->id);
});

it('SEL-28: un jefe de departamento no puede alargar un turno', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: extendTurnClock('09:00'));
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();

    expect(fn () => app(ExtendSelectionTurn::class)->handle($world->entryOf($teacher), 30, $jefe))
        ->toThrow(AuthorizationException::class);

    expect($world->entryOf($teacher)->slot_ends_at->equalTo(extendTurnClock('09:30')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_extended')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('SEL-28: si el aviso al docente falla, el turno queda alargado y no se lanza la excepción', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: extendTurnClock('09:00'));

    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('send')->andThrow(new RuntimeException('correo caído'));
    app()->instance(Dispatcher::class, $dispatcher);

    app(ExtendSelectionTurn::class)->handle($world->entryOf($teacher), 30, $world->admin);

    expect($world->entryOf($teacher)->slot_ends_at->equalTo(extendTurnClock('10:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_extended')->count())->toBe(1);
});

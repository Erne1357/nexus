<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\SwapSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Notifications\SelectionTurnStarting;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-29 (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): con la selección publicada o en
| curso, y antes de la ronda extra, el administrador intercambia los turnos de dos docentes que todavía no empiezan.
| Cada uno conserva su lugar y su empate. Nombres ficticios.
*/

beforeEach(fn () => CarbonImmutable::setTestNow(swapTurnClock('09:25')));

afterEach(fn () => CarbonImmutable::setTestNow());

/** El lunes 4 de enero de 2027 a esa hora, en la zona de la selección. */
function swapTurnClock(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-01-04 {$time}", 'America/Ciudad_Juarez');
}

it('SEL-29: intercambia los turnos, los deja en espera sin marcas de aviso con su lugar y su empate, recalcula el fin de la primera ronda, deja bitácora y avisa a los dos', function (SelectionOrderMode $mode) {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['order_mode' => $mode, 'first_round_ends_at' => swapTurnClock('10:30')]);
    $first = $world->teacher(slotStartsAt: swapTurnClock('09:30'), position: 1, name: 'Docente Uno Ficticio', entry: ['notified_soon_at' => swapTurnClock('09:20')]);
    $second = $world->teacher(slotStartsAt: swapTurnClock('10:00'), position: 2, name: 'Docente Dos Ficticio');

    app(SwapSelectionTurns::class)->handle($world->entryOf($first), $world->entryOf($second), $world->admin);

    $one = $world->entryOf($first);
    $two = $world->entryOf($second);
    expect($one->slot_starts_at->equalTo(swapTurnClock('10:00')))->toBeTrue()
        ->and($one->slot_ends_at->equalTo(swapTurnClock('10:30')))->toBeTrue()
        ->and($two->slot_starts_at->equalTo(swapTurnClock('09:30')))->toBeTrue()
        ->and($two->slot_ends_at->equalTo(swapTurnClock('10:00')))->toBeTrue()
        ->and([$one->status, $two->status])->toBe([SelectionEntryStatus::Waiting, SelectionEntryStatus::Waiting])
        // El turno de las 09:30 empieza en 5 minutos: su «en 10 minutos» se da por dado (ya le llega el aviso del cambio).
        ->and([$one->notified_soon_at, $one->notified_start_at, $two->notified_start_at])->toBe([null, null, null])
        ->and($two->notified_soon_at->equalTo(swapTurnClock('09:25')))->toBeTrue()
        ->and([$one->position, $one->slot_index, $two->position, $two->slot_index])->toBe([1, 0, 2, 1])
        ->and($world->selection->fresh()->first_round_ends_at->equalTo(swapTurnClock('10:30')))->toBeTrue();

    $log = Activity::query()->where('event', 'selection_turns_swapped')->sole();
    $turn = fn (string $from, string $to): array => ['starts_at' => swapTurnClock($from)->toIso8601String(), 'ends_at' => swapTurnClock($to)->toIso8601String()];
    expect($log->causer_id)->toBe($world->admin->id)
        ->and($log->subject_id)->toBe($world->selection->id)
        ->and($log->properties['entries'])->toBe([
            ['entry_id' => $one->id, 'teacher_id' => $first->id, 'from' => $turn('09:30', '10:00'), 'to' => $turn('10:00', '10:30')],
            ['entry_id' => $two->id, 'teacher_id' => $second->id, 'from' => $turn('10:00', '10:30'), 'to' => $turn('09:30', '10:00')],
        ]);

    Notification::assertSentTo($first->user, SelectionTurnPublished::class, fn (SelectionTurnPublished $notice): bool => str_contains($notice->message($first->user)->body, 'de 10:00 a 10:30'));
    Notification::assertSentTo($second->user, SelectionTurnPublished::class, fn (SelectionTurnPublished $notice): bool => str_contains($notice->message($second->user)->body, 'de 09:30 a 10:00'));
})->with(['por criterios' => SelectionOrderMode::Criteria, 'con el orden fijo (SEL-22)' => SelectionOrderMode::Fixed]);

it('SEL-29: no intercambia si un turno ya empezó, si es el mismo docente, si tienen el mismo turno, si uno no se puede mover o si el otro es de otra selección', function (string $a, string $b, string $why) {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $entries = [
        'en turno' => $world->entryOf($world->teacher(slotStartsAt: swapTurnClock('09:00'), position: 1, name: 'Docente En Turno Ficticio')),
        'después' => $world->entryOf($world->teacher(slotStartsAt: swapTurnClock('09:30'), position: 2, name: 'Docente Después Ficticio')),
        'empatado' => $world->entryOf($world->teacher(slotStartsAt: swapTurnClock('09:30'), position: 3, name: 'Docente Empatado Ficticio', entry: ['slot_index' => 1])),
        'terminó' => $world->entryOf($world->teacher(slotStartsAt: swapTurnClock('10:00'), position: 4, name: 'Docente Terminó Ficticio', entry: ['status' => SelectionEntryStatus::Done])),
        'último' => $world->entryOf($world->teacher(slotStartsAt: swapTurnClock('10:30'), position: 5, name: 'Docente Último Ficticio')),
        'vencido' => $world->entryOf($world->teacher(slotStartsAt: swapTurnClock('08:00'), position: 6, name: 'Docente Vencido Ficticio', entry: ['status' => SelectionEntryStatus::PendingExtra])),
    ];
    $other = SelectionWorld::create(SelectionStatus::Running);
    $entries['otra selección'] = $other->entryOf($other->teacher(slotStartsAt: swapTurnClock('11:00'), name: 'Docente Ajeno Ficticio'));

    expect(fn () => app(SwapSelectionTurns::class)->handle($entries[$a], $entries[$b], $world->admin))
        ->toThrow(ValidationException::class, $why);

    foreach ($entries as $entry) {
        expect($entry->fresh()->slot_starts_at->equalTo($entry->slot_starts_at))->toBeTrue();
    }
    expect(Activity::query()->where('event', 'selection_turns_swapped')->exists())->toBeFalse();
    Notification::assertNothingSent();
})->with([
    'uno ya empezó' => ['en turno', 'último', 'Docente En Turno Ficticio. Su turno ya empezó'],
    'el otro ya empezó' => ['último', 'en turno', 'Docente En Turno Ficticio. Su turno ya empezó'],
    'el otro ya terminó su turno' => ['último', 'vencido', 'Docente Vencido Ficticio. Su turno ya empezó'],
    'mismo renglón' => ['último', 'último', 'es el mismo docente'],
    'mismo turno' => ['después', 'empatado', 'Tienen el mismo turno'],
    'uno no se puede mover' => ['último', 'terminó', 'Docente Terminó Ficticio. Ya terminó su carga'],
    'otra selección' => ['último', 'otra selección', 'no está en esta selección'],
]);

it('SEL-29: a quien le toca un turno que empieza en menos de 10 minutos no le llega «empieza en 10 minutos» y, al empezar, sí «empieza tu turno»; a quien le toca uno lejano le llega a su hora', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $near = $world->teacher(slotStartsAt: swapTurnClock('11:25'), position: 1, name: 'Docente Cerca Ficticio');
    $far = $world->teacher(slotStartsAt: swapTurnClock('09:28'), position: 2, name: 'Docente Lejos Ficticio');

    app(SwapSelectionTurns::class)->handle($world->entryOf($near), $world->entryOf($far), $world->admin);

    $tick = function (string $time): void {
        CarbonImmutable::setTestNow(swapTurnClock($time));
        app(AdvanceSelections::class)->handle(swapTurnClock($time));
    };

    $tick('09:26');
    Notification::assertNotSentTo($near->user, SelectionTurnStarting::class);

    $tick('09:28');
    Notification::assertSentToTimes($near->user, SelectionTurnStarting::class, 1);

    $tick('09:29');
    Notification::assertSentToTimes($near->user, SelectionTurnStarting::class, 1);
    Notification::assertNotSentTo($far->user, SelectionTurnStarting::class);

    $tick('11:15');
    Notification::assertSentToTimes($far->user, SelectionTurnStarting::class, 1);
});

it('SEL-29: no intercambia con la ronda extra ya iniciada', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::ExtraRound);
    $first = $world->teacher(slotStartsAt: swapTurnClock('10:00'), position: 1);
    $second = $world->teacher(slotStartsAt: swapTurnClock('10:30'), position: 2, name: 'Docente Dos Ficticio');

    expect(fn () => app(SwapSelectionTurns::class)->handle($world->entryOf($first), $world->entryOf($second), $world->admin))
        ->toThrow(ValidationException::class, 'Ya empezó la ronda extra');
});

it('SEL-29: un jefe de departamento no puede intercambiar turnos', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $first = $world->teacher(slotStartsAt: swapTurnClock('10:00'), position: 1);
    $second = $world->teacher(slotStartsAt: swapTurnClock('10:30'), position: 2, name: 'Docente Dos Ficticio');
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();

    expect(fn () => app(SwapSelectionTurns::class)->handle($world->entryOf($first), $world->entryOf($second), $jefe))
        ->toThrow(AuthorizationException::class);

    expect($world->entryOf($first)->slot_starts_at->equalTo(swapTurnClock('10:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turns_swapped')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('SEL-29: si el aviso falla, los turnos quedan intercambiados y no se lanza la excepción', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $first = $world->teacher(slotStartsAt: swapTurnClock('10:00'), position: 1);
    $second = $world->teacher(slotStartsAt: swapTurnClock('10:30'), position: 2, name: 'Docente Dos Ficticio');

    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('send')->andThrow(new RuntimeException('correo caído'));
    app()->instance(Dispatcher::class, $dispatcher);

    app(SwapSelectionTurns::class)->handle($world->entryOf($first), $world->entryOf($second), $world->admin);

    expect($world->entryOf($first)->slot_starts_at->equalTo(swapTurnClock('10:30')))->toBeTrue()
        ->and($world->entryOf($second)->slot_starts_at->equalTo(swapTurnClock('10:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turns_swapped')->count())->toBe(1);
});

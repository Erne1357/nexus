<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\MoveSelectionTurn;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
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
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-25 (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): con la selección publicada o en
| curso, y antes de la ronda extra, el administrador cambia el turno de un docente que todavía no elige: el inicio nuevo
| es futuro y dura lo que los demás turnos; puede encimarse con otro (decisión del usuario del 8 de diciembre de 2026).
| Nombres ficticios.
*/

afterEach(fn () => CarbonImmutable::setTestNow());

/** Mañana a esa hora, en la zona de la selección. */
function moveTurnAt(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("tomorrow {$time}", 'America/Ciudad_Juarez');
}

/** El lunes 4 de enero de 2027 a esa hora, para el reloj congelado. */
function moveTurnClock(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-01-04 {$time}", 'America/Ciudad_Juarez');
}

it('SEL-25: mueve el turno, lo deja en espera sin marcas de aviso, recalcula el fin de la primera ronda, deja bitácora y avisa', function (SelectionOrderMode $mode) {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['order_mode' => $mode, 'first_round_ends_at' => moveTurnAt('10:30')]);
    $late = $world->teacher(slotStartsAt: CarbonImmutable::now()->subHour(), position: 1, name: 'Docente Movido Ficticio', entry: [
        'status' => SelectionEntryStatus::PendingExtra, 'notified_soon_at' => now()->subHours(2), 'notified_start_at' => now()->subHour(),
    ]);
    $world->teacher(slotStartsAt: moveTurnAt('10:00'), position: 2, name: 'Docente Dos Ficticio');
    $before = $world->entryOf($late);

    app(MoveSelectionTurn::class)->handle($before, moveTurnAt('12:00'), $world->admin);

    $entry = $before->fresh();
    expect($entry->slot_starts_at->equalTo(moveTurnAt('12:00')))->toBeTrue()
        ->and($entry->slot_ends_at->equalTo(moveTurnAt('12:30')))->toBeTrue()
        ->and($entry->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($entry->notified_soon_at)->toBeNull()
        ->and($entry->notified_start_at)->toBeNull()
        ->and($world->selection->fresh()->first_round_ends_at->equalTo(moveTurnAt('12:30')))->toBeTrue();

    $log = Activity::query()->where('event', 'selection_turn_moved')->sole();
    expect($log->causer_id)->toBe($world->admin->id)
        ->and($log->subject_id)->toBe($world->selection->id)
        ->and($log->properties['teacher_id'])->toBe($late->id)
        ->and($log->properties['from'])->toBe(['starts_at' => $before->slot_starts_at->toIso8601String(), 'ends_at' => $before->slot_ends_at->toIso8601String()])
        ->and($log->properties['to'])->toBe(['starts_at' => moveTurnAt('12:00')->toIso8601String(), 'ends_at' => moveTurnAt('12:30')->toIso8601String()]);

    Notification::assertSentTo($late->user, SelectionTurnPublished::class, fn (SelectionTurnPublished $notice): bool => str_contains($notice->message($late->user)->body, 'de 12:00 a 12:30'));
})->with(['por criterios' => SelectionOrderMode::Criteria, 'con el orden fijo (SEL-22)' => SelectionOrderMode::Fixed]);

it('SEL-25: no se mueve un turno en borrador, terminada, cancelada ni con la ronda extra ya iniciada', function (SelectionStatus $status, string $why) {
    Notification::fake();
    $world = SelectionWorld::create($status);
    $teacher = $world->teacher(slotStartsAt: moveTurnAt('10:00'));

    expect(fn () => app(MoveSelectionTurn::class)->handle($world->entryOf($teacher), moveTurnAt('12:00'), $world->admin))
        ->toThrow(ValidationException::class, $why);

    expect($world->entryOf($teacher)->slot_starts_at->equalTo(moveTurnAt('10:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_moved')->exists())->toBeFalse();
    Notification::assertNothingSent();
})->with([
    'borrador' => [SelectionStatus::Draft, 'paso «Horario de turnos»'],
    'terminada' => [SelectionStatus::Finished, 'está terminada'],
    'cancelada' => [SelectionStatus::Cancelled, 'está cancelada'],
    'ronda extra' => [SelectionStatus::ExtraRound, 'Ya empezó la ronda extra'],
]);

it('SEL-25: no se mueve el turno de quien ya terminó, quedó sin resolver, trae elección previa o ya cerró su carga en la primera ronda', function (array $entry, string $why) {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: moveTurnAt('10:00'), entry: $entry);

    expect(fn () => app(MoveSelectionTurn::class)->handle($world->entryOf($teacher), moveTurnAt('12:00'), $world->admin))
        ->toThrow(ValidationException::class, $why);

    Notification::assertNothingSent();
})->with([
    'terminó' => [['status' => SelectionEntryStatus::Done], 'Ya terminó su carga'],
    'sin resolver' => [['status' => SelectionEntryStatus::Unresolved], 'sin resolver'],
    'elección previa' => [['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'slot_starts_at' => null, 'slot_ends_at' => null], 'elección previa'],
    'cerró con menos horas' => [['status' => SelectionEntryStatus::PendingExtra, 'closed_at' => now()], 'Ya cerró su carga en esta ronda'],
]);

it('SEL-25: el inicio nuevo debe estar en el futuro', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: moveTurnAt('10:00'));

    expect(fn () => app(MoveSelectionTurn::class)->handle($world->entryOf($teacher), CarbonImmutable::now()->subMinute(), $world->admin))
        ->toThrow(ValidationException::class, 'en el futuro');
});

it('SEL-25: el turno nuevo puede empezar antes que la selección: la selección empieza a esa hora, lo dice la bitácora, el reloj la arranca y el docente elige', function () {
    Notification::fake();
    CarbonImmutable::setTestNow(moveTurnClock('09:05'));
    $tomorrow = CarbonImmutable::parse('2027-01-05 08:00', 'America/Ciudad_Juarez');
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => $tomorrow, 'first_round_ends_at' => $tomorrow->addMinutes(60)]);
    $early = $world->teacher(base: 5, slotStartsAt: $tomorrow, position: 1, name: 'Docente Adelantado Ficticio');
    $later = $world->teacher(base: 5, slotStartsAt: $tomorrow->addMinutes(30), position: 2, name: 'Docente Después Ficticio');
    $group = $world->group('A');
    $room = $world->room('A1');

    app(MoveSelectionTurn::class)->handle($world->entryOf($early), moveTurnClock('10:00'), $world->admin);

    expect($world->entryOf($early)->slot_starts_at->equalTo(moveTurnClock('10:00')))->toBeTrue()
        ->and($world->selection->fresh()->starts_at->equalTo(moveTurnClock('10:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_moved')->sole()->properties['selection_starts_at'])
        ->toBe(['from' => $tomorrow->toIso8601String(), 'to' => moveTurnClock('10:00')->toIso8601String()]);

    // Un cambio que deja el primer turno más tarde no mueve el inicio de la selección.
    app(MoveSelectionTurn::class)->handle($world->entryOf($later), $tomorrow->addHours(3), $world->admin);

    expect($world->selection->fresh()->starts_at->equalTo(moveTurnClock('10:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_moved')->latest('id')->first()->properties->has('selection_starts_at'))->toBeFalse();

    CarbonImmutable::setTestNow(moveTurnClock('10:00'));
    app(AdvanceSelections::class)->handle(moveTurnClock('10:00'));

    expect($world->selection->fresh()->status)->toBe(SelectionStatus::Running);

    CarbonImmutable::setTestNow(moveTurnClock('10:05'));
    app(PickSelectionGroup::class)->handle($world->selection->fresh(), $early, $group, $room, $early->user);

    expect($group->fresh()->teacher_id)->toBe($early->id);
});

it('SEL-25: el turno nuevo puede encimarse con el de otro docente, que se queda a su hora (decisión del usuario del 8 de diciembre de 2026)', function () {
    $world = SelectionWorld::create(SelectionStatus::Published);
    $moved = $world->teacher(slotStartsAt: moveTurnAt('10:00'), position: 1, name: 'Docente Uno Ficticio');
    $other = $world->teacher(slotStartsAt: moveTurnAt('11:00'), position: 2, name: 'Rosa Medina Ficticia');

    app(MoveSelectionTurn::class)->handle($world->entryOf($moved), moveTurnAt('10:45'), $world->admin);

    expect($world->entryOf($moved)->slot_starts_at->equalTo(moveTurnAt('10:45')))->toBeTrue()
        ->and($world->entryOf($other)->slot_starts_at->equalTo(moveTurnAt('11:00')))->toBeTrue()
        ->and($world->entryOf($other)->slot_ends_at->equalTo(moveTurnAt('11:30')))->toBeTrue();
});

it('SEL-25: el reloj avisa el turno movido a su hora nueva, aunque ya hubiera avisado el anterior', function () {
    Notification::fake();
    CarbonImmutable::setTestNow(moveTurnClock('08:55'));
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => moveTurnClock('09:00'), 'first_round_ends_at' => moveTurnClock('10:00')]);
    $moved = $world->teacher(slotStartsAt: moveTurnClock('09:00'), position: 1, entry: ['notified_soon_at' => moveTurnClock('08:50')]);
    $world->teacher(slotStartsAt: moveTurnClock('09:30'), position: 2, name: 'Docente Dos Ficticio');

    app(MoveSelectionTurn::class)->handle($world->entryOf($moved), moveTurnClock('11:00'), $world->admin);

    foreach (['09:00', '09:30', '10:00', '10:30'] as $time) {
        CarbonImmutable::setTestNow(moveTurnClock($time));
        app(AdvanceSelections::class)->handle(moveTurnClock($time));
    }

    Notification::assertNotSentTo($moved->user, SelectionTurnStarting::class);
    expect($world->selection->fresh()->status)->toBe(SelectionStatus::Running)
        ->and($world->entryOf($moved)->status)->toBe(SelectionEntryStatus::Waiting);

    foreach (['10:50', '11:00'] as $time) {
        CarbonImmutable::setTestNow(moveTurnClock($time));
        app(AdvanceSelections::class)->handle(moveTurnClock($time));
    }

    Notification::assertSentToTimes($moved->user, SelectionTurnStarting::class, 2);
});

it('SEL-25: el administrador cambia el turno desde el monitor con un drawer; el rechazo sale en el campo', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => moveTurnAt('10:00')]);
    $moved = $world->teacher(slotStartsAt: moveTurnAt('10:00'), position: 1, name: 'Docente Uno Ficticio');
    $done = $world->teacher(slotStartsAt: moveTurnAt('10:30'), position: 2, name: 'Docente Dos Ficticio', entry: ['status' => SelectionEntryStatus::Done]);
    $entry = $world->entryOf($moved);

    $page = Livewire::actingAs($world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $world->selection->id])
        ->assertSeeHtml('data-testid="monitor-move-'.$entry->id.'"')
        ->assertDontSeeHtml('data-testid="monitor-move-'.$world->entryOf($done)->id.'"')
        ->call('openMove', $entry->id)
        ->assertSet('showMove', true)
        ->assertSet('moveAt', '10:00')
        ->assertSee('dura 30 minutos')
        ->set('moveOn', CarbonImmutable::now()->subDay()->format('Y-m-d'))
        ->call('moveTurn')
        ->assertHasErrors('moveOn')
        ->assertSee('El inicio nuevo debe estar en el futuro.');

    expect($entry->fresh()->slot_starts_at->equalTo(moveTurnAt('10:00')))->toBeTrue();

    $page->set('moveOn', moveTurnAt('12:00')->format('Y-m-d'))
        ->set('moveAt', '12:00')
        ->call('moveTurn')
        ->assertHasNoErrors()
        ->assertSet('showMove', false);

    expect($entry->fresh()->slot_starts_at->equalTo(moveTurnAt('12:00')))->toBeTrue();
    Notification::assertSentTo($moved->user, SelectionTurnPublished::class);
});

it('SEL-25: un jefe de departamento no ve «Cambiar turno» ni puede cambiar un turno', function () {
    $world = SelectionWorld::create(SelectionStatus::Published);
    $teacher = $world->teacher(slotStartsAt: moveTurnAt('10:00'));
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();

    $this->actingAs($jefe)->get(route('staffing.selection.admin', ['seleccion' => $world->selection->id]))->assertForbidden();
    Livewire::actingAs($jefe)->test('staffing::pages.selection-admin', ['seleccion' => $world->selection->id])->assertForbidden();

    expect($jefe->can('manage', $world->selection))->toBeFalse()
        ->and($world->entryOf($teacher)->slot_starts_at->equalTo(moveTurnAt('10:00')))->toBeTrue();
});

it('SEL-25: la Action se autoriza sola: un jefe de departamento que la llama recibe AuthorizationException y nada cambia', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Published);
    $teacher = $world->teacher(slotStartsAt: moveTurnAt('10:00'));
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();

    expect(fn () => app(MoveSelectionTurn::class)->handle($world->entryOf($teacher), moveTurnAt('12:00'), $jefe))
        ->toThrow(AuthorizationException::class);

    expect($world->entryOf($teacher)->slot_starts_at->equalTo(moveTurnAt('10:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_moved')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('SEL-25: si el aviso al docente falla, el turno queda movido y no se lanza la excepción', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['first_round_ends_at' => moveTurnAt('10:30')]);
    $late = $world->teacher(slotStartsAt: moveTurnAt('09:00'), position: 1, name: 'Docente Movido Ficticio');
    $world->teacher(slotStartsAt: moveTurnAt('10:00'), position: 2, name: 'Docente Dos Ficticio');
    $before = $world->entryOf($late);

    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('send')->andThrow(new RuntimeException('correo caído'));
    app()->instance(Dispatcher::class, $dispatcher);

    app(MoveSelectionTurn::class)->handle($before, moveTurnAt('12:00'), $world->admin);

    expect($before->fresh()->slot_starts_at->equalTo(moveTurnAt('12:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_moved')->count())->toBe(1);
});

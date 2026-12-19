<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\MarkSelectionEntryLoadedByHead;
use App\Modules\Staffing\Actions\Selection\RecomputeSelectionOrder;
use App\Modules\Staffing\Actions\Selection\ResetSelectionToDraft;
use App\Modules\Staffing\Actions\Selection\ReturnSelectionTurn;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-34 (decisión del usuario del 11 de diciembre de 2026): con la selección publicada o en curso, y antes de la ronda
| extra, el administrador le devuelve el turno a un docente que está en «Lo carga el jefe» (SEL-27, SEL-33): escribe la
| fecha y la hora, y el docente queda en el último lugar del orden y vuelve a elegir. Nombres ficticios.
*/

afterEach(fn () => CarbonImmutable::setTestNow());

/** El lunes 4 de enero de 2027 a esa hora, para el reloj congelado. */
function returnTurnClock(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-01-04 {$time}", 'America/Ciudad_Juarez');
}

/** Un docente de la cola que carga el jefe: sin lugar ni turno. */
function returnTurnHead(SelectionWorld $world): Teacher
{
    return $world->teacher(position: 0, name: 'Docente Cargado Ficticio', entry: ['loaded_by_head' => true, 'slot_index' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null]);
}

it('SEL-34: el docente deja «Lo carga el jefe» y recibe el turno de la hora escrita, en el último lugar y sin empate; el fin de la primera ronda se recalcula, queda en bitácora y se le avisa', function () {
    Notification::fake();
    CarbonImmutable::setTestNow(returnTurnClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['first_round_ends_at' => returnTurnClock('10:00')]);
    $first = $world->teacher(slotStartsAt: returnTurnClock('09:00'), position: 1, name: 'Docente Uno Ficticio');
    $second = $world->teacher(slotStartsAt: returnTurnClock('09:30'), position: 2, name: 'Docente Dos Ficticio');
    $head = returnTurnHead($world);

    app(ReturnSelectionTurn::class)->handle($world->entryOf($head), returnTurnClock('11:00'), $world->admin);

    $entry = $world->entryOf($head);
    expect($entry->isLoadedByHead())->toBeFalse()
        ->and($entry->hasTurn())->toBeTrue()
        ->and($entry->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($entry->position)->toBe(3)
        ->and($entry->slot_index)->toBe(2)
        ->and($entry->slot_starts_at->equalTo(returnTurnClock('11:00')))->toBeTrue()
        ->and($entry->slot_ends_at->equalTo(returnTurnClock('11:30')))->toBeTrue()
        ->and($entry->notified_soon_at)->toBeNull()
        ->and($entry->notified_start_at)->toBeNull()
        ->and($world->entryOf($first)->position)->toBe(1)
        ->and($world->entryOf($second)->position)->toBe(2)
        ->and($world->selection->fresh()->first_round_ends_at->equalTo(returnTurnClock('11:30')))->toBeTrue();

    $log = Activity::query()->where('event', 'selection_turn_returned')->sole();
    expect($log->causer_id)->toBe($world->admin->id)
        ->and($log->subject_id)->toBe($world->selection->id)
        ->and($log->properties['teacher_id'])->toBe($head->id)
        ->and($log->properties['to'])->toBe(['position' => 3, 'starts_at' => returnTurnClock('11:00')->toIso8601String(), 'ends_at' => returnTurnClock('11:30')->toIso8601String()]);

    Notification::assertSentTo($head->user, SelectionTurnPublished::class);
});

it('SEL-34: deshace el «Lo carga el jefe» de SEL-33: el docente vuelve al final, con un turno que no empata con nadie, y el reloj lo trata como a los demás', function () {
    CarbonImmutable::setTestNow(returnTurnClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $loaded = $world->teacher(slotStartsAt: returnTurnClock('09:00'), position: 1, name: 'Docente Cargado Ficticio');
    $second = $world->teacher(slotStartsAt: returnTurnClock('09:30'), position: 2, name: 'Docente Dos Ficticio');
    $third = $world->teacher(slotStartsAt: returnTurnClock('10:00'), position: 3, name: 'Docente Tres Ficticio');

    app(MarkSelectionEntryLoadedByHead::class)->handle($world->entryOf($loaded), $world->admin);
    app(ReturnSelectionTurn::class)->handle($world->entryOf($loaded), returnTurnClock('11:00'), $world->admin);

    expect($world->entryOf($loaded)->position)->toBe(3)
        ->and($world->entryOf($loaded)->slot_index)->not->toBeIn([$world->entryOf($second)->slot_index, $world->entryOf($third)->slot_index]);

    app(AdvanceSelections::class)->handle(returnTurnClock('11:31'));

    expect($world->entryOf($loaded)->status)->toBe(SelectionEntryStatus::PendingExtra);
});

it('SEL-34: con la selección publicada, un turno anterior a su inicio la hace empezar a esa hora', function () {
    CarbonImmutable::setTestNow(returnTurnClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => returnTurnClock('10:00'), 'first_round_ends_at' => returnTurnClock('10:30')]);
    $world->teacher(slotStartsAt: returnTurnClock('10:00'), position: 1, name: 'Docente Uno Ficticio');
    $head = returnTurnHead($world);

    app(ReturnSelectionTurn::class)->handle($world->entryOf($head), returnTurnClock('09:00'), $world->admin);

    expect($world->selection->fresh()->starts_at->equalTo(returnTurnClock('09:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_returned')->sole()->properties['selection_starts_at'])
        ->toBe(['from' => returnTurnClock('10:00')->toIso8601String(), 'to' => returnTurnClock('09:00')->toIso8601String()]);
});

it('SEL-34: si la selección regresa a borrador, por criterios la cola se arma otra vez y con el orden fijo (SEL-22) el turno devuelto queda como parte del orden', function (SelectionOrderMode $mode, bool $keepsTurn) {
    CarbonImmutable::setTestNow(returnTurnClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->selection->update(['order_mode' => $mode, 'published_at' => now()]);
    $world->teacher(slotStartsAt: returnTurnClock('09:00'), position: 1, name: 'Docente Uno Ficticio');
    $head = returnTurnHead($world);

    app(ReturnSelectionTurn::class)->handle($world->entryOf($head), returnTurnClock('11:00'), $world->admin);
    app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);
    app(RecomputeSelectionOrder::class)->handle($world->selection->fresh());

    $entry = $world->entryOf($head);
    expect($entry->isLoadedByHead())->toBeFalse()
        ->and((bool) $entry->slot_starts_at?->equalTo(returnTurnClock('11:00')))->toBe($keepsTurn);
})->with([
    'por criterios: el turno se calcula de nuevo' => [SelectionOrderMode::Criteria, false],
    'con el orden fijo: conserva el turno devuelto' => [SelectionOrderMode::Fixed, true],
]);

it('SEL-34: no aplica en borrador, terminada, cancelada ni con la ronda extra ya iniciada', function (SelectionStatus $status, string $why) {
    $world = SelectionWorld::create($status);
    $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1, name: 'Docente Uno Ficticio');
    $head = returnTurnHead($world);

    expect(fn () => app(ReturnSelectionTurn::class)->handle($world->entryOf($head), CarbonImmutable::now()->addHours(2), $world->admin))
        ->toThrow(ValidationException::class, $why);

    expect($world->entryOf($head)->isLoadedByHead())->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_returned')->exists())->toBeFalse();
})->with([
    'borrador' => [SelectionStatus::Draft, 'está en borrador'],
    'terminada' => [SelectionStatus::Finished, 'está terminada'],
    'cancelada' => [SelectionStatus::Cancelled, 'está cancelada'],
    'ronda extra' => [SelectionStatus::ExtraRound, 'Ya empezó la ronda extra'],
]);

it('SEL-34: no aplica a quien ya tiene turno ni a quien trae elección previa', function (array $entry) {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: CarbonImmutable::now()->addHour(), position: 1, entry: $entry);
    $before = $world->entryOf($teacher)->slot_starts_at;

    expect(fn () => app(ReturnSelectionTurn::class)->handle($world->entryOf($teacher), CarbonImmutable::now()->addHours(2), $world->admin))
        ->toThrow(ValidationException::class, 'No está en «Lo carga el jefe»');

    expect($world->entryOf($teacher)->slot_starts_at?->toIso8601String())->toBe($before?->toIso8601String())
        ->and(Activity::query()->where('event', 'selection_turn_returned')->exists())->toBeFalse();
})->with([
    'con turno' => [[]],
    'elección previa, aunque su ficha diga que lo carga el jefe' => [['status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'loaded_by_head' => true, 'position' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null]],
]);

it('SEL-34: una hora anterior al minuto en curso se rechaza diciendo qué hora es en Nexus', function () {
    CarbonImmutable::setTestNow(returnTurnClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = returnTurnHead($world);

    expect(fn () => app(ReturnSelectionTurn::class)->handle($world->entryOf($head), returnTurnClock('07:59'), $world->admin))
        ->toThrow(ValidationException::class, 'Esa hora ya pasó: en Nexus son las 8:00.');

    expect($world->entryOf($head)->isLoadedByHead())->toBeTrue();
});

it('SEL-34: solo quien administra la selección; un jefe de departamento no', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = returnTurnHead($world);
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();

    expect(fn () => app(ReturnSelectionTurn::class)->handle($world->entryOf($head), CarbonImmutable::now()->addHour(), $jefe))
        ->toThrow(AuthorizationException::class);

    expect($world->entryOf($head)->isLoadedByHead())->toBeTrue();
});

it('SEL-34: el administrador devuelve el turno desde la tarjeta «Lo carga el jefe» del monitor, con el drawer de la fecha y la hora; el rechazo sale en el campo', function () {
    Notification::fake();
    CarbonImmutable::setTestNow(returnTurnClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->teacher(slotStartsAt: returnTurnClock('09:00'), position: 1, name: 'Docente Uno Ficticio');
    $head = returnTurnHead($world);
    $entry = $world->entryOf($head);

    Livewire::actingAs($world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $world->selection->id])
        ->assertSeeHtml('data-testid="monitor-return-'.$entry->id.'"')
        ->call('openMove', $entry->id)
        ->assertSet('showMove', true)
        ->assertSet('moveOn', '')
        ->assertSee('Queda en el último lugar del orden')
        ->assertDontSee('Turno actual')
        ->set('moveOn', '2027-01-03')
        ->set('moveAt', '11:00')
        ->call('moveTurn')
        ->assertHasErrors('moveOn')
        ->assertSee('Esa hora ya pasó: en Nexus son las')
        ->set('moveOn', '2027-01-04')
        ->call('moveTurn')
        ->assertHasNoErrors()
        ->assertSet('showMove', false)
        ->assertDontSeeHtml('data-testid="monitor-return-'.$entry->id.'"')
        ->assertSeeHtml('data-testid="monitor-move-'.$entry->id.'"')
        // Un segundo envío del mismo drawer no se vuelve un «Cambiar turno»: la Action lo rechaza.
        ->call('moveTurn')
        ->assertHasErrors('moveOn')
        ->assertSee('No está en «Lo carga el jefe»');

    expect($entry->fresh()->slot_starts_at->equalTo(returnTurnClock('11:00')))->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_moved')->exists())->toBeFalse();
    Notification::assertSentToTimes($head->user, SelectionTurnPublished::class, 1);
});

it('SEL-34: el drawer hace lo que decía al abrirse: si mientras tanto el docente pasó a «Lo carga el jefe», «Cambiar turno» se rechaza y no le devuelve el turno', function () {
    CarbonImmutable::setTestNow(returnTurnClock('08:00'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: returnTurnClock('09:00'), position: 1, name: 'Docente Uno Ficticio');
    $world->teacher(slotStartsAt: returnTurnClock('09:30'), position: 2, name: 'Docente Dos Ficticio');
    $entry = $world->entryOf($teacher);

    $page = Livewire::actingAs($world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $world->selection->id])
        ->call('openMove', $entry->id);

    app(MarkSelectionEntryLoadedByHead::class)->handle($entry, $world->admin);

    $page->set('moveOn', '2027-01-04')
        ->set('moveAt', '11:00')
        ->call('moveTurn')
        ->assertHasErrors('moveOn')
        ->assertSee('Lo carga el jefe (SEL-27): no tiene turno.');

    expect($entry->fresh()->isLoadedByHead())->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_turn_returned')->exists())->toBeFalse();
});

it('SEL-34: con la ronda extra ya iniciada, el monitor no ofrece «Devolver turno»', function () {
    $world = SelectionWorld::create(SelectionStatus::ExtraRound);
    $world->teacher(slotStartsAt: CarbonImmutable::now()->subHours(2), position: 1, name: 'Docente Uno Ficticio', entry: ['status' => SelectionEntryStatus::PendingExtra]);
    $entry = $world->entryOf(returnTurnHead($world));

    Livewire::actingAs($world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $world->selection->id])
        ->assertSeeHtml('data-testid="monitor-head"')
        ->assertDontSeeHtml('data-testid="monitor-return-'.$entry->id.'"');
});

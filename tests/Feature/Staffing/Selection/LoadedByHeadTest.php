<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\AccessInvitation;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Faculty\Actions\UpdateTeacher;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Faculty\Rules\HeadLoadsByPosition;
use App\Modules\Staffing\Actions\RecordPriorChoice;
use App\Modules\Staffing\Actions\RemovePriorChoice;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\CancelSelection;
use App\Modules\Staffing\Actions\Selection\ExtendSelectionTurn;
use App\Modules\Staffing\Actions\Selection\MoveSelectionTurn;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
use App\Modules\Staffing\Actions\Selection\PublishSelection;
use App\Modules\Staffing\Actions\Selection\RecomputeSelectionOrder;
use App\Modules\Staffing\Actions\Selection\SetFixedSelectionOrder;
use App\Modules\Staffing\Actions\Selection\SwapSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\PriorChoice;
use App\Modules\Staffing\Notifications\SelectionCancelled;
use App\Modules\Staffing\Notifications\SelectionExtraRoundScheduled;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Notifications\SelectionTurnStarting;
use App\Modules\Staffing\Queries\MySelectionTurnQuery;
use App\Modules\Staffing\Queries\SelectionDayQuery;
use App\Modules\Staffing\Queries\SelectionMonitorQuery;
use App\Modules\Staffing\Queries\SelectionOrderQuery;
use App\Modules\Staffing\Queries\SelectionTurnQuery;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-27 «Docentes que carga el jefe» (tarea 1.132; decisión delegada por el usuario el 8 de diciembre de 2026): el
| docente de honorarios o interino no usa Nexus. Sigue en la cola, sin lugar ni turno, para que el jefe lo elija en
| «Asignar a…», pero no recibe avisos de turno ni de cancelación ni la invitación de SEL-13. La marca se fija en el
| borrador. Nombres ficticios.
*/

/**
 * «Los de honorarios los carga el jefe» (SEL-27): apagado por omisión, «Según su plaza» elige en su turno. Las pruebas de
 * este archivo lo encienden, salvo la que prueba el apagado.
 */
function headLoadsByPosition(bool $on): void
{
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(HeadLoadsByPosition::SETTING), $on);
}

beforeEach(function () {
    // D2 (1.161): su botón solo manda ese correo; apagado se deshabilita.
    mailDispatchOn('core.access_invitation');
    headLoadsByPosition(true);
    // CE-03: la invitación al publicar (SEL-13) sale solo con su envío encendido.
    mailDispatchOn('staffing.selection_invitation');
});

/**
 * Una selección en borrador del mundo de pruebas, con su horario de turnos de 30 minutos.
 */
function headWorld(): SelectionWorld
{
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDays(3)->setTime(9, 0), 'window_starts' => '09:00', 'window_ends' => '15:00', 'weekdays' => [1, 2, 3, 4, 5], 'slot_minutes' => 30]);

    return $world;
}

/**
 * Un docente del departamento con usuario y una sola plaza, de honorarios salvo que `$honorarios` sea falso, sin renglón:
 * el recálculo lo agrega a la cola.
 */
function honorariosTeacher(SelectionWorld $world, string $name, bool $honorarios = true): Teacher
{
    $teacher = Teacher::factory()->create(['name' => $name, 'user_id' => User::factory()->create()->id]);
    $honorarios ? TeacherPosition::factory()->for($teacher)->honorarios()->create() : TeacherPosition::factory()->for($teacher)->asignatura(20)->create();
    TeacherDepartment::factory()->create(['teacher_id' => $teacher->id, 'department_id' => $world->department->id]);

    return $teacher;
}

/**
 * Un docente con el renglón que el recálculo del borrador le deja a quien carga el jefe: sin lugar ni turno.
 */
function headEntryTeacher(SelectionWorld $world, string $name): Teacher
{
    return $world->teacher(name: $name, entry: ['loaded_by_head' => true, 'position' => 0, 'slot_index' => 0, 'slot_starts_at' => null, 'slot_ends_at' => null]);
}

/**
 * Carga el orden fijo del departamento con un turno de 40 minutos por docente, en ese orden (SEL-22).
 *
 * @param  list<Teacher>  $teachers
 * @return array{entries: int, prior: int}
 */
function headFixedOrder(SelectionWorld $world, array $teachers, CarbonImmutable $start): array
{
    $turns = array_map(fn (Teacher $teacher, int $i): array => ['teacher' => $teacher, 'starts_at' => $start->addMinutes($i * 40), 'ends_at' => $start->addMinutes(($i + 1) * 40)], $teachers, array_keys($teachers));

    return app(SetFixedSelectionOrder::class)->handle($world->selection, $turns, 40, '08:00', '15:00', [1, 2, 3, 4, 5], $world->admin);
}

it('SEL-27: en el borrador, quien carga el jefe queda en la cola sin lugar ni turno y no gasta un turno', function () {
    $world = headWorld();
    $uno = $world->teacher(position: 1, name: 'Docente Uno', entry: ['seniority_years' => 20]);
    $dos = $world->teacher(position: 2, name: 'Docente Dos', entry: ['seniority_years' => 10]);
    $honorarios = honorariosTeacher($world, 'Docente Honorarios');
    $marcado = $world->teacher(position: 3, name: 'Docente Marcado');
    $marcado->update(['loaded_by_head' => true]);

    app(RecomputeSelectionOrder::class)->handle($world->selection->fresh());

    foreach ([$honorarios, $marcado] as $teacher) {
        expect($world->entryOf($teacher))
            ->loaded_by_head->toBeTrue()
            ->hasTurn()->toBeFalse()
            ->position->toBe(0)
            ->slot_starts_at->toBeNull()
            ->status->toBe(SelectionEntryStatus::Waiting);
    }

    expect($world->entryOf($uno))->position->toBe(1)->hasTurn()->toBeTrue()
        ->and($world->entryOf($dos))->position->toBe(2)->slot_index->toBe(1)
        ->and($world->selection->fresh()->first_round_ends_at->equalTo($world->entryOf($dos)->slot_ends_at))->toBeTrue();

    Livewire::actingAs($world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $world->selection->id])
        ->call('goTo', 6)
        ->assertSet('step', 6)
        ->assertSeeHtml('data-testid="preview-head"')
        ->assertSee('Lo carga el jefe · 2')
        ->call('goTo', 7)
        ->assertSee('; 0 al final');
});

it('SEL-27: con «Los de honorarios los carga el jefe» apagado (por omisión), «Según su plaza» elige en su turno y «Lo carga el jefe» en la ficha aplica igual', function () {
    headLoadsByPosition(false);
    $world = headWorld();
    $honorarios = honorariosTeacher($world, 'Docente Honorarios');
    $marcado = honorariosTeacher($world, 'Docente Marcado');
    $marcado->update(['loaded_by_head' => true]);

    app(RecomputeSelectionOrder::class)->handle($world->selection->fresh());

    expect(app(SettingRegistry::class)->get(HeadLoadsByPosition::SETTING)->default)->toBeFalse()
        ->and($world->entryOf($honorarios))->loaded_by_head->toBeFalse()->hasTurn()->toBeTrue()->slot_starts_at->not->toBeNull()
        ->and($world->entryOf($marcado))->loaded_by_head->toBeTrue()->hasTurn()->toBeFalse()->slot_starts_at->toBeNull();
});

it('SEL-27: en el borrador, cambiar la ficha y recalcular le da o le quita el turno', function () {
    $world = headWorld();
    $uno = $world->teacher(position: 1, name: 'Docente Uno');
    $honorarios = honorariosTeacher($world, 'Docente Honorarios');
    $recompute = fn () => app(RecomputeSelectionOrder::class)->handle($world->selection->fresh());
    $recompute();

    expect($world->entryOf($honorarios)->hasTurn())->toBeFalse();

    app(UpdateTeacher::class)->handle($honorarios, ['loaded_by_head' => false], $world->admin);
    app(UpdateTeacher::class)->handle($uno, ['loaded_by_head' => true], $world->admin);
    $recompute();

    expect($world->entryOf($honorarios))->hasTurn()->toBeTrue()->position->toBe(1)->slot_starts_at->not->toBeNull()
        ->and($world->entryOf($uno))->hasTurn()->toBeFalse()->position->toBe(0)->slot_starts_at->toBeNull();
});

it('SEL-27: al publicar no recibe aviso de turno ni la invitación de SEL-13, y después cambiar su ficha ya no cambia la cola', function () {
    Notification::fake();
    $world = headWorld();
    $world->group('A');
    $uno = $world->teacher(position: 1, name: 'Docente Uno');
    $honorarios = honorariosTeacher($world, 'Docente Honorarios');

    foreach (['uno.ficticio@gmail.com' => $uno, 'honorarios.ficticio@gmail.com' => $honorarios] as $email => $teacher) {
        $teacher->update(['email' => $email]);
        $teacher->user->forceFill(['password' => null, 'access_invited_at' => null])->save();
    }

    app(PublishSelection::class)->handle($world->selection->fresh(), $world->admin);

    Notification::assertSentTo($uno->user, SelectionTurnPublished::class);
    Notification::assertNotSentTo($honorarios->user, SelectionTurnPublished::class);
    Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
    Notification::assertSentOnDemand(AccessInvitation::class, fn (AccessInvitation $notice, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'uno.ficticio@gmail.com');

    app(UpdateTeacher::class)->handle($honorarios, ['loaded_by_head' => false], $world->admin);
    app(AdvanceSelections::class)->handle(CarbonImmutable::now());

    expect($world->entryOf($honorarios))->loaded_by_head->toBeTrue()->slot_starts_at->toBeNull()->position->toBe(0);
});

it('SEL-27: si nadie de la cola tiene turno, la selección se publica ya terminada, sin pedir hora de inicio', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $world->selection->update(['starts_at' => null]);
    $marcado = $world->teacher(name: 'Docente Marcado');
    $marcado->update(['loaded_by_head' => true]);

    expect(app(PublishSelection::class)->handle($world->selection->fresh(), $world->admin)->status)->toBe(SelectionStatus::Finished);
    Notification::assertNotSentTo($marcado->user, SelectionTurnPublished::class);
});

it('SEL-27: el reloj no le avisa ni lo pasa a la ronda extra', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $espera = $world->teacher(name: 'Docente Espera', position: 1, slotStartsAt: CarbonImmutable::now()->subHour());
    $world->selection->update(['first_round_ends_at' => CarbonImmutable::now()->subMinutes(30)]);

    app(AdvanceSelections::class)->handle(CarbonImmutable::now());

    expect($world->entryOf($head)->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($world->entryOf($espera)->status)->toBe(SelectionEntryStatus::PendingExtra)
        ->and($world->selection->fresh()->status)->toBe(SelectionStatus::ExtraRound);
    Notification::assertNotSentTo($head->user, SelectionTurnStarting::class);
    Notification::assertNotSentTo($head->user, SelectionExtraRoundScheduled::class);
});

it('SEL-27: con alguien que carga el jefe, el reloj lleva la selección de publicada a terminada sin ronda extra ni avisos para él', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Published);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $done = $world->teacher(name: 'Docente Terminó', position: 1, slotStartsAt: CarbonImmutable::now()->subHour(), entry: ['status' => SelectionEntryStatus::Done]);
    $world->selection->update(['starts_at' => $world->entryOf($done)->slot_starts_at, 'first_round_ends_at' => $world->entryOf($done)->slot_ends_at]);

    app(AdvanceSelections::class)->handle(CarbonImmutable::now());

    expect($world->selection->fresh())->status->toBe(SelectionStatus::Finished)->extra_round_starts_at->toBeNull()
        ->and($world->entryOf($head)->status)->toBe(SelectionEntryStatus::Waiting);
    Notification::assertNothingSentTo($head->user);
});

it('SEL-27: si también trae elección previa, gana la elección previa: recibe la invitación y sale como elección previa, no como «Lo carga el jefe»', function () {
    Notification::fake();
    $world = headWorld();
    $world->teacher(position: 1, name: 'Docente Uno');
    $both = $world->teacher(position: 2, name: 'Docente Ambas');
    $both->update(['loaded_by_head' => true, 'email' => 'ambas.ficticia@gmail.com']);
    $both->user->forceFill(['password' => null, 'access_invited_at' => null])->save();
    app(RecordPriorChoice::class)->handle($world->term, $world->selection->modality, $both, [['group' => $world->group('A')]], $world->admin);

    app(PublishSelection::class)->handle($world->selection->fresh(), $world->admin);

    $entry = $world->entryOf($both);
    $row = collect(app(SelectionOrderQuery::class)->forSelection($world->selection->fresh(), app(Actor::class)->forUser($world->admin)))->firstWhere('teacher_id', $both->id);
    $monitor = app(SelectionMonitorQuery::class)->for($world->selection->fresh(), CarbonImmutable::now());

    expect($entry->isPriorChoice())->toBeTrue()
        ->and($entry->isLoadedByHead())->toBeFalse()
        ->and($row)->toMatchArray(['prior' => true, 'head' => false, 'status' => 'prior_choice'])
        ->and(collect($monitor['head'])->pluck('name')->all())->toBe([])
        ->and(collect($monitor['prior'])->pluck('name')->all())->toBe(['Docente Ambas']);
    Notification::assertSentOnDemand(AccessInvitation::class, fn (AccessInvitation $notice, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ambas.ficticia@gmail.com');
});

it('SEL-27: al cancelar una selección publicada no se le avisa', function () {
    Notification::fake();
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDays(3)]);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $espera = $world->teacher(name: 'Docente Espera', position: 1, slotStartsAt: CarbonImmutable::now()->addDays(3));

    app(CancelSelection::class)->handle($world->selection->fresh(), $world->admin);

    Notification::assertSentTo($espera->user, SelectionCancelled::class);
    Notification::assertNotSentTo($head->user, SelectionCancelled::class);
});

it('SEL-27: no toma grupos por su cuenta, no se le cambia el turno y su Inicio no lo lleva a la Oferta', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $group = $world->group('A');

    expect(fn () => app(PickSelectionGroup::class)->handle($world->selection, $head, $group, $world->room('A1'), $head->user))
        ->toThrow(ValidationException::class, 'SEL-27')
        ->and(MoveSelectionTurn::refusal($world->selection->fresh(), $world->entryOf($head)))->toBe('Lo carga el jefe (SEL-27): no tiene turno.')
        ->and(app(MySelectionTurnQuery::class)->hasOpenEntry($head->user->id, $world->term))->toBeFalse()
        ->and($group->fresh()->teacher_id)->toBeNull();
});

it('SEL-27: el jefe lo elige en «Asignar a…» y le asigna el grupo', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $group = $world->group('A');
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();

    Livewire::actingAs($jefe)->test('staffing::components.selection-group-drawer', ['selectionId' => $world->selection->id])
        ->call('open', $group->id)
        ->assertSet('mode', 'assign')
        ->assertSee('Docente Del Jefe')
        ->assertSee('Lo carga el jefe')
        ->set('teacherId', $head->id)
        ->call('assign')
        ->assertHasNoErrors();

    expect($group->fresh()->teacher_id)->toBe($head->id);
});

it('SEL-27: la consulta del orden lo trae aparte con «Lo carga el jefe» y, para un compañero, solo con su nombre y ese estado (SEL-26); el drawer del orden no lo lista', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $world->entryOf($head)->update(['administrative_post' => 'Plaza de apoyo', 'auto_eval' => false]);
    $peer = $world->teacher(name: 'Docente Compañero', position: 1, slotStartsAt: CarbonImmutable::now()->addDay());
    RoleAssignment::factory()->for($peer->user)->create(['role' => Role::Docente]);

    $row = collect(app(SelectionOrderQuery::class)->forSelection($world->selection, app(Actor::class)->forUser($peer->user)))->firstWhere('teacher_id', $head->id);

    expect($row)->toMatchArray(['name' => 'Docente Del Jefe', 'status' => 'loaded_by_head', 'head' => true, 'prior' => false, 'slot' => null, 'tie' => false, 'in_turn' => false, 'detail' => false, 'criteria' => null, 'admin_post' => null, 'base_hours' => null, 'fixed' => false, 'last' => false]);

    // Decisión del usuario del 10 de diciembre de 2026: el drawer lista solo a quienes tienen turno.
    $page = Livewire::actingAs($peer->user)->test('staffing::pages.offer')->set('showOrder', true);

    expect(textOf(domOf($page->html())->querySelector('[data-testid="selection-order"]')))
        ->toContain('Docente Compañero')
        ->toContain('1 docente · turnos')
        ->not->toContain('Docente Del Jefe')
        ->not->toContain('carga el jefe')
        ->not->toContain('captura la carga');
});

it('SEL-27: el monitor los lista aparte, no los cuenta en el avance y deja invitarlos a mano', function () {
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDay(), 'published_at' => now()]);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $head->update(['email' => 'del.jefe.ficticio@gmail.com']);
    $head->user->forceFill(['password' => null, 'access_invited_at' => null])->save();
    $world->teacher(name: 'Docente Espera', position: 1, slotStartsAt: CarbonImmutable::now()->addDay());

    $monitor = app(SelectionMonitorQuery::class)->for($world->selection->fresh(), CarbonImmutable::now());

    expect(collect($monitor['rows'])->pluck('name')->all())->toBe(['Docente Espera'])
        ->and(collect($monitor['head'])->pluck('name')->all())->toBe(['Docente Del Jefe'])
        ->and($monitor['total'])->toBe(1)
        ->and($monitor['waiting'])->toBe(1)
        ->and(collect($monitor['access']['missing'])->firstWhere('teacher_id', $head->id)['resendable'])->toBeTrue();

    Livewire::actingAs($world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $world->selection->id])
        ->assertSeeHtml('data-testid="monitor-head"')
        ->assertSeeHtml('data-testid="monitor-resend-'.$head->id.'"');

    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $world->department->id])->create();
    Livewire::actingAs($jefe)->test('staffing::pages.offer')->assertSee('1 docentes en la cola.');
});

it('SEL-27: en su «Oferta Académica» quien carga el jefe ve un aviso en lugar de la barra del turno; quien tiene turno sigue viendo su barra', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    $peer = $world->teacher(name: 'Docente Con Turno', position: 1, slotStartsAt: CarbonImmutable::now()->addDay());

    foreach ([$head, $peer] as $teacher) {
        RoleAssignment::factory()->for($teacher->user)->create(['role' => Role::Docente]);
    }

    Livewire::actingAs($head->user)->test('staffing::pages.offer')
        ->assertSeeHtml('data-testid="selection-head-loaded"')
        ->assertSee('Su carga la captura la jefatura de su departamento')
        ->assertSeeHtml('data-testid="selection-order-open"')
        ->assertDontSeeHtml('data-testid="selection-turn-bar"');

    Livewire::actingAs($head->user)->test('staffing::components.selection-group-drawer', ['selectionId' => $world->selection->id])
        ->call('open', $world->group('A')->id)
        ->assertSee('Su carga la captura la jefatura de su departamento: su jefe de departamento o el JPD le asignan sus grupos.')
        ->assertDontSee('Solo puede elegir en su turno.');

    Livewire::actingAs($peer->user)->test('staffing::pages.offer')
        ->assertSeeHtml('data-testid="selection-turn-bar"')
        ->assertSeeHtml('data-testid="selection-my-slot"')
        ->assertDontSeeHtml('data-testid="selection-head-loaded"');
});

it('SEL-27: en la «Oferta» de la selección, quien carga el jefe ve su grupo como «Tu grupo» y nada lo invita a tomar o soltar un grupo', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $head = headEntryTeacher($world, 'Docente Del Jefe');
    RoleAssignment::factory()->for($head->user)->create(['role' => Role::Docente]);
    $own = $world->group('A', [[1, '09:00', '10:00']], attributes: ['teacher_id' => $head->id]);
    $free = $world->group('B', [[2, '09:00', '10:00']]);
    $clash = $world->group('C', [[1, '09:00', '10:00']]);

    $page = Livewire::actingAs($head->user)->test('staffing::pages.offer')
        ->assertSet('picks', 'mios')
        ->assertSeeHtml('data-testid="selection-head-loaded"')
        ->assertSeeHtml('data-testid="selection-order-open"')
        ->assertDontSeeHtml('data-testid="selection-turn-bar"');
    $card = domOf($page->html())->querySelector('[data-testid="selection-card-'.$own->id.'"]');

    expect($card?->getAttribute('data-state'))->toBe('mine')
        ->and(textOf($card))->toContain('Su grupo');

    $drawer = Livewire::actingAs($head->user)->test('staffing::components.selection-group-drawer', ['selectionId' => $world->selection->id]);

    foreach ([$own, $free, $clash] as $group) {
        $drawer->call('open', $group->id)
            ->assertSee('Su carga la captura la jefatura de su departamento: su jefe de departamento o el JPD le asignan sus grupos.')
            ->assertDontSee('Solo puede elegir en su turno.')
            ->assertDontSee('Puede tomarla')
            ->assertDontSee('Elimina esa selección para tomar este.')
            ->assertDontSee('eliminar esta selección')
            ->assertDontSeeHtml('data-testid="selection-take"')
            ->assertDontSeeHtml('data-testid="selection-release"');
    }

    $drawer->call('open', $own->id)->assertSee('Su grupo');
});

describe('con los turnos que mueve el administrador (SEL-25, SEL-28 a SEL-30)', function () {
    it('SEL-27: aunque su renglón trajera horas, no es el primer turno, no está en su turno, no vence y no recibe avisos', function () {
        Notification::fake();
        $world = SelectionWorld::create(SelectionStatus::Published);
        $head = $world->teacher(name: 'Docente Del Jefe', slotStartsAt: CarbonImmutable::now()->subMinutes(5), entry: ['loaded_by_head' => true, 'position' => 0]);
        $peer = $world->teacher(name: 'Docente Con Turno', slotStartsAt: CarbonImmutable::now()->addMinutes(5), position: 1);
        $world->selection->update(['starts_at' => CarbonImmutable::now()->addMinutes(5), 'first_round_ends_at' => CarbonImmutable::now()->addMinutes(35)]);

        expect(RecomputeSelectionOrder::firstTurnStart($world->selection)?->equalTo($world->entryOf($peer)->slot_starts_at))->toBeTrue()
            ->and(app(SelectionTurnQuery::class)->entriesInTurn($world->selection, CarbonImmutable::now()))->toHaveCount(0);

        app(AdvanceSelections::class)->handle(CarbonImmutable::now());

        expect($world->selection->fresh()->status)->toBe(SelectionStatus::Published);
        Notification::assertSentTo($peer->user, SelectionTurnStarting::class);
        Notification::assertNotSentTo($head->user, SelectionTurnStarting::class);

        $world->selection->update(['status' => SelectionStatus::Running]);
        $world->entryOf($head)->update(['slot_starts_at' => CarbonImmutable::now()->subHour(), 'slot_ends_at' => CarbonImmutable::now()->subMinutes(30)]);
        app(AdvanceSelections::class)->handle(CarbonImmutable::now());

        expect($world->entryOf($head))->status->toBe(SelectionEntryStatus::Waiting)->notified_start_at->toBeNull();
    });

    it('SEL-27: «Turnos del día» no lo pone en ningún día, ni para intercambiar ni entre las credenciales, y no se le alarga ni intercambia el turno', function () {
        $this->travelTo(CarbonImmutable::parse('2027-01-04 09:05', 'America/Ciudad_Juarez'));
        $world = SelectionWorld::create(SelectionStatus::Running);
        $head = $world->teacher(name: 'Docente Del Jefe', slotStartsAt: CarbonImmutable::now()->addMinutes(30), entry: ['loaded_by_head' => true, 'position' => 0]);
        $peer = $world->teacher(name: 'Docente Con Turno', slotStartsAt: CarbonImmutable::now()->addHour(), position: 1);

        foreach ([$head, $peer] as $teacher) {
            $teacher->forceFill(['institutional_email' => Str::slug($teacher->name, '.').'@cdjuarez.tecnm.mx'])->save();
            $teacher->user->forceFill(['password' => null, 'last_login_at' => null])->save();
        }

        $day = app(SelectionDayQuery::class)->for($world->selection, '', CarbonImmutable::now());
        $names = fn (array $rows): array => array_column($rows, 'name');

        expect($names($day['rows']))->toBe(['Docente Con Turno'])
            ->and(collect($day['turns'])->flatMap(fn (array $turn): array => $names($turn['teachers']))->all())->toBe(['Docente Con Turno'])
            ->and([...$names($day['credentials']['to_send']), ...$names($day['credentials']['already_sent']), ...$names($day['credentials']['blocked'])])->toBe(['Docente Con Turno'])
            ->and(ExtendSelectionTurn::refusal($world->selection, $world->entryOf($head)))->toBe('Lo carga el jefe (SEL-27): no tiene turno.')
            ->and(SwapSelectionTurns::refusal($world->selection, $world->entryOf($head)))->toBe('Lo carga el jefe (SEL-27): no tiene turno.')
            ->and(fn () => app(SwapSelectionTurns::class)->handle($world->entryOf($peer), $world->entryOf($head), $world->admin))->toThrow(ValidationException::class, 'Lo carga el jefe (SEL-27): no tiene turno.');

        Livewire::actingAs($world->admin)->test('staffing::components.selection-day', ['selectionId' => $world->selection->id])
            ->call('askCredentials', $head->id)
            ->assertNotFound();
    });
});

describe('con el orden fijo del departamento (SEL-22)', function () {
    beforeEach(function () {
        $this->world = SelectionWorld::create(SelectionStatus::Draft);
        $this->start = CarbonImmutable::now('America/Ciudad_Juarez')->addDays(2)->setTime(8, 0);
        $this->listed = honorariosTeacher($this->world, 'Docente Listada', honorarios: false);
        $this->honorarios = honorariosTeacher($this->world, 'Docente Honorarios');
    });

    it('SEL-27: el orden fijo manda sobre «Según su plaza»: la docente de honorarios que viene en él conserva su turno y se publica', function () {
        Notification::fake();
        headFixedOrder($this->world, [$this->listed, $this->honorarios], $this->start);

        $published = app(PublishSelection::class)->handle($this->world->selection->fresh(), $this->world->admin);

        expect($published->status)->toBe(SelectionStatus::Published)
            ->and($this->world->entryOf($this->honorarios))
            ->loaded_by_head->toBeFalse()
            ->hasTurn()->toBeTrue()
            ->position->toBe(2)
            ->and($this->world->entryOf($this->honorarios)->slot_starts_at->equalTo($this->start->addMinutes(40)))->toBeTrue();
        Notification::assertSentTo($this->honorarios->user, SelectionTurnPublished::class);
    });

    it('SEL-27: el paquete no acepta con turno a quien su ficha dice «Lo carga el jefe»', function () {
        $this->honorarios->update(['loaded_by_head' => true]);

        expect(fn () => headFixedOrder($this->world, [$this->listed, $this->honorarios], $this->start))
            ->toThrow(ValidationException::class, 'Docente Honorarios lo carga el jefe (SEL-27): no lleva turno; quítelo del orden o cambie su ficha a «Elige en su turno» o «Según su plaza».');
    });

    it('SEL-27: la docente de honorarios del departamento que no viene en el orden entra a la cola sin turno y no gasta un turno', function () {
        headFixedOrder($this->world, [$this->listed], $this->start);

        expect($this->world->entryOf($this->honorarios))->loaded_by_head->toBeTrue()->slot_starts_at->toBeNull()->position->toBe(0)
            ->and($this->world->entryOf($this->listed))->position->toBe(1)->hasTurn()->toBeTrue()
            ->and($this->world->selection->fresh()->first_round_ends_at->equalTo($this->start->addMinutes(40)))->toBeTrue();
    });

    it('SEL-27: si en el borrador la ficha de alguien con turno pasa a «Lo carga el jefe», un cambio de elección previa de otro docente no falla; publicar se rechaza nombrándolo', function () {
        headFixedOrder($this->world, [$this->listed], $this->start);
        app(UpdateTeacher::class)->handle($this->listed, ['loaded_by_head' => true], $this->world->admin);
        $other = Teacher::factory()->create(['name' => 'Docente De Otro Departamento']);
        PriorChoice::query()->create([
            'term_id' => $this->world->term->id, 'modality_id' => $this->world->selection->modality_id, 'teacher_id' => $other->id,
            'recorded_by' => $this->world->admin->id, 'recorded_at' => now(), 'department_ids' => [Department::factory()->create()->id],
        ]);

        expect(app(RemovePriorChoice::class)->handle($this->world->term, $this->world->selection->modality, $other, $this->world->admin))->toBeTrue()
            ->and($this->world->entryOf($this->listed)->hasTurn())->toBeTrue();

        expect(fn () => app(PublishSelection::class)->handle($this->world->selection->fresh(), $this->world->admin))
            ->toThrow(ValidationException::class, 'Docente Listada tiene turno en el orden fijo del departamento (SEL-22) y su ficha dice que lo carga el jefe (SEL-27): vuelva a cargar el orden sin él o cambie su ficha a «Elige en su turno» o «Según su plaza».');

        expect($this->world->selection->fresh()->status)->toBe(SelectionStatus::Draft);
    });
});

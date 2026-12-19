<?php

use App\Modules\Core\Authorization\AssignmentScope;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\HeldPositionMail;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\CancelSelection;
use App\Modules\Staffing\Actions\Selection\InviteSelectionTeachers;
use App\Modules\Staffing\Actions\Selection\PublishSelection;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Jobs\InviteSelectionTeachersJob;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\PriorChoiceHoursPending;
use App\Modules\Staffing\Notifications\SelectionCancelled;
use App\Modules\Staffing\Notifications\SelectionExtraRoundScheduled;
use App\Modules\Staffing\Notifications\SelectionFinishedWithPending;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Notifications\SelectionTurnStarting;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\SentMessage;
use Tests\Support\Staffing\SelectionWorld;

/*
| CE-03 «Envíos de correo» en el orden de selección (1.160; reemplazó a SEL-24 y su parámetro
| `staffing.selection_mail_automatic`): cada aviso de la selección y la invitación al publicar tienen su envío, apagado
| por omisión (D1). Apagado, su correo no sale; la campana, las marcas de aviso y la invitación a mano siguen igual, y
| al encenderlo no se reenvía nada. Nombres y correos ficticios.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function selectionMailsTo(string $address): int
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->filter(fn (SentMessage $message): bool => $message->getOriginalMessage()->getTo()[0]->getAddress() === $address)
        ->count();
}

function selectionBellsOf(User $user, string $notice): int
{
    return DatabaseNotification::query()->where('notifiable_id', $user->id)->where('type', $notice)->count();
}

function selectionMailClockAt(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-01-04 {$time}", 'America/Ciudad_Juarez');
}

/**
 * Corre el reloj de la selección a esa hora del lunes 4 de enero de 2027.
 *
 * @return array{advanced: int, notices: int}
 */
function selectionMailAdvance(string $time): array
{
    CarbonImmutable::setTestNow(selectionMailClockAt($time));

    return app(AdvanceSelections::class)->handle(selectionMailClockAt($time));
}

/**
 * Selección publicada del lunes 4 de enero de 2027 con un solo turno, de 09:00 a 09:30, de una docente con correo
 * institucional.
 *
 * @return array{0: Selection, 1: SelectionEntry, 2: User}
 */
function selectionMailClock(): array
{
    $selection = Selection::factory()->create([
        'status' => SelectionStatus::Published,
        'starts_at' => selectionMailClockAt('09:00'),
        'published_at' => selectionMailClockAt('08:00')->subDay(),
        'window_starts' => '09:00',
        'window_ends' => '14:00',
        'weekdays' => [1, 2, 3, 4, 5],
        'slot_minutes' => 30,
        'first_round_ends_at' => selectionMailClockAt('09:30'),
    ]);
    $user = User::factory()->withRole(Role::Docente)->create(['email' => 'nora.ficticia@cdjuarez.tecnm.mx']);
    $entry = SelectionEntry::factory()->for($selection)->create([
        'teacher_id' => Teacher::factory()->create(['user_id' => $user->id])->id,
        'slot_starts_at' => selectionMailClockAt('09:00'),
        'slot_ends_at' => selectionMailClockAt('09:30'),
    ]);

    return [$selection, $entry, $user];
}

it('CE-03: el orden de selección ya no tiene parámetro de correo en «Parámetros»; cada aviso trae su envío', function () {
    $registry = app(SettingRegistry::class);

    expect($registry->find('staffing.selection_mail_automatic'))->toBeNull()
        ->and($registry->find('staffing.notify_teacher_on_assignment'))->toBeNull();
});

it('CE-03: cada aviso de la familia del orden de selección pide su correo, pero sale solo con su envío encendido; la campana sigue', function (Closure $make, string $dispatch) {
    $user = User::factory()->create(['email' => 'lucia.prueba@cdjuarez.tecnm.mx']);
    $notice = $make();

    expect($notice->via($user))->toBe(['database', 'mail'])
        ->and($notice->mailDispatch())->toBe($dispatch)
        ->and(MailDispatches::allowsMail($notice))->toBeFalse();

    mailDispatchOn($dispatch);

    expect(MailDispatches::allowsMail($notice))->toBeTrue();
})->with([
    'su turno al publicar' => [fn () => new SelectionTurnPublished('term', 'modality', 'Sistemas y Computación', CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(30)), 'staffing.selection_turn_published'],
    'su turno cambió' => [fn () => new SelectionTurnPublished('term', 'modality', 'Sistemas y Computación', CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(30), SelectionTurnPublished::CHANGED), 'staffing.selection_turn_changed'],
    '10 minutos antes' => [fn () => new SelectionTurnStarting('term', 'modality', CarbonImmutable::now(), false), 'staffing.selection_turn_starting'],
    'al empezar' => [fn () => new SelectionTurnStarting('term', 'modality', CarbonImmutable::now(), true), 'staffing.selection_turn_starting'],
    'la ronda extra' => [fn () => new SelectionExtraRoundScheduled('term', 'modality', CarbonImmutable::now()), 'staffing.selection_extra_round'],
    'la cancelación' => [fn () => new SelectionCancelled('term', 'modality', 'Sistemas y Computación', CarbonImmutable::now()), 'staffing.selection_cancelled'],
    'confirma tus horas' => [fn () => new PriorChoiceHoursPending('term', 'modality', 'Sistemas y Computación', 20, 12), 'staffing.selection_prior_choice_hours'],
    'los pendientes al jefe' => [fn () => new SelectionFinishedWithPending('term', 'modality', 'Sistemas y Computación', 'selection-id', ['Docente Uno Ficticio']), 'staffing.selection_finished_pending'],
]);

it('CE-03: los pendientes al buzón del puesto del jefe piden su correo y siguen a su envío', function () {
    $notice = (new SelectionFinishedWithPending('term', 'modality', 'Sistemas y Computación', 'selection-id', ['Docente Uno Ficticio']))
        ->addressedTo(Role::JefeDepartamento, new AssignmentScope(Role::JefeDepartamento, null, 'department-id', null, 'modality-id'));

    expect($notice->via(User::factory()->create()))->toContain('mail')
        ->and(MailDispatches::allowsMail($notice))->toBeFalse();

    mailDispatchOn('staffing.selection_finished_pending');

    expect(MailDispatches::allowsMail($notice))->toBeTrue();
});

it('CE-03: al publicar siempre se encola la invitación de SEL-13; el correo de su hora sale solo con su envío encendido y la campana, siempre', function (bool $on) {
    Queue::fake([InviteSelectionTeachersJob::class]);
    $on && mailDispatchOn('staffing.selection_turn_published');
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $world->term->update(['starts_on' => now()->addMonth()->toDateString(), 'ends_on' => now()->addMonths(6)->toDateString()]);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDays(3)->setTime(9, 0)]);
    $world->group('A');
    $teacher = $world->teacher(name: 'Nora Ficticia', slotStartsAt: CarbonImmutable::now()->addDays(3));
    $teacher->user->update(['email' => 'nora.ficticia@cdjuarez.tecnm.mx']);

    app(PublishSelection::class)->handle($world->selection, $world->admin);

    Queue::assertPushed(InviteSelectionTeachersJob::class);
    expect(selectionBellsOf($teacher->user, SelectionTurnPublished::class))->toBe(1)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe($on ? 1 : 0);
})->with(['encendido' => true, 'apagado' => false]);

it('CE-03 y SEL-13: con la invitación al publicar apagada, el trabajo no invita ni marca a nadie y lo deja en la bitácora; encendida, invita', function () {
    $world = SelectionWorld::create(SelectionStatus::Published);
    $teacher = $world->teacher(name: 'Nora Ficticia', slotStartsAt: CarbonImmutable::now()->addDay());
    $teacher->update(['institutional_email' => 'nora.ficticia@cdjuarez.tecnm.mx', 'email' => null]);
    $teacher->user->forceFill(['password' => null, 'access_invited_at' => null])->save();

    expect(app(InviteSelectionTeachers::class)->handle($world->selection, $world->admin))->toBe(['invited' => 0, 'skipped' => 0, 'without_email' => 0, 'failed' => []])
        ->and($teacher->user->fresh()->access_invited_at)->toBeNull()
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(0);

    $log = Activity::query()->where('event', 'selection_teachers_not_invited')->sole();
    expect(Activity::query()->where('event', 'selection_teachers_invited')->count())->toBe(0)
        ->and($log->description)->toBe('No invitó a la cola a activar su acceso: el envío «Invitación al publicar la orden de selección» está apagado en Correos y colas')
        ->and($log->properties['dispatch_off'])->toBeTrue();

    mailDispatchOn('staffing.selection_invitation');

    expect(app(InviteSelectionTeachers::class)->handle($world->selection, $world->admin)['invited'])->toBe(1)
        ->and($teacher->user->fresh()->access_invited_at)->not->toBeNull()
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(MailLog::query()->where('dispatch', 'staffing.selection_invitation')->count())->toBe(1);
});

it('CE-03: con su envío apagado, los avisos de su turno llegan solo a la campana, las marcas se escriben igual y al encenderlo no se reenvía nada', function () {
    [, $entry, $user] = selectionMailClock();

    selectionMailAdvance('08:50');
    selectionMailAdvance('09:00');

    expect($entry->fresh()->notified_soon_at)->not->toBeNull()
        ->and($entry->fresh()->notified_start_at)->not->toBeNull()
        ->and(selectionBellsOf($user, SelectionTurnStarting::class))->toBe(2)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(0);

    mailDispatchOn('staffing.selection_turn_starting');

    expect(selectionMailAdvance('09:05'))->toBe(['advanced' => 0, 'notices' => 0])
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(0);
});

it('CE-03: con su envío encendido, el aviso de que su turno empieza sale por correo', function () {
    mailDispatchOn('staffing.selection_turn_starting');
    [, , $user] = selectionMailClock();

    selectionMailAdvance('08:50');

    expect(selectionBellsOf($user, SelectionTurnStarting::class))->toBe(1)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(1);
});

it('CE-03: con sus envíos apagados, el aviso de la ronda extra y el de pendientes al jefe llegan solo a la campana, sin correo en espera', function () {
    [$selection, $entry, $user] = selectionMailClock();
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $selection->department_id])->create(['email' => 'jefe.ficticio@cdjuarez.tecnm.mx']);

    selectionMailAdvance('09:30');

    expect($entry->fresh()->notified_extra_at)->not->toBeNull()
        ->and(selectionBellsOf($user, SelectionExtraRoundScheduled::class))->toBe(1);

    selectionMailAdvance('10:30');

    expect($selection->fresh()->status)->toBe(SelectionStatus::Finished)
        ->and(selectionBellsOf($jefe, SelectionFinishedWithPending::class))->toBe(1)
        ->and(HeldPositionMail::query()->count())->toBe(0)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(0)
        ->and(selectionMailsTo('jefe.ficticio@cdjuarez.tecnm.mx'))->toBe(0);
});

it('CE-03: la cancelación llega a la campana y por correo solo con su envío encendido', function (bool $on) {
    $on && mailDispatchOn('staffing.selection_cancelled');
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDay(), 'published_at' => now()]);
    $teacher = $world->teacher(name: 'Nora Ficticia', slotStartsAt: CarbonImmutable::now()->addDay());
    $teacher->user->update(['email' => 'nora.ficticia@cdjuarez.tecnm.mx']);

    app(CancelSelection::class)->handle($world->selection, $world->admin);

    expect(selectionBellsOf($teacher->user, SelectionCancelled::class))->toBe(1)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe($on ? 1 : 0);
})->with(['encendido' => true, 'apagado' => false]);

describe('CE-03: la invitación a mano desde el monitor', function () {
    beforeEach(function () {
        $this->world = SelectionWorld::create(SelectionStatus::Published);
        $this->world->selection->update(['starts_at' => CarbonImmutable::now()->addDay(), 'published_at' => now()]);
        $this->invitee = function (string $name, string $email, array $user = []): Teacher {
            $teacher = $this->world->teacher(name: $name, slotStartsAt: CarbonImmutable::now()->addDay(), position: SelectionEntry::query()->count() + 1);
            $teacher->update(['institutional_email' => $email]);
            $teacher->user->forceFill(['password' => null, 'access_invited_at' => null, ...$user])->save();

            return $teacher->refresh();
        };
    });

    it('SEL-13: «Enviar invitación» a quien nunca se invitó y «Reenviar invitación», con la fecha de la última, a quien ya se invitó y no tiene acceso', function () {
        $never = ($this->invitee)('Ana Nunca Ficticia', 'ana.nunca@cdjuarez.tecnm.mx');
        $current = ($this->invitee)('Beto Vigente Ficticio', 'beto.vigente@cdjuarez.tecnm.mx', ['access_invited_at' => now()->subDay()]);
        $expired = ($this->invitee)('Carla Vencida Ficticia', 'carla.vencida@cdjuarez.tecnm.mx', ['access_invited_at' => now()->subDays(8)]);
        $inside = ($this->invitee)('Dario Con Acceso Ficticio', 'dario.acceso@cdjuarez.tecnm.mx', ['password' => bcrypt('secreta-ficticia')]);
        $last = fn (Teacher $teacher): string => 'Última invitación: '.$teacher->user->access_invited_at->locale('es')->isoFormat('D MMM, H:mm');

        $dom = domOf(Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id]));

        expect(textOf($dom->querySelector('[data-testid="monitor-resend-'.$never->id.'"]')))->toBe('Enviar invitación')
            ->and(textOf($dom->querySelector('[data-testid="monitor-access-'.$never->id.'"]')))->not->toContain('Última invitación')
            ->and(textOf($dom->querySelector('[data-testid="monitor-resend-'.$current->id.'"]')))->toBe('Reenviar invitación')
            ->and(textOf($dom->querySelector('[data-testid="monitor-access-'.$current->id.'"]')))->toContain($last($current))
            ->and(textOf($dom->querySelector('[data-testid="monitor-resend-'.$expired->id.'"]')))->toBe('Reenviar invitación')
            ->and(textOf($dom->querySelector('[data-testid="monitor-access-'.$expired->id.'"]')))->toContain($last($expired))
            ->and($dom->querySelector('[data-testid="monitor-access-'.$inside->id.'"]'))->toBeNull()
            ->and($dom->querySelector('[data-testid="monitor-resend-'.$inside->id.'"]'))->toBeNull();
    });

    it('CE-03: con la invitación al publicar apagada, el monitor lo dice y el admin invita a mano desde el monitor y la ficha (envío core.access_invitation)', function () {
        mailDispatchOn('core.access_invitation');
        $nora = ($this->invitee)('Nora Ficticia', 'nora.ficticia@cdjuarez.tecnm.mx');

        $page = Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
            ->assertSee('La invitación al publicar está apagada en «Correos y colas»: Nexus no invita por su cuenta.')
            ->call('resendInvitation', $nora->id);

        expect(lastToastOf($page))->type->toBe('success')->title->toBe('Invitación enviada')
            ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(1)
            ->and($nora->user->fresh()->access_invited_at)->not->toBeNull()
            ->and(MailLog::query()->where('dispatch', 'core.access_invitation')->count())->toBe(1);

        $page->call('resendInvitation', $nora->id);

        expect(lastToastOf($page))->title->toBe('Invitación reenviada')
            ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(2);

        Livewire::actingAs($this->world->admin)->test('faculty::pages.teacher', ['teacher' => $nora->id])->call('resendInvitation');

        expect(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(3);
    });

    it('CE-03: con la invitación al publicar encendida, el monitor dice a quién invita al publicar', function () {
        mailDispatchOn('staffing.selection_invitation');

        Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
            ->assertSee('Al publicar se invita a quien no tiene acceso')
            ->assertDontSee('La invitación al publicar está apagada');
    });
});

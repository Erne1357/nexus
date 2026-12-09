<?php

use App\Modules\Core\Authorization\AssignmentScope;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\HeldPositionMail;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Actions\Selection\CancelSelection;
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
use App\Modules\Staffing\Rules\SelectionMail;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Symfony\Component\Mailer\SentMessage;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-24 (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): el parámetro
| `staffing.selection_mail_automatic`, encendido por omisión, decide si el orden de selección manda correo por su cuenta.
| Apagado, al publicar no sale la invitación de SEL-13 y ningún aviso de la selección va por correo; la campana, las
| marcas de aviso y la invitación a mano siguen igual. Nombres y correos ficticios.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function selectionMailAutomatic(bool $automatic): void
{
    Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => SelectionMail::SETTING], ['value' => $automatic]);
}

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

it('SEL-24: el parámetro está en «Parámetros › Asignación docente», encendido por omisión, y solo lo cambia quien cambia los demás parámetros', function () {
    $definition = app(SettingRegistry::class)->get(SelectionMail::SETTING);
    $admin = User::factory()->admin()->create();
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();
    $docente = User::factory()->withRole(Role::Docente)->create();

    expect($definition->module)->toBe('staffing')
        ->and($definition->default)->toBeTrue()
        ->and($definition->label)->toBe('Correos automáticos del orden de selección')
        ->and($definition->help)->toBe('Apagado, Nexus no manda por su cuenta las invitaciones ni ningún aviso del orden de selección por correo, ni a docentes ni a jefaturas, ni el correo al docente cuando la jefatura cambia sus grupos; la campana sigue igual y el administrador invita a cada docente desde el monitor.')
        ->and(SelectionMail::automatic())->toBeTrue()
        ->and($admin->can('update', [Setting::class, $definition]))->toBeTrue()
        ->and($jefe->can('update', [Setting::class, $definition]))->toBeFalse()
        ->and($docente->can('update', [Setting::class, $definition]))->toBeFalse();

    Livewire::actingAs($jefe)->test('core::pages.settings')->assertForbidden();

    expect(SelectionMail::automatic())->toBeTrue();

    Livewire::actingAs($admin)->test('core::pages.settings')
        ->set('values.staffing__selection_mail_automatic', false)
        ->call('save', 'staffing')
        ->assertHasNoErrors();

    expect(SelectionMail::automatic())->toBeFalse();
});

it('SEL-24: apagado, ningún aviso de la familia del orden de selección va por correo y la campana sigue', function (Closure $make) {
    $user = User::factory()->create(['email' => 'lucia.prueba@cdjuarez.tecnm.mx']);
    $notice = $make();

    expect($notice->via($user))->toBe(['database', 'mail']);

    selectionMailAutomatic(false);

    expect($notice->via($user))->toBe(['database']);
})->with([
    'su turno al publicar' => [fn () => new SelectionTurnPublished('term', 'modality', 'Sistemas y Computación', CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(30))],
    '10 minutos antes' => [fn () => new SelectionTurnStarting('term', 'modality', CarbonImmutable::now(), false)],
    'al empezar' => [fn () => new SelectionTurnStarting('term', 'modality', CarbonImmutable::now(), true)],
    'la ronda extra' => [fn () => new SelectionExtraRoundScheduled('term', 'modality', CarbonImmutable::now())],
    'la cancelación' => [fn () => new SelectionCancelled('term', 'modality', 'Sistemas y Computación', CarbonImmutable::now())],
    'confirma tus horas' => [fn () => new PriorChoiceHoursPending('term', 'modality', 'Sistemas y Computación', 20, 12)],
    'los pendientes al jefe' => [fn () => new SelectionFinishedWithPending('term', 'modality', 'Sistemas y Computación', 'selection-id', ['Docente Uno Ficticio'])],
    'los pendientes al buzón del puesto del jefe' => [fn () => (new SelectionFinishedWithPending('term', 'modality', 'Sistemas y Computación', 'selection-id', ['Docente Uno Ficticio']))
        ->addressedTo(Role::JefeDepartamento, new AssignmentScope(Role::JefeDepartamento, null, 'department-id', null, 'modality-id'))],
]);

it('SEL-24: al publicar, la invitación de SEL-13 y el correo de su hora salen solo con el parámetro encendido; la campana, siempre', function (bool $automatic) {
    Queue::fake([InviteSelectionTeachersJob::class]);
    selectionMailAutomatic($automatic);
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $world->term->update(['starts_on' => now()->addMonth()->toDateString(), 'ends_on' => now()->addMonths(6)->toDateString()]);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDays(3)->setTime(9, 0)]);
    $world->group('A');
    $teacher = $world->teacher(name: 'Nora Ficticia', slotStartsAt: CarbonImmutable::now()->addDays(3));
    $teacher->user->update(['email' => 'nora.ficticia@cdjuarez.tecnm.mx']);

    app(PublishSelection::class)->handle($world->selection, $world->admin);

    $automatic ? Queue::assertPushed(InviteSelectionTeachersJob::class) : Queue::assertNotPushed(InviteSelectionTeachersJob::class);
    expect(selectionBellsOf($teacher->user, SelectionTurnPublished::class))->toBe(1)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe($automatic ? 1 : 0);
})->with(['encendido' => true, 'apagado' => false]);

it('SEL-24: apagado, los avisos de su turno llegan solo a la campana, las marcas se escriben igual y al encenderlo no se reenvía nada', function () {
    selectionMailAutomatic(false);
    [, $entry, $user] = selectionMailClock();

    selectionMailAdvance('08:50');
    selectionMailAdvance('09:00');

    expect($entry->fresh()->notified_soon_at)->not->toBeNull()
        ->and($entry->fresh()->notified_start_at)->not->toBeNull()
        ->and(selectionBellsOf($user, SelectionTurnStarting::class))->toBe(2)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(0);

    selectionMailAutomatic(true);

    expect(selectionMailAdvance('09:05'))->toBe(['advanced' => 0, 'notices' => 0])
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(0);
});

it('SEL-24: apagado, el aviso de la ronda extra y el de pendientes al jefe llegan solo a la campana, sin correo en espera', function () {
    selectionMailAutomatic(false);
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

it('SEL-24: apagado, la cancelación llega solo a la campana', function () {
    selectionMailAutomatic(false);
    $world = SelectionWorld::create(SelectionStatus::Published);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDay(), 'published_at' => now()]);
    $teacher = $world->teacher(name: 'Nora Ficticia', slotStartsAt: CarbonImmutable::now()->addDay());
    $teacher->user->update(['email' => 'nora.ficticia@cdjuarez.tecnm.mx']);

    app(CancelSelection::class)->handle($world->selection, $world->admin);

    expect(selectionBellsOf($teacher->user, SelectionCancelled::class))->toBe(1)
        ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(0);
});

describe('SEL-24: la invitación a mano desde el monitor', function () {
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

    it('SEL-24: «Enviar invitación» a quien nunca se invitó y «Reenviar invitación», con la fecha de la última, a quien ya se invitó y no tiene acceso', function () {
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

    it('SEL-24: apagado, el admin invita a mano desde el monitor y desde la ficha, y el correo sale', function () {
        selectionMailAutomatic(false);
        $nora = ($this->invitee)('Nora Ficticia', 'nora.ficticia@cdjuarez.tecnm.mx');

        $page = Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
            ->call('resendInvitation', $nora->id);

        expect(lastToastOf($page))->type->toBe('success')->title->toBe('Invitación enviada')
            ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(1)
            ->and($nora->user->fresh()->access_invited_at)->not->toBeNull();

        $page->call('resendInvitation', $nora->id);

        expect(lastToastOf($page))->title->toBe('Invitación reenviada')
            ->and(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(2);

        Livewire::actingAs($this->world->admin)->test('faculty::pages.teacher', ['teacher' => $nora->id])->call('resendInvitation');

        expect(selectionMailsTo('nora.ficticia@cdjuarez.tecnm.mx'))->toBe(3);
    });
});

<?php

use App\Modules\Core\Actions\DeliverHeldPositionMail;
use App\Modules\Core\Actions\NotifyHolders;
use App\Modules\Core\Actions\RecordMail;
use App\Modules\Core\Actions\ReleaseHeldPositionMails;
use App\Modules\Core\Actions\SavePositionMailbox;
use App\Modules\Core\Actions\SendAccessInvitation;
use App\Modules\Core\Actions\ToggleMailDispatch;
use App\Modules\Core\Authorization\AssignmentScope;
use App\Modules\Core\Enums\MailStatus;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\HeldPositionMail;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\HasMailDispatch;
use App\Modules\Core\Notifications\NexusNotification;
use App\Modules\Core\Notifications\NotificationMessage;
use App\Modules\Core\Notifications\PasswordResetLink;
use App\Modules\Core\Notifications\PositionNotice;
use App\Modules\Core\Notifications\PositionRef;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Core\Settings\SettingRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification as Notify;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\SentMessage;

/*
| CE-03 «Envíos de correo» (1.160; D1 y D4 del 11 de diciembre de 2026, confirmadas): cada correo pertenece a un envío
| que declara su módulo, y sale solo si su envío está encendido. Se decide al mandar, también al salir de la cola; la
| campana no se toca. Un aviso que no dice de qué envío es nunca sale por correo. Nombres y correos ficticios.
*/

/** Un aviso cualquiera de un envío declarado, por la campana y por correo. */
final class MailDispatchProbeNotice extends Notification implements HasMailDispatch
{
    public function __construct(private readonly string $dispatch = 'staffing.teacher_assignment_changed') {}

    public function mailDispatch(): string
    {
        return $this->dispatch;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->metadata(MailDispatches::HEADER, $this->dispatch)->subject('Aviso de prueba')->line('Algo cambió.');
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return ['title' => 'Aviso de prueba'];
    }
}

/** El mismo aviso, pero su correo sale de la cola. */
final class QueuedMailDispatchProbeNotice extends Notification implements HasMailDispatch, ShouldQueue
{
    use Queueable;

    public function mailDispatch(): string
    {
        return 'staffing.teacher_assignment_changed';
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Aviso en cola')->line('Algo cambió.');
    }
}

/** Un aviso de puesto (CE-02) del envío «Aviso de validación abierta». */
final class MailDispatchPositionProbe extends NexusNotification implements HasMailDispatch, PositionNotice
{
    public function mailDispatch(): string
    {
        return 'catalog_validation.opened';
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->positionChannels() ?? ['database'];
    }

    public function position(): ?PositionRef
    {
        return $this->holderPosition();
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(title: 'Aviso del puesto', body: 'Texto.', icon: 'o-bell', route: 'home');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->metadata(MailDispatches::HEADER, $this->mailDispatch())->subject('Aviso del puesto')->line('Texto.');
    }
}

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx', 'nexus.institutional_email_domains' => ['cdjuarez.tecnm.mx']]);
});

function dispatchMailsTo(string $address): int
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->filter(fn (SentMessage $message): bool => $message->getOriginalMessage()->getTo()[0]->getAddress() === $address)
        ->count();
}

it('CE-03: con el envío apagado no sale el correo y la campana sí', function () {
    $user = User::factory()->create(['email' => 'docente.uno@cdjuarez.tecnm.mx']);

    $user->notify(new MailDispatchProbeNotice);

    expect(dispatchMailsTo('docente.uno@cdjuarez.tecnm.mx'))->toBe(0)
        ->and(DatabaseNotification::query()->where('notifiable_id', $user->id)->count())->toBe(1)
        ->and(MailLog::query()->count())->toBe(0);
});

it('CE-03: con el envío encendido sale y mail_log guarda su dispatch', function () {
    app(ToggleMailDispatch::class)->handle('staffing.teacher_assignment_changed', true);
    $user = User::factory()->create(['email' => 'docente.uno@cdjuarez.tecnm.mx']);

    $user->notify(new MailDispatchProbeNotice);

    expect(dispatchMailsTo('docente.uno@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(DatabaseNotification::query()->where('notifiable_id', $user->id)->count())->toBe(1)
        ->and(MailLog::query()->sole()->dispatch)->toBe('staffing.teacher_assignment_changed');
});

it('CE-03: encender un envío no deja salir los de otro envío', function () {
    mailDispatchOn('staffing.teacher_assignment_changed');
    $user = User::factory()->create(['email' => 'docente.uno@cdjuarez.tecnm.mx']);

    $user->notify(new MailDispatchProbeNotice('staffing.selection_cancelled'));

    expect(dispatchMailsTo('docente.uno@cdjuarez.tecnm.mx'))->toBe(0);
});

it('CE-03: un correo en cola no sale si su envío se apaga antes de procesarlo', function () {
    mailDispatchOn('staffing.teacher_assignment_changed');
    $user = User::factory()->create(['email' => 'docente.uno@cdjuarez.tecnm.mx']);
    Queue::fake();

    $user->notify(new QueuedMailDispatchProbeNotice);
    app(ToggleMailDispatch::class)->handle('staffing.teacher_assignment_changed', false);
    Queue::pushed(SendQueuedNotifications::class)->each(fn (SendQueuedNotifications $job) => $job->handle(app(ChannelManager::class)));

    expect(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(1)
        ->and(dispatchMailsTo('docente.uno@cdjuarez.tecnm.mx'))->toBe(0);
});

it('CE-03: un aviso sin HasMailDispatch nunca sale por correo, aunque todos los envíos estén encendidos', function () {
    mailDispatchOn(...array_map(fn ($dispatch): string => $dispatch->key, app(MailDispatchRegistry::class)->all()));
    $user = User::factory()->create(['email' => 'docente.uno@cdjuarez.tecnm.mx']);

    $user->notify(new class extends Notification
    {
        public function via(object $notifiable): array
        {
            return ['database', 'mail'];
        }

        public function toMail(object $notifiable): MailMessage
        {
            return (new MailMessage)->subject('Aviso sin envío')->line('Algo cambió.');
        }

        public function toArray(object $notifiable): array
        {
            return ['title' => 'Aviso sin envío'];
        }
    });

    expect(dispatchMailsTo('docente.uno@cdjuarez.tecnm.mx'))->toBe(0)
        ->and(DatabaseNotification::query()->where('notifiable_id', $user->id)->count())->toBe(1);
});

it('CE-03 (D1): también los envíos manuales nacen apagados: las credenciales temporales y «¿Olvidaste tu contraseña?» salen solo con su envío encendido', function () {
    Notify::route('mail', 'uno@cdjuarez.tecnm.mx')->notify(new TemporaryCredentials('XAXX010101000', 'Docente Uno', 'abcDEF234567'));
    Notify::route('mail', 'tres@cdjuarez.tecnm.mx')->notify(new PasswordResetLink('XAXX010101001', 'Docente Tres', 'https://nexus.test/restablecer', 60));

    expect(dispatchMailsTo('uno@cdjuarez.tecnm.mx'))->toBe(0)
        ->and(dispatchMailsTo('tres@cdjuarez.tecnm.mx'))->toBe(0);

    mailDispatchOn('core.temporary_credentials', 'core.password_reset_self');

    Notify::route('mail', 'uno@cdjuarez.tecnm.mx')->notify(new TemporaryCredentials('XAXX010101000', 'Docente Uno', 'abcDEF234567'));
    Notify::route('mail', 'tres@cdjuarez.tecnm.mx')->notify(new PasswordResetLink('XAXX010101001', 'Docente Tres', 'https://nexus.test/restablecer', 60));

    expect(dispatchMailsTo('uno@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(dispatchMailsTo('tres@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(MailLog::query()->where('status', MailStatus::Sent)->pluck('dispatch')->sort()->values()->all())->toBe(['core.password_reset_self', 'core.temporary_credentials']);
});

it('CE-03: la invitación de acceso sale según su envío: la de un botón con core.access_invitation y la que sale sola con el suyo', function () {
    mailDispatchOn('core.access_invitation');
    $admin = User::factory()->admin()->create();
    $byAdmin = User::factory()->create(['password' => null]);
    $byButton = User::factory()->create(['password' => null]);
    $automatic = User::factory()->create(['password' => null]);
    $send = app(SendAccessInvitation::class);

    $send->handle($byAdmin, 'admin.manda@cdjuarez.tecnm.mx', $admin, byAdmin: true);
    $send->handle($byButton, 'reenvio@cdjuarez.tecnm.mx', $admin);
    $send->handle($automatic, 'sola@cdjuarez.tecnm.mx', $admin, dispatch: 'faculty.invitation_on_email_change');

    expect(dispatchMailsTo('admin.manda@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(dispatchMailsTo('reenvio@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(dispatchMailsTo('sola@cdjuarez.tecnm.mx'))->toBe(0);

    mailDispatchOn('faculty.invitation_on_email_change');
    $send->handle($automatic, 'sola@cdjuarez.tecnm.mx', $admin, dispatch: 'faculty.invitation_on_email_change');

    expect(dispatchMailsTo('sola@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(MailLog::query()->where('dispatch', 'faculty.invitation_on_email_change')->count())->toBe(1);
});

it('CE-03 y CE-02: un correo retenido del buzón de un puesto no se entrega con su envío apagado y sigue retenido', function () {
    $unit = OrgUnit::factory()->create(['name' => 'Servicios Escolares de prueba']);
    $head = User::factory()->withRole(Role::JefeDepartamento, ['org_unit_id' => $unit->id])->create(['email' => 'ana.soto@cdjuarez.tecnm.mx']);
    mailDispatchOn('catalog_validation.opened');

    // Sin buzón, el correo del puesto queda retenido (CE-02).
    app(NotifyHolders::class)->handle([['user' => $head, 'role' => Role::JefeDepartamento, 'scope' => new AssignmentScope(Role::JefeDepartamento, null, $unit->id, null, null)]], new MailDispatchPositionProbe);
    expect(HeldPositionMail::query()->waiting()->count())->toBe(1);

    // Se apaga su envío y se captura el buzón: la liberación lo toma, no lo manda y lo regresa a la espera.
    app(ToggleMailDispatch::class)->handle('catalog_validation.opened', false);
    app(SavePositionMailbox::class)->handle(['role' => 'jefe_departamento', 'org_unit_id' => $unit->id, 'email' => 'jefatura_se@cdjuarez.tecnm.mx']);

    $held = HeldPositionMail::query()->sole();
    expect(dispatchMailsTo('jefatura_se@cdjuarez.tecnm.mx'))->toBe(0)
        ->and($held->released_at)->toBeNull()
        ->and($held->failed_at)->toBeNull()
        ->and($held->discarded_at)->toBeNull();

    // Entregarlo a mano con el envío apagado tampoco lo manda ni lo marca.
    HeldPositionMail::query()->whereKey($held->id)->update(['released_at' => now()]);
    app(DeliverHeldPositionMail::class)->handle($held->id);
    expect($held->fresh()->released_at)->toBeNull();

    // Encendido, la siguiente liberación lo manda al buzón del puesto.
    app(ToggleMailDispatch::class)->handle('catalog_validation.opened', true);
    app(ReleaseHeldPositionMails::class)->handle();

    expect(dispatchMailsTo('jefatura_se@cdjuarez.tecnm.mx'))->toBe(1)
        ->and(HeldPositionMail::query()->waiting()->count())->toBe(0)
        ->and(MailLog::query()->where('dispatch', 'catalog_validation.opened')->count())->toBe(1);
});

it('CE-03: Parámetros ya no muestra ningún interruptor de correo, aunque sigan guardados los renglones del release anterior', function () {
    $old = ['core.mail_automatic', 'staffing.selection_mail_automatic', 'staffing.notify_teacher_on_assignment', 'catalog_validation.invite_on_validation'];

    // Expand/contract: el release anterior los sigue leyendo durante el despliegue, así que se quedan en `settings`.
    foreach ($old as $key) {
        Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => $key, 'value' => false]);
    }

    $declared = array_map(fn ($definition): string => $definition->key, app(SettingRegistry::class)->all());
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('core.settings'))->assertOk()->getContent();

    expect(array_intersect($old, $declared))->toBe([]);

    foreach ($old as $key) {
        expect($html)->not->toContain($key);
    }

    expect($html)->not->toContain('Correos automáticos')
        ->and($html)->not->toContain('Invitar a los docentes al validar su catálogo')
        ->and($html)->not->toContain('Correo al docente cuando');
});

it('CE-03 (supuesto por confirmar): un correo manual cancelado porque su envío se apagó queda en el registro como fallido; uno automático, no', function () {
    // Manual: credenciales ya en cola cuando se apagó su envío.
    Notify::route('mail', 'uno@cdjuarez.tecnm.mx')->notify(new TemporaryCredentials('XAXX010101000', 'Docente Uno', 'abcDEF234567'));

    $row = MailLog::query()->sole();

    expect(dispatchMailsTo('uno@cdjuarez.tecnm.mx'))->toBe(0)
        ->and($row->status)->toBe(MailStatus::Failed)
        ->and($row->kind)->toBe('TemporaryCredentials')
        ->and($row->dispatch)->toBe('core.temporary_credentials')
        ->and($row->to)->toBe('uno@cdjuarez.tecnm.mx')
        ->and($row->error)->toBe('Cancelado (CE-03): su envío se apagó antes de salir')
        ->and($row->subject)->not->toBe('');

    // Automático: no se anota, para no inundar el registro.
    Notify::route('mail', 'dos@cdjuarez.tecnm.mx')->notify(new MailDispatchProbeNotice('staffing.teacher_assignment_changed'));

    expect(MailLog::query()->count())->toBe(1);
});

it('CE-03: si anotar el rastro del correo cancelado falla, el correo sigue cancelado y no se lanza nada', function () {
    app()->bind(RecordMail::class, fn () => throw new RuntimeException('registro caído'));

    Notify::route('mail', 'uno@cdjuarez.tecnm.mx')->notify(new TemporaryCredentials('XAXX010101000', 'Docente Uno', 'abcDEF234567'));

    expect(dispatchMailsTo('uno@cdjuarez.tecnm.mx'))->toBe(0)
        ->and(MailLog::query()->count())->toBe(0);
});

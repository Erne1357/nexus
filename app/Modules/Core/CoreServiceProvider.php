<?php

namespace App\Modules\Core;

use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\AuthorizationSnapshots;
use App\Modules\Core\Authorization\CurrentLoadMoment;
use App\Modules\Core\Authorization\DefaultScopeLabels;
use App\Modules\Core\Authorization\DepartmentHeadFocus;
use App\Modules\Core\Authorization\GrantTable;
use App\Modules\Core\Authorization\LoadStages;
use App\Modules\Core\Authorization\NoCurrentLoadMoment;
use App\Modules\Core\Authorization\NoLoadStages;
use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Authorization\PermissionGrantRules;
use App\Modules\Core\Authorization\PermissionRegistry;
use App\Modules\Core\Authorization\RoleAccess;
use App\Modules\Core\Authorization\ScopeLabels;
use App\Modules\Core\Authorization\SessionTimeout;
use App\Modules\Core\Authorization\UnitTabs;
use App\Modules\Core\Console\ApplyDataPackageCommand;
use App\Modules\Core\Console\ApplyOfficialTermDates;
use App\Modules\Core\Console\ListDataOperationsCommand;
use App\Modules\Core\Console\MigrationPlanCommand;
use App\Modules\Core\Console\ProcedureStatusCommand;
use App\Modules\Core\Console\ProvisionStaffCommand;
use App\Modules\Core\Console\SeedDemo;
use App\Modules\Core\Console\SyncTermsFromData;
use App\Modules\Core\Credentials\CredentialPhotos;
use App\Modules\Core\Database\Seeders\AdminUserSeeder;
use App\Modules\Core\Database\Seeders\CampusSeeder;
use App\Modules\Core\Database\Seeders\DemoAdminPasswordSeeder;
use App\Modules\Core\Database\Seeders\DemoTermSeeder;
use App\Modules\Core\Database\Seeders\OrgChartSeeder;
use App\Modules\Core\Database\Seeders\TermHistorySeeder;
use App\Modules\Core\Database\Seeders\TermOpeningDemoSeeder;
use App\Modules\Core\DataOperations\AccessInvitationState;
use App\Modules\Core\DataOperations\StoredProcedureCode;
use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\DataOperationRegistry;
use App\Modules\Core\Demo\DemoCheck;
use App\Modules\Core\Demo\DemoContext;
use App\Modules\Core\Demo\DemoPlan;
use App\Modules\Core\Demo\DemoStep;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\DemoCheckpoint;
use App\Modules\Core\Enums\DemoVolume;
use App\Modules\Core\Enums\LoginShortcutKind;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Enums\Stage;
use App\Modules\Core\Enums\StageStatus;
use App\Modules\Core\Enums\UserAccess;
use App\Modules\Core\Events\PositionMailboxSaved;
use App\Modules\Core\Events\SettingsUpdated;
use App\Modules\Core\Events\TermCalendarChanged;
use App\Modules\Core\Health\Checks\HeartbeatCheck;
use App\Modules\Core\Http\Controllers\HealthEndpoint;
use App\Modules\Core\Http\Middleware\EnsureAcademicLoadIsVisible;
use App\Modules\Core\Jobs\RecordQueueHeartbeat;
use App\Modules\Core\Jobs\ReleaseHeldPositionMailsJob;
use App\Modules\Core\Links\EntityLinks;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Listeners\ForgetAcademicLoadVisibility;
use App\Modules\Core\Listeners\ForgetActiveRole;
use App\Modules\Core\Listeners\ForgetDepartmentHeadFocus;
use App\Modules\Core\Listeners\ForgetRoleAccess;
use App\Modules\Core\Listeners\ForgetTermCalendar;
use App\Modules\Core\Listeners\GuardMailRecipient;
use App\Modules\Core\Listeners\HoldAcademicLoadMail;
use App\Modules\Core\Listeners\HoldPositionMail;
use App\Modules\Core\Listeners\LogFailedQueuedMail;
use App\Modules\Core\Listeners\LogSentMail;
use App\Modules\Core\Listeners\SkipDisabledMailDispatch;
use App\Modules\Core\Listeners\StampActingAs;
use App\Modules\Core\Livewire\ActiveRoleHook;
use App\Modules\Core\Livewire\BlockViewDataCalls;
use App\Modules\Core\Mail\Dispatch\MailDispatch;
use App\Modules\Core\Mail\Dispatch\MailDispatchKind;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Mail\MicrosoftGraphTransport;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\LoginNotice;
use App\Modules\Core\Models\LoginShortcut;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\PermissionSet;
use App\Modules\Core\Models\PositionMailbox;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\TermStage;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Navigation\PositionMenu;
use App\Modules\Core\Notifications\AccessInvitation;
use App\Modules\Core\Notifications\PersonalMailExceptions;
use App\Modules\Core\Notifications\PersonMailAddresses;
use App\Modules\Core\Observability\LogJobOutcome;
use App\Modules\Core\Observability\LogScheduledTask;
use App\Modules\Core\Observability\OperationMetrics;
use App\Modules\Core\Policies\ActivityPolicy;
use App\Modules\Core\Position\PositionPanels;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Queries\HomeDestination;
use App\Modules\Core\Queries\NoHomeDestination;
use App\Modules\Core\Queries\NoUnitAdscriptions;
use App\Modules\Core\Queries\RuleConfigQuery;
use App\Modules\Core\Queries\UnitAdscriptions;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\ActivityAttributes;
use App\Modules\Core\Support\ActivityProtectedProperties;
use App\Modules\Core\Support\HomePanels;
use App\Modules\Core\Support\QueueJobScope;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Core\View\Components\Drawer;
use App\Modules\Core\View\Components\EntityLink;
use App\Modules\Core\View\Components\SessionTimeoutMeta;
use App\Modules\Core\View\DrawerIds;
use Closure;
use GuzzleHttp\Promise\Create;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\JobTimedOut;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Livewire\ComponentHookRegistry;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Throwable;

use function Livewire\on;

final class CoreServiceProvider extends ModuleServiceProvider
{
    /**
     * La bitácora es de un paquete (spatie/activitylog), así que su policy no sale de la convención.
     *
     * @var array<class-string, class-string>
     */
    protected array $policies = [Activity::class => ActivityPolicy::class];

    public function register(): void
    {
        // Estático y en register(): Livewire cablea sus hooks al arrancar (ComponentHookRegistry::boot()), y un hook
        // registrado después, con Livewire::componentHook() desde boot(), ya no se engancha.
        ComponentHookRegistry::register(ActiveRoleHook::class);
        ComponentHookRegistry::register(BlockViewDataCalls::class);

        // `scoped`, nunca singleton: con Octane un singleton guardaría el alcance de un usuario
        // para las peticiones siguientes.
        $this->app->scoped(Actor::class, fn (Application $app): Actor => new Actor(
            fn (): mixed => $app['auth']->user(),
            $app->make(OrgTree::class),
            $app->make(AuthorizationSnapshots::class),
            $app->make(GrantTable::class),
            $app->make(RoleAccess::class),
            $app['session.store'],
        ));

        // `scoped` por lo mismo: memoriza la versión de las concesiones y su mapa en la petición en curso (CF-01).
        $this->app->scoped(GrantTable::class, fn (Application $app): GrantTable => new GrantTable(
            $app->make(PermissionRegistry::class),
            new PermissionGrantRules($app->make(PermissionRegistry::class)),
            $app['cache.store'],
        ));

        // `scoped` por lo mismo: guarda en la instancia la huella y el mapa de la petición en curso.
        $this->app->scoped(OrgTree::class, fn (Application $app): OrgTree => new OrgTree($app['cache.store']));
        $this->app->scoped(DrawerIds::class);

        // `scoped` por lo mismo: recuerda qué enlaces de entidad puede abrir quien mira en la petición en curso (LV-02).
        $this->app->scoped(EntityLinkUrls::class);

        // Singleton a propósito: las funciones de los enlaces de entidad (LV-02) las registran los módulos en boot() y son
        // closures sin estado; lo de cada petición vive en EntityLinkUrls.
        $this->app->singleton(EntityLinks::class);

        // SEL-23: el Inicio es el mapa salvo que un módulo de la derecha (Staffing) diga otra pantalla de llegada.
        $this->app->bindIf(HomeDestination::class, NoHomeDestination::class);

        // Singleton a propósito: las fuentes de fotos se registran una vez al arrancar (boot) y son closures sin estado;
        // nada de lo que guarda cambia por petición, así que es seguro con Octane.
        $this->app->singleton(CredentialPhotos::class);

        // Singleton por lo mismo: los paneles de Resumen por puesto (HomePanels) los registran los módulos en boot().
        $this->app->singleton(HomePanels::class);

        // Singleton por lo mismo: las fuentes del correo institucional de la persona (CE-01) se registran una vez al
        // arrancar (boot de Faculty y Students) y son closures sin estado.
        $this->app->singleton(PersonMailAddresses::class);

        // Singleton porque es inmutable: las excepciones de correo personal que declaran los módulos (CE-01).
        $this->app->singleton(PersonalMailExceptions::class, fn (Application $app): PersonalMailExceptions => PersonalMailExceptions::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // `scoped` por lo mismo: memoriza los snapshots de nombramientos de la petición en curso.
        $this->app->scoped(AuthorizationSnapshots::class, fn (Application $app): AuthorizationSnapshots => new AuthorizationSnapshots($app['cache.store']));

        // `scoped` por lo mismo: lee una vez por petición si el admin ocultó la carga académica (MN-05) y las etapas de la
        // carga de cada jefe y JPD (MN-06).
        $this->app->scoped(AcademicLoadVisibility::class);
        $this->app->scoped(DepartmentHeadFocus::class);
        $this->app->scoped(PositionMenu::class);

        // `scoped`: si lo que corre es un trabajo del worker de la cola (tarea 1.29); el worker la olvida entre trabajos.
        $this->app->scoped(QueueJobScope::class);

        // `scoped`: contadores de consultas y de llamadas salientes de la petición en curso (la línea `request.done`).
        $this->app->scoped(OperationMetrics::class);

        // `scoped`, no singleton: RuleConfig es inmutable pero refleja la base, y debe releerse en cada petición y en cada
        // trabajo del worker (RC-01).
        $this->app->scoped(RuleConfig::class, fn (Application $app): RuleConfig => $app->make(RuleConfigQuery::class)->current());

        // `scoped` por lo mismo: lee una vez por petición qué perfiles inician sesión (AC-21).
        $this->app->scoped(RoleAccess::class);

        // Singleton porque es inmutable: las entradas de todos los módulos, sin nada del usuario.
        $this->app->singleton(Navigation::class, fn (Application $app): Navigation => Navigation::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: las closures de «Mi puesto» de todos los módulos, sin resultados guardados.
        $this->app->singleton(PositionPanels::class, fn (Application $app): PositionPanels => PositionPanels::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: las pestañas del personal de área que declaran los módulos (CO-14).
        $this->app->singleton(UnitTabs::class, fn (Application $app): UnitTabs => UnitTabs::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Solo lo usa la consola (`demo:seed`): se arma cuando se pide, con los pasos de todos los módulos.
        $this->app->bind(DemoPlan::class, fn (Application $app): DemoPlan => DemoPlan::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Sin estado: nombra lo que Core no conoce. Un módulo con esos datos lo reemplaza en su register().
        $this->app->bindIf(ScopeLabels::class, DefaultScopeLabels::class);

        // Sin estado: quién está adscrito a cada unidad del Organigrama. Faculty lo reemplaza con sus adscripciones.
        $this->app->bindIf(UnitAdscriptions::class, NoUnitAdscriptions::class);

        // Sin estado: las etapas de la carga del jefe y del JPD (MN-06). AcademicLoad lo reemplaza con sus cargas.
        $this->app->bindIf(LoadStages::class, NoLoadStages::class);
        $this->app->bindIf(CurrentLoadMoment::class, NoCurrentLoadMoment::class);

        // Singleton porque es inmutable: los parámetros que declaran los módulos, sin valores ni nada de la petición.
        $this->app->singleton(SettingRegistry::class, fn (Application $app): SettingRegistry => SettingRegistry::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: los envíos de correo que declaran los módulos, sin el estado de sus interruptores.
        $this->app->singleton(MailDispatchRegistry::class, fn (Application $app): MailDispatchRegistry => MailDispatchRegistry::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: los tipos de operación de los paquetes de datos que declaran los módulos (ADR-0042),
        // solo nombres de clase. Cada operación se resuelve nueva con make().
        $this->app->singleton(DataOperationRegistry::class, fn (Application $app): DataOperationRegistry => DataOperationRegistry::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: el catálogo de procedimientos almacenados de las cargas masivas (ADR-0044).
        $this->app->singleton(ProcedureRegistry::class, fn (Application $app): ProcedureRegistry => ProcedureRegistry::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: las etiquetas de columnas y enums que declaran los módulos para la bitácora.
        $this->app->singleton(ActivityAttributes::class, fn (Application $app): ActivityAttributes => ActivityAttributes::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: las propiedades reservadas de la bitácora que declaran los módulos, sin nada de
        // quien mira (lo dice el Actor de cada llamada).
        $this->app->singleton(ActivityProtectedProperties::class, fn (Application $app): ActivityProtectedProperties => ActivityProtectedProperties::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));

        // Singleton porque es inmutable: el catálogo de permisos, lo de fábrica por puesto y los candados de todos
        // los módulos, sin nada del usuario ni de la petición. Lo que vale hoy lo dice GrantTable.
        $this->app->singleton(PermissionRegistry::class, fn (Application $app): PermissionRegistry => PermissionRegistry::fromModules(
            $app->getProviders(ModuleServiceProvider::class),
        ));
    }

    public function boot(): void
    {
        parent::boot();

        // El x-drawer de MaryUI con id de casilla único en la página y estable entre renders (issue #754); registrado después del paquete, gana el alias.
        Blade::component('mary-drawer', Drawer::class);
        Blade::component(config('mary.prefix').'drawer', Drawer::class);
        // AC-25: el límite de inactividad de la sesión para el navegador, en el <head> del layout.
        Blade::component('session-timeout', SessionTimeoutMeta::class);
        // LV-02: la base de los enlaces de la carga es una clase (resuelve el destino con EntityLinkUrls, sin consultas en
        // Blade); los demás `x-core::*-link` son anónimos y la usan.
        Blade::component('core::entity-link', EntityLink::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SeedDemo::class, SyncTermsFromData::class, ApplyOfficialTermDates::class, MigrationPlanCommand::class, ProvisionStaffCommand::class, ApplyDataPackageCommand::class, ListDataOperationsCommand::class, ProcedureStatusCommand::class]);
        }

        // `/health` (tarea 1.31) fuera del grupo `web`: sin sesión, cookies ni throttle, para que un Valkey caído dé 503 y no 500.
        Route::get('/health', HealthEndpoint::class)->name('health');

        // Los latidos de `/health`: el scheduler escribe el suyo y manda un job que escribe el de la cola.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                Cache::store(config('health.cache_store'))->put(HeartbeatCheck::SCHEDULER_KEY, now()->timestamp, 600);
                dispatch(new RecordQueueHeartbeat);
            })->everyMinute()->name('health-heartbeat');

            // CE-02: barre cada 15 minutos los correos de puesto que esperan y ya tienen buzón (los que esperaban por la carga
            // oculta, MN-05, o por un reintento).
            $schedule->job(new ReleaseHeldPositionMailsJob)->everyFifteenMinutes()->name('release-held-position-mails');
        });

        // Suma al acumulador cada consulta y cada llamada HTTP saliente. Se resuelve con app() en cada llamada
        // (Container::getInstance(), que Octane cambia por petición), nunca con $this->app: el provider guarda la app
        // base del worker y el acumulador de la petición vive en su sandbox.
        DB::listen(fn (QueryExecuted $query) => app(OperationMetrics::class)->addQuery($query->time));
        Http::globalMiddleware(fn (callable $handler): Closure => function ($request, $options) use ($handler) {
            $metrics = app(OperationMetrics::class);
            $startedAt = hrtime(true);
            $add = fn () => $metrics->addExternal((hrtime(true) - $startedAt) / 1e6);

            // También cuando falla: un timeout es justo la llamada lenta que hay que contar. Un handler (o un fake) puede
            // lanzar de forma síncrona en vez de devolver una promesa rechazada.
            try {
                $promise = $handler($request, $options);
            } catch (Throwable $e) {
                $add();

                throw $e;
            }

            return $promise->then(
                function ($response) use ($add) {
                    $add();

                    return $response;
                },
                function ($reason) use ($add) {
                    $add();

                    return Create::rejectionFor($reason);
                },
            );
        });

        Event::listen(TermCalendarChanged::class, ForgetTermCalendar::class);
        Event::listen([SettingsUpdated::class, RequestHandled::class], ForgetAcademicLoadVisibility::class);
        Event::listen([SettingsUpdated::class, RequestHandled::class], ForgetDepartmentHeadFocus::class);
        Event::listen([SettingsUpdated::class, RequestHandled::class], ForgetRoleAccess::class);
        // CE-03: el correo sale solo si su envío está encendido (y el aviso dice de cuál es); va primero.
        Event::listen(NotificationSending::class, SkipDisabledMailDispatch::class);
        Event::listen(NotificationSending::class, HoldAcademicLoadMail::class);
        // CE-02: el correo de un puesto sin buzón espera; va después de MN-05 y antes de la guardia de CE-01.
        Event::listen(NotificationSending::class, HoldPositionMail::class);
        // CE-01: la guardia va al final de los listeners de NotificationSending, cuando lo retenido ya no llega a ella.
        Event::listen(NotificationSending::class, GuardMailRecipient::class);
        // CE-02: un buzón capturado o reactivado libera en la cola los correos de su puesto que esperaban.
        Event::listen(PositionMailboxSaved::class, fn (): mixed => ReleaseHeldPositionMailsJob::dispatch());
        Event::listen(Login::class, ForgetActiveRole::class);
        Activity::creating(StampActingAs::class);

        // MN-05: el bloqueo de la carga oculta (va en el grupo `web`, bootstrap/app.php) también se revisa en cada acción de
        // Livewire, con la ruta de la página que pintó el componente.
        Livewire::addPersistentMiddleware([EnsureAcademicLoadIsVisible::class]);

        // `hydrate` etiqueta la petición de Livewire con el componente solo si nadie lo hizo ya (un `hydrate` posterior,
        // de otro componente, no borra el `.método` de un `call` anterior); `call` siempre la afina con el método. El
        // módulo es el prefijo del nombre (`<modulo>::pages.<pantalla>`); Context es una fachada, así que resuelve en la
        // app de la petición (Octane). Livewire dispara `call` antes de comprobar que el método exista: el nombre es
        // entrada del cliente y solo entra al log si parece un identificador.
        $tag = static function ($component, ?string $method = null): void {
            if ($method === null && Context::has('livewire')) {
                return;
            }

            $name = $component->getName();
            $safe = $method !== null && preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}\z/', $method) === 1;
            Context::add('livewire', $safe ? $name.'.'.$method : $name);
            Context::add('module', str_contains($name, '::') ? strstr($name, '::', true) : 'core');
        };
        on('hydrate', fn ($component) => $tag($component));
        on('call', fn ($component, string $method) => $tag($component, $method));
        Event::listen(MessageSent::class, LogSentMail::class);
        Event::listen(JobFailed::class, LogFailedQueuedMail::class);

        // El correo por Microsoft Graph con permisos delegados (tarea 1.29, ADR-0032): `MAIL_MAILER=microsoft-graph`. El
        // transporte no guarda nada entre correos (lee la cuenta de la base en cada uno), así que MailManager lo puede
        // conservar en el worker.
        Mail::extend('microsoft-graph', fn (): MicrosoftGraphTransport => $this->app->make(MicrosoftGraphTransport::class));

        // Solo un trabajo del worker de la cola puede esperar a Microsoft (429); la cola `sync` corre dentro de la petición.
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            if ($event->connectionName !== 'sync') {
                $this->app->make(QueueJobScope::class)->begin();
            }
        });
        Event::listen([JobProcessed::class, JobExceptionOccurred::class, JobFailed::class], fn (): mixed => $this->app->make(QueueJobScope::class)->end());

        // Una línea canónica por job. El framework hidrata el Context del request despachador antes de estos listeners
        // (ContextServiceProvider se registra en Application::registerBaseServiceProviders); aquí se sobrescribe el módulo.
        Event::listen(JobProcessing::class, [LogJobOutcome::class, 'processing']);
        Event::listen(JobProcessed::class, [LogJobOutcome::class, 'processed']);
        Event::listen(JobFailed::class, [LogJobOutcome::class, 'failed']);
        Event::listen(JobReleasedAfterException::class, [LogJobOutcome::class, 'retry']);
        Event::listen(JobTimedOut::class, [LogJobOutcome::class, 'timedOut']);

        // Y una por tarea programada.
        Event::listen(ScheduledTaskStarting::class, [LogScheduledTask::class, 'starting']);
        Event::listen(ScheduledTaskFinished::class, [LogScheduledTask::class, 'finished']);
        Event::listen(ScheduledTaskFailed::class, [LogScheduledTask::class, 'failed']);

        // Se arma cuando ya arrancaron todos los módulos y antes de la primera petición, para que
        // Octane lo cree una vez por worker y no en cada petición.
        $this->app->booted(function (Application $app): void {
            $app->make(Navigation::class);
            $app->make(PermissionRegistry::class);
            $app->make(SettingRegistry::class);
            $app->make(MailDispatchRegistry::class);
            $app->make(DataOperationRegistry::class);
            $app->make(ProcedureRegistry::class);
        });
    }

    /**
     * Las columnas que se repiten en toda la bitácora (`*`) y las de los modelos de Core cuyo nombre cambia de sentido.
     */
    public function activityAttributes(): array
    {
        return [
            '*' => [
                'code' => 'Código', 'name' => 'Nombre', 'username' => 'Usuario', 'email' => 'Correo',
                'institutional_email' => 'Correo institucional', 'email_verified_at' => 'Correo confirmado',
                'is_active' => 'Activo', 'is_primary' => 'Principal', 'is_current' => 'Vigente', 'deleted' => 'Borrado',
                'must_change_password' => 'Debe cambiar su contraseña', 'access' => ['Acceso', UserAccess::class],
                'password_origin' => ['Origen de la contraseña', PasswordOrigin::class],
                'access_invited_at' => 'Invitación enviada', 'access_invited_by' => 'Invitación enviada por',
                'deactivated_at' => 'Dada de baja', 'deactivated_by' => 'Dada de baja por', 'last_login_at' => 'Último acceso',
                'role' => ['Puesto', Role::class], 'stage' => ['Etapa', Stage::class],
                'title' => 'Título', 'description' => 'Descripción', 'note' => 'Nota', 'notes' => 'Notas', 'comment' => 'Comentario',
                'reason' => 'Motivo', 'url' => 'Enlace', 'link_url' => 'Enlace', 'image_path' => 'Imagen', 'file_path' => 'Archivo',
                'starts_at' => 'Inicio', 'ends_at' => 'Fin', 'starts_on' => 'Empieza', 'ends_on' => 'Termina',
                'valid_from' => 'Vigente desde', 'valid_to' => 'Vigente hasta', 'day' => 'Día', 'sort_order' => 'Orden', 'sort' => 'Orden',
                'order' => 'Orden', 'semester' => 'Semestre', 'level' => 'Nivel', 'capacity' => 'Capacidad', 'features' => 'Características',
                'settings' => 'Configuración', 'permissions' => 'Permisos', 'columns' => 'Columnas', 'quotas' => 'Cupos',
                'availability' => 'Disponibilidad', 'status' => 'Estado', 'kind' => 'Tipo', 'type' => 'Tipo', 'key' => 'Parámetro', 'value' => 'Valor',
                'campus_id' => 'Campus', 'department_id' => 'Departamento', 'career_id' => 'Carrera', 'building_id' => 'Edificio',
                'room_id' => 'Salón', 'term_id' => 'Periodo', 'modality_id' => 'Modalidad', 'user_id' => 'Usuario',
                'teacher_id' => 'Docente', 'subject_id' => 'Materia', 'group_id' => 'Grupo', 'parent_id' => 'Unidad superior',
                'study_plan_id' => 'Plan de estudios', 'org_unit_id' => 'Unidad del organigrama', 'specialty_id' => 'Especialidad',
                'prerequisite_subject_id' => 'Materia requisito', 'review_id' => 'Validación',
                'applied_at' => 'Aplicado', 'applied_by' => 'Aplicado por', 'decided_at' => 'Decidido', 'decided_by' => 'Decidido por',
                'validated_at' => 'Validado', 'validated_by' => 'Validado por', 'resolved_at' => 'Resuelto', 'resolved_by' => 'Resuelto por',
                'resolution_note' => 'Nota de la resolución', 'follows_factory' => 'Sigue lo de fábrica',
            ],
            RuleSetting::class => ['rule' => 'Regla', 'state' => ['Estado', RuleState::class]],
            Setting::class => ['key' => 'Parámetro', 'value' => 'Valor', 'scope' => 'Alcance', 'scope_id' => 'Alcance (registro)'],
            Term::class => ['code' => 'Clave', 'name' => 'Nombre', 'starts_on' => 'Inicio del periodo', 'ends_on' => 'Fin del periodo', 'is_current' => 'Periodo vigente'],
            TermStage::class => ['status' => ['Estado', StageStatus::class]],
            OrgUnit::class => ['kind' => 'Tipo de unidad', 'sort' => 'Orden', 'name' => 'Nombre de la unidad'],
            RoleAssignment::class => ['valid_from' => 'Desde', 'valid_to' => 'Hasta'],
            LoginNotice::class => ['title' => 'Título', 'link_url' => 'Enlace', 'image_path' => 'Imagen'],
            LoginShortcut::class => ['kind' => ['Tipo', LoginShortcutKind::class]],
            PermissionSet::class => ['name' => 'Nombre del puesto', 'description' => 'Descripción'],
            User::class => ['name' => 'Nombre', 'is_active' => 'Activo', 'version' => 'Versión del aviso de privacidad'],
        ];
    }

    /**
     * CF-05 (confirmado el 20 de noviembre de 2026): la nota libre de la baja de una cuenta solo la ve quien da de baja
     * cuentas, el admin (`core.user.deactivate`, candado); su motivo sale a quien ve la bitácora.
     */
    public function activityProtectedProperties(): array
    {
        return ['deactivated' => ['note' => CorePermission::UserDeactivate]];
    }

    /**
     * SEL-13 (CE-01): la invitación de acceso de la cola de una orden de selección y su reenvío pueden ir al personal.
     */
    public function personalMailExceptions(): array
    {
        return [AccessInvitation::class => 'SEL-13'];
    }

    public function navigation(): array
    {
        return [
            // El Inicio de antes (tarea 1.24.1): para todo el que tiene puesto, primero en Mi espacio. MN-12: quien no es admin lo
            // abre desde «Mi puesto» de la columna del menú por puesto, y /resumen lo redirige allá.
            new NavigationItem('Resumen', 'core.summary', 'o-home', NavigationArea::MiEspacio,
                visible: static fn (Actor $context): bool => $context->activeRole() !== null),
            new NavigationItem('Campus', 'core.campuses', 'o-building-office-2', NavigationArea::Administracion, group: NavigationGroup::Institucion,
                ability: 'viewAny', arguments: [Campus::class]),
            new NavigationItem('Modalidades', 'core.modalities', 'o-squares-2x2', NavigationArea::Administracion, group: NavigationGroup::Institucion,
                ability: 'viewAny', arguments: [Modality::class]),
            new NavigationItem('Periodos', 'core.terms', 'o-calendar-days', NavigationArea::Administracion, group: NavigationGroup::Institucion,
                ability: 'viewAny', arguments: [Term::class], childRoutes: ['core.terms.show']),
            new NavigationItem('Organigrama', 'core.org-chart', 'o-rectangle-group', NavigationArea::Administracion, group: NavigationGroup::Institucion,
                ability: 'viewAny', arguments: [OrgUnit::class]),
            new NavigationItem('Personas y puestos', 'core.people', 'o-users', NavigationArea::Administracion, group: NavigationGroup::Institucion,
                ability: 'viewAny', arguments: [RoleAssignment::class], childRoutes: ['core.people.show']),
            // Panel de configuración (1.22): cada paquete agrega su entrada debajo de su marca, en el grupo Configuración.
            // 1.22-B Puestos y permisos
            new NavigationItem('Puestos y permisos', 'core.permissions', 'o-key', NavigationArea::Administracion, group: NavigationGroup::Configuracion,
                ability: 'viewAny', arguments: [PermissionSet::class]),
            // 1.22-D Bitácora
            new NavigationItem('Bitácora', 'core.activity', 'o-clipboard-document-list', NavigationArea::Administracion, group: NavigationGroup::Configuracion,
                ability: 'viewAny', arguments: [Activity::class]),
            // 1.22-E Avisos y atajos del login: en Configuración para quien administra los puestos y permisos (el admin,
            // candado CF-03); los demás que los manejan (Comunicación y Difusión, CO-01) la ven en el área de Comunicación,
            // que declara el módulo Communication con la condición contraria.
            new NavigationItem('Avisos y atajos', 'core.login-content', 'o-megaphone', NavigationArea::Administracion, group: NavigationGroup::Configuracion,
                visible: static fn (Actor $context): bool => $context->allowsAny(CorePermission::AuthzView)
                    && ($context->allowsAny(CorePermission::LoginNoticeView) || $context->allowsAny(CorePermission::LoginShortcutView))),
            // 1.22-F Parámetros
            new NavigationItem('Parámetros', 'core.settings', 'o-adjustments-horizontal', NavigationArea::Administracion, group: NavigationGroup::Configuracion,
                ability: 'viewAny', arguments: [Setting::class]),
            // 1.22-G Correos y colas
            new NavigationItem('Correos y colas', 'core.mail-and-queues', 'o-envelope', NavigationArea::Administracion, group: NavigationGroup::Configuracion,
                ability: 'viewAny', arguments: [MailLog::class]),
            new NavigationItem('Buzones de puesto', 'core.position-mailboxes', 'o-inbox-stack', NavigationArea::Administracion, group: NavigationGroup::Configuracion,
                ability: 'viewAny', arguments: [PositionMailbox::class]),
        ];
    }

    public function permissions(): array
    {
        return [CorePermission::class];
    }

    /**
     * El interruptor de la carga académica (MN-05), seguido del de los jefes y JPD por etapa (MN-06), y qué perfiles inician
     * sesión (AC-21), que solo cambia el admin; y, en su propia tarjeta «Sesión», el cierre por inactividad (AC-25).
     */
    public function settings(): array
    {
        return [AcademicLoadVisibility::definition(), AcademicLoadVisibility::headsDefinition(), DepartmentHeadFocus::definition(), RoleAccess::definition(), ...SessionTimeout::definitions()];
    }

    /**
     * CO-01 (C10 a C12, confirmados el 24 de noviembre de 2026): el jefe de departamento y el personal de área tienen los
     * avisos, los atajos y las fotos del personal, y solo el jefe nombra al personal de su unidad (CO-02). Todos aplican
     * solo a Comunicación y Difusión (CorePermission::appliesTo()), así que el jefe o el personal de otra unidad no
     * reciben nada.
     */
    public function grants(): array
    {
        $communication = [
            CorePermission::LoginNoticeView,
            CorePermission::LoginNoticeManage,
            CorePermission::LoginShortcutView,
            CorePermission::LoginShortcutManage,
            CorePermission::StaffPhotoManage,
        ];

        return [
            Role::JefeDepartamento->value => [...$communication, CorePermission::UnitStaffAppoint],
            Role::Personal->value => $communication,
            Role::Directivo->value => [
                CorePermission::CampusView,
                CorePermission::ModalityView,
                CorePermission::TermView,
                ...$this->factoryLockExceptions()[Role::Directivo->value],
            ],
            Role::Subdireccion->value => [
                CorePermission::CampusView,
                CorePermission::ModalityView,
                CorePermission::ModalityUpdateProfile,
                CorePermission::TermView,
                CorePermission::TermCreate,
                CorePermission::TermUpdate,
                CorePermission::TermMakeCurrent,
                CorePermission::TermManageCalendar,
                CorePermission::TermOpen,
                CorePermission::SettingView,
            ],
        ];
    }

    /**
     * CF-03 (confirmado el 14 de noviembre de 2026): usuarios, roles y permisos, nombramientos, bitácora, correos y
     * colas son solo del admin. El organigrama también, porque decide el alcance de todos (supuesto por confirmar). Y,
     * desde el 15 de noviembre de 2026, editar un campus o una modalidad, porque desactivarlos les quita el alcance a
     * todos (confirmado). El perfil de flujo de una modalidad no es candado: la Subdirección lo tiene de fábrica. Los
     * avisos y atajos del login y los parámetros sí se pueden dar. Desde la tarea 1.24.6, también el interruptor de la carga
     * académica y verla oculta (`core.academic_load.*`, MN-05): la oculta a todos menos al admin (supuesto por confirmar
     * que no se puedan dar). Siguen siendo candados aunque el directivo tenga de fábrica tres lecturas
     * (factoryLockExceptions()).
     */
    public function adminOnly(): array
    {
        $locked = ['user', 'authz', 'assignment', 'activity', 'mail', 'queue', 'org_unit', 'academic_load', 'access'];

        return [
            ...array_values(array_filter(
                CorePermission::cases(),
                fn (CorePermission $permission): bool => in_array(explode('.', $permission->value)[1], $locked, true),
            )),
            CorePermission::CampusUpdate,
            CorePermission::ModalityUpdate,
        ];
    }

    /**
     * AZ-03 (confirmado el 20 de noviembre de 2026): el directivo consulta, de fábrica y de solo lectura, «Personas y
     * puestos» (la lista y la ficha), el Organigrama y la Bitácora, de todo el Tec. Siguen siendo candados (CF-03): el
     * panel no los da a otro puesto. Lo demás del admin (roles y permisos, usuarios, correos y colas, nombrar, terminar,
     * editar el organigrama, la carga oculta) no lo tiene (supuesto por confirmar).
     */
    public function factoryLockExceptions(): array
    {
        return [
            Role::Directivo->value => [
                CorePermission::AssignmentView,
                CorePermission::OrgUnitView,
                CorePermission::ActivityView,
            ],
        ];
    }

    /**
     * Demo por puntos: lo base, el admin con la contraseña demo y los periodos 20261, 20263 y 20271 llevan a
     * «catálogos»; abrir 20271 en las modalidades del volumen (M4; DemoVolume::modalities(): Presencial; en el masivo
     * también 20263, la foto anterior de la validación) lleva a «validación». En el masivo, el historial de periodos desde
     * 2014 va justo antes de abrir,
     * después de los alumnos, como en MassiveSeeder (StudentsDemoSeeder liga el periodo de ingreso solo a los que ya
     * existen). Sin TermCalendarDemoSeeder: el calendario de 20271 lo escribe DemoRunner, sin ventanas propias de
     * Presencial, y 20263 queda sin calendario.
     */
    public function demoSteps(): array
    {
        return [
            new DemoStep(DemoCheckpoint::Catalogs, 'Campus, organigrama, admin y periodos', function (DemoContext $demo): void {
                foreach ([CampusSeeder::class, OrgChartSeeder::class, AdminUserSeeder::class, DemoAdminPasswordSeeder::class, DemoTermSeeder::class] as $seeder) {
                    $demo->runSeeder($seeder);
                }
            }),
            new DemoStep(DemoCheckpoint::CatalogValidation, 'Abrir Ene-Jun 2027', function (DemoContext $demo): void {
                if ($demo->volume === DemoVolume::Massive) {
                    $demo->runSeeder(TermHistorySeeder::class);
                }

                $modalities = $this->demoModalityCodes($demo);

                $demo->runSeeder(TermOpeningDemoSeeder::class, [
                    'openings' => $demo->volume === DemoVolume::Massive
                        ? [$demo->termCode => $modalities, '20263' => $modalities]
                        : [$demo->termCode => $modalities],
                ]);
            }),
        ];
    }

    public function demoChecks(): array
    {
        $openedIn = fn (DemoContext $demo): int => TermOpening::query()
            ->where('term_id', $demo->term()->getKey())
            ->whereIn('modality_id', Modality::query()->whereIn('code', $this->demoModalityCodes($demo))->select('id'))
            ->count();

        return [
            new DemoCheck([DemoCheckpoint::Catalogs], 'Ene-Jun 2027 todavía sin abrir', fn (DemoContext $demo): true|string => ($opened = $openedIn($demo)) === 0
                ? true
                : "Ya está abierto en {$opened} modalidades."),
            new DemoCheck(DemoCheckpoint::since(DemoCheckpoint::CatalogValidation), 'Ene-Jun 2027 abierto en las modalidades del volumen', fn (DemoContext $demo): true|string => ($opened = $openedIn($demo)) === count($this->demoModalityCodes($demo))
                ? true
                : sprintf('Abierto en %d de %d modalidades.', $opened, count($this->demoModalityCodes($demo)))),
            new DemoCheck(DemoCheckpoint::staged(), 'El admin entra con la contraseña demo', function (DemoContext $demo): true|string {
                $admin = $demo->admin();

                return Hash::check(DemoAdminPasswordSeeder::PASSWORD, $admin->password) && ! $admin->must_change_password
                    ? true
                    : 'El admin no tiene la contraseña demo o debe cambiarla.';
            }),
        ];
    }

    /**
     * Las claves de las modalidades del volumen que existen (M4; DemoVolume::modalities()): Presencial.
     *
     * @return list<string>
     */
    private function demoModalityCodes(DemoContext $demo): array
    {
        return Modality::query()->whereIn('code', $demo->volume->modalities())->orderBy('code')->pluck('code')->all();
    }

    /**
     * Los tipos de operación de paquetes de datos de Core (ADR-0042).
     *
     * @return list<class-string<DataOperation>>
     */
    public function dataOperations(): array
    {
        return [AccessInvitationState::class, StoredProcedureCode::class];
    }

    /**
     * @return list<MailDispatch>
     */
    public function mailDispatches(): array
    {
        return [
            new MailDispatch(
                key: 'core.access_invitation',
                module: 'core',
                area: 'Acceso y cuenta',
                name: 'Invitación de acceso a mano',
                kind: MailDispatchKind::Manual,
                trigger: 'Alguien presiona un botón de invitación: «Enviar» o «Reenviar invitación» en la ficha de la persona y del docente, «Dar de alta», «Reactivar» o «Reenviar» en Invitaciones, o los del monitor de la selección.',
                recipients: 'La persona, a su correo institucional; al personal solo cuando el docente de la cola de una selección no tiene institucional (SEL-13).',
                whenOff: 'No sale el correo. Los botones «Enviar invitación», «Reenviar» y «Reenviar al correo personal» se ven deshabilitados y no invitan; «Dar de alta» y «Reactivar» sí se hacen y avisan que la invitación no salió.',
                rules: ['AC-07', 'CE-01', 'CE-03', 'SEL-13'],
                subject: 'Tu acceso a Nexus',
                buttons: ['Enviar invitación', 'Reenviar invitación', 'Dar de alta', 'Reactivar', 'Reenviar', 'Reenviar al correo personal'],
            ),
            new MailDispatch(
                key: 'core.password_reset_self',
                module: 'core',
                area: 'Acceso y cuenta',
                name: '«¿Olvidaste tu contraseña?»',
                kind: MailDispatchKind::Manual,
                trigger: 'La persona pide restablecer su contraseña desde el enlace de la pantalla de inicio de sesión.',
                recipients: 'La persona, a su correo institucional.',
                whenOff: 'No sale el correo. El enlace «¿Olvidaste tu contraseña?» se ve deshabilitado, la pantalla dice que por ahora no se puede restablecer por correo y no se crea ningún enlace.',
                rules: ['AC-16', 'CE-01'],
                subject: 'Restablece tu contraseña de Nexus',
                buttons: ['¿Olvidaste tu contraseña?'],
            ),
            new MailDispatch(
                key: 'core.password_reset_admin',
                module: 'core',
                area: 'Acceso y cuenta',
                name: 'Restablecer y enviar por correo',
                kind: MailDispatchKind::Manual,
                trigger: 'El administrador presiona el botón de restablecer y enviar por correo en la ficha de la persona o del docente.',
                recipients: 'La persona, a su correo institucional.',
                whenOff: 'No sale el correo. El botón «Restablecer y enviar por correo» se ve deshabilitado y no crea ningún enlace.',
                rules: ['AC-16', 'CE-01'],
                subject: 'Restablece tu contraseña de Nexus',
                buttons: ['Restablecer y enviar por correo'],
            ),
            new MailDispatch(
                key: 'core.temporary_credentials',
                module: 'core',
                area: 'Acceso y cuenta',
                name: 'Enviar credenciales',
                kind: MailDispatchKind::Manual,
                trigger: 'El administrador presiona «Enviar credenciales» (o «… a los de este día») en Turnos del día de la selección.',
                recipients: 'El docente, a su correo institucional.',
                whenOff: 'No sale el correo. Los botones «Enviar credenciales» se ven deshabilitados y no cambian la contraseña. Ojo: si se apaga con un correo ya en cola, ese correo se cancela, queda como fallido en el registro y Turnos del día avisa que hay que volver a enviar las credenciales.',
                rules: ['CF-11', 'CE-01'],
                subject: 'Tus datos para entrar a Nexus',
                buttons: ['Enviar credenciales', 'Enviar credenciales a los de este día'],
            ),
            new MailDispatch(
                key: 'core.email_changed',
                module: 'core',
                area: 'Acceso y cuenta',
                name: 'Aviso de cambio de correo',
                kind: MailDispatchKind::Automatic,
                trigger: 'Alguien cambia el correo de una cuenta con «Editar datos».',
                recipients: 'El correo anterior de la cuenta, para que el dueño sepa del cambio.',
                whenOff: 'No sale el correo. El dueño de la cuenta no se entera del cambio de correo.',
                subject: 'Cambió el correo de tu cuenta de Nexus',
            ),
            new MailDispatch(
                key: 'core.mail_test',
                module: 'core',
                area: 'Acceso y cuenta',
                name: 'Correo de prueba de la cuenta de envío',
                kind: MailDispatchKind::Manual,
                trigger: 'El administrador presiona «Enviar correo de prueba» en Configuración, Correos y colas de Nexus.',
                recipients: 'El administrador que lo pidió.',
                whenOff: 'No sale el correo. El botón «Enviar correo de prueba» se ve deshabilitado y no manda nada.',
                subject: 'Correo de prueba de Nexus',
                buttons: ['Enviar correo de prueba'],
            ),
        ];
    }
}

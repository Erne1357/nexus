<?php

use App\Modules\Academic\Enums\PrerequisiteKind;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Specialty;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectPrerequisite;
use App\Modules\AcademicLoad\Rules\AgreementSettings;
use App\Modules\CatalogValidation\Actions\ValidateReview;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\CatalogOwner;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\CatalogValidation\Rules\TeacherAccessSettings;
use App\Modules\Core\Actions\GrantPositionPermission;
use App\Modules\Core\Actions\UnassignPermissionSet;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\DepartmentHeadFocus;
use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Authorization\Permission;
use App\Modules\Core\Authorization\PermissionRegistry;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\MailDispatchState;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\PermissionSet;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\MenuEntry;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Support\PrivacyNotice;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Support\MapElementData;
use App\Modules\Facilities\Support\MapProjection;
use App\Modules\Staffing\Rules\OfferRankingVisibility;
use App\Modules\Students\Models\Student;
use Database\Seeders\DemoSeeder;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use League\Flysystem\UnableToCreateDirectory;
use Livewire\Features\SupportTesting\Testable;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Authorization\FakePermission;
use Tests\Fixtures\Modules\DemoCatalog\DemoCatalogServiceProvider;
use Tests\TestCase;

/*
| Feature y Browser corren con la aplicación de Laravel arrancada y la base de
| pruebas refrescada; Unit y Arch, sin ella.
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Browser');

/*
| Los préstamos de salón están apagados por omisión (tarea 1.53, `academic_load.room_loans_enabled`). Las pruebas corren con
| el valor de producción; las de préstamos los encienden con `beforeEach(fn () => roomLoans())` en su archivo, y la que
| quiere el comportamiento por omisión llama roomLoans(false).
*/
function roomLoans(bool $enabled = true): void
{
    $key = AgreementSettings::ROOM_LOANS_SETTING;

    if ($enabled) {
        Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => $key], ['value' => true]);
    } else {
        Setting::query()->where('key', $key)->delete();
    }
}

/*
| El jefe de departamento nace enfocado en validar (tarea 1.98, `core.department_heads_focused`, encendido por omisión): su menú
| trae solo Mi espacio y lo que valida. Las pruebas que miran sus otras entradas del menú lo apagan con
| `beforeEach(fn () => departmentHeadFocus(false))`; departmentHeadFocus(true) vuelve al valor por omisión.
*/
function departmentHeadFocus(bool $focused = true): void
{
    $key = DepartmentHeadFocus::SETTING;

    if ($focused) {
        Setting::query()->where('key', $key)->delete();
    } else {
        Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => $key], ['value' => false]);
    }

    app(DepartmentHeadFocus::class)->forget();
}

/*
| CE-03 (D1 y D4, 11 de diciembre de 2026): cada envío de correo nace apagado, también en las pruebas. La que espera que
| salga un correo enciende solo su envío con mailDispatchOn('modulo.nombre', …) y mailDispatchOff() lo apaga. Una llave
| que ningún módulo declaró falla (MailDispatchRegistry::get), para que un error de dedo no deje la prueba en verde.
*/
function mailDispatchOn(string ...$keys): void
{
    foreach ($keys as $key) {
        app(MailDispatchRegistry::class)->get($key);
        MailDispatchState::query()->updateOrCreate(['key' => $key], ['enabled' => true]);
    }
}

function mailDispatchOff(string ...$keys): void
{
    foreach ($keys as $key) {
        app(MailDispatchRegistry::class)->get($key);
        MailDispatchState::query()->updateOrCreate(['key' => $key], ['enabled' => false]);
    }
}

/*
| Validar el catálogo de docentes no invita mientras su envío esté apagado (AC-09, `catalog_validation.teacher_invitation`,
| antes el parámetro `catalog_validation.invite_on_validation` de la tarea 1.96). Las pruebas de AC-09 y AC-07 lo encienden
| con `beforeEach(fn () => invitationsOnValidation())`, y la que quiere el comportamiento por omisión llama
| invitationsOnValidation(false).
*/
function invitationsOnValidation(bool $enabled = true): void
{
    $enabled ? mailDispatchOn(TeacherAccessSettings::DISPATCH) : mailDispatchOff(TeacherAccessSettings::DISPATCH);
}

/*
| La Oferta ya no le muestra al docente su lugar en el ranking (tarea 1.104, SEL-21, `staffing.offer_shows_ranking`,
| apagado por omisión). Las pruebas que miran su lugar, su desglose o «Entre tus 3 primeros» lo encienden con
| offerRanking(), y offerRanking(false) vuelve al valor por omisión.
*/
function offerRanking(bool $shown = true): void
{
    $key = OfferRankingVisibility::SETTING;

    if ($shown) {
        Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => $key], ['value' => true]);
    } else {
        Setting::query()->where('key', $key)->delete();
    }
}

/*
| Los browser tests cargan el CSS y el JS compilados (`npm run build`), porque la banda, la credencial
| y el menú no funcionan sin ellos (TestCase los quita para el resto). Usan siempre el manifiesto,
| aunque corra el servidor de desarrollo de Vite: Chromium, dentro del contenedor, no llega a él.
|
| Su servidor atiende todas las peticiones con la misma aplicación, y la sesión conserva en memoria los
| datos de la petición anterior: el `url.intended` que dejó otra página (una tardía de la prueba que
| acababa) llegaba a la sesión de la siguiente, y entrar llevaba a otra pantalla. Al terminar cada
| petición se vacía, como en FPM u Octane; lo guardado ya está en el manejador.
*/
pest()->beforeEach(function () {
    // Cada prueba arranca con la espera de 5 s de Playwright; las del motor de dibujo del mapa la suben
    // (mapEditorDrawing(), tests/Support/Facilities/MapEditorSupport.php). El límite es del proceso: aquí vuelve.
    pest()->browser()->timeout(5_000);
    $this->withVite();
    app(Vite::class)->useHotFile(storage_path('framework/testing/vite-hot-ignorado'));

    Event::listen(RequestHandled::class, function (): void {
        if (app()->resolved('session')) {
            app('session')->driver()->flush();
        }
    });
})->in('Browser');

/**
 * Siembra el demo completo (DemoSeeder) en un browser test y le da a PostgreSQL las estadísticas de lo sembrado.
 *
 * El rollback de cada prueba deja como filas muertas todo lo que sembró, y el autovacuum las limpia cuando le toca,
 * también a media prueba siguiente: lo que esa prueba sembró sigue sin confirmar, no lo cuenta como vivo y deja
 * `reltuples = 0` en tablas con miles de filas. El planificador las cree vacías y cada escritura de la retícula, que
 * recalcula en la misma petición el avance de los alumnos y la proyección de demanda (la cola es `sync`), pasaba de 2 s
 * a más de 20 s: la aserción vencía con la petición en vuelo. `ANALYZE`, dentro de la transacción de la prueba, sí
 * cuenta lo que ella sembró; y su candado (SHARE UPDATE EXCLUSIVE en cada tabla, hasta el rollback) deja fuera al
 * autovacuum, que se salta las tablas que no puede bloquear, por el resto de la prueba.
 */
function seedDemoForBrowser(): void
{
    test()->seed(DemoSeeder::class);

    DB::unprepared('ANALYZE');
}

/**
 * El último toast que el componente mandó mostrar: MaryUI lo evalúa en el navegador como `toast({...})`.
 *
 * @return array{type: string, title: string, description: ?string}|null
 */
function lastToastOf(Testable $component): ?array
{
    $expression = collect($component->effects['xjs'] ?? [])
        ->pluck('expression')
        ->last(fn (string $expression): bool => str_starts_with($expression, 'toast('));

    return $expression === null ? null : json_decode(substr($expression, 6, -1), true)['toast'];
}

/**
 * Marca como revisados todos los registros que hoy tiene la revisión (CV7), como si `$by` (o un usuario nuevo) los
 * hubiera revisado, sin bitácora ni cambio de estado: para poder validarla en una prueba que no trata de las marcas.
 */
function markAllReviewed(CatalogReview $review, ?User $by = null): void
{
    $by ??= User::factory()->create();

    foreach (app(CatalogContentsQuery::class)->records($review) as $record) {
        CatalogReviewMark::query()->firstOrCreate(
            ['catalog_review_id' => $review->getKey(), 'record_id' => $record['id']],
            ['reviewed_by' => $by->getKey(), 'reviewed_at' => now()],
        );
    }
}

/**
 * Valida la revisión con ValidateReview después de marcar como revisado todo lo que tiene (CV7).
 */
function validateAllReviewed(CatalogReview $review, User $actor): CatalogReview
{
    markAllReviewed($review, $actor);

    return app(ValidateReview::class)->handle($review, $actor);
}

/**
 * Las pantallas que siguen, hasta el final de la prueba, abren en `$campus` (o sin campus, con null): lo deja como el
 * último elegido de la sesión (Campus::LAST_CHOSEN_KEY, AZ-02), que es el campus de omisión de WithCampusFilter y
 * WithModalityCampusFilter, porque Livewire::test no lleva el `?campus=` de la URL.
 */
function onCampusPage(?Campus $campus): void
{
    $campus === null ? session()->forget(Campus::LAST_CHOSEN_KEY) : session()->put(Campus::LAST_CHOSEN_KEY, $campus->code);
    app()->forgetScopedInstances();
}

/**
 * Entra como `$user` con `$role` como perfil activo (Actor::ACTIVE_ROLE en la sesión, como lo deja el cambio
 * de perfil): en esta sesión solo cuentan ese puesto y sus nombramientos. Para quien tiene varios puestos; con uno
 * solo, `actingAs()` basta. Lo ven también las peticiones de Livewire::test().
 */
function actingAsRole(User $user, Role $role): TestCase
{
    return test()->actingAs($user)->withSession([Actor::ACTIVE_ROLE => $role->value]);
}

/**
 * Registra el módulo de ejemplo DemoCatalog (tests/Fixtures/Modules) como si hubiera arrancado con la app: indexa los
 * nombres de sus rutas y olvida el menú, el registro de permisos y los servicios de la petición para que se armen otra
 * vez con sus permisos y sus entradas.
 */
function registerDemoCatalog(): void
{
    app()->register(DemoCatalogServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();
    app()->forgetInstance(Navigation::class);
    app()->forgetInstance(PermissionRegistry::class);
    app()->forgetScopedInstances();
}

/**
 * Cambia el registro de permisos por uno con solo los de prueba (FakePermission) y olvida los servicios de la petición
 * para que Actor lo use. Lo que concede: Subdirección, jefe de proyecto docente y Coordinación, todos los de gestión
 * (Coordinación también el personal); el jefe de departamento, los de gestión que no declaran carrera, más
 * ViewCampusUnitCareer (de los de modalidad, ViewModality y ViewModalityUnit); Docente, solo el personal. El admin tiene todos menos ViewCampusCareer, su excepción.
 */
function useFakePermissions(): void
{
    $management = [
        FakePermission::ViewCampus, FakePermission::ViewUnit, FakePermission::ViewCareer, FakePermission::ViewCampusUnit,
        FakePermission::ViewCampusCareer, FakePermission::ViewCampusUnitCareer, FakePermission::ViewAny,
        FakePermission::ViewModality, FakePermission::ViewModalityUnit, FakePermission::ViewModalityCareer,
        FakePermission::ViewModalityCampusCareer,
    ];

    app()->instance(PermissionRegistry::class, PermissionRegistry::fromDeclarations([FakePermission::class], [
        Role::Subdireccion->value => $management,
        Role::JefeDepartamento->value => [
            FakePermission::ViewCampus, FakePermission::ViewUnit, FakePermission::ViewCampusUnit, FakePermission::ViewCampusUnitCareer,
            FakePermission::ViewAny, FakePermission::ViewModality, FakePermission::ViewModalityUnit,
        ],
        Role::JefeProyectoDocente->value => $management,
        Role::Coordinador->value => [...$management, FakePermission::ViewOwn],
        Role::Docente->value => [FakePermission::ViewOwn],
    ], [FakePermission::ViewCampusCareer]));

    app()->forgetScopedInstances();
}

/**
 * La modalidad del catálogo con esa clave (`PRES`, `EAD`, `ENL` o `TNMV`), aunque esté inactiva o borrada: la siembra
 * la migración del catálogo.
 */
function modalityOf(string $code): Modality
{
    return Modality::withTrashed()->where('code', $code)->sole();
}

/**
 * Un campus donde poner los grupos de una carga en una prueba: el primero activo por clave, o uno nuevo. La carga ya no
 * tiene campus (M1) y el campus no sale de su modalidad: `groups.campus_id` sigue obligatoria, así que también lo lleva
 * un grupo de una modalidad sin salones.
 */
function loadCampus(): Campus
{
    return Campus::query()->where('is_active', true)->orderBy('code')->first() ?? Campus::factory()->create();
}

/**
 * Un campus con la forma de antes de contraer la carga por modalidad (2026_11_12_211102, ADR-0025): con su `modality`,
 * su perfil en `settings` y el puente `modality_id` a la modalidad del catálogo que le corresponde. Para las pruebas de
 * las migraciones de la ronda, que corren después del `down()` de la contracción.
 *
 * @param  array<string, mixed>  $settings
 */
function campusBeforeContraction(string $code, string $modality = 'presencial', bool $active = true, array $settings = ModalityProfile::DEFAULTS): Campus
{
    $catalog = ['presencial' => 'PRES', 'mixta' => 'EAD', 'en_linea' => 'ENL', 'virtual_tecnm' => 'TNMV'][$modality];
    $id = (string) Str::uuid7();

    DB::table('campuses')->insert([
        'id' => $id,
        'code' => $code,
        'name' => "Campus {$code}",
        'modality' => $modality,
        'modality_id' => Modality::withTrashed()->where('code', $catalog)->value('id'),
        'settings' => json_encode($settings),
        'is_active' => $active,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Campus::withTrashed()->findOrFail($id);
}

/**
 * Una foto con la forma v1 (MS13): el campus en la raíz y los grupos sin campus, como las que se publicaron antes de la
 * carga por modalidad. Sale de una v2 (la de LoadSnapshotFactory) quitándole la modalidad y el campus de cada grupo.
 *
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function legacySnapshotPayload(array $payload, Campus $campus): array
{
    $legacy = ['schema_version' => 1];

    foreach ($payload as $key => $value) {
        match ($key) {
            'schema_version' => null,
            'modality' => $legacy['campus'] = ['id' => $campus->id, 'code' => $campus->code, 'name' => $campus->name],
            'groups' => $legacy['groups'] = array_map(fn (array $group): array => array_diff_key($group, ['campus' => true]), $value),
            default => $legacy[$key] = $value,
        };
    }

    return $legacy;
}

/**
 * Deja libre un puesto exclusivo (AZ-S7: una Subdirección y un jefe por unidad en cada fecha) para nombrar a otra
 * persona desde hoy: los nombramientos de `$role` en la unidad que empezaron antes de hoy terminan ayer, como un
 * relevo, y los que empiezan hoy o después se borran. La Subdirección va, sin `$orgUnitId`, en Subdirección
 * Académica. El nombramiento nuevo debe empezar hoy (`'valid_from' => today()->toDateString()`).
 */
function vacate(Role $role, ?string $orgUnitId = null): void
{
    $unit = $orgUnitId ?? app(OrgTree::class)->idOf(OrgTree::ACADEMIC);
    $today = today()->toDateString();
    $seat = fn () => RoleAssignment::query()
        ->where('role', $role)
        ->where('org_unit_id', $unit)
        ->where(fn (Builder $query) => $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today));

    $seat()->where('valid_from', '>=', $today)->delete();
    $seat()->update(['valid_to' => today()->subDay()->toDateString()]);
}

/**
 * Un uuid fijo: `fakeKey(10)` siempre da el mismo valor. Sirve para un registro que la prueba no crea,
 * o, con departmentKey() y careerKey(), para comparar contra el que sí crea.
 */
function fakeKey(int $number): string
{
    return sprintf('00000000-0000-7000-8000-%012d', $number);
}

/**
 * El id de un departamento con el uuid de fakeKey($number), que se crea la primera vez: los alcances de
 * las pruebas solo necesitan que exista, y las pruebas comparan contra fakeKey($number).
 */
function departmentKey(int $number): string
{
    return fixedKeyOf(Department::class, $number);
}

/**
 * El id de una carrera con el uuid de fakeKey($number), que se crea la primera vez (ver departmentKey()).
 */
function careerKey(int $number): string
{
    return fixedKeyOf(Career::class, $number);
}

/**
 * Crea con su factory, si no existe, el registro del modelo con el uuid de fakeKey($number), y da ese uuid.
 *
 * @param  class-string<Model>  $model
 */
function fixedKeyOf(string $model, int $number): string
{
    $id = fakeKey($number);

    if (! $model::query()->withTrashed()->whereKey($id)->exists()) {
        $model::factory()->create(['id' => $id]);
    }

    return $id;
}

/**
 * Pone una materia en la retícula de un plan (Academic, tarea 1.7): para las pruebas de retícula, progreso
 * y elegibles.
 */
function placeInPlan(StudyPlan $plan, Subject $subject, int $semester = 1, ?Specialty $specialty = null): StudyPlanSubject
{
    return StudyPlanSubject::factory()->for($plan)->for($subject)->create(['semester' => $semester, 'specialty_id' => $specialty?->id]);
}

/**
 * Pone la materia en la retícula de un plan con un alumno activo (SEL-19): la lista de Materias del jefe solo trae las
 * de retículas activas. Devuelve el plan.
 */
function placeInActivePlan(Subject $subject): StudyPlan
{
    $plan = StudyPlan::factory()->create();
    placeInPlan($plan, $subject);
    Student::factory()->for($plan)->create(['career_id' => $plan->career_id, 'status' => 'activo']);

    return $plan;
}

/**
 * Seria una materia con su requisito en un plan; las dos tienen que estar en su retícula (placeInPlan()).
 */
function seriate(StudyPlan $plan, Subject $subject, Subject $prerequisite, PrerequisiteKind $kind = PrerequisiteKind::Seriacion): SubjectPrerequisite
{
    return SubjectPrerequisite::factory()->create([
        'study_plan_id' => $plan->id,
        'subject_id' => $subject->id,
        'prerequisite_subject_id' => $prerequisite->id,
        'kind' => $kind,
    ]);
}

/**
 * El HTML de una respuesta o de un componente como documento, para afirmar dentro de una parte de la
 * página (la banda, la credencial, el menú) con selectores CSS.
 */
function domOf(TestResponse|Testable|string $html): HTMLDocument
{
    $html = match (true) {
        $html instanceof TestResponse => (string) $html->getContent(),
        $html instanceof Testable => $html->html(),
        default => $html,
    };

    return HTMLDocument::createFromString($html, LIBXML_NOERROR);
}

/**
 * El texto de un elemento con los espacios colapsados; cadena vacía si el elemento no existe.
 */
function textOf(?Element $element): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $element?->textContent ?? ''));
}

/**
 * Expresión de JS para los browser tests: si la búsqueda, los filtros y la acción de la barra de herramientas de
 * catálogo están en un mismo renglón y ningún texto de la búsqueda ni de los filtros se corta (DESIGN.md, "Anatomía
 * de una pantalla de catálogo").
 */
function catalogToolbarInOneRowScript(): string
{
    return <<<'JS'
        (() => {
            const bar = document.querySelector('[data-testid=catalog-toolbar]');
            const rects = [bar.querySelector('[data-testid=catalog-search]'), ...bar.querySelectorAll('[data-testid=catalog-filters] > *'), bar.lastElementChild]
                .map((element) => element.getBoundingClientRect());
            const oneRow = Math.max(...rects.map((rect) => rect.top)) < Math.min(...rects.map((rect) => rect.bottom));
            const context = document.createElement('canvas').getContext('2d');
            const fits = (element, text) => {
                const style = getComputedStyle(element);
                context.font = style.font;
                return context.measureText(text).width <= element.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            };
            const search = bar.querySelector('input');

            return oneRow
                && fits(search, search.placeholder)
                && [...bar.querySelectorAll('select')].every((select) => fits(select, select.selectedOptions[0]?.text ?? ''));
        })()
        JS;
}

/**
 * La bitácora escrita después del arranque de la prueba (la bitácora es inmutable: no se vacía).
 *
 * @return Builder<Activity>
 */
function activitySince(): Builder
{
    return Activity::query()->where('id', '>', test()->activityBase);
}

/**
 * La unidad del Departamento de Servicios Escolares (OrgTree::SCHOOL_SERVICES), colgada de la Subdirección de Planeación
 * y Vinculación como en el organigrama oficial (R-V2-5): la crea la primera vez. Sus revisiones de catálogo son las de
 * materias, planes y carreras de todo el Tec (CV15).
 */
function schoolServicesUnit(): OrgUnit
{
    $tree = app(OrgTree::class);

    if (($id = $tree->idOf(OrgTree::SCHOOL_SERVICES)) !== null) {
        return OrgUnit::query()->findOrFail($id);
    }

    $planning = OrgUnit::query()->where('code', 'SUB-PLANEACION')->first()
        ?? OrgUnit::factory()->create(['code' => 'SUB-PLANEACION', 'name' => 'Subdirección de Planeación y Vinculación', 'kind' => OrgUnitKind::Subdireccion, 'parent_id' => $tree->idOf(OrgTree::ROOT)]);
    $unit = OrgUnit::factory()->create(['code' => OrgTree::SCHOOL_SERVICES, 'name' => 'Departamento de Servicios Escolares', 'kind' => OrgUnitKind::Departamento, 'parent_id' => $planning->id]);

    app()->forgetScopedInstances();

    return $unit;
}

/**
 * Un jefe del Departamento de Servicios Escolares (AZ-S15), que valida las materias, los planes y las carreras de todo el
 * Tec (CV15). Crea la unidad si falta.
 *
 * @param  array<string, mixed>  $attributes
 */
function schoolServicesHead(array $attributes = []): User
{
    return User::factory()->withRole(Role::JefeDepartamento, ['org_unit_id' => schoolServicesUnit()->id])->create($attributes);
}

/**
 * La unidad del Departamento de Comunicación y Difusión (OrgTree::COMMUNICATION), colgada de la Subdirección de
 * Planeación y Vinculación como en el organigrama oficial (AZ-S1): la crea la primera vez. Sus permisos son los de
 * CO-01.
 */
function communicationUnit(): OrgUnit
{
    $tree = app(OrgTree::class);

    if (($id = $tree->idOf(OrgTree::COMMUNICATION)) !== null) {
        return OrgUnit::query()->findOrFail($id);
    }

    $planning = OrgUnit::query()->where('code', 'SUB-PLANEACION')->first()
        ?? OrgUnit::factory()->create(['code' => 'SUB-PLANEACION', 'name' => 'Subdirección de Planeación y Vinculación', 'kind' => OrgUnitKind::Subdireccion, 'parent_id' => $tree->idOf(OrgTree::ROOT)]);
    $unit = OrgUnit::factory()->create(['code' => OrgTree::COMMUNICATION, 'name' => 'Departamento de Comunicación y Difusión', 'kind' => OrgUnitKind::Departamento, 'parent_id' => $planning->id]);

    app()->forgetScopedInstances();

    return $unit;
}

/**
 * La unidad del Departamento de Recursos Humanos (OrgTree::HUMAN_RESOURCES), colgada de la Subdirección de Servicios
 * Administrativos como en el organigrama oficial: la crea la primera vez. Sus permisos son los de CV25.
 */
function humanResourcesUnit(): OrgUnit
{
    $tree = app(OrgTree::class);

    if (($id = $tree->idOf(OrgTree::HUMAN_RESOURCES)) !== null) {
        return OrgUnit::query()->findOrFail($id);
    }

    $administrative = OrgUnit::query()->where('code', 'SUB-ADMINISTRATIVA')->first()
        ?? OrgUnit::factory()->create(['code' => 'SUB-ADMINISTRATIVA', 'name' => 'Subdirección de Servicios Administrativos', 'kind' => OrgUnitKind::Subdireccion, 'parent_id' => $tree->idOf(OrgTree::ROOT)]);
    $unit = OrgUnit::factory()->create(['code' => OrgTree::HUMAN_RESOURCES, 'name' => 'Departamento de Recursos Humanos', 'kind' => OrgUnitKind::Departamento, 'parent_id' => $administrative->id]);

    app()->forgetScopedInstances();

    return $unit;
}

/** El jefe (`jefe_departamento`) o alguien del personal (`personal`) de Recursos Humanos (CV25). */
function humanResourcesUser(Role $role = Role::Personal): User
{
    return User::factory()->withRole($role, ['org_unit_id' => humanResourcesUnit()->id])->create();
}

/**
 * Una jefatura académica que además es la de Recursos Humanos (CV25): para probar las bajas desde la validación, que
 * una jefatura sola ya no hace.
 */
function alsoHeadsHumanResources(User $head): User
{
    RoleAssignment::factory()->for($head)->create(['role' => Role::JefeDepartamento, 'org_unit_id' => humanResourcesUnit()->id]);
    app()->forgetScopedInstances();

    return $head;
}

/**
 * La jefa del Departamento de Comunicación y Difusión (CO-01). Crea la unidad si falta.
 *
 * @param  array<string, mixed>  $attributes
 */
function communicationHead(array $attributes = []): User
{
    return User::factory()->withRole(Role::JefeDepartamento, ['org_unit_id' => communicationUnit()->id])->create($attributes);
}

/**
 * Una persona del personal de Comunicación y Difusión: el puesto «Personal de área» sobre su unidad (CO-01, CO-02).
 * Crea la unidad si falta.
 *
 * @param  array<string, mixed>  $attributes
 */
function communicationStaff(array $attributes = []): User
{
    return User::factory()->withRole(Role::Personal, ['org_unit_id' => communicationUnit()->id])->create($attributes);
}

/**
 * Deja validadas en el periodo las revisiones generales (sin salones) que exige HC-14 a la carga de `$departmentId`: su
 * revisión de docentes y las de Servicios Escolares (materias, planes y carreras, una sola del Tec; CV15). Las crea si
 * faltan y, si ya existían, las valida; las de Servicios Escolares sirven a todos los departamentos. `$except` deja fuera
 * esos catálogos.
 *
 * @param  list<Catalog>  $except
 */
function validateGeneralCatalogs(string $termId, string $departmentId, array $except = []): void
{
    foreach (Catalog::general() as $catalog) {
        if (in_array($catalog, $except, true)) {
            continue;
        }

        $department = $catalog->owner() === CatalogOwner::Department ? $departmentId : null;
        $review = CatalogReview::query()->where('term_id', $termId)->where('catalog', $catalog)->where('department_id', $department)->first();

        if ($review === null) {
            CatalogReview::factory()->general($catalog)->validated()->create(['term_id' => $termId, 'department_id' => $department]);
        } elseif ($review->status !== ReviewStatus::Validated) {
            $review->update(['status' => ReviewStatus::Validated, 'validated_by' => User::factory()->create()->id, 'validated_at' => now()]);
        }
    }
}

/**
 * Deja confirmados `$rooms` en la revisión de salones validada de `$departmentId` en el periodo (tarea 1.53, SEL-01): los
 * pone del departamento y en la foto de la revisión, que crea validada si falta (y vuelve a validar si no lo estaba). Los
 * salones que ya estaban en la foto se conservan.
 *
 * @param  list<Room>  $rooms
 */
function confirmRooms(string $termId, string $departmentId, array $rooms): CatalogReview
{
    $review = CatalogReview::query()->firstOrNew(['term_id' => $termId, 'department_id' => $departmentId, 'catalog' => Catalog::Rooms]);
    $review->campus_id = null;
    $review->status = ReviewStatus::Validated;
    $review->validated_by ??= User::factory()->create()->id;
    $review->validated_at ??= now();

    foreach ($rooms as $room) {
        $room->update(['department_id' => $departmentId]);
    }

    $snapshot = collect($review->snapshot ?? [])->keyBy('id');

    foreach ($rooms as $room) {
        $snapshot[$room->id] = ['id' => $room->id, 'code' => $room->code, 'name' => $room->name];
    }

    $review->snapshot = $snapshot->values()->all();
    $review->save();

    return $review;
}

/**
 * Los bytes de una imagen ficticia (fotos de lotes en ZIP; la usan las pruebas de Communication).
 */
function batchImage(string $format = 'jpeg'): string
{
    $image = imagecreatetruecolor(300, 400);
    imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 200));
    ob_start();
    $format === 'png' ? imagepng($image) : imagejpeg($image);

    return (string) ob_get_clean();
}

/**
 * Un ZIP con esos archivos (nombre dentro del ZIP => bytes).
 *
 * @param  array<string, string>  $files
 */
function zipOf(array $files): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($files as $name => $bytes) {
        $zip->addFromString($name, $bytes);
    }

    $zip->close();

    return UploadedFile::fake()->createWithContent('lote.zip', (string) file_get_contents($path));
}

/**
 * Envuelve el disco falso `$name` (ya creado con Storage::fake) en uno que devuelve false (sin lanzar, como `'throw' => false`) en los métodos dados:
 * simula un directorio sin permiso de escritura o un disco lleno. Lo demás pasa al disco falso de verdad.
 *
 * @param  list<string>  $methods
 */
function failingDisk(string $name, array $methods): void
{
    $disk = Mockery::mock(Storage::disk($name))->makePartial();

    foreach ($methods as $method) {
        $disk->shouldReceive($method)->andReturn(false);
    }

    Storage::set($name, $disk);
}

/**
 * Un disco que lanza `League\Flysystem\UnableToCreateDirectory` en los métodos dados (el montaje roto de producción,
 * aunque el disco tenga `throw => false`).
 *
 * @param  list<string>  $methods
 */
function throwingDisk(string $name, array $methods): void
{
    $disk = Mockery::mock(Storage::disk($name))->makePartial();

    foreach ($methods as $method) {
        $disk->shouldReceive($method)->andThrow(UnableToCreateDirectory::atLocation('fotos-personal/x'));
    }

    Storage::set($name, $disk);
}

/**
 * Deja al usuario de un alumno recién migrado (con su NIP del SII, SyncStudentAccounts) como si ya hubiera cambiado su
 * NIP por una contraseña propia y aceptado el aviso de privacidad vigente (AC-12 y AC-22), para que sus peticiones HTTP
 * pasen EnsurePasswordIsChanged y EnsurePrivacyNoticeAccepted. Las de Livewire::test() no pasan por esos middleware.
 */
function settledStudentUser(User $user): User
{
    $user->forceFill([
        'password_origin' => PasswordOrigin::User,
        'privacy_notice_accepted_at' => now(),
        'privacy_notice_version' => PrivacyNotice::VERSION,
    ])->save();

    return $user;
}

/**
 * Los puntos [lat, lng] de un elemento del mapa del campus, proyectados a metros [x, z] con 2 decimales: como los
 * dibuja el visor y como salen en la publicación.
 *
 * @return list<array{0: float, 1: float}>
 */
function mapMeters(MapElementData $element): array
{
    $projection = new MapProjection;

    return array_map(
        fn (array $point): array => array_map(fn (float $meters): float => round($meters, 2), $projection->toMeters(...$point)),
        $element->points,
    );
}

/**
 * Los puntos de un elemento del borrador del mapa (el modelo), en metros [x, z] con 2 decimales; ver mapMeters().
 *
 * @return list<array{0: float, 1: float}>
 */
function mapMetersOf(MapElement $element): array
{
    return mapMeters(new MapElementData($element->kind, $element->key, points: $element->points));
}

/**
 * Convierte puntos en metros [x, z] a pares [lat, lng], para escribir las pruebas del mapa en metros.
 *
 * @param  list<array{0: float|int, 1: float|int}>  $meters
 * @return list<array{0: float, 1: float}>
 */
function mapLatLng(array $meters): array
{
    $projection = new MapProjection;

    return array_map(fn (array $point): array => $projection->toLatLng(...$point), $meters);
}

/**
 * Deja al puesto solo con esos permisos sueltos, sin su rol de fábrica: lo que el admin hace en «Puestos y permisos».
 *
 * @param  list<Permission>  $permissions
 */
function positionOnlyWith(Role $role, array $permissions): void
{
    app(UnassignPermissionSet::class)->handle($role, PermissionSet::query()->where('factory_role', $role->value)->sole());

    foreach ($permissions as $permission) {
        app(GrantPositionPermission::class)->handle($role, $permission);
    }
}

/**
 * Las entradas del área Comunicación y Difusión que ve `$user` en su menú.
 *
 * @return list<string>
 */
function communicationMenuOf(User $user): array
{
    test()->actingAs($user);

    $labels = [];

    foreach (app(Navigation::class)->visibleByArea(app(Actor::class)) as $area) {
        if ($area['area'] === NavigationArea::Comunicacion) {
            foreach ($area['groups'] as $group) {
                array_push($labels, ...array_map(fn (MenuEntry $entry): string => $entry->item->label, $group['entries']));
            }
        }
    }

    return $labels;
}

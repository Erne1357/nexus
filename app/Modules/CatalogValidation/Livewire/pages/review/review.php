<?php

use App\Modules\Academic\Enums\CareerLevel;
use App\Modules\Academic\Enums\StudyPlanStanding;
use App\Modules\Academic\Enums\SubjectKind;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\Academic\Queries\SubjectAliasQuery;
use App\Modules\CatalogValidation\Actions\AddReviewTeacher;
use App\Modules\CatalogValidation\Actions\ClaimRooms;
use App\Modules\CatalogValidation\Actions\CorrectRecord;
use App\Modules\CatalogValidation\Actions\DisableReviewTeacher;
use App\Modules\CatalogValidation\Actions\DisableReviewTeachers;
use App\Modules\CatalogValidation\Actions\DischargeReviewTeacher;
use App\Modules\CatalogValidation\Actions\FlagRecord;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Actions\ReleaseRoomClaim;
use App\Modules\CatalogValidation\Actions\ReopenReview;
use App\Modules\CatalogValidation\Actions\RequestTeacherChange;
use App\Modules\CatalogValidation\Actions\ResolveFlag;
use App\Modules\CatalogValidation\Actions\SetRecordActive;
use App\Modules\CatalogValidation\Actions\SetReviewTeacherEmail;
use App\Modules\CatalogValidation\Actions\UnmarkRecordReviewed;
use App\Modules\CatalogValidation\Actions\ValidateEmptyReviews;
use App\Modules\CatalogValidation\Actions\ValidateReview;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\CatalogValidationPermission;
use App\Modules\CatalogValidation\Enums\DischargeReason;
use App\Modules\CatalogValidation\Enums\ReviewFlag;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Enums\TeacherRequest;
use App\Modules\CatalogValidation\Enums\TeacherRequestReason;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Queries\CareerReviewRowsQuery;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\CatalogValidation\Queries\CatalogRecordsQuery;
use App\Modules\CatalogValidation\Queries\CatalogReviewQuery;
use App\Modules\CatalogValidation\Queries\PlanReviewRowsQuery;
use App\Modules\CatalogValidation\Queries\ReviewOwner;
use App\Modules\CatalogValidation\Queries\RoomClaimQuery;
use App\Modules\CatalogValidation\Queries\UnplacedSubjectsQuery;
use App\Modules\CatalogValidation\Rules\CatalogReviewRules;
use App\Modules\CatalogValidation\Rules\TeacherAccessSettings;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\LoadStages;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Enums\Stage;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\EmailAddress;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Queries\BuildingQuery;
use App\Modules\Facilities\Queries\RoomQuery;
use App\Modules\Facilities\Rules\RoomRules;
use App\Modules\Faculty\Enums\FacultyPermission;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Enums\TeacherDegree;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Queries\TeacherAccessQuery;
use App\Modules\Faculty\Queries\TeacherQuery;
use App\Modules\Faculty\Queries\TeacherTermReadinessQuery;
use App\Modules\Faculty\Rules\HumanResourcesReach;
use App\Modules\Faculty\Rules\PositionCategories;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * Validación de catálogos del departamento (docs/dominio/reglas-de-negocio.md, "Validación de catálogos"),
 * variante C «tablero de tarjetas» (DESIGN.md). Toma el periodo activo de la credencial y, de la URL,
 * el departamento (`?department=`, o `servicios-escolares` para las materias, los planes y las carreras de todo el Tec,
 * que valida Servicios Escolares; CV15) y el catálogo abierto (`?catalogo=`).
 *
 * Tablero: el avance (HC-14) y una tarjeta por revisión del periodo, con «N de M revisados», su barra y Validar o
 * Reabrir. Lista de un catálogo (opción A «Tabla con columna Revisión», elegida por el usuario el 12 de noviembre de
 * 2026): búsqueda, el filtro segmentado Por revisar · Revisados · Con observación · Todos (`?revision=`), la tabla con
 * casillas y la columna «Revisión», y un drawer por registro para corregirlo (CV1, CV2) y ver, poner y resolver
 * observaciones (CV4). Las revisiones no son de un campus: la de salones cubre los de todos los campus (decisión 6), y
 * el jefe mueve un salón a un edificio de otro campus (CV-S10). En docentes, el jefe captura el correo institucional en
 * un recuadro junto al nombre (CV1, AC-06), también con la revisión validada (CV-S2, D11); quita a uno de su
 * departamento desde «Acciones», con un motivo opcional (CV8, CV-S8, D8) y agrega a uno que ya existe, buscándolo por
 * RFC o nombre (CV-S9). En el tablero valida en un paso los catálogos sin registros activos (CV7, D5).
 * Cada registro se marca como revisado desde su fila, o varios a la vez (la selección vive en el navegador y llega a
 * markSelected()), y Validar solo se activa con todos revisados (CV7); la tarjeta, la pestaña y el renglón de la lista
 * dicen cuántos van.
 *
 * El jefe cubre su departamento (docentes y salones) y el de Servicios Escolares, las materias, los planes y las carreras
 * (CV15); Subdirección y el admin abren cualquiera en lectura, y solo resuelven
 * observaciones (CV-S1): no ven los controles que no pueden usar (marcar, validar, reabrir, quitar, observar) y la
 * cabecera les habla a ellos (tarea 1.21). Toda escritura pasa por su Action, después de autorizar con
 * CatalogReviewPolicy en cada método público, porque la petición puede llegar con una pantalla que abrió otra sesión.
 * Los errores de las Actions (vetos, revisión validada) salen en la pantalla.
 */
new #[Title('Validación de catálogos')] class extends Component
{
    use Toast, WithPagination;

    /** Por qué un docente dado de baja que ocupa un puesto no se agrega desde aquí (CV-S9). */
    private const string STAFF_REACTIVATION = 'Está dado de baja y ocupa un puesto: lo reactivan el administrador o la Subdirección.';

    /** Por qué un docente inactivo solo se ve (CV14). */
    private const string INACTIVE_TEACHER = 'Un docente inactivo no se valida: solo se puede ver.';

    /** Por qué el correo institucional de quien ocupa otro puesto no se cambia desde aquí (AC-06). */
    /** CV26: el aviso al enviar una solicitud. */
    private const string REQUEST_SENT = 'Solicitud enviada. La atenderá el administrador.';

    private const string STAFF_EMAIL = 'El correo institucional de un docente que ocupa otro puesto solo lo cambia el administrador.';

    /** Cuántos registros trae cada página de la lista. */
    private const int PER_PAGE = 50;

    /** CV16: con la revisión validada no se reclama ni se suelta; hay que reabrirla. */
    private const string CLAIM_VALIDATED = 'La revisión de Salones ya está validada: reábrela para reclamar salones.';

    private const string RELEASE_VALIDATED = 'La revisión de Salones ya está validada: reábrela para soltar un salón.';

    /** El departamento abierto; vacío es el primero que cubre el jefe. Se valida en cada petición. */
    #[Url]
    public string $department = '';

    /** El catálogo de la lista abierta (`teachers`, `rooms`, `subjects`, `study_plans`, `careers`); vacío es el tablero. */
    #[Url(as: 'catalogo', history: true)]
    public string $catalog = '';

    /** Solo docentes: '' (todos), 'disponibilidad', 'perfil' (los activos a los que les falta, CV6) o 'correo' (sin correo institucional, AC-06). */
    #[Url(as: 'falta')]
    public string $missing = '';

    public string $search = '';

    /** Solo docentes (CV14): '' (solo los activos, por omisión), 'inactivos' o 'todos'. Los inactivos no se validan, solo se ven. */
    #[Url(as: 'estado')]
    public string $status = '';

    /** Solo con foto anterior: '' (todos) o 'added' (las altas); 'removed' no se queda, abre el drawer de bajas. */
    public string $change = '';

    public bool $showRemoved = false;

    /**
     * El filtro segmentado de la lista (CV7): 'por-revisar' (activos sin revisar), 'revisados', 'con-observacion' (con
     * observación abierta) o 'todos'. Al abrir un catálogo, «Por revisar» si queda alguno y la revisión no está validada;
     * si no, «Todos» (segmentOrDefault()).
     */
    #[Url(as: 'revision')]
    public string $segment = '';

    /** Solo salones: el campus y el edificio que deja la lista (ids; vacío, todos). */
    public string $roomCampus = '';

    public string $roomBuilding = '';

    /** Solo en las de Servicios Escolares (CV15): el departamento que deja la lista (id; vacío, todos). */
    public string $recordDepartment = '';

    /** Solo carreras: el nivel (`licenciatura`, `posgrado`) y la actividad (`activas`, `inactivas`) que dejan la lista; vacío, todas. */
    #[Url(as: 'nivel')]
    public string $careerLevel = '';

    #[Url(as: 'actividad')]
    public string $activity = '';

    /** Planes (CV21): la carrera, la condición (vigente, especialidad, histórico) y el estado de la barra. */
    #[Url(as: 'carrera')]
    public string $planCareer = '';

    #[Url(as: 'tipo')]
    public string $planStanding = '';

    #[Url(as: 'plan-estado')]
    public string $planState = '';

    /** Materias (CV21): solo las que esperan lugar en este plan (id). */
    #[Url(as: 'plan')]
    public string $subjectPlan = '';

    public bool $showConfirm = false;

    /** 'validate' o 'reopen'; solo lo pone confirm(). */
    #[Locked]
    public string $confirmAction = '';

    #[Locked]
    public string $confirmCatalog = '';

    public bool $showDrawer = false;

    /** El registro del drawer; null si no hay. El navegador no lo puede cambiar. */
    #[Locked]
    public ?string $editingId = null;

    public string $name = '';

    public string $theory_hours = '';

    public string $practice_hours = '';

    public string $credits = '';

    public string $kind = '';

    public bool $needs_lab = false;

    /** El nivel de una carrera (CareerLevel o vacío, sin nivel). */
    public string $level = '';

    public string $version = '';

    public string $semesters_count = '';

    public string $total_credits = '';

    public string $valid_from = '';

    public string $valid_until = '';

    public string $min_load = '';

    public string $max_load = '';

    public string $type = '';

    public string $capacity = '';

    public string $features = '';

    /** El edificio de un salón; uno de otro campus lo mueve a ese campus (CV-S10). */
    public string $building_id = '';

    /** El correo institucional de un docente (AC-06). */
    public string $institutional_email = '';

    /** El grado, el correo personal y la fecha de ingreso de un docente (CV17). */
    public string $degree = '';

    public string $email = '';

    public string $hired_on = '';

    /**
     * Las plazas de un docente en el panel «Corregir docente» (CV17): `id` (vacío si es nueva), `kind`, `category`
     * (la clave del catálogo o vacía, PL-01), `base_hours`, `valid_from` y `valid_to`.
     *
     * @var list<array{id: string, kind: string, category: string, base_hours: string, valid_from: string, valid_to: string}>
     */
    public array $positions = [];

    /** El drawer «Agregar docente» y lo que se busca en él, RFC o nombre (CV-S9). */
    public bool $showAddTeacher = false;

    public string $teacherSearch = '';

    public bool $is_active = true;

    /** Los modales «Inhabilitar» y «Fallecido» (CV19): el docente, que el navegador no cambia, y cuál de los dos es. */
    public bool $showDisable = false;

    #[Locked]
    public ?string $disableId = null;

    /** Un valor de TeacherDeactivationReason: `unknown` (Inhabilitar) o `deceased` (Fallecido). */
    #[Locked]
    public string $disableKind = '';

    /** El modal «Inhabilitar N» (CV19, en bloque): los docentes elegidos en el navegador, que el modal ya no cambia. */
    public bool $showDisableSelected = false;

    /** @var list<string> */
    #[Locked]
    public array $disableIds = [];

    /** El modal «Desasignar de <departamento>» (CV8): el docente, que el navegador no cambia, y el motivo opcional (D8). */
    public bool $showDischarge = false;

    /** CV26: «Solicitar baja» de una fila o de los elegidos. */
    public bool $showRequest = false;

    /** @var list<string> */
    #[Locked]
    public array $requestIds = [];

    public string $requestReason = '';

    public string $requestComment = '';

    /** CV26: «Solicitar plaza», en el panel del docente. */
    public string $positionRequest = '';

    #[Locked]
    public ?string $dischargeId = null;

    /** Un valor de DischargeReason o vacío (sin motivo). */
    public string $dischargeKind = '';

    /** El motivo escrito, solo con «Otro». */
    public string $dischargeText = '';

    /** La confirmación de «Validarlos», los catálogos sin registros activos (CV7, D5). */
    /** «Reclamar salones sin dueño» (CV16): el drawer, su búsqueda, sus filtros y cuántos salones muestra. */
    public bool $showClaim = false;

    public string $claimSearch = '';

    public string $claimCampus = '';

    public string $claimBuilding = '';

    public int $claimLimit = 40;

    /** «Soltar» un salón reclamado (CV16): su modal y el salón. */
    public bool $showRelease = false;

    #[Locked]
    public ?string $releaseId = null;

    /** El modal «Activar/Desactivar» de una carrera (CV20): el registro, que el navegador no cambia. */
    public bool $showActive = false;

    #[Locked]
    public ?string $activeId = null;

    /** Lo que pide el modal: `activate` o `deactivate`, fijado al abrirlo (así un envío repetido no lo invierte). */
    #[Locked]
    public string $activeTarget = '';

    public bool $showEmpty = false;

    /**
     * Las revisiones que nombra esa confirmación: «Validarlos» valida esas y no otras, todas o ninguna.
     *
     * @var list<string>
     */
    #[Locked]
    public array $emptyIds = [];

    /** El tipo de la observación nueva. */
    public string $flag = '';

    public string $comment = '';

    /** Lo resuelto en esta petición: departamentos, selección, periodo y revisiones. */
    private ?array $resolved = null;

    /** Las consultas de esta petición, memorizadas: cada una cuenta los alumnos una sola vez. @var array<class-string, object> */
    private array $queries = [];

    /** Las cifras de Materias de esta petición, por id de revisión. @var array<string, array{pending: int, waiting: int, loose: int, all: int}> */
    private array $subjectCountsMemo = [];

    public function mount(): void
    {
        $state = $this->state();

        if ($this->department === '' && $state['department'] !== null) {
            $this->department = $state['department']->id;
        }

        $this->status = in_array($this->status, ['inactivos', 'todos'], true) ? $this->status : '';
        $this->careerLevel = CareerLevel::tryFrom($this->careerLevel)?->value ?? '';
        $this->activity = in_array($this->activity, ['activas', 'inactivas'], true) ? $this->activity : '';
        $this->planStanding = StudyPlanStanding::tryFrom($this->planStanding)?->value ?? '';
        $this->planState = in_array($this->planState, ['por-revisar', 'revisados', 'inactivos'], true) ? $this->planState : '';
        $this->segment = $this->segmentOrDefault($this->segment);

        // CV14: los inactivos no entran en «Por revisar» (CV7); con ellos a la vista, la entrada es «Todos».
        if (($this->status !== '' || $this->activity === 'inactivas') && $this->segment === 'por-revisar') {
            $this->segment = 'todos';
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(CatalogReviewQuery $reviews, CatalogRecordsQuery $records, CatalogContentsQuery $contents, TeacherAccessQuery $access): array
    {
        $state = $this->state();
        $data = ['departments' => $state['departments'], 'department' => $state['department'], 'term' => $state['term'], 'viewOnly' => $this->viewOnlyOn($state['department']?->id)];

        // CV18: con alguna revisión validada y la carga en la etapa de la propuesta, se sugiere ir a la Bandeja.
        $data['inboxLinks'] = ! $data['viewOnly'] && $state['reviews']->contains(fn (CatalogReview $review): bool => $review->status === ReviewStatus::Validated) ? $this->inboxLinks() : [];

        $empty = match (true) {
            $state['department'] === null => 'department',
            $state['term'] === null => 'term',
            $state['reviews']->isEmpty() => 'reviews',
            default => null,
        };

        if ($empty !== null) {
            return [...$data, 'empty' => $empty, 'firstTerm' => false, 'cards' => collect(), 'tabs' => [], 'progress' => null, 'current' => null, 'confirming' => null, 'missingInvitations' => ['email' => 0, 'user' => 0], 'emptyReviews' => collect(), 'emptyConfirming' => collect()];
        }

        $reviewed = $contents->progressOf($state['reviews']);

        $open = $this->openCatalog();
        $openReview = $open === null ? null : $state['reviews']->first(fn (CatalogReview $review): bool => $review->catalog === $open);

        /*
        | El tablero arma las cinco tarjetas y el avance (HC-14); la lista, solo la revisión abierta y sin preguntar
        | por el veto de Reabrir (confirm() lo vuelve a preguntar al pedirlo).
        */
        $current = $openReview === null ? null : $this->card($openReview, $reviews, false, $reviewed[$openReview->getKey()]);
        $cards = $current === null ? $this->byWork($state['reviews']->map(fn (CatalogReview $review): array => $this->card($review, $reviews, true, $reviewed[$review->getKey()]))) : collect([$current]);
        $firstTerm = $current === null
            ? $cards->every(fn (array $card): bool => $card['summary']['added'] === null)
            : $state['reviews']->every(fn (CatalogReview $review): bool => $reviews->previousValidation($review) === null);
        $data += ['empty' => null, 'firstTerm' => $firstTerm, 'cards' => $cards, 'tabs' => $state['reviews']->map(fn (CatalogReview $review): array => ['catalog' => $review->catalog, 'status' => $review->status, 'reviewed' => $reviewed[$review->getKey()]])->all(), 'progress' => $current === null ? $this->progress($state, $reviewed) : null, 'current' => $current];

        $data += $this->confirmation($cards, $access);
        $data['emptyReviews'] = $current === null ? $this->emptyReviews($state['reviews'], $reviewed) : collect();
        $data['emptyConfirming'] = $state['reviews']->filter(fn (CatalogReview $review): bool => in_array($review->getKey(), $this->emptyIds, true))->values();

        return [...$data, ...($current === null ? ['page' => null] : $this->list($current, $records, $contents))];
    }

    public function updated(string $property): void
    {
        // Las categorías cambian con el tipo de plaza (PL-01): al cambiarlo, la de antes ya no aplica.
        if (preg_match('/^positions\.(\d+)\.kind$/', $property, $match) === 1 && isset($this->positions[(int) $match[1]])) {
            $this->positions[(int) $match[1]]['category'] = '';
        }

        if ($property === 'department') {
            $this->resolved = null;
        }

        if (in_array($property, ['search', 'segment', 'status', 'missing', 'change', 'roomCampus', 'roomBuilding', 'recordDepartment', 'careerLevel', 'activity', 'planCareer', 'planStanding', 'planState', 'subjectPlan', 'department', 'catalog'], true)) {
            $this->resetPage();
        }

        /*
        | Las bajas ya no están en el catálogo: «Bajas» no filtra la tabla, abre el drawer con la lista de la foto.
        */
        if ($property === 'change') {
            $this->showRemoved = $this->change === 'removed';
            $this->change = $this->change === 'added' ? 'added' : '';
        }

        /*
        | «Falta» deja docentes activos con o sin marca: al elegirlo, el filtro segmentado pasa a «Todos».
        */
        if ($property === 'missing' && $this->missing !== '') {
            $this->segment = 'todos';
        }

        /*
        | CV14: «Estado» solo tiene dos valores además de los activos; los inactivos no entran en «Por revisar» (CV7), así
        | que al verlos el filtro segmentado pasa a «Todos».
        */
        if ($property === 'status') {
            $this->status = in_array($this->status, ['inactivos', 'todos'], true) ? $this->status : '';
            $this->segment = $this->status === '' ? $this->segmentOrDefault('') : 'todos';
        }

        if ($property === 'segment') {
            $this->segment = $this->segmentOrDefault($this->segment);
        }

        /*
        | Carreras: nivel y actividad solo tienen los valores de sus filtros; las inactivas no entran en «Por revisar» (CV7),
        | así que verlas pasa el filtro segmentado a «Todos».
        */
        if ($property === 'careerLevel') {
            $this->careerLevel = CareerLevel::tryFrom($this->careerLevel)?->value ?? '';
        }

        if ($property === 'activity') {
            $this->activity = in_array($this->activity, ['activas', 'inactivas'], true) ? $this->activity : '';
            $this->activity === 'inactivas' && $this->segment = 'todos';
        }

        if ($property === 'planStanding') {
            $this->planStanding = StudyPlanStanding::tryFrom($this->planStanding)?->value ?? '';
        }

        if ($property === 'planState') {
            $this->planState = in_array($this->planState, ['por-revisar', 'revisados', 'inactivos'], true) ? $this->planState : '';
        }

        if ($property === 'roomCampus') {
            $this->roomBuilding = '';
        }

        if (in_array($property, ['claimSearch', 'claimCampus', 'claimBuilding'], true)) {
            $this->claimLimit = 40;
        }

        if ($property === 'claimCampus') {
            $this->claimBuilding = '';
        }

        if (in_array($property, ['department', 'catalog'], true)) {
            $this->reset('search', 'segment', 'status', 'missing', 'change', 'roomCampus', 'roomBuilding', 'recordDepartment', 'careerLevel', 'activity', 'planCareer', 'planStanding', 'planState', 'subjectPlan', 'showActive', 'activeId', 'activeTarget', 'showDrawer', 'showRemoved', 'showAddTeacher', 'teacherSearch', 'editingId', 'showDischarge', 'dischargeId', 'dischargeKind', 'dischargeText', 'showDisable', 'disableId', 'disableKind', 'showDisableSelected', 'disableIds', 'showRequest', 'requestIds', 'requestReason', 'requestComment', 'positionRequest', 'showEmpty', 'emptyIds', 'showClaim', 'claimSearch', 'claimCampus', 'claimBuilding', 'claimLimit', 'showRelease', 'releaseId');
            $this->segment = $this->segmentOrDefault('');
        }
    }

    /**
     * «Quitar filtros» de una lista sin resultados: todo, y el filtro segmentado en «Todos».
     */
    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'missing', 'change', 'roomCampus', 'roomBuilding', 'recordDepartment', 'careerLevel', 'activity', 'planCareer', 'planStanding', 'planState', 'subjectPlan');
        $this->segment = $this->openCatalog() === Catalog::Subjects ? 'todas' : 'todos';
        $this->resetPage();
    }

    /**
     * Pide confirmar Validar o Reabrir una revisión (el modal del tablero y de la lista).
     */
    public function confirm(string $action, string $catalog): void
    {
        $review = $this->reviewOf($catalog);
        $this->resetValidation();

        if ($action === 'reopen') {
            $this->authorize('reopen', $review);
            $vetoes = app(CatalogReviewQuery::class)->reopeningVetoes($review);

            if ($vetoes !== []) {
                throw ValidationException::withMessages(['status' => $vetoes]);
            }
        } else {
            abort_unless($action === 'validate', 404);
            $this->authorize('validate', $review);
            app(CatalogReviewRules::class)->ensureAllReviewed($review);
        }

        $this->confirmAction = $action;
        $this->confirmCatalog = $catalog;
        $this->showConfirm = true;
    }

    public function confirmed(ValidateReview $validateReview, ReopenReview $reopenReview): void
    {
        $review = $this->reviewOf($this->confirmCatalog);
        $action = $this->confirmAction;
        $this->showConfirm = false;
        $this->reset('confirmAction', 'confirmCatalog');

        if ($action === 'reopen') {
            $this->authorize('reopen', $review);
            $reopenReview->handle($review, $this->user());
            $this->success('Revisión reabierta', e($review->heading));
        } else {
            $this->authorize('validate', $review);
            $validateReview->handle($review, $this->user());
            $hasDraftLoad = $this->inboxLinks() !== [];
            $this->success('Revisión validada', e($review->heading.($hasDraftLoad ? '. Sigue: validar la propuesta de carrera en «Bandeja del departamento» (aunque ya haya grupos con docente).' : '')));
        }

        /*
        | La pantalla se vuelve a leer con quién validó: la revisión memorizada trae la relación de antes.
        */
        $this->resolved = null;
    }

    /**
     * Pide confirmar «Validarlos»: los catálogos abiertos sin registros activos que el jefe valida (CV7, D5). Solo quien
     * valida alguna revisión del departamento.
     */
    public function confirmEmpty(): void
    {
        $this->authorizeValidating();
        $this->resetValidation();
        $this->emptyIds = $this->emptyOnes()->map->getKey()->all();
        $this->showEmpty = $this->emptyIds !== [];
    }

    /**
     * «Validarlos»: valida juntos, con ValidateReview y su bitácora, los catálogos sin registros activos (CV7, D5).
     */
    public function validateEmpty(ValidateEmptyReviews $validateEmpty): void
    {
        $ids = $this->emptyIds;
        $this->cancelEmpty();
        $this->authorizeValidating();
        $reviews = $this->state()['reviews']->filter(fn (CatalogReview $review): bool => in_array($review->getKey(), $ids, true))->values();
        abort_if($ids === [] || $reviews->count() !== count($ids), 404);
        $reviews->each(fn (CatalogReview $review) => $this->authorize('validate', $review));

        $count = $validateEmpty->handle($reviews, $this->user());
        $this->resolved = null;

        $this->success($count === 1 ? '1 catálogo validado' : "{$count} catálogos validados", e($reviews->map(fn (CatalogReview $review): string => $review->catalog->label())->join(', ', ' y ')));
    }

    public function cancelEmpty(): void
    {
        $this->showEmpty = false;
        $this->reset('emptyIds');
    }

    public function cancelConfirm(): void
    {
        $this->showConfirm = false;
        $this->reset('confirmAction', 'confirmCatalog');
    }

    /**
     * Abre el drawer de un registro: sus datos, sus observaciones y, si la policy lo deja, el formulario.
     */
    public function edit(string $id, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('view', $review);
        $record = $contents->findOrFail($review, $id);

        $this->resetValidation();
        $this->reset('flag', 'comment', 'positionRequest');
        $this->editingId = $record->getKey();
        $this->fill($this->formOf($review->catalog, $record));
        $this->showDrawer = true;
    }

    public function closeDrawer(): void
    {
        $this->showDrawer = false;
        $this->editingId = null;
    }

    public function save(CorrectRecord $correctRecord, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        $record = $contents->findOrFail($review, (string) $this->editingId);

        if ($review->catalog === Catalog::Teachers) {
            $this->authorize('update', $record);
        }

        $this->ensureNoPendingFlag();

        $data = $this->validatedRecord($review->catalog);

        if ($record instanceof Teacher) {
            // CV17: lo que el jefe no puede capturar de este docente no se manda (el correo institucional de quien ocupa un puesto, AC-06).
            Gate::allows('updateInstitutionalEmail', $record) || $data = Arr::except($data, 'institutional_email');
            Gate::allows('managePositions', $record) || $data = Arr::except($data, 'positions');

            // CV25: una plaza nueva (sin id) que llegue de quien no la agrega se rechaza.
            if (array_any($data['positions'] ?? [], fn (array $row): bool => ($row['id'] ?? '') === '')) {
                $this->authorize('addPosition', $record);
            }
        }

        $record = $correctRecord->handle($review, $record, $data, $this->user());

        // RE5: un plan con materias por colocar se guarda sin marcarlo (CorrectRecord).
        $pending = $review->catalog === Catalog::StudyPlans ? ($this->once(StudyPlanFactsQuery::class)->pendingPlacements([$record->getKey()])[$record->getKey()] ?? 0) : 0;

        if ($pending > 0) {
            // Solo dice «actualizado» si algo cambió: guardar sin cambios no actualiza nada, pero sigue por revisar.
            $this->warning(($record->wasChanged() ? 'Plan actualizado; queda' : 'Queda').' por revisar: tiene '.$pending.($pending === 1 ? ' materia' : ' materias').' por colocar.', $this->describe($review, $record));
            $this->closeDrawer();

            return;
        }

        /*
        | Guardar sin cambios marca el registro como revisado (CV-S7, D9): el aviso dice que no cambió nada.
        */
        $this->success($record->wasChanged() ? match ($review->catalog) {
            Catalog::Teachers => 'Docente actualizado',
            Catalog::Rooms => 'Salón actualizado',
            Catalog::StudyPlans => 'Plan actualizado',
            Catalog::Careers => 'Carrera actualizada',
            default => 'Materia actualizada',
        } : 'Sin cambios: queda revisado', $this->describe($review, $record));
        $this->closeDrawer();
    }

    /**
     * «Agregar plaza» en el panel de un docente: una fila nueva, vigente desde hoy (CV17).
     */
    public function addPositionRow(CatalogContentsQuery $contents): void
    {
        // CV25: agregar una plaza es de Recursos Humanos, la Subdirección y el admin.
        $this->authorize('addPosition', $contents->findOrFail($this->currentReview(), (string) $this->editingId));

        $this->positions[] = ['id' => '', 'kind' => PositionKind::Asignatura->value, 'category' => '', 'base_hours' => '', 'valid_from' => CarbonImmutable::now()->toDateString(), 'valid_to' => ''];
    }

    /**
     * «Cerrar plaza»: pone hoy como fin de vigencia; la fecha se puede cambiar antes de guardar (CV17).
     */
    public function closePositionRow(int $index): void
    {
        if (isset($this->positions[$index])) {
            $this->positions[$index]['valid_to'] = CarbonImmutable::now()->toDateString();
        }
    }

    /**
     * Quita del formulario una plaza que todavía no se guarda (CV17).
     */
    public function discardPositionRow(int $index): void
    {
        if (($this->positions[$index]['id'] ?? null) === '') {
            unset($this->positions[$index]);
            $this->positions = array_values($this->positions);
        }
    }

    public function toggleActive(string $id, CorrectRecord $correctRecord, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless(in_array($review->catalog, [Catalog::Subjects, Catalog::Rooms], true), 403, 'La actividad de carreras y planes no se cambia aquí.');
        $record = $contents->findOrFail($review, $id);

        try {
            $record = $correctRecord->handle($review, $record, ['is_active' => ! $record->is_active], $this->user());
        } catch (ValidationException $exception) {
            $this->error('No se pudo cambiar '.e($this->describe($review, $record)), e(implode(' ', Arr::flatten($exception->errors()))));

            return;
        }

        $this->success($record->is_active ? 'Registro activado' : 'Registro desactivado', $this->describe($review, $record));
    }

    /**
     * Abre el modal «Activar/Desactivar» de una carrera o un plan (CV20): dice cuántos alumnos activos tiene y qué pasa.
     * Fija lo que pide (activar o desactivar) según el estado de ahora; confirmActive() lo cumple, no lo invierte.
     */
    public function askActive(string $id, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless(in_array($review->catalog, [Catalog::Careers, Catalog::StudyPlans], true), 403);
        $record = $contents->findOrFail($review, $id);

        $this->resetValidation();
        $this->activeId = $record->getKey();
        $this->activeTarget = $record->is_active ? 'deactivate' : 'activate';
        $this->showActive = true;
    }

    /**
     * Activa o desactiva el registro del modal (CV20, SetRecordActive) según lo que el modal pidió; si ya está así (otra
     * sesión lo cambió), no hace nada y lo dice. Un veto o la revisión validada salen en un aviso.
     */
    public function confirmActive(SetRecordActive $setActive, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless(in_array($review->catalog, [Catalog::Careers, Catalog::StudyPlans], true) && $this->activeId !== null && in_array($this->activeTarget, ['activate', 'deactivate'], true), 403);
        $record = $contents->findOrFail($review, $this->activeId);
        $activate = $this->activeTarget === 'activate';
        $this->cancelActive();
        $noun = $review->catalog === Catalog::Careers ? ['la carrera', 'Carrera', 'activada', 'desactivada'] : ['el plan', 'Plan', 'activado', 'desactivado'];

        if ((bool) $record->is_active === $activate) {
            $this->info('Sin cambios: ya estaba '.($activate ? 'activ' : 'desactiv').($review->catalog === Catalog::Careers ? 'ada' : 'ado'), $this->describe($review, $record));

            return;
        }

        try {
            $record = $setActive->handle($review, $record, $activate, $this->user());
        } catch (ValidationException $exception) {
            $this->error('No se pudo cambiar '.$this->describe($review, $record), e(implode(' ', Arr::flatten($exception->errors()))));

            return;
        }

        $this->success("{$noun[1]} ".($record->is_active ? $noun[2] : $noun[3]), $this->describe($review, $record));
    }

    public function cancelActive(): void
    {
        $this->showActive = false;
        $this->reset('activeId', 'activeTarget');
    }

    /**
     * Abre «Desasignar de <departamento>» de un docente (CV8, D10): el modal dice qué pasa y pide el motivo opcional (D8). A
     * uno que ocupa un puesto solo lo quitan el admin o la Subdirección (CV-S8).
     */
    public function askDischarge(string $id, CatalogContentsQuery $contents, CatalogRecordsQuery $records): void
    {
        $teacher = $this->dischargeable($id, $contents, $records);

        $this->resetValidation();
        $this->reset('dischargeKind', 'dischargeText');
        $this->dischargeId = $teacher->getKey();
        $this->showDischarge = true;
    }

    /**
     * Quita al docente del modal de su departamento y, sin otra asignación, lo deja dado de baja con su cuenta
     * inhabilitada (CV8), con el motivo en la bitácora (DischargeReviewTeacher, D8): uno de DischargeReason o ninguno;
     * «Otro» pide escribirlo.
     */
    public function dischargeTeacher(DischargeReviewTeacher $dischargeTeacher, CatalogContentsQuery $contents, CatalogRecordsQuery $records): void
    {
        $review = $this->currentReview();
        $teacher = $this->dischargeable((string) $this->dischargeId, $contents, $records);

        $data = $this->validate([
            'dischargeKind' => ['nullable', Rule::enum(DischargeReason::class)],
            'dischargeText' => ['nullable', 'string', 'max:'.DischargeReviewTeacher::REASON_MAX],
        ], ['dischargeKind.enum' => 'Elige un motivo de la lista.']);

        /*
        | Que «Otro» lleve su texto lo dice la Action; sus errores, y los de quitar la asignación (otra sesión ya lo
        | quitó, la revisión se validó), salen en el modal.
        */
        try {
            $result = $dischargeTeacher->handle($review, $teacher, $this->user(), DischargeReason::tryFrom((string) $data['dischargeKind']), $data['dischargeText'] ?? null);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            throw ValidationException::withMessages(isset($errors['reason']) ? ['dischargeText' => $errors['reason']] : ['discharge' => Arr::flatten($errors)]);
        }

        $this->cancelDischarge();
        $this->success(
            $result['deactivated'] ? 'Docente dado de baja' : e("Docente desasignado de {$review->department?->name}"),
            $this->describe($review, $teacher).e($result['outcome'] === null ? '' : " · {$result['outcome']}"),
        );
    }

    public function cancelDischarge(): void
    {
        $this->showDischarge = false;
        $this->reset('dischargeId', 'dischargeKind', 'dischargeText');
    }

    /**
     * Abre «Inhabilitar» (`unknown`) o «Fallecido» (`deceased`) de un docente (CV19): el modal dice la consecuencia. Se
     * pregunta a CatalogReviewPolicy::correct y a TeacherPolicy::disable (CV-S8).
     */
    public function askDisable(string $id, string $kind, CatalogContentsQuery $contents): void
    {
        $reason = TeacherDeactivationReason::tryFrom($kind) ?? abort(404);
        $teacher = $this->disableable($id, $contents);

        $this->disableId = $teacher->getKey();
        $this->disableKind = $reason->value;
        $this->showDisable = true;
    }

    /**
     * Deja al docente del modal inactivo en todo el Tec, con su cuenta inhabilitada, aunque esté en otro departamento
     * (CV19, DisableReviewTeacher).
     */
    public function disableTeacher(DisableReviewTeacher $disableTeacher, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $reason = TeacherDeactivationReason::tryFrom($this->disableKind) ?? abort(404);
        $teacher = $this->disableable((string) $this->disableId, $contents);

        try {
            $disableTeacher->handle($review, $teacher, $this->user(), $reason);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['disable' => Arr::flatten($exception->errors())]);
        }

        $this->cancelDisable();
        $this->success(
            $reason === TeacherDeactivationReason::Deceased ? 'Fallecimiento registrado' : 'Docente inhabilitado',
            $this->describe($review, $teacher),
        );
    }

    public function cancelDisable(): void
    {
        $this->showDisable = false;
        $this->reset('disableId', 'disableKind');
    }

    /**
     * «Solicitar baja» de un docente (CV26): el jefe no la hace; la pide a Recursos Humanos.
     */
    public function askRequest(string $id, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('flag', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);

        $this->resetValidation();
        $this->reset('requestReason', 'requestComment');
        $this->requestIds = [$contents->findOrFail($review, $id)->getKey()];
        $this->showRequest = true;
    }

    /**
     * «Solicitar baja de N»: un solo motivo para todos, por omisión «Ya no trabaja en el Tec».
     *
     * @param  array<int, mixed>  $ids
     */
    public function askRequestSelected(array $ids): void
    {
        $review = $this->currentReview();
        $this->authorize('flag', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);

        $data = Validator::make(
            ['selected' => $ids],
            ['selected' => ['required', 'array', 'max:500'], 'selected.*' => ['uuid']],
            ['selected.required' => 'Elija a los docentes.', 'selected.max' => 'Se piden hasta 500 a la vez.', 'selected.*.uuid' => 'Elija docentes de la lista.'],
        )->validate();

        $this->resetValidation();
        $this->reset('requestComment');
        $this->requestReason = TeacherRequestReason::NoLongerWorks->value;
        $this->requestIds = array_values(array_unique($data['selected']));
        $this->showRequest = true;
    }

    /**
     * Envía las solicitudes de baja del modal. Con un solo docente, lo que lo impide sale en el modal; en bloque, el
     * inactivo o ya solicitado se omite y se avisa.
     */
    public function sendRequests(RequestTeacherChange $requestChange, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('flag', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);

        $data = $this->validate([
            'requestReason' => ['required', Rule::enum(TeacherRequestReason::class)],
            'requestComment' => ['nullable', 'string', 'max:1000', 'required_if:requestReason,'.TeacherRequestReason::Other->value],
        ], [
            'requestReason.required' => 'Elija el motivo.',
            'requestReason.enum' => 'Elija un motivo de la lista.',
            'requestComment.required_if' => 'Escriba el motivo.',
        ]);

        $reason = TeacherRequestReason::from($data['requestReason']);
        $sent = [];
        $flags = [];
        $skipped = [];

        foreach ($contents->findMany($review, $this->requestIds) as $teacher) {
            try {
                $flag = $requestChange->handle($review, $teacher, TeacherRequest::Discharge, $reason, $data['requestComment'] ?? null, $this->user(), notify: false);
                $flags[] = $flag->setRelation('flaggable', $teacher);
                $sent[] = $teacher->getKey();
            } catch (ValidationException $exception) {
                if (count($this->requestIds) === 1) {
                    throw ValidationException::withMessages(['request' => Arr::flatten($exception->errors())]);
                }

                $skipped[] = $teacher->rfc.': '.Arr::first(Arr::flatten($exception->errors()));
            }
        }

        // CV26: un solo aviso a la bandeja de Recursos Humanos por todo el bloque.
        $requestChange->notifyMany($review, $flags, $this->user());

        $this->cancelRequest();
        $this->dispatch('review-teachers-requested', ids: $sent);

        if ($sent !== []) {
            $this->success(count($sent) === 1 ? self::REQUEST_SENT : count($sent).' solicitudes enviadas. Las atenderá el administrador.', e($review->heading));
        }

        if ($skipped !== []) {
            $this->warning(count($skipped) === 1 ? 'Se omitió 1 docente' : 'Se omitieron '.count($skipped).' docentes', e(implode(' ', $skipped)));
        }
    }

    public function cancelRequest(): void
    {
        $this->showRequest = false;
        $this->reset('requestIds', 'requestReason', 'requestComment');
    }

    /**
     * «Solicitar plaza» en el panel de un docente (CV26).
     */
    public function requestPosition(RequestTeacherChange $requestChange, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('flag', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);
        $teacher = $contents->findOrFail($review, (string) $this->editingId);

        $data = $this->validate(
            ['positionRequest' => ['required', 'string', 'max:1000']],
            ['positionRequest.required' => 'Escriba qué plaza falta.'],
        );

        try {
            $requestChange->handle($review, $teacher, TeacherRequest::MissingPosition, null, $data['positionRequest'], $this->user());
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['positionRequest' => Arr::flatten($exception->errors())]);
        }

        $this->reset('positionRequest');
        $this->success(self::REQUEST_SENT, $this->describe($review, $teacher));
    }

    /**
     * «Inhabilitar N» (CV19, en bloque; confirmado el 4 de diciembre de 2026): abre el modal con los docentes elegidos en
     * el navegador. Quién puede cada uno se pregunta al confirmar.
     *
     * @param  array<int, mixed>  $ids
     */
    public function askDisableSelected(array $ids): void
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);
        abort_unless(app(Actor::class)->allowsAny(FacultyPermission::TeacherDisable), 403);

        $data = Validator::make(
            ['selected' => $ids],
            ['selected' => ['required', 'array', 'max:500'], 'selected.*' => ['uuid']],
            ['selected.required' => 'Elige a los docentes que vas a inhabilitar.', 'selected.max' => 'Inhabilita hasta 500 a la vez.', 'selected.*.uuid' => 'Elige docentes de la lista.'],
        )->validate();

        $this->disableIds = array_values(array_unique($data['selected']));
        $this->showDisableSelected = true;
    }

    /**
     * Inhabilita a los docentes del modal, uno por uno (DisableReviewTeachers, motivo `unknown`): el que no se puede
     * (CV-S8, ya inactivo, ya no está en la revisión) se omite y se avisa; los demás quedan inhabilitados.
     */
    public function disableSelected(DisableReviewTeachers $disableTeachers, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);
        abort_unless(app(Actor::class)->allowsAny(FacultyPermission::TeacherDisable), 403);

        $teachers = $contents->findMany($review, $this->disableIds);
        [$allowed, $denied] = $teachers->partition(fn (Teacher $teacher): bool => Gate::allows('disable', $teacher));
        $result = $disableTeachers->handle($review, $allowed, $this->user());
        $skipped = [
            ...$denied->map(fn (Teacher $teacher): string => $teacher->rfc.($teacher->is_active ? ': no lo puedes inhabilitar.' : ': ya estaba inactivo.')),
            ...$result['skipped'],
        ];
        $missing = count($this->disableIds) - $teachers->count();

        if ($missing > 0) {
            $skipped[] = $missing === 1 ? '1 ya no está en la revisión.' : "{$missing} ya no están en la revisión.";
        }

        $this->cancelDisableSelected();
        $this->dispatch('review-teachers-disabled', ids: $result['disabled']);
        $disabled = count($result['disabled']);
        $omitted = count($denied) + count($result['skipped']) + $missing;

        if ($disabled > 0) {
            $this->success($disabled === 1 ? '1 docente inhabilitado' : "{$disabled} docentes inhabilitados", e($review->heading));
        }

        if ($omitted > 0) {
            $this->warning($omitted === 1 ? 'Se omitió 1 docente' : "Se omitieron {$omitted} docentes", e(implode(' ', $skipped)));
        }
    }

    public function cancelDisableSelected(): void
    {
        $this->showDisableSelected = false;
        $this->reset('disableIds');
    }

    /**
     * «Reclamar salones sin dueño» (CV16): abre el drawer. Con la revisión validada se rechaza (hay que reabrirla), y a
     * quien no corrige la revisión, también.
     */
    public function openClaim(): void
    {
        $review = $this->roomsReview();
        $this->authorize('claimRooms', $review);

        if ($review->status === ReviewStatus::Validated) {
            throw ValidationException::withMessages(['status' => self::CLAIM_VALIDATED]);
        }

        $this->reset('claimSearch', 'claimCampus', 'claimBuilding');
        $this->claimLimit = 40;
        $this->showClaim = true;
    }

    /**
     * «Mostrar más» del drawer de «Reclamar salones sin dueño».
     */
    public function moreClaims(): void
    {
        $this->authorize('claimRooms', $this->roomsReview());
        $this->claimLimit += 40;
    }

    /**
     * «Reclamar N seleccionados» (CV16): los salones sin dueño que el jefe eligió pasan a su departamento y entran a la
     * revisión por revisar. El primero que reclama se lo queda: los que otro jefe se llevó mientras tanto se omiten y se
     * le avisa. La selección vive en el navegador y llega aquí.
     *
     * @param  list<string>  $ids
     */
    public function claimRooms(array $ids, ClaimRooms $claimRooms): void
    {
        $review = $this->roomsReview();
        $this->authorize('claimRooms', $review);

        try {
            $result = $claimRooms->handle($review, array_values(array_filter($ids, is_string(...))), $this->user());
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['claim' => Arr::flatten($exception->errors())]);
        }

        $this->resolved = null;
        $claimed = count($result['claimed']);
        $skipped = count($result['skipped']);

        if ($claimed > 0) {
            $this->success($claimed === 1 ? 'Reclamaste 1 salón' : "Reclamaste {$claimed} salones", e(($claimed === 1 ? 'Entró' : 'Entraron')." a {$review->department?->name} por revisar."));
        }

        if ($skipped > 0) {
            $this->warning($skipped === 1 ? 'Se omitió 1 salón' : "Se omitieron {$skipped} salones", e('Ya no estaban disponibles (otro jefe los reclamó o cambiaron): '.implode(', ', $result['skipped']).'.'));
        }
    }

    /**
     * Pide confirmar «Soltar» un salón que esta revisión reclamó (CV16).
     */
    public function askRelease(string $id): void
    {
        $review = $this->roomsReview();
        $this->authorize('releaseRoomClaim', $review);
        abort_unless(isset(app(RoomClaimQuery::class)->activeOf($review, [$id])[$id]), 404);

        if ($review->status === ReviewStatus::Validated) {
            throw ValidationException::withMessages(['status' => self::RELEASE_VALIDATED]);
        }

        $this->resetValidation();
        $this->releaseId = $id;
        $this->showRelease = true;
    }

    public function cancelRelease(): void
    {
        $this->showRelease = false;
        $this->releaseId = null;
        $this->resetValidation();
    }

    /**
     * «Soltar» (CV16): el salón que esta revisión reclamó regresa a sin dueño.
     */
    public function releaseRoom(ReleaseRoomClaim $releaseClaim): void
    {
        $review = $this->roomsReview();
        $this->authorize('releaseRoomClaim', $review);
        abort_if($this->releaseId === null, 404);

        try {
            $releaseClaim->handle($review, $this->releaseId, $this->user());
        } catch (ValidationException $exception) {
            $this->cancelRelease();

            throw $exception;
        }

        $this->cancelRelease();
        $this->resolved = null;
        $this->success('Soltaste el salón', 'Quedó sin dueño: otro departamento puede reclamarlo.');
    }

    /**
     * «Agregar docente» (CV-S9): uno que ya existe, activo o dado de baja (se reactiva), que el jefe encontró en el
     * drawer por su RFC o su nombre, al departamento; queda revisado (CV7). A uno dado de baja que ocupa un puesto solo lo
     * reactivan el admin o la Subdirección: el drawer lo muestra deshabilitado con su motivo y aquí se rechaza.
     */
    public function addTeacher(string $id, AddReviewTeacher $addTeacher, TeacherQuery $teachers): void
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);
        $this->authorize('adscribeToDepartment', [Teacher::class, $review->department]);

        $teacher = $teachers->findOrFail($id);

        if (Gate::denies('adscribeToDepartment', [Teacher::class, $review->department, $teacher])) {
            throw ValidationException::withMessages(['candidate' => self::STAFF_REACTIVATION]);
        }

        try {
            $addTeacher->handle($review, $teacher, $this->user());
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['candidate' => Arr::flatten($exception->errors())]);
        }

        $this->reset('showAddTeacher', 'teacherSearch');
        $this->success(e("Agregaste a {$teacher->name}"), e("{$teacher->rfc} · queda revisado en {$review->department->name}."));
    }

    /**
     * El correo institucional de un docente desde el recuadro de su fila (CV1, AC-06; D4): `$value` es el usuario (se le
     * agrega el dominio institucional) o el correo completo. Lo guarda SetReviewTeacherEmail: con la revisión abierta lo
     * marca como revisado (CV7); con la revisión validada solo cambia el correo y la invitación sale al guardar (CV-S2,
     * D11). Devuelve si se guardó y, si no, el motivo, para que el recuadro lo diga sin cerrarse.
     *
     * @return array{saved: bool, error: ?string}
     */
    public function saveEmail(string $id, string $value, SetReviewTeacherEmail $setEmail, CatalogContentsQuery $contents): array
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);
        $teacher = $contents->findOrFail($review, $id);
        $this->authorize('updateInstitutionalEmail', $teacher);

        $value = mb_strtolower(trim($value));

        if ($value === '') {
            return ['saved' => false, 'error' => 'Escribe el usuario de su correo institucional.'];
        }

        $email = EmailAddress::complete($value, (string) config('nexus.institutional_email_domain'));

        try {
            $teacher = $setEmail->handle($review, $teacher, $email, $this->user());
        } catch (ValidationException $exception) {
            return ['saved' => false, 'error' => (string) Arr::first(Arr::flatten($exception->errors()))];
        }

        $this->success('Correo institucional guardado', e($review->status === ReviewStatus::Validated && TeacherAccessSettings::invitesOnValidation()
            ? "{$teacher->institutional_email} · si {$teacher->name} todavía no tiene acceso, le llega su invitación."
            : "{$teacher->institutional_email} · {$teacher->name} queda revisado."));

        return ['saved' => true, 'error' => null];
    }

    /**
     * Marca (`$reviewed`) o desmarca un registro como revisado desde su fila (CV7). El estado que se quiere viene de la
     * pantalla, no de leer la marca aquí: así un envío repetido o una pantalla vieja no la invierten (las dos Actions no
     * hacen nada si ya está como se pide).
     */
    public function setReviewed(string $id, bool $reviewed, MarkRecordsReviewed $markRecords, UnmarkRecordReviewed $unmarkRecord, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('mark', $review);
        $record = $contents->findOrFail($review, $id);

        if ($reviewed) {
            $markRecords->handle($review, [$record->getKey()], $this->user());
        } else {
            $unmarkRecord->handle($review, $record, $this->user());
        }
    }

    /**
     * «Marcar N como revisados»: los registros elegidos en el navegador, juntos (CV7). Si uno no es de la revisión, no
     * marca ninguno.
     *
     * @param  array<int, mixed>  $ids
     */
    public function markSelected(array $ids, MarkRecordsReviewed $markRecords): void
    {
        $review = $this->currentReview();
        $this->authorize('mark', $review);

        $data = Validator::make(
            ['selected' => $ids],
            ['selected' => ['required', 'array', 'max:500'], 'selected.*' => ['string']],
            ['selected.required' => 'Elige los registros que ya revisaste.', 'selected.max' => 'Marca hasta 500 a la vez.'],
        )->validate();

        $ids = array_values(array_unique($data['selected']));
        $left = [];

        if ($review->catalog === Catalog::StudyPlans) {
            // RE5: un plan con materias por colocar no se marca, ni en lote: se deja fuera y se dice.
            $left = array_keys($this->once(StudyPlanFactsQuery::class)->pendingPlacements($ids));
            $ids = array_values(array_diff($ids, $left));
        }

        $count = $ids === [] ? 0 : $markRecords->handle($review, $ids, $this->user());

        if ($left !== []) {
            $total = count($left);
            $this->warning($total === 1 ? '1 plan no se marcó: tiene materias por colocar.' : "{$total} planes no se marcaron: tienen materias por colocar.", e($review->heading));
        }

        $count > 0 && $this->success($count === 1 ? '1 registro revisado' : "{$count} registros revisados", e($review->heading));
    }

    public function addFlag(FlagRecord $flagRecord, CatalogContentsQuery $contents): void
    {
        $review = $this->currentReview();
        $this->authorize('flag', $review);
        $record = $contents->findOrFail($review, (string) $this->editingId);

        $data = $this->validate([
            'flag' => ['required', Rule::enum(ReviewFlag::class)],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $flagRecord->handle($review, $record, ReviewFlag::from($data['flag']), $data['comment'] ?? null, $this->user());

        $this->reset('flag', 'comment');
        $this->success('Observación agregada', $this->describe($review, $record));
    }

    /**
     * Con la nota opcional de lo que se hizo, que le llega al jefe que la puso (CV10).
     */
    public function resolveFlag(string $id, ResolveFlag $resolveFlag, CatalogRecordsQuery $records, mixed $note = null): void
    {
        if ($note !== null && ! is_string($note)) {
            throw ValidationException::withMessages(['note' => 'La nota tiene que ser texto.']);
        }

        $review = $this->currentReview();
        $this->authorize('resolveFlag', $review);

        $resolveFlag->handle($review, $records->findFlag($review, $id), $this->user(), $note);

        $this->success('Observación resuelta', e($review->heading));
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'level' => 'nivel',
            'theory_hours' => 'horas de teoría',
            'practice_hours' => 'horas de práctica',
            'credits' => 'créditos',
            'kind' => 'tipo de materia',
            'version' => 'versión',
            'semesters_count' => 'semestres',
            'total_credits' => 'créditos del plan',
            'valid_from' => 'vigente desde',
            'valid_until' => 'termina',
            'min_load' => 'carga mínima',
            'max_load' => 'carga máxima',
            'type' => 'tipo de salón',
            'capacity' => 'capacidad',
            'features' => 'características',
            'flag' => 'tipo de observación',
            'comment' => 'comentario',
            'building_id' => 'edificio',
            'institutional_email' => 'correo institucional',
            'email' => 'correo personal',
            'degree' => 'grado',
            'hired_on' => 'fecha de ingreso',
            'positions.*.kind' => 'tipo de plaza',
            'positions.*.category' => 'categoría',
            'positions.*.base_hours' => 'horas base',
            'positions.*.valid_from' => 'inicio de vigencia',
            'positions.*.valid_to' => 'fin de vigencia',
            'dischargeKind' => 'motivo',
            'dischargeText' => 'motivo',
        ];
    }

    /**
     * Lo resuelto de la petición, memorizado: de quién son las revisiones que el usuario abre (sus departamentos y, si la
     * ve, Servicios Escolares, CV15; ReviewOwner en `departments`), el seleccionado (403 si `?department=` no es de los
     * suyos o no hay ninguno), el periodo activo y las revisiones.
     *
     * @return array{departments: Collection<int, ReviewOwner>, department: ?ReviewOwner, term: ?Term, reviews: Collection<int, CatalogReview>}
     */
    private function state(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $context = app(Actor::class);
        $departments = app(CatalogReviewQuery::class)->ownersFor($context);
        abort_if($departments->isEmpty(), 403);

        if ($this->department !== '') {
            $department = $departments->first(fn (ReviewOwner $candidate): bool => $candidate->id === $this->department);
            abort_if($department === null, 403);
        } else {
            $department = $departments->first(fn (ReviewOwner $candidate): bool => CatalogReviewQuery::allowsOn($context, CatalogValidationPermission::ReviewFlag, $candidate->id));
        }

        $term = $context->loadTerm();
        $reviews = $department === null || $term === null
            ? new Collection
            : app(CatalogReviewQuery::class)->forOwner($term, $department)->load(['department', 'validator'])
                ->filter(fn (CatalogReview $review): bool => Gate::allows('view', $review))
                ->values()
                ->each(fn (CatalogReview $review) => $review->setRelation('term', $term));

        return $this->resolved = compact('departments', 'department', 'term', 'reviews');
    }

    /**
     * CV18: la liga a la Bandeja del departamento mientras su carga sigue en la etapa de la propuesta (borrador o propuesta,
     * MN-06). CatalogValidation no conoce las cargas, que están a su derecha en el mapa de módulos: pregunta las etapas al
     * contrato de Core (LoadStages, que AcademicLoad implementa) y la ruta por nombre.
     *
     * @return list<array{modality: string|null, url: string}>
     */
    private function inboxLinks(): array
    {
        $state = $this->state();

        if ($state['department'] === null || $state['term'] === null || ! Route::has('academic-load.inbox')) {
            return [];
        }

        $stages = app(LoadStages::class)->of(app(Actor::class), $state['term']);

        return in_array(Stage::Proposal, $stages, true)
            ? [['modality' => null, 'url' => route('academic-load.inbox', ['depto' => $state['department']->code])]]
            : [];
    }

    private function user(): User
    {
        return app(Actor::class)->user() ?? abort(403);
    }

    private function openCatalog(): ?Catalog
    {
        return Catalog::tryFrom($this->catalog);
    }

    /**
     * La revisión del catálogo dado en el departamento, periodo y campus de la pantalla (404 si no existe).
     */
    private function reviewOf(string $catalog): CatalogReview
    {
        return $this->state()['reviews']->first(fn (CatalogReview $review): bool => $review->catalog->value === $catalog) ?? abort(404);
    }

    private function roomsReview(): CatalogReview
    {
        abort_unless($this->openCatalog() === Catalog::Rooms, 404);

        return $this->currentReview();
    }

    private function currentReview(): CatalogReview
    {
        return $this->reviewOf($this->openCatalog()?->value ?? '');
    }

    /**
     * Si quien mira solo ve las revisiones del departamento o de Servicios Escolares (Subdirección, el admin; CV-S1): no
     * valida, corrige, observa ni reabre en él (sin dueño, en ninguno). Entonces la pantalla no le muestra los controles
     * que no puede usar y la cabecera le habla a él. La misma regla para la página y para cada tarjeta.
     */
    private function viewOnlyOn(?string $ownerId): bool
    {
        $context = app(Actor::class);
        $permissions = [CatalogValidationPermission::ReviewValidate, CatalogValidationPermission::ReviewCorrect, CatalogValidationPermission::ReviewFlag, CatalogValidationPermission::ReviewReopen];

        foreach ($permissions as $permission) {
            if ($ownerId === null ? $context->allowsAny($permission) : CatalogReviewQuery::allowsOn($context, $permission, $ownerId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 403 si quien pide no valida ninguna revisión de la pantalla.
     */
    private function authorizeValidating(): void
    {
        abort_unless($this->state()['reviews']->contains(fn (CatalogReview $review): bool => Gate::allows('validate', $review)), 403);
    }

    /**
     * CV13 (confirmado el 15 de noviembre de 2026): «Guardar» no pierde una observación a medias. Con un tipo elegido o
     * un comentario escrito sin «Agregar observación», aunque sea solo el comentario, no guarda ni marca el registro y lo
     * dice junto al campo: el tipo, o el comentario si solo hay comentario. `pending-flag` lleva la vista y el foco a ese
     * campo, que en celular puede quedar fuera de la vista al oprimir «Guardar» en el pie.
     */
    private function ensureNoPendingFlag(): void
    {
        if ($this->flag === '' && trim($this->comment) === '') {
            return;
        }

        $field = $this->flag !== '' ? 'flag' : 'comment';
        $this->dispatch('pending-flag', field: $field);

        throw ValidationException::withMessages([$field => 'Agrega la observación o quítala antes de guardar.']);
    }

    /**
     * Las revisiones de la pantalla sin validar y sin registros activos que el usuario valida (CV7, D5).
     *
     * @return Collection<int, CatalogReview>
     */
    private function emptyOnes(): Collection
    {
        $reviews = $this->state()['reviews'];

        return $this->emptyReviews($reviews, app(CatalogContentsQuery::class)->progressOf($reviews));
    }

    /**
     * De `$reviews`, las que no están validadas, no tienen registros activos y el usuario valida: las que «Validarlos»
     * valida juntas (CV7, D5).
     *
     * @param  Collection<int, CatalogReview>  $reviews
     * @param  array<string, array{reviewed: int, total: int}>  $reviewed
     * @return Collection<int, CatalogReview>
     */
    private function emptyReviews(Collection $reviews, array $reviewed): Collection
    {
        return $reviews
            ->filter(fn (CatalogReview $review): bool => $review->status !== ReviewStatus::Validated
                && ($reviewed[$review->getKey()]['total'] ?? 1) === 0
                && Gate::allows('validate', $review))
            ->values();
    }

    /**
     * El docente de la revisión abierta que se quita de su departamento, si quien pide puede (CV8, CV-S8).
     */
    private function dischargeable(string $id, CatalogContentsQuery $contents, CatalogRecordsQuery $records): Teacher
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);
        $teacher = $contents->findOrFail($review, $id);
        $this->authorize('removeAdscription', [Teacher::class, $records->teacherAdscriptions($review, [$teacher->getKey()])[$teacher->getKey()] ?? abort(404)]);

        return $teacher;
    }

    /**
     * El docente de la revisión abierta que se inhabilita (CV19), si quien pide puede (CV-S8, CV14).
     */
    private function disableable(string $id, CatalogContentsQuery $contents): Teacher
    {
        $review = $this->currentReview();
        $this->authorize('correct', $review);
        abort_unless($review->catalog === Catalog::Teachers, 404);
        $teacher = $contents->findOrFail($review, $id);
        $this->authorize('disable', $teacher);

        return $teacher;
    }

    /**
     * Lo que dice el modal «Activar/Desactivar» del registro que se pidió (CV20, RE7, RE9, RE13), según lo que pidió al
     * abrirse: de una carrera, cuántos alumnos activos tiene y que sus planes no cambian; de un plan, sus alumnos, que
     * deja de exigirse y, si es el vigente de su carrera, que la carrera se queda sin plan para alumnos nuevos. Null sin
     * modal abierto.
     *
     * @return ?array{title: string, lines: list<string>, button: string, tone: string, footer: string}
     */
    private function activating(CatalogReview $review, CatalogContentsQuery $contents): ?array
    {
        if (! $this->showActive || $this->activeId === null || ! in_array($review->catalog, [Catalog::Careers, Catalog::StudyPlans], true)) {
            return null;
        }

        try {
            $record = $contents->findOrFail($review, $this->activeId);
        } catch (ModelNotFoundException) {
            $this->cancelActive();

            return null;
        }

        $isCareer = $review->catalog === Catalog::Careers;
        $footer = $isCareer ? 'Queda en la bitácora de la carrera y de la revisión.' : 'Queda en la bitácora del plan y de la revisión.';

        if ($this->activeTarget === 'activate') {
            return ['title' => $isCareer ? "¿Activar la carrera {$record->code}?" : "¿Activar el plan {$record->code}?", 'lines' => ['Vuelve a abrirse al nuevo ingreso.'], 'button' => 'Activar', 'tone' => 'primary', 'footer' => $footer];
        }

        if (! $isCareer) {
            $students = $this->once(PlanReviewRowsQuery::class)->rows(collect([$record]))[$record->getKey()]['active_students'];
            $lines = [$students > 0
                ? "Tiene {$students} alumnos activos. Desactivarlo solo cierra el nuevo ingreso: sus alumnos siguen con él, y sus materias se siguen ofertando, programando y proyectando para ellos."
                : 'No tiene alumnos activos. Desactivarlo cierra el nuevo ingreso.'];
            $record->is_current && $lines[] = "Es el plan vigente de {$record->career?->name}: mientras no haya otro vigente, la carrera no tiene plan para alumnos nuevos.";

            return ['title' => "¿Desactivar el plan {$record->code}?", 'lines' => $lines, 'button' => 'Desactivar', 'tone' => 'error', 'footer' => $footer];
        }

        $students = $this->once(CareerReviewRowsQuery::class)->rows(collect([$record]))[$record->getKey()]['active_students'];

        return [
            'title' => "¿Desactivar la carrera {$record->code}?",
            'lines' => $students > 0
                ? [
                    "Tiene {$students} alumnos activos. Desactivarla solo cierra el nuevo ingreso: los alumnos que ya están en sus planes siguen con ellos, y sus materias se siguen ofertando, programando y proyectando para ellos.",
                    'Sus planes no cambian: cada plan se desactiva aparte.',
                ]
                : ['No tiene alumnos activos. Desactivarla cierra el nuevo ingreso.', 'Sus planes no cambian: cada plan se desactiva aparte.'],
            'button' => 'Desactivar',
            'tone' => 'error',
            'footer' => $footer,
        ];
    }

    /**
     * Las cifras de las pestañas de Materias, una vez por petición (la tarjeta y la lista las piden las dos).
     *
     * @return array{pending: int, waiting: int, loose: int, all: int}
     */
    private function subjectCountsOf(CatalogReview $review, ?CatalogRecordsQuery $records = null): array
    {
        return $this->subjectCountsMemo[$review->getKey()] ??= ($records ?? app(CatalogRecordsQuery::class))->subjectCounts($review);
    }

    /**
     * Una consulta de esta petición, resuelta una sola vez: así los alumnos activos se cuentan una vez por pintada y no
     * en cada llamada. Vive en el componente (por petición), nunca en el contenedor (Octane).
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function once(string $class): object
    {
        return $this->queries[$class] ??= app($class);
    }

    /**
     * Lo de una carrera para su drawer: su fila de la tabla y sus planes con su revisión (CareerReviewRowsQuery).
     *
     * @return array<string, mixed>
     */
    private function careerOf(Model $career): array
    {
        $rows = $this->once(CareerReviewRowsQuery::class);
        $plansReview = $this->state()['reviews']->first(fn (CatalogReview $review): bool => $review->catalog === Catalog::StudyPlans);
        $plans = $rows->plansOf($career, $plansReview);
        $marks = array_map(fn (array $plan): ?array => $plan['mark'] === null ? null : CatalogRecordsQuery::markLabel($plan['mark']['by'], $plan['mark']['at']), $plans);

        return [...$rows->rows(collect([$career]))[$career->getKey()], 'plan_rows' => array_map(fn (array $plan, ?array $mark): array => [...$plan, 'mark' => $mark], $plans, $marks)];
    }

    /**
     * Lo que dicen los modales «Inhabilitar» y «Fallecido» del docente que se pidió (CV19). Null sin modal abierto.
     *
     * @return ?array{title: string, lines: list<string>, button: string, icon: string}
     */
    private function disabling(CatalogReview $review, CatalogContentsQuery $contents): ?array
    {
        $reason = TeacherDeactivationReason::tryFrom($this->disableKind);

        if (! $this->showDisable || $this->disableId === null || $reason === null || $review->catalog !== Catalog::Teachers) {
            return null;
        }

        try {
            $teacher = $contents->findOrFail($review, $this->disableId);
        } catch (ModelNotFoundException) {
            $this->cancelDisable();

            return null;
        }

        return match ($reason) {
            TeacherDeactivationReason::Unknown => [
                'title' => "¿Inhabilitar a {$teacher->name}?",
                'lines' => [
                    'Queda inactivo en todo el Tec y su cuenta se inhabilita, aunque esté en otro departamento. Úsalo cuando no sepas qué pasó con el docente.',
                    'Lo sigues viendo en esta revisión con «Inactivos». Lo reactivan el admin o la Subdirección.',
                ],
                'button' => 'Inhabilitar',
                'icon' => 'o-no-symbol',
            ],
            TeacherDeactivationReason::Deceased => [
                'title' => "¿Registrar que {$teacher->name} falleció?",
                'lines' => [
                    'Queda inactivo en todo el Tec y su cuenta se inhabilita, aunque esté en otro departamento. Su ficha dice «Fallecido».',
                    'Lo sigues viendo en esta revisión con «Inactivos».',
                ],
                'button' => 'Registrar fallecimiento',
                'icon' => 'o-minus-circle',
            ],
        };
    }

    /**
     * Lo que dice el modal «Desasignar de <departamento>» del docente que se pidió (CV8): sin otro departamento queda dado
     * de baja y su cuenta se inhabilita; con otro, sigue allá y, si este era su principal, la principal pasa al más
     * antiguo de los que le quedan (RemoveAdscription). Null sin modal abierto.
     *
     * @return ?array{title: string, message: string, button: string}
     */
    private function discharging(CatalogReview $review, CatalogContentsQuery $contents, CatalogRecordsQuery $records): ?array
    {
        if (! $this->showDischarge || $this->dischargeId === null || $review->catalog !== Catalog::Teachers) {
            return null;
        }

        try {
            $teacher = $contents->findOrFail($review, $this->dischargeId);
        } catch (ModelNotFoundException) {
            $this->cancelDischarge();

            return null;
        }

        $own = $records->teacherDepartments($review, [$teacher->getKey()])[$teacher->getKey()];
        $other = $own['others'][0] ?? null;
        $department = (string) $review->department?->name;

        return [
            'title' => "¿Desasignar a {$teacher->name} de {$department}?",
            'message' => match (true) {
                $other === null => 'Es su único departamento: queda dado de baja y su cuenta se inhabilita. Puedes volver a agregarlo con «Agregar docente».',
                $own['here_primary'] => "Sigue como docente de {$other['name']}, que pasa a ser su asignación principal. Deja de aparecer en tu departamento y conserva su cuenta.",
                default => "Sigue como docente de {$other['name']}, su asignación principal. Solo deja de aparecer en tu departamento y conserva su cuenta.",
            },
            'button' => "Desasignar de {$department}",
        ];
    }

    /**
     * Lo que muestra la tarjeta de una revisión y lo que el usuario puede hacer con ella.
     *
     * @param  array{reviewed: int, total: int}  $reviewed  cuántos registros van revisados (CV7)
     * @return array<string, mixed>
     */
    private function card(CatalogReview $review, CatalogReviewQuery $reviews, bool $withVetoes, array $reviewed): array
    {
        $validated = $review->status === ReviewStatus::Validated;
        $isHead = Gate::allows('flag', $review);
        $canReopen = Gate::allows('reopen', $review);
        $canCorrect = Gate::allows('correct', $review);
        $vetoes = $withVetoes && $validated && $canReopen ? $reviews->reopeningVetoes($review) : [];
        $isTeachers = $review->catalog === Catalog::Teachers;

        $editReason = match (true) {
            ! $isHead || ! $canCorrect => 'Solo el jefe del departamento corrige.',
            $validated => 'La revisión ya está validada: reábrela para corregir.',
            default => null,
        };

        $canMark = Gate::allows('mark', $review);
        $canValidate = Gate::allows('validate', $review);

        return [
            'review' => $review,
            'viewOnly' => $this->viewOnlyOn($review->owner_id),
            'summary' => $reviews->summary($review),
            'reviewed' => $reviewed,
            'canMark' => ! $validated && $canMark,
            'markReason' => match (true) {
                ! $canMark => 'Solo el jefe del departamento marca lo revisado.',
                $validated => 'La revisión ya está validada: reábrela para marcar.',
                default => null,
            },
            'validateReason' => CatalogReviewRules::unreviewedMessage($reviewed['total'] - $reviewed['reviewed']),
            'readiness' => $isTeachers && $withVetoes ? [
                ...app(TeacherTermReadinessQuery::class)->counts($review->department, $review->term),
                'no_email' => count(app(CatalogRecordsQuery::class)->teachersWithoutEmail($review)),
            ] : null,
            'canValidate' => $canValidate,
            'canReopen' => $canReopen,
            'reopenVetoes' => $vetoes,
            'canResolve' => Gate::allows('resolveFlag', $review),
            'canEdit' => ! $validated && $canCorrect,
            'canEmail' => $canCorrect,
            'canFlag' => ! $validated && $isHead,
            'canClaim' => $review->catalog === Catalog::Rooms && $review->department_id !== null && $canCorrect,
            'claimReason' => $validated ? self::CLAIM_VALIDATED : null,
            'canToggle' => ! $validated && in_array($review->catalog, [Catalog::Subjects, Catalog::Rooms, Catalog::Careers, Catalog::StudyPlans], true) && $canCorrect,
            'toggleReason' => match ($review->catalog) {
                Catalog::Careers, Catalog::StudyPlans => $editReason,
                Catalog::Teachers => 'La baja de un docente se pide con «Solicitar baja», en «Acciones».',
                default => $editReason,
            },
            'careerFigures' => $review->catalog === Catalog::Careers && $withVetoes ? $this->once(CareerReviewRowsQuery::class)->summary() : null,
            'planFigures' => $review->catalog === Catalog::StudyPlans && $withVetoes ? $this->once(PlanReviewRowsQuery::class)->counts($review) : null,
            'subjectFigures' => $review->catalog === Catalog::Subjects && $withVetoes ? $this->subjectCountsOf($review) : null,
            'editReason' => $editReason,
            'flagReason' => match (true) {
                ! $isHead => 'Solo el jefe del departamento pone observaciones.',
                $validated => 'La revisión ya está validada: reábrela para observar.',
                default => null,
            },
        ];
    }

    /**
     * «N de M validados» (HC-14, CV9): de los catálogos del dueño (docentes y salones de un departamento; materias, planes
     * y carreras de Servicios Escolares, CV15), los que el admin abrió en el periodo (los que tienen revisiones en él) y
     * que se exigen (los salones, si alguna modalidad donde el periodo está abierto usa salones; una revisión
     * de salones para todos los campus, decisión 6), y los que todavía bloquean la salida de borrador de sus cargas. Uno
     * que no se abrió no cuenta ni se menciona; uno abierto cuya revisión le falta al departamento cuenta como pendiente.
     * `items` trae cada catálogo contado con su revisión, si existe y el usuario la ve. A un departamento, `waiting` le dice
     * cuántos catálogos de Servicios Escolares abiertos siguen sin validar, que también detienen su carga (HC-14, CV15);
     * `schoolServices` dice si es el tablero de Servicios Escolares, cuya validación no es de una carga sino de todas.
     *
     * @param  array{term: ?Term, department: ?ReviewOwner, reviews: Collection<int, CatalogReview>}  $state
     * @param  array<string, array{reviewed: int, total: int}>  $reviewed  cuántos registros van revisados en cada revisión (CV7)
     * @return array{validated: int, total: int, left: int, waiting: int, schoolServices: bool, items: list<array{catalog: Catalog, review: ?CatalogReview, reviewed: ?array{reviewed: int, total: int}}>}
     */
    private function progress(array $state, array $reviewed): array
    {
        $catalogReviews = app(CatalogReviewQuery::class);
        $opened = $catalogReviews->openedCatalogs($state['term']);
        $owned = $state['department']?->catalogs() ?? [];
        $required = array_values(array_filter(Catalog::requiredFor($catalogReviews->roomsApply($state['term'])), fn (Catalog $catalog): bool => in_array($catalog, $opened, true) && in_array($catalog, $owned, true)));
        $existing = $state['reviews']->keyBy(fn (CatalogReview $review): string => $review->catalog->value);
        $pending = array_filter($required, fn (Catalog $catalog): bool => $existing->get($catalog->value)?->status !== ReviewStatus::Validated);

        return [
            'validated' => count($required) - count($pending),
            'total' => count($required),
            'left' => count($pending),
            'waiting' => $state['department'] !== null && ! $state['department']->isSchoolServices()
                ? count($catalogReviews->pendingOf($state['term'], ReviewOwner::schoolServices()))
                : 0,
            'schoolServices' => $state['department']?->isSchoolServices() ?? false,
            'items' => array_map(function (Catalog $catalog) use ($existing, $reviewed): array {
                $review = $existing->get($catalog->value);

                return ['catalog' => $catalog, 'review' => $review, 'reviewed' => $review === null ? null : ($reviewed[$review->getKey()] ?? null)];
            }, $required),
        ];
    }

    /**
     * La revisión que espera confirmación, con lo que valida, para el modal. Al validar la de docentes, cuántos docentes
     * activos sin acceso no recibirán su invitación, por falta de correo institucional o de usuario activo (AC-09); con
     * el parámetro de invitar al validar apagado (tarea 1.96) no se promete ninguna y el aviso no sale.
     *
     * @param  Collection<int, array<string, mixed>>  $cards
     * @return array<string, mixed>
     */
    private function confirmation(Collection $cards, TeacherAccessQuery $access): array
    {
        $card = $this->confirmAction === '' ? null : $cards->first(fn (array $card): bool => $card['review']->catalog->value === $this->confirmCatalog);
        $missing = $card !== null && $this->confirmAction === 'validate' && $card['review']->catalog === Catalog::Teachers && TeacherAccessSettings::invitesOnValidation()
            ? $access->missingInvitations($card['review']->department_id)
            : ['email' => 0, 'user' => 0];

        return ['confirming' => $card, 'missingInvitations' => $missing];
    }

    /**
     * La tabla de un catálogo y lo que el drawer abierto necesita: la página con el filtro segmentado y sus cifras, quién
     * y cuándo marcó cada registro, los pendientes que «Elegir los N por revisar» elige, lo de cada docente (sus otros
     * departamentos, la baja y el correo) y, con «Agregar docente» abierto, los docentes que coinciden.
     *
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    private function list(array $current, CatalogRecordsQuery $records, CatalogContentsQuery $contents): array
    {
        /** @var CatalogReview $review */
        $review = $current['review'];
        $isRooms = $review->catalog === Catalog::Rooms;
        $onlyIds = $this->onlyIds($review, $current['summary']);
        [$campusId, $buildingId] = $isRooms ? [$this->roomCampus, $this->roomBuilding] : ['', ''];
        $departmentId = $review->department_id === null ? $this->recordDepartment : '';
        $active = match ($review->catalog) {
            Catalog::Teachers => $this->activeFilter(),
            Catalog::Careers => ['activas' => true, 'inactivas' => false][$this->activity] ?? null,
            default => null,
        };
        $level = $review->catalog === Catalog::Careers ? CareerLevel::tryFrom($this->careerLevel) : null;
        $isPlans = $review->catalog === Catalog::StudyPlans;
        $isSubjects = $review->catalog === Catalog::Subjects;
        // CV21: «Por colocar» y «Sueltas» de Materias son filtros de lugar; «Por revisar», el de lo exigido sin marca.
        $place = $isSubjects ? ['por-colocar' => 'waiting', 'sueltas' => 'loose'][$this->segment] ?? '' : '';
        $planId = $isSubjects ? $this->subjectPlan : '';
        // CV14 (supuesto): «Con observación» muestra siempre los registros con observación abierta, sin importar «Estado».
        $pageActive = $this->segment === 'con-observacion' ? null : $active;
        $query = fn (): LengthAwarePaginator => $isPlans
            ? $this->once(PlanReviewRowsQuery::class)->page($review, $this->search, $this->segment, $this->planCareer, $this->planStanding, $this->planState, self::PER_PAGE, $departmentId, $onlyIds)
            : $records->page($review, $this->search, $pageActive, $this->segment === 'con-observacion' ? 'with' : '', self::PER_PAGE, $onlyIds, match ($this->segment) {
                'por-revisar' => 'pending',
                'revisados' => 'reviewed',
                default => '',
            }, $campusId, $buildingId, $departmentId, $level, $place, $planId);
        $page = $query();

        /*
        | Marcar los de la última página de «Por revisar» la deja vacía aunque queden pendientes en las anteriores: se pasa
        | a la que ahora es la última.
        */
        if ($page->isEmpty() && $page->currentPage() > 1) {
            $this->setPage($page->lastPage());
            $page = $query();
        }

        $ids = $page->getCollection()->map->getKey()->all();

        $readiness = $review->catalog === Catalog::Teachers
            ? app(TeacherTermReadinessQuery::class)->forTeachers($review->department, $review->term, $ids)
            : [];
        $editing = null;

        if ($this->showDrawer && $this->editingId !== null) {
            try {
                $record = $contents->findOrFail($review, $this->editingId);
                $career = $review->catalog === Catalog::Careers ? $this->careerOf($record) : null;
                $plan = $isPlans ? $this->once(PlanReviewRowsQuery::class)->rows(collect([$record]))[$record->getKey()] : null;
                $editing = ['record' => $record, 'career' => $career, 'plan' => $plan, 'flags' => $records->flagsOf($review, $record), 'locked' => $this->lockedOf($review, $record), 'facts' => $this->factsOf($review->catalog, $record, $career ?? $plan), 'mark' => $this->describeMarks($records->marksOf($review, [$record->getKey()]))[$record->getKey()] ?? null, ...$this->editableOf($current, $record)];
            } catch (ModelNotFoundException) {
                $this->closeDrawer();
            }
        }

        $planCounts = $isPlans ? $this->once(PlanReviewRowsQuery::class)->counts($review) : null;
        // Los planes no usan estas cifras (sus segmentos son los de $planCounts y no hay «Por revisar» ni «allReviewed»).
        $subjectCounts = $isSubjects ? $this->subjectCountsOf($review, $records) : null;
        $segmentCounts = match (true) {
            $isPlans => ['pending' => 0, 'reviewed' => 0, 'flagged' => 0, 'all' => 0],
            $isSubjects => ['pending' => $subjectCounts['pending'], 'reviewed' => 0, 'flagged' => 0, 'all' => $subjectCounts['all']],
            default => $records->segmentCounts($review, $active),
        };
        $subjectIds = $isSubjects ? $ids : [];
        $subjectPlaces = $isSubjects ? app(UnplacedSubjectsQuery::class)->placesOf($subjectIds) : [];
        $buildingGroups = $isRooms && ($editing['canEdit'] ?? false) ? app(BuildingQuery::class)->groupedByActiveCampus() : [];
        $marks = $this->describeMarks($records->marksOf($review, $ids));
        $planRows = $isPlans ? $this->once(PlanReviewRowsQuery::class)->rows($page->getCollection()) : [];
        $onlySegment = $this->careerLevel === '' && $this->activity === '' && $this->search === '' && $this->status === '' && $this->missing === '' && $this->change === '' && $this->roomCampus === '' && $this->roomBuilding === '' && $this->recordDepartment === '' && $this->planCareer === '' && $this->planStanding === '' && $this->planState === '' && $this->subjectPlan === '';

        return [
            'page' => $page,
            'readiness' => $readiness,
            'teacherRows' => $review->catalog === Catalog::Teachers ? $this->teacherRows($current, $records, $page->getCollection()) : [],
            'subjectPlaces' => $subjectPlaces,
            'subjectPlaceUrls' => $isSubjects ? $this->placeUrls($subjectPlaces) : [],
            'subjectCodes' => $isSubjects ? app(SubjectAliasQuery::class)->primaryCodes(array_values(array_unique([...$ids, ...($editing === null ? [] : [$editing['record']->getKey()])]))) : [],
            'subjectPlanOptions' => $isSubjects ? app(UnplacedSubjectsQuery::class)->waitingPlanOptions() : [],
            'discharging' => $this->discharging($review, $contents, $records),
            'disabling' => $this->disabling($review, $contents),
            'requestReasons' => array_map(fn (TeacherRequestReason $reason): array => ['id' => $reason->value, 'name' => $reason->label()], TeacherRequestReason::cases()),
            'requestName' => count($this->requestIds) === 1 ? $contents->findMany($review, $this->requestIds)->first()?->name : null,
            'dischargeReasons' => array_map(fn (DischargeReason $reason): array => ['id' => $reason->value, 'name' => $reason->label()], DischargeReason::cases()),
            'buildingGroups' => $buildingGroups,
            'buildingCampus' => $this->campusOfBuilding($buildingGroups, $this->building_id),
            'marks' => $marks,
            'pagePending' => $page->getCollection()->filter(fn (Model $record): bool => ($isPlans ? ($planRows[$record->getKey()]['required'] ?? false) : $record->is_active) && ! isset($marks[$record->getKey()]) && ($planRows[$record->getKey()]['pending'] ?? 0) === 0)->count(),
            'allReviewed' => $this->segment === 'por-revisar' && $segmentCounts['pending'] === 0 && $onlySegment,
            'doneMessage' => $this->doneMessage($review->catalog, $current['reviewed']['total']),
            'pendingIds' => $current['canMark'] ? ($isPlans
                ? $this->once(PlanReviewRowsQuery::class)->pendingIds($review, $this->search, $this->segment, $this->planCareer, $this->planStanding, $this->planState, departmentId: $departmentId, onlyIds: $onlyIds)
                : $records->pendingIds($review, $this->search, $onlyIds, $campusId, $buildingId, departmentId: $departmentId, level: $level, place: $place, planId: $planId)) : [],
            'planGroups' => $isPlans ? $this->once(PlanReviewRowsQuery::class)->groupSizes($review, $page->getCollection()->pluck('career_id')->unique()->values()->all(), $this->segment, $this->search, $this->planCareer, $this->planStanding, $this->planState, $departmentId, $onlyIds) : [],
            'planRows' => $planRows,
            'planUrls' => $isPlans ? $page->getCollection()->mapWithKeys(fn (Model $plan): array => [$plan->getKey() => $this->planPageUrl($plan->getKey())])->all() : [],
            'planCareers' => $isPlans ? $this->once(PlanReviewRowsQuery::class)->careerOptions($review) : [],
            'standingFilters' => array_map(fn (StudyPlanStanding $standing): array => ['id' => $standing->value, 'name' => $standing->label()], StudyPlanStanding::cases()),
            'planStateFilters' => [['id' => 'por-revisar', 'name' => 'Por revisar'], ['id' => 'revisados', 'name' => 'Revisados'], ['id' => 'inactivos', 'name' => 'Inactivos']],
            'careerRows' => $review->catalog === Catalog::Careers ? $this->once(CareerReviewRowsQuery::class)->rows($page->getCollection()) : [],
            'levelFilters' => array_map(fn (CareerLevel $level): array => ['id' => $level->value, 'name' => $level->label()], CareerLevel::cases()),
            'activityFilters' => [['id' => 'activas', 'name' => 'Activas'], ['id' => 'inactivas', 'name' => 'Inactivas']],
            'activating' => $this->activating($review, $contents),
            'segments' => $isPlans ? [
                ['id' => 'obligatorios', 'label' => 'Obligatorios', 'count' => $planCounts['obligatorios']],
                ['id' => 'opcionales', 'label' => 'Opcionales', 'count' => $planCounts['opcionales']],
                ['id' => 'con-observacion', 'label' => 'Con observación', 'count' => $this->once(PlanReviewRowsQuery::class)->flaggedCount($review)],
                ['id' => 'todos', 'label' => 'Todos', 'count' => $planCounts['todos']],
            ] : ($isSubjects ? [
                ['id' => 'por-revisar', 'label' => 'Por revisar', 'count' => $subjectCounts['pending']],
                ['id' => 'por-colocar', 'label' => 'Por colocar', 'count' => $subjectCounts['waiting']],
                ['id' => 'sueltas', 'label' => 'Sueltas', 'count' => $subjectCounts['loose']],
                ['id' => 'con-observacion', 'label' => 'Con observación', 'count' => $subjectCounts['flagged']],
                ['id' => 'todas', 'label' => 'Todas', 'count' => $subjectCounts['all']],
            ] : [
                ['id' => 'por-revisar', 'label' => 'Por revisar', 'count' => $segmentCounts['pending']],
                ['id' => 'revisados', 'label' => 'Revisados', 'count' => $segmentCounts['reviewed']],
                ['id' => 'con-observacion', 'label' => 'Con observación', 'count' => $segmentCounts['flagged']],
                ['id' => 'todos', 'label' => 'Todos', 'count' => $segmentCounts['all']],
            ]),
            'claims' => $isRooms ? app(RoomClaimQuery::class)->activeOf($review, $ids) : [],
            'releasing' => $this->releaseId === null ? null : $contents->query($review)->whereKey($this->releaseId)->first(['rooms.id', 'rooms.code'])?->code,
            'claimable' => $isRooms && $this->showClaim && $current['canClaim'] ? app(RoomQuery::class)->unowned($this->claimSearch, $this->claimCampus, $this->claimBuilding, $this->claimLimit) : null,
            'unownedCount' => $isRooms && $current['canClaim'] && ! $current['viewOnly'] ? app(RoomQuery::class)->withoutOwnerCount() : 0,
            'claimFilters' => $isRooms && $this->showClaim ? app(RoomQuery::class)->unownedFilterOptions() : ['campuses' => [], 'buildings' => []],
            'roomFilters' => $isRooms ? $records->roomFilterOptions($review) : ['campuses' => [], 'buildings' => []],
            'departmentFilters' => $records->departmentFilterOptions($review),
            'missingFilters' => [['id' => 'disponibilidad', 'name' => 'Sin disponibilidad'], ['id' => 'perfil', 'name' => 'Sin experiencia académica'], ['id' => 'correo', 'name' => 'Sin correo institucional']],
            'flagMap' => $records->openFlags($review, $ids),
            'editing' => $editing,
            'candidates' => $this->showAddTeacher && $review->catalog === Catalog::Teachers ? $this->candidates($review, $records) : null,
            'emailDomain' => (string) config('nexus.institutional_email_domain'),
            'invitesOnValidation' => TeacherAccessSettings::invitesOnValidation(),
            'removed' => $current['summary']['removed'] ?? [],
            'changeFilters' => [['id' => 'added', 'name' => 'Altas'], ['id' => 'removed', 'name' => 'Bajas']],
            'statusFilters' => [['id' => 'inactivos', 'name' => 'Solo inactivos'], ['id' => 'todos', 'name' => 'Activos e inactivos']],
            'hasFilters' => $this->search !== '' || $this->status !== '' || ! in_array($this->segment, ['', 'todos', 'todas'], true) || $this->missing !== '' || $this->change !== '' || $this->roomCampus !== '' || $this->roomBuilding !== '' || $this->recordDepartment !== '' || $this->careerLevel !== '' || $this->activity !== '' || $this->planCareer !== '' || $this->planStanding !== '' || $this->planState !== '' || $this->subjectPlan !== '',
            'flagOptions' => collect(ReviewFlag::cases())->filter(fn (ReviewFlag $flag): bool => $flag->appliesTo($review->catalog))->map(fn (ReviewFlag $flag): array => ['id' => $flag->value, 'name' => $flag->label()])->values()->all(),
            'degrees' => array_map(fn (TeacherDegree $degree): array => ['id' => $degree->value, 'name' => $degree->label()], TeacherDegree::cases()),
            'positionKinds' => array_map(fn (PositionKind $kind): array => ['id' => $kind->value, 'name' => $kind->label()], PositionKind::cases()),
            'categoryOptions' => array_map(fn (array $position): array => PositionCategories::options(PositionKind::tryFrom($position['kind']), $position['category'] ?? null), $this->positions),
            'kinds' => array_map(fn (SubjectKind $kind): array => ['id' => $kind->value, 'name' => $kind->label()], SubjectKind::cases()),
            'roomTypes' => array_map(fn (RoomType $type): array => ['id' => $type->value, 'name' => $type->label()], RoomType::cases()),
        ];
    }

    /**
     * El filtro «Estado» de docentes como lo pide CatalogRecordsQuery::page(): solo activos por omisión, solo inactivos
     * o ambos (null). CV14.
     */
    private function activeFilter(): ?bool
    {
        return match ($this->status) {
            'inactivos' => false,
            'todos' => null,
            default => true,
        };
    }

    /**
     * El campus del edificio elegido en el drawer de un salón (el campus sigue al edificio, CV-S10), de los grupos de
     * BuildingQuery::groupedByActiveCampus(); null si no está entre ellos.
     *
     * @param  list<array{id: string, code: string, name: string, buildings: list<array{id: string, name: string}>}>  $groups
     * @return ?array{id: string, code: string, name: string}
     */
    private function campusOfBuilding(array $groups, string $buildingId): ?array
    {
        foreach ($groups as $group) {
            if (in_array($buildingId, array_column($group['buildings'], 'id'), true)) {
                return ['id' => $group['id'], 'code' => $group['code'], 'name' => $group['name']];
            }
        }

        return null;
    }

    /**
     * Lo que dice «Por revisar» cuando ya no queda ninguno: «Revisaste los 40 docentes.», «Revisaste las 3 carreras.»
     * (opción C, tomada para la A por el usuario el 12 de noviembre de 2026).
     */
    private function doneMessage(Catalog $catalog, int $total): string
    {
        if ($total === 0) {
            return 'No hay registros activos que revisar.';
        }

        [$one, $many] = match ($catalog) {
            Catalog::Teachers => ['el único docente', "los {$total} docentes"],
            Catalog::Rooms => ['el único salón', "los {$total} salones"],
            Catalog::Subjects => ['la única materia', "las {$total} materias"],
            Catalog::StudyPlans => ['el único plan de estudio', "los {$total} planes de estudio"],
            Catalog::Careers => ['la única carrera', "las {$total} carreras"],
        };

        return 'Revisaste '.($total === 1 ? $one : $many).'.';
    }

    /**
     * Quién y cuándo marcó cada registro, como lo dice la columna «Revisión» («Laura · 10 nov., 12:40») y su menú («Lo
     * marcó Laura Ramos el 10 nov. 2026, 12:40.»), en la zona de la aplicación.
     *
     * @param  array<string, array{by: ?string, at: CarbonImmutable}>  $marks
     * @return array<string, array{short: string, long: string}>
     */
    private function describeMarks(array $marks): array
    {
        return array_map(fn (array $mark): array => CatalogRecordsQuery::markLabel($mark['by'], $mark['at']), $marks);
    }

    /**
     * Los segmentos del catálogo (D19) y el de entrada si no hay uno válido: los planes (CV21) se entran por
     * «Obligatorios»; los demás catálogos tienen los cuatro de la revisión y su entrada depende de lo que falte (vacío).
     *
     * @return array{ids: list<string>, default: string}
     */
    private function segmentsFor(Catalog $catalog): array
    {
        return match ($catalog) {
            Catalog::StudyPlans => ['ids' => ['obligatorios', 'opcionales', 'con-observacion', 'todos'], 'default' => 'obligatorios'],
            // C10 (CV21): Materias solo trae las que no tienen lugar; por colocar y sueltas las separan.
            Catalog::Subjects => ['ids' => ['por-revisar', 'por-colocar', 'sueltas', 'con-observacion', 'todas'], 'default' => ''],
            default => ['ids' => ['por-revisar', 'revisados', 'con-observacion', 'todos'], 'default' => ''],
        };
    }

    /**
     * La página del plan en la revisión (retícula, 1.166).
     */
    private function planPageUrl(string $planId): string
    {
        return route('catalog-validation.review.plan', ['plan' => $planId]);
    }

    /**
     * «Colocar →» de cada lugar que espera una materia: la página del plan con el pendiente a la vista (1.166), por id de
     * pendiente.
     *
     * @param  array<string, list<array{pending_id: string, plan_id: string}>>  $places
     * @return array<string, string>
     */
    private function placeUrls(array $places): array
    {
        $urls = [];

        foreach ($places as $rows) {
            foreach ($rows as $place) {
                $urls[$place['pending_id']] = $this->planPageUrl($place['plan_id']).'?colocar='.$place['pending_id'];
            }
        }

        return $urls;
    }

    /**
     * El filtro segmentado que se pide si es uno de los de su catálogo; si no, el de entrada del catálogo abierto: «Todos» con
     * el filtro «Falta» puesto (el tablero enlaza a esa lista), «Por revisar» si a la revisión abierta le queda algún
     * activo sin revisar (CV7) y «Todos» si no; sin catálogo abierto, ninguno.
     */
    private function segmentOrDefault(string $segment): string
    {
        $segments = $this->segmentsFor($this->openCatalog() ?? Catalog::Teachers);

        if (in_array($segment, $segments['ids'], true)) {
            return $segment;
        }

        if ($segments['default'] !== '' && $this->openCatalog() !== null) {
            return $segments['default'];
        }

        $review = $this->openCatalog() === null ? null : $this->state()['reviews']->first(fn (CatalogReview $candidate): bool => $candidate->catalog === $this->openCatalog());

        return match (true) {
            $review === null => '',
            $this->missing !== '' => 'todos',
            $review->status !== ReviewStatus::Validated && app(CatalogContentsQuery::class)->unreviewedCount($review) > 0 => 'por-revisar',
            $review->catalog === Catalog::Subjects => 'todas',
            default => 'todos',
        };
    }

    /**
     * Lo de cada docente de la página (CV8, CV-S8, AC-06): sus otros departamentos («También en», «Principal en»), por
     * qué no se quita de este departamento o null, y por qué no se captura su correo institucional o null. El correo se
     * captura también con la revisión validada (CV-S2, D11).
     *
     * @param  array<string, mixed>  $current
     * @param  Collection<int, Model>  $teachers
     * @return array<string, array{departments: array{here_primary: bool, others: list<array{code: string, name: string, is_primary: bool}>}, dischargeReason: ?string, disableReason: ?string, emailReason: ?string}>
     */
    private function teacherRows(array $current, CatalogRecordsQuery $records, Collection $teachers): array
    {
        $ids = $teachers->map->getKey()->all();
        $departments = $records->teacherDepartments($current['review'], $ids);
        $staff = $records->staffUserIds(array_values(array_filter($teachers->pluck('user_id')->all())));
        $dischargeReasons = $this->dischargeReasons($current, $records, $ids, $staff, $departments);
        $disableReasons = $this->disableReasons($current, $teachers, $staff);
        $context = app(Actor::class);
        $unit = Target::of(unit: $current['review']->department_id);
        $canEmail = $context->allows(FacultyPermission::TeacherUpdate, $unit) && $context->allows(FacultyPermission::TeacherUserInvite, $unit);
        $canStaffEmail = $context->allows(FacultyPermission::TeacherStaffEmailUpdate);
        // CV25: a quien no los tiene en ningún lado no se le muestran «Desasignar de…», «Inhabilitar» ni «Fallecido».
        $canDischarge = $context->allowsAny(FacultyPermission::TeacherDepartmentRemove);
        $canDisable = $context->allowsAny(FacultyPermission::TeacherDisable);
        // CV26: quien no las hace, las pide.
        $canRequest = $current['canFlag'] && ! $canDischarge && ! $canDisable;

        return $teachers->mapWithKeys(fn (Model $teacher): array => [$teacher->getKey() => [
            'departments' => $departments[$teacher->getKey()],
            'canDischarge' => $canDischarge,
            'canDisable' => $canDisable,
            'canRequest' => $canRequest,
            'dischargeReason' => $dischargeReasons[$teacher->getKey()],
            'disableReason' => $disableReasons[$teacher->getKey()],
            'emailReason' => match (true) {
                ! $current['canEmail'] => 'Solo el jefe del departamento captura el correo institucional.',
                ! $canEmail => 'Solo quien administra el departamento captura el correo institucional.',
                $teacher->user_id !== null && isset($staff[$teacher->user_id]) && ! $canStaffEmail => self::STAFF_EMAIL,
                default => null,
            },
        ]])->all();
    }

    /**
     * Los docentes que «Agregar docente» ofrece (CV-S9) y qué pasa con cada uno: `add` (activo; se agrega), `reactivate`
     * (dado de baja; se reactiva y se agrega), `here` (ya está en el departamento) o `blocked` (dado de baja y ocupa un
     * puesto: lo reactivan el admin o la Subdirección), con el texto que lo explica.
     *
     * @return array{search: string, tooShort: bool, more: bool, items: list<array{id: string, rfc: string, name: string, active: bool, state: string, note: string, reason: ?string}>}
     */
    private function candidates(CatalogReview $review, CatalogRecordsQuery $records): array
    {
        $found = $records->teacherCandidates($this->teacherSearch);
        $staff = $records->staffUserIds(array_values(array_filter($found['teachers']->where('is_active', false)->pluck('user_id')->all())));
        $canReactivateStaff = app(Actor::class)->allows(FacultyPermission::TeacherDeactivate);
        $department = $review->department;

        $items = $found['teachers']->map(function (Teacher $teacher) use ($department, $staff, $canReactivateStaff): array {
            $adscriptions = $teacher->adscriptions;
            $here = $adscriptions->contains('department_id', $department->getKey());
            $primary = $adscriptions->first(fn ($adscription): bool => $adscription->is_primary) ?? $adscriptions->first();
            $primaryName = $primary?->department?->name;

            [$state, $note] = match (true) {
                $here => ['here', "Ya está en {$department->name}."],
                ! $teacher->is_active && $teacher->user_id !== null && isset($staff[$teacher->user_id]) && ! $canReactivateStaff => ['blocked', $primaryName === null ? 'Ocupa un puesto.' : "Ocupa un puesto. Su principal es {$primaryName}."],
                ! $teacher->is_active => ['reactivate', $primaryName === null ? "Se reactiva y queda con {$department->name} como principal." : "Se reactiva y se agrega a {$department->name}; su principal sigue siendo {$primaryName}."],
                $primaryName === null => ['add', "Sin departamento. Queda con {$department->name} como principal."],
                default => ['add', "Principal en {$primaryName}. Se agrega a {$department->name} como asignación adicional; su principal no cambia."],
            };

            return ['id' => $teacher->getKey(), 'rfc' => $teacher->rfc, 'name' => $teacher->name, 'active' => (bool) $teacher->is_active, 'state' => $state, 'note' => $note, 'reason' => $state === 'blocked' ? self::STAFF_REACTIVATION : null];
        })->all();

        return ['search' => trim($this->teacherSearch), 'tooShort' => mb_strlen(trim($this->teacherSearch)) < 2, 'more' => $found['more'], 'items' => $items];
    }

    /**
     * Si el registro del drawer se corrige y, si no, por qué: lo de la tarjeta y, en docentes, quién cambia el correo
     * institucional (AC-06: el de quien ocupa otro puesto solo lo cambia el admin).
     *
     * @param  array<string, mixed>  $current
     * @return array{canEdit: bool, editReason: ?string}
     */
    private function editableOf(array $current, Model $record): array
    {
        if ($record instanceof Teacher && ! $record->is_active) {
            return ['canEdit' => false, 'editReason' => self::INACTIVE_TEACHER]; // CV14
        }

        if ($current['canEdit'] && $record instanceof Teacher) {
            // CV17: el jefe corrige al docente; el correo institucional y las plazas siguen sus propias policies.
            return Gate::allows('update', $record)
                ? ['canEdit' => true, 'editReason' => null, 'canInstitutionalEmail' => Gate::allows('updateInstitutionalEmail', $record), 'canPositions' => Gate::allows('managePositions', $record), 'canAddPosition' => Gate::allows('addPosition', $record)]
                : ['canEdit' => false, 'editReason' => self::STAFF_EMAIL];
        }

        return ['canEdit' => $current['canEdit'], 'editReason' => $current['editReason']];
    }

    /**
     * Por qué no se da de baja cada docente de la página, o null si se puede (CV8, CV-S8).
     *
     * @param  array<string, mixed>  $current
     * @param  list<string>  $ids
     * @param  array<string, true>  $staff  los usuarios de la página que ocupan un puesto
     * @param  array<string, array{here_primary: bool, others: list<array{code: string, name: string, is_primary: bool}>}>  $departments  los otros departamentos de cada docente
     * @return array<string, ?string>
     */
    private function dischargeReasons(array $current, CatalogRecordsQuery $records, array $ids, array $staff, array $departments): array
    {
        /*
        | La regla de TeacherPolicy::removeAdscription para toda la página, con dos consultas y no una por docente:
        | dischargeTeacher() vuelve a preguntar a la policy al pedirlo. La última asignación solo la quita quien tiene
        | `remove_last` en el departamento (CV8: el jefe de proyecto docente no).
        */
        $adscriptions = $records->teacherAdscriptions($current['review'], $ids);
        $context = app(Actor::class);
        $reach = app(HumanResourcesReach::class);
        $canRemove = $reach->covers($context, FacultyPermission::TeacherDepartmentRemove, $current['review']->department_id);
        $canRemoveLast = $reach->covers($context, FacultyPermission::TeacherDepartmentRemoveLast, $current['review']->department_id);
        $canDeactivate = $context->allows(FacultyPermission::TeacherDeactivate);
        $me = $context->user()?->getKey();

        return collect($ids)->mapWithKeys(function (string $id) use ($current, $adscriptions, $staff, $departments, $canRemove, $canRemoveLast, $canDeactivate, $me): array {
            $userId = $adscriptions[$id]->teacher?->user_id ?? null;

            return [$id => match (true) {
                ! $current['canEdit'] => $current['editReason'],
                ! isset($adscriptions[$id]) || ! $canRemove => 'Solo quien administra el departamento quita a sus docentes.',
                $userId !== null && $userId === $me => 'No te puedes quitar a ti mismo.',
                $userId !== null && isset($staff[$userId]) && ! $canDeactivate => 'Ocupa un puesto: lo quitan el administrador o la Subdirección.',
                ! $canRemoveLast && ($departments[$id]['others'] ?? []) === [] => 'Es su único departamento: lo quitan Recursos Humanos, la Subdirección o el administrador.',
                default => null,
            }];
        })->all();
    }

    /**
     * Por qué no se inhabilita cada docente de la página, o null si se puede (CV19, CV-S8): la regla de
     * TeacherPolicy::disable para toda la página; disableTeacher() vuelve a preguntar a la policy.
     *
     * @param  array<string, mixed>  $current
     * @param  Collection<int, Model>  $teachers
     * @param  array<string, true>  $staff  los usuarios de la página que ocupan un puesto
     * @return array<string, ?string>
     */
    private function disableReasons(array $current, Collection $teachers, array $staff): array
    {
        $context = app(Actor::class);
        $canDisable = app(HumanResourcesReach::class)->covers($context, FacultyPermission::TeacherDisable, $current['review']->department_id);
        $canDeactivate = $context->allows(FacultyPermission::TeacherDeactivate);
        $me = $context->user()?->getKey();

        return $teachers->mapWithKeys(fn (Model $teacher): array => [$teacher->getKey() => match (true) {
            ! $current['canEdit'] => $current['editReason'],
            ! $teacher->is_active => 'Ya está inactivo.',
            ! $canDisable => 'Solo quien administra el departamento inhabilita a sus docentes.',
            $teacher->user_id !== null && $teacher->user_id === $me => 'No te puedes inhabilitar a ti mismo.',
            $teacher->user_id !== null && isset($staff[$teacher->user_id]) && ! $canDeactivate => 'Ocupa un puesto: lo inhabilitan el administrador o la Subdirección.',
            default => null,
        }])->all();
    }

    /**
     * Los registros que deja el filtro «Falta» de docentes y el de «Cambio: Altas», juntos; null si no hay ninguno.
     *
     * @param  array<string, mixed>  $summary
     * @return ?list<string>
     */
    private function onlyIds(CatalogReview $review, array $summary): ?array
    {
        $missing = $this->missingIds($review);
        $added = $this->change === 'added' && $summary['added'] !== null ? array_column($summary['added'], 'id') : null;

        return match (true) {
            $missing !== null && $added !== null => array_values(array_intersect($missing, $added)),
            default => $missing ?? $added,
        };
    }

    /**
     * Las tarjetas con trabajo primero: pendientes, en revisión y validadas, cada grupo en el orden del enum.
     *
     * @param  Collection<int, array<string, mixed>>  $cards
     * @return Collection<int, array<string, mixed>>
     */
    private function byWork(Collection $cards): Collection
    {
        $rank = [ReviewStatus::Pending->value => 0, ReviewStatus::InReview->value => 1, ReviewStatus::Validated->value => 2];

        return $cards->sortBy(fn (array $card): int => $rank[$card['review']->status->value])->values();
    }

    /**
     * Los docentes activos que deja el filtro «Falta»; null si no hay filtro o el catálogo no es el de docentes.
     *
     * @return ?list<string>
     */
    private function missingIds(CatalogReview $review): ?array
    {
        if ($review->catalog !== Catalog::Teachers || ! in_array($this->missing, ['disponibilidad', 'perfil', 'correo'], true)) {
            return null;
        }

        return $this->missing === 'correo'
            ? app(CatalogRecordsQuery::class)->teachersWithoutEmail($review)
            : app(TeacherTermReadinessQuery::class)->missingIds($review->department, $review->term, $this->missing);
    }

    /**
     * Los datos que el jefe no corrige, como texto (sin permiso de corregir el drawer los muestra así, no como campos
     * deshabilitados): el nombre ya va en el encabezado del drawer.
     *
     * @param  ?array<string, mixed>  $extra  la fila de la carrera (careerOf) o los hechos del plan (PlanReviewRowsQuery::rows)
     * @return list<array{label: string, value: ?string, mono: bool, form: bool, badges: bool}>
     */
    private function factsOf(Catalog $catalog, Model $record, ?array $extra = null): array
    {
        $fact = fn (string $label, mixed $value, bool $mono = false, bool $form = false, bool $badges = false): array => ['label' => $label, 'value' => $value === null || $value === '' ? null : (string) $value, 'mono' => $mono, 'form' => $form, 'badges' => $badges];
        $career = $extra;

        return match ($catalog) {
            Catalog::Subjects => [
                $fact('Teoría', $record->theory_hours, true), $fact('Práctica', $record->practice_hours, true), $fact('Créditos', $record->credits, true),
                $fact('Tipo de materia', $record->kind?->label()), $fact('Requiere laboratorio', $record->needs_lab ? 'Sí' : 'No'),
            ],
            Catalog::StudyPlans => [
                $fact('Tipo', $extra['standing']?->label()), $fact('Obligatorio', ($extra['required'] ?? false) ? 'Sí' : 'No: sin alumnos activos'),
                $fact('Alumnos activos', $extra['active_students'] ?? 0, true), $fact('Materias', $extra['subjects'] ?? 0, true), $fact('Por colocar', $extra['pending'] ?? 0, true),
                // Lo que el formulario corrige: se muestra como texto solo a quien no corrige.
                $fact('Versión', $record->version, form: true), $fact('Vigente desde', $record->valid_from?->translatedFormat('j M Y'), form: true),
                $fact('Termina', $record->valid_until?->translatedFormat('j M Y'), form: true),
                $fact('Semestres', $record->semesters_count, true, true), $fact('Créditos', $record->total_credits, true, true),
                $fact('Carga mínima', $record->min_load, true, true), $fact('Carga máxima', $record->max_load, true, true),
            ],
            Catalog::Rooms => [
                $fact('Campus', $record->campus?->code), $fact('Edificio', $record->building === null ? null : "{$record->building->code} · {$record->building->name}"),
                $fact('Tipo de salón', $record->type->label()), $fact('Capacidad', $record->capacity, true),
                $fact('Características', implode(', ', $record->features ?? [])),
            ],
            Catalog::Careers => [
                $fact('Departamento académico', $career['department'] ?? null), $fact('Nivel', $record->level?->label()),
                $fact('Campus donde se ofrece', implode(', ', $career['campuses'] ?? []), false, false, true), $fact('Alumnos activos', $career['active_students'] ?? 0, true),
                $fact('Desde', $career['since']?->translatedFormat('j M Y'), true), $fact('Alta en Nexus', $record->created_at?->timezone(config('app.timezone'))->translatedFormat('j M Y'), true),
            ],
            default => [],
        };
    }

    /**
     * Lo que ata el registro al SII o a su departamento y el drawer muestra deshabilitado (CV-S3).
     *
     * @return list<array{label: string, value: ?string, mono?: bool}>
     */
    private function lockedOf(CatalogReview $review, Model $record): array
    {
        return match ($review->catalog) {
            Catalog::Subjects => [
                ['label' => 'Clave', 'value' => $record->code, 'mono' => true],
                ['label' => 'Departamento', 'value' => $record->department?->name],
            ],
            Catalog::Careers => [['label' => 'Clave', 'value' => $record->code, 'mono' => true]],
            Catalog::StudyPlans => [
                ['label' => 'Clave', 'value' => $record->code, 'mono' => true],
                ['label' => 'Carrera', 'value' => $record->career?->name],
            ],
            Catalog::Rooms => [
                ['label' => 'Clave', 'value' => $record->code, 'mono' => true],
                ['label' => 'Departamento', 'value' => $review->department?->name],
            ],
            Catalog::Teachers => [['label' => 'RFC', 'value' => $record->rfc, 'mono' => true]],
        };
    }

    /**
     * Los campos del formulario del drawer con los valores del registro.
     *
     * @return array<string, mixed>
     */
    private function formOf(Catalog $catalog, Model $record): array
    {
        $common = ['name' => (string) $record->name, 'is_active' => (bool) $record->is_active];

        return $common + match ($catalog) {
            Catalog::Subjects => [
                'theory_hours' => (string) $record->theory_hours,
                'practice_hours' => (string) $record->practice_hours,
                'credits' => (string) $record->credits,
                'kind' => $record->kind?->value ?? '',
                'needs_lab' => (bool) $record->needs_lab,
            ],
            Catalog::Careers => ['level' => $record->level?->value ?? ''],
            Catalog::StudyPlans => [
                'version' => (string) $record->version,
                'semesters_count' => (string) $record->semesters_count,
                'total_credits' => (string) $record->total_credits,
                'valid_from' => $record->valid_from?->toDateString() ?? '',
                'valid_until' => $record->valid_until?->toDateString() ?? '',
                'min_load' => (string) $record->min_load,
                'max_load' => (string) $record->max_load,
            ],
            Catalog::Rooms => [
                'building_id' => (string) $record->building_id,
                'type' => $record->type->value,
                'capacity' => (string) $record->capacity,
                'features' => implode(', ', $record->features ?? []),
            ],
            Catalog::Teachers => [
                'institutional_email' => EmailAddress::localPart($record->institutional_email, (string) config('nexus.institutional_email_domain')),
                'degree' => $record->degree?->value ?? '',
                'email' => (string) $record->email,
                'hired_on' => $record->hired_on?->toDateString() ?? '',
                'positions' => $record->positions()->orderBy('valid_from')->get()->map(fn ($position): array => [
                    'id' => (string) $position->getKey(),
                    'kind' => $position->kind->value,
                    'category' => (string) $position->category,
                    'base_hours' => (string) $position->base_hours,
                    'valid_from' => $position->valid_from?->toDateString() ?? '',
                    'valid_to' => $position->valid_to?->toDateString() ?? '',
                ])->all(),
            ],
            default => [],
        };
    }

    /**
     * Los datos que acepta la Action del módulo dueño, validados en forma y con sus tipos; lo que ata el registro
     * (clave, departamento, carrera) no se manda, y CorrectRecord lo quitaría de todos modos. El campus de un salón sigue
     * a su edificio (CV-S10); de un docente solo va el correo institucional.
     *
     * @return array<string, mixed>
     */
    private function validatedRecord(Catalog $catalog): array
    {
        $common = ['is_active' => ['boolean']];

        return match ($catalog) {
            Catalog::Subjects => $this->subjectData($common),
            Catalog::Careers => $this->careerData(),
            Catalog::StudyPlans => $this->planData(),
            Catalog::Rooms => $this->roomData($common),
            Catalog::Teachers => $this->validate([
                'name' => ['required', 'string', 'max:255'],
                'degree' => ['nullable', Rule::enum(TeacherDegree::class)],
                'email' => ['nullable', 'email', 'max:255'],
                'institutional_email' => ['nullable', 'string', 'max:255'],
                'hired_on' => ['nullable', 'date_format:Y-m-d'],
                'positions' => ['array'],
                'positions.*.id' => ['nullable', 'string'],
                'positions.*.kind' => ['required', Rule::enum(PositionKind::class)],
                'positions.*.category' => ['nullable', 'string', 'max:8'],
                'positions.*.base_hours' => ['nullable', 'integer', 'min:0', 'max:'.PositionKind::MAX_HOURS],
                'positions.*.valid_from' => ['nullable', 'date_format:Y-m-d'],
                'positions.*.valid_to' => ['nullable', 'date_format:Y-m-d'],
            ]),
        };
    }

    /**
     * @param  array<string, list<string>>  $common
     * @return array<string, mixed>
     */
    private function subjectData(array $common): array
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'theory_hours' => ['required', 'integer', 'min:0', 'max:32767'],
            'practice_hours' => ['required', 'integer', 'min:0', 'max:32767'],
            'credits' => ['required', 'integer', 'min:0', 'max:32767'],
            'kind' => ['nullable', Rule::enum(SubjectKind::class)],
            'needs_lab' => ['boolean'],
        ] + $common);

        return [
            ...$data,
            'theory_hours' => (int) $data['theory_hours'],
            'practice_hours' => (int) $data['practice_hours'],
            'credits' => (int) $data['credits'],
            'kind' => (string) $data['kind'],
        ];
    }

    /**
     * El nombre y el nivel de una carrera (el nivel vacío es «sin nivel»).
     *
     * @return array<string, mixed>
     */
    private function careerData(): array
    {
        $data = $this->validate(['name' => ['required', 'string', 'max:255'], 'level' => ['nullable', Rule::enum(CareerLevel::class)]]);

        return [...$data, 'level' => ($data['level'] ?? '') === '' ? null : $data['level']];
    }

    /**
     * @return array<string, mixed>
     */
    private function planData(): array
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'version' => ['required', 'string', 'max:255'],
            'semesters_count' => ['nullable', 'integer', 'min:1', 'max:32767'],
            'total_credits' => ['nullable', 'integer', 'min:0', 'max:32767'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'min_load' => ['nullable', 'integer', 'min:0', 'max:32767'],
            'max_load' => ['nullable', 'integer', 'min:0', 'max:32767'],
        ]);

        return [
            ...$data,
            'semesters_count' => ($data['semesters_count'] ?? '') === '' ? null : (int) $data['semesters_count'],
            'total_credits' => ($data['total_credits'] ?? '') === '' ? null : (int) $data['total_credits'],
            'valid_from' => ($data['valid_from'] ?? '') === '' ? null : $data['valid_from'],
            'valid_until' => ($data['valid_until'] ?? '') === '' ? null : $data['valid_until'],
            'min_load' => ($data['min_load'] ?? '') === '' ? null : (int) $data['min_load'],
            'max_load' => ($data['max_load'] ?? '') === '' ? null : (int) $data['max_load'],
        ];
    }

    /**
     * @param  array<string, list<string>>  $common
     * @return array<string, mixed>
     */
    private function roomData(array $common): array
    {
        $data = $this->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'building_id' => ['required', 'string'],
            'type' => ['required', Rule::enum(RoomType::class)],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'features' => ['nullable', 'string', 'max:1000', app(RoomRules::class)->validateFeatureLength(...)],
        ] + $common);

        return [
            ...$data,
            'name' => $data['name'] ?? null,
            'capacity' => (int) $data['capacity'],
            'features' => app(RoomRules::class)->featureList((string) $data['features']),
        ];
    }

    /**
     * Clave y nombre para el toast, escapados: MaryUI lo pinta con x-html.
     */
    private function describe(CatalogReview $review, Model $record): string
    {
        $code = match ($review->catalog) {
            Catalog::Teachers => $record->rfc,
            Catalog::Rooms => CatalogContentsQuery::roomCode($record),
            default => $record->code,
        };

        return e("{$code} · {$record->name}");
    }
};

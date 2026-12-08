<?php

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Actions\Transitions\StartStaffing;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Livewire\Concerns\WithModalityCampusFilter;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Queries\CampusGroupCountsQuery;
use App\Modules\Staffing\Actions\AssignTeacher;
use App\Modules\Staffing\Actions\UnassignTeacher;
use App\Modules\Staffing\Enums\RankingState;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\StaffingRanking;
use App\Modules\Staffing\Queries\AssignmentBoard;
use App\Modules\Staffing\Queries\AssignmentBoardQuery;
use App\Modules\Staffing\Queries\BoardGroup;
use App\Modules\Staffing\Queries\GroupRanking;
use App\Modules\Staffing\Queries\GroupRankingQuery;
use App\Modules\Staffing\Queries\StaffingBlockersQuery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Asignación docente (tarea 3.9; reglas-de-negocio.md, «Ranking docente (desempate)», HC-16): el jefe asigna el
 * docente de cada grupo de su departamento, en el periodo activo de la credencial, con el ranking a la vista. La carga
 * es la del departamento en la modalidad de la página (`?modalidad=`, WithModalityCampusFilter; M1: con los grupos de
 * todos sus campus), que se elige con el select «Modalidad» (maqueta U2, opción A; sin select con una sola, MS16). El
 * campus es un filtro de sus grupos (`?campus=`, «Todos» por omisión), con los grupos de la carga en cada campus. Se lee
 * la modalidad entera y se asigna con el campus del grupo (MS6): un jefe de proyecto docente limitado a C2 ve los grupos
 * de C1 de solo consulta, con su motivo, y asignar uno es 403 de GroupTeacherAssignmentPolicy. Dos vistas que el
 * usuario alterna y que se recuerdan (`?vista=materia|paneles`, y en la sesión para cuando entra sin ella): por
 * materia, con los tres primeros lugares de cada grupo sin docente en su renglón y el ranking completo en su lugar
 * (maqueta C), y dos paneles, la lista de grupos y el ranking y el historial del elegido (maqueta A). `?grupo=<id>` abre
 * ese grupo; `?depto=<código>` elige el departamento a quien ve varios.
 *
 * Asignar al primer lugar es un clic; fuera de él (o fuera del ranking) pide el motivo en el renglón con el lugar que
 * ocupa. Lo que rechaza AssignTeacher se ve en su lugar. «Quitar» (junto al docente de un grupo, en las dos vistas) pide
 * el motivo en un x-modal y llama a UnassignTeacher (incidencia F-02 del ensayo 8.11: sin docente, el grupo se puede
 * cerrar en el re-análisis o cancelar al armar paralelos); lo que rechaza se ve en el modal y en un toast. Con un filtro
 * de docente que deja la lista vacía, el estado vacío ofrece «Ver todos» (F-09). Si la carga está en propuesta, quien
 * puede la pasa a asignación (StartStaffing): si ya se sabe que Scheduling lo vetaría (StaffingBlockersQuery), el botón
 * sale deshabilitado con los motivos, y si lo veta al pasarla, ve los motivos; en otro estado que no sea asignación,
 * ajustes ni re-análisis es de solo lectura. La ven quienes ven el ranking del departamento (StaffingRankingPolicy::viewAny) y asignan
 * quienes pueden (GroupTeacherAssignmentPolicy::create), con la policy antes de cada método. Lo que muestra sale de
 * AssignmentBoardQuery y GroupRankingQuery; mientras algún grupo a la vista espera su ranking, consulta cada 5 s.
 */
new #[Title('Asignación docente')] class extends Component
{
    use Toast;
    use WithModalityCampusFilter;

    private const array VIEWS = ['materia', 'paneles'];

    private const array STATES = ['todos', 'sin', 'con'];

    private const array TABS = ['ranking', 'historial'];

    /** La última vista que eligió el usuario, para cuando entra sin `?vista=`. */
    private const string VIEW_KEY = 'staffing.assign.view';

    /** 'materia' (por materia) o 'paneles' (dos paneles). */
    #[Url(as: 'vista')]
    public string $view = 'materia';

    /** Código del departamento; '' es el primero que puede ver. */
    #[Url(as: 'depto')]
    public string $department = '';

    /** El grupo elegido en los dos paneles, o el que se abre al entrar. */
    #[Url(as: 'grupo')]
    public string $groupId = '';

    #[Url(as: 'q')]
    public string $search = '';

    /** 'todos', 'sin' (sin docente) o 'con' (con docente); sin `?estado=`, el de entrada (openOnGroupsWithoutTeacher). */
    #[Url(as: 'estado')]
    public string $state = 'todos';

    /** Clave de la materia; '' todas. */
    #[Url(as: 'materia')]
    public string $subjectFilter = '';

    /** Clave de la carrera dueña; '' todas. */
    #[Url(as: 'carrera')]
    public string $careerFilter = '';

    /** Semestre del grupo; '' todos. */
    #[Url(as: 'semestre')]
    public string $semesterFilter = '';

    /** Pestaña del grupo elegido en los dos paneles: 'ranking' o 'historial'. */
    public string $tab = 'ranking';

    /** En pantallas angostas, el grupo elegido de los dos paneles se abre como hoja a pantalla completa. */
    public bool $sheet = false;

    /** El motivo de asignar fuera del primer lugar (HC-16). */
    public string $reason = '';

    /** El modal de quitar el docente de un grupo. */
    public bool $showUnassign = false;

    /** El motivo de quitar el docente (UnassignTeacher lo exige; supuesto por confirmar). */
    public string $unassignReason = '';

    /**
     * El periodo, la modalidad, el campus del filtro (null, «Todos») y el departamento con los que pinta y escribe. El
     * navegador no los puede cambiar: cambian al elegir otra modalidad, campus o departamento, que se resuelven de nuevo.
     */
    #[Locked]
    public ?string $termId = null;

    #[Locked]
    public ?string $modalityId = null;

    #[Locked]
    public ?string $campusId = null;

    #[Locked]
    public ?string $departmentId = null;

    /**
     * Los departamentos del selector y, si no hay tablero que mostrar, por qué.
     *
     * @var list<array{code: string, name: string}>
     */
    #[Locked]
    public array $departments = [];

    #[Locked]
    public ?string $message = null;

    /**
     * Los grupos con el ranking completo abierto en la vista por materia.
     *
     * @var list<string>
     */
    #[Locked]
    public array $expanded = [];

    /**
     * Los grupos con el bloque final de su ranking abierto (los que no pueden tomarlo: sin horas, choque, no
     * disponible); plegado, el ranking muestra solo cuántos son y por qué.
     *
     * @var list<string>
     */
    #[Locked]
    public array $finalTierOpen = [];

    /** El grupo al que se desplaza la página al abrirse. */
    #[Locked]
    public ?string $scrollTo = null;

    /**
     * La asignación que espera su motivo: grupo, docente, su nombre, su lugar (null fuera del ranking), de cuántos y
     * de dónde se pidió ('tarjetas' o 'ranking').
     *
     * @var array{group: string, teacher: string, name: string, position: ?int, size: int, from: string}|null
     */
    #[Locked]
    public ?array $pending = null;

    /**
     * El grupo al que se le quita el docente en el modal: su id, su clave, su materia y el nombre del docente.
     *
     * @var array{group: string, code: string, subject: string, teacher: string}|null
     */
    #[Locked]
    public ?array $unassigning = null;

    /**
     * Lo que rechazó AssignTeacher al asignar al primer lugar, para mostrarlo junto al docente.
     *
     * @var array{group: string, teacher: string, from: string, message: string}|null
     */
    #[Locked]
    public ?array $failure = null;

    /**
     * Por qué no pasó la carga a asignación (el veto de Scheduling o del diagrama), sin ids de regla.
     *
     * @var list<string>
     */
    #[Locked]
    public array $vetoReasons = [];

    /**
     * Lo que ya se sabe que vetaría pasar la carga a asignación (StaffingBlockersQuery), calculado al entrar para
     * quien puede pasarla: cuántos grupos tienen choques duros y cuántos no tienen horario, solo los que no son cero.
     *
     * @var array{conflicted?: int, unscheduled?: int}
     */
    #[Locked]
    public array $blockers = [];

    public function mount(Actor $context, AssignmentBoardQuery $query, StaffingBlockersQuery $blockers): void
    {
        abort_unless($context->allowsAny(StaffingPermission::RankingView), 403);

        if (! request()->query->has('vista')) {
            $this->view = (string) session(self::VIEW_KEY, 'materia');
        }

        $this->view = in_array($this->view, self::VIEWS, true) ? $this->view : 'materia';
        $this->updatedState();
        $this->resolve($context, $query);
        $this->openRequestedGroup($query);
        $this->openOnGroupsWithoutTeacher($query);
        $this->checkBlockers($query, $blockers);
    }

    /**
     * Otro campus en el filtro: los grupos de ese campus en la misma carga (se recuerda para la siguiente pantalla,
     * AZ-02); suelta el grupo elegido si ya no se ve.
     */
    public function updatedCampus(Actor $context, AssignmentBoardQuery $query): void
    {
        $chosen = $this->campusFilter();

        if ($chosen !== null) {
            session()->put(Campus::LAST_CHOSEN_KEY, $chosen->code);
        }

        $this->reset('expanded', 'finalTierOpen', 'scrollTo', 'pending', 'failure', 'sheet', 'reason');
        $this->resolve($context, $query);

        if ($this->groupId !== '' && $query->findGroup((string) $this->termId, (string) $this->modalityId, (string) $this->departmentId, $this->groupId, $this->campusId) === null) {
            $this->groupId = '';
        }
    }

    /**
     * Otra modalidad en el select: la carga del departamento en ella (M1), con lo elegido de la anterior suelto; si el
     * usuario no ve ese departamento en la otra modalidad, el primero que ve.
     */
    public function updatedModalidad(Actor $context, AssignmentBoardQuery $query, StaffingBlockersQuery $blockers): void
    {
        if (! $query->departmentsFor($context, $this->requiredModality()->getKey())->contains('code', $this->department)) {
            $this->department = '';
        }

        $this->updatedDepartment($context, $query, $blockers);
    }

    /**
     * Cambiar de departamento suelta lo elegido del anterior.
     */
    public function updatedDepartment(Actor $context, AssignmentBoardQuery $query, StaffingBlockersQuery $blockers): void
    {
        $this->reset('groupId', 'subjectFilter', 'careerFilter', 'semesterFilter', 'expanded', 'finalTierOpen', 'scrollTo', 'pending', 'failure', 'vetoReasons', 'sheet', 'reason', 'tab');
        $this->resolve($context, $query);
        $this->checkBlockers($query, $blockers);
    }

    public function updatedState(): void
    {
        $this->state = in_array($this->state, self::STATES, true) ? $this->state : 'todos';
    }

    /**
     * «Ver todos» del estado vacío: quita el filtro de docente que dejaba la lista vacía (F-09).
     */
    public function showAllStates(): void
    {
        $this->state = 'todos';
    }

    public function setView(string $view): void
    {
        $this->view = in_array($view, self::VIEWS, true) ? $view : 'materia';
        session()->put(self::VIEW_KEY, $this->view);
        $this->pending = $this->failure = null;

        if ($this->view === 'materia' && $this->groupId !== '') {
            $this->expanded = array_values(array_unique([...$this->expanded, $this->groupId]));
            $this->dispatch('assign-scroll-to', id: $this->groupId);
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'ranking';
    }

    /**
     * Abre o cierra el ranking completo de un grupo en la vista por materia.
     */
    public function toggleRanking(string $groupId, AssignmentBoardQuery $query): void
    {
        $group = $this->groupOrFail($groupId, $query);

        if (in_array($group->id, $this->expanded, true)) {
            $this->expanded = array_values(array_diff($this->expanded, [$group->id]));

            if ($this->pending !== null && $this->pending['group'] === $group->id && $this->pending['from'] === 'ranking') {
                $this->pending = null;
            }

            return;
        }

        $this->expanded[] = $group->id;
    }

    /**
     * Abre o pliega el bloque final del ranking de un grupo (en las dos vistas).
     */
    public function toggleFinalTier(string $groupId, AssignmentBoardQuery $query): void
    {
        $group = $this->groupOrFail($groupId, $query);

        $this->finalTierOpen = in_array($group->id, $this->finalTierOpen, true)
            ? array_values(array_diff($this->finalTierOpen, [$group->id]))
            : [...$this->finalTierOpen, $group->id];
    }

    /**
     * Elige un grupo en los dos paneles; en pantallas angostas lo abre como hoja.
     */
    public function pick(string $groupId, AssignmentBoardQuery $query): void
    {
        $this->groupId = $this->groupOrFail($groupId, $query)->id;
        $this->tab = 'ranking';
        $this->sheet = true;
        $this->pending = $this->failure = null;
        $this->dispatch('assign-group-opened');
    }

    public function closeSheet(): void
    {
        $this->sheet = false;
    }

    /**
     * Asigna al docente si ocupa el primer lugar del ranking del grupo; si no, abre el motivo (HC-16).
     */
    public function assign(string $groupId, string $teacherId, AssignmentBoardQuery $query, GroupRankingQuery $rankings, AssignTeacher $action, string $from = 'ranking'): void
    {
        $group = $this->assignableGroup($groupId, $query);
        $teacher = $query->teacherOrFail($teacherId);
        $from = in_array($from, ['tarjetas', 'busqueda'], true) ? $from : 'ranking';

        $this->pending = $this->failure = null;
        $this->reason = '';
        $this->resetErrorBag();

        [$position, $size] = $rankings->place($group, $teacher->id);

        if ($position === 1) {
            $this->run($group, $teacher, null, $action, $from);

            return;
        }

        $this->pending = ['group' => $group->id, 'teacher' => $teacher->id, 'name' => $teacher->name, 'position' => $position, 'size' => $size, 'from' => $from];
        $this->dispatch('assign-reason-opened');
    }

    /**
     * Un docente elegido en «Buscar otro docente» (HC-21): se asigna como a cualquiera, y con el motivo de HC-16 si no
     * es el primer lugar o no está en el ranking. AssignTeacher no revisa su departamento.
     */
    #[On('teacher-picked')]
    public function pickSearched(string $groupId, string $teacherId, AssignmentBoardQuery $query, GroupRankingQuery $rankings, AssignTeacher $action): void
    {
        $this->assign($groupId, $teacherId, $query, $rankings, $action, 'busqueda');
    }

    /**
     * Asigna con el motivo escrito (HC-16).
     */
    public function confirmAssign(AssignmentBoardQuery $query, AssignTeacher $action): void
    {
        abort_if($this->pending === null, 404);

        $this->validate(
            ['reason' => ['required', 'string']],
            ['reason.required' => 'Escribe por qué no eliges al primer lugar.'],
        );

        $group = $this->assignableGroup($this->pending['group'], $query);
        $teacher = $query->teacherOrFail($this->pending['teacher']);

        $this->run($group, $teacher, $this->reason, $action, $this->pending['from']);
    }

    public function cancelReason(): void
    {
        $this->pending = null;
        $this->reason = '';
        $this->resetErrorBag();
    }

    /**
     * «Quitar»: abre el modal con el motivo para quitarle el docente a un grupo, con la policy de asignar
     * (GroupTeacherAssignmentPolicy::create, la misma que decide UnassignTeacher). El estado de la carga lo revisa la
     * Action al quitarlo. Si el grupo ya no tiene docente (otra sesión se lo quitó), lo avisa y no abre nada.
     */
    public function askUnassign(string $groupId, AssignmentBoardQuery $query): void
    {
        $group = $this->assignableGroup($groupId, $query);
        $this->pending = $this->failure = null;
        $this->reset('unassignReason', 'unassigning', 'showUnassign');
        $this->resetErrorBag();

        if ($group->teacher_id === null) {
            $this->error('No se quitó el docente', e("El grupo {$group->code} ya no tiene docente."));

            return;
        }

        $group->loadMissing('subject', 'teacher');
        $this->unassigning = ['group' => $group->id, 'code' => $group->code, 'subject' => (string) $group->subject?->name, 'teacher' => (string) $group->teacher?->name];
        $this->showUnassign = true;
    }

    /**
     * Quita el docente con el motivo escrito (UnassignTeacher). Lo que rechaza (la carga en otro estado, el grupo ya sin
     * docente) se queda en el modal y sale en un toast de error.
     */
    public function unassign(AssignmentBoardQuery $query, UnassignTeacher $action): void
    {
        abort_if($this->unassigning === null, 404);

        $group = $this->assignableGroup($this->unassigning['group'], $query);
        $this->validate(
            ['unassignReason' => ['required', 'string', 'max:500']],
            ['unassignReason.required' => 'Escribe el motivo para quitar al docente.'],
            ['unassignReason' => 'motivo'],
        );

        try {
            $action->handle($group, auth()->user(), $this->unassignReason);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field === 'reason' ? 'unassignReason' : 'unassign', (string) $messages[0]);
            }

            $this->error('No se quitó el docente', e((string) collect($e->errors())->flatten()->first()));

            return;
        }

        ['code' => $code, 'subject' => $subject, 'teacher' => $teacher] = $this->unassigning;
        $this->reset('unassignReason', 'unassigning', 'showUnassign');
        $this->success(e("Quitaste a {$teacher}"), e("{$code} · {$subject} queda sin docente."));
    }

    public function cancelUnassign(): void
    {
        $this->reset('unassignReason', 'unassigning', 'showUnassign');
        $this->resetErrorBag();
    }

    /**
     * Pasa la carga del departamento de propuesta a asignación docente; si se veta, deja los motivos a la vista.
     */
    public function startStaffing(AssignmentBoardQuery $query, StartStaffing $action): void
    {
        abort_if($this->departmentId === null, 403);

        $load = $query->load((string) $this->termId, (string) $this->modalityId, $this->departmentId);

        abort_if($load === null, 404);
        $this->authorize('startStaffing', $load);

        try {
            $action->handle($load, auth()->user());
        } catch (ValidationException $e) {
            $this->vetoReasons = collect($e->errors())->flatten()->map(fn ($reason): string => self::withoutRuleIds((string) $reason))->values()->all();

            return;
        }

        $this->vetoReasons = $this->blockers = [];
        $this->success('La carga pasó a Asignación', e('Ya puedes asignar los docentes de los grupos.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function with(AssignmentBoardQuery $query, GroupRankingQuery $rankings, CampusGroupCountsQuery $counts, EntityLinkUrls $links): array
    {
        $modality = $this->modalityId === null ? null : $this->modalityOptions()->first(fn (Modality $option): bool => $option->getKey() === $this->modalityId);
        $scope = [
            'modalityOptions' => $this->modalityOptions(),
            'shownModality' => $modality,
            'campusOptions' => $modality === null ? collect() : $this->campusesOf($modality),
            'shownCampus' => $this->campusId === null || $modality === null ? null : $this->campusesOf($modality)->firstWhere('id', $this->campusId),
        ];

        if ($this->departmentId === null) {
            return ['board' => null, ...$scope];
        }

        $board = $this->board($query);
        $visible = $this->filtered($board->groups);
        $selected = $this->view === 'paneles' ? $this->selected($visible) : null;
        $visibleIds = array_map(fn (BoardGroup $row): string => $row->group->id, $visible);
        $openIds = $this->view === 'paneles'
            ? ($selected === null ? [] : [$selected->group->id])
            : array_values(array_intersect($this->expanded, $visibleIds));
        $load = $board->load;
        $assignable = $load !== null && $load->status->acceptsTeacherAssignment();
        $campusCounts = $counts->of((string) $this->termId, (string) $this->modalityId, $this->departmentId);
        $writable = $assignable ? $this->assignableCampuses($scope['campusOptions']) : [];
        $canAssign = $writable !== [];
        $stateMessage = $this->stateMessage($board);
        $limitedTo = $canAssign ? $this->limitedTo($scope['campusOptions'], $writable, $campusCounts) : null;
        $openRankings = $rankings->forGroups($board->term, $openIds);
        $this->primeLinks($links, $visible, $openRankings);

        return [
            ...$scope,
            'campusCounts' => $campusCounts,
            'multiCampus' => $scope['campusOptions']->count() > 1,
            'assignableCampuses' => $writable,
            'limitedTo' => $limitedTo,
            'campusReadOnly' => $limitedTo === null ? null : "Solo consulta: asignas los grupos de {$limitedTo['own']}.",
            'board' => $board,
            'visible' => $visible,
            'sections' => $this->view === 'materia' ? $this->sections($board, $visible) : [],
            'selected' => $selected,
            'rankings' => $openRankings,
            'canAssign' => $canAssign,
            'canStart' => $load?->status === LoadStatus::Proposed && Gate::allows('startStaffing', $load),
            'stateMessage' => $stateMessage,
            'readOnlyReason' => $canAssign ? null : ($stateMessage ?? 'Solo consulta: asignan el jefe del departamento y el jefe de proyecto docente.'),
            'counts' => ['todos' => $board->total(), 'sin' => $board->total() - $board->assignedCount(), 'con' => $board->assignedCount()],
            'hiddenByState' => $visible === [] && $this->state !== 'todos' ? count($this->filtered($board->groups, byState: false)) : 0,
            'subjects' => $this->subjectOptions($board),
            'careers' => $this->careerOptions($board),
            'semesters' => $this->semesterOptions($board),
            'polling' => collect($visible)->contains(fn (BoardGroup $row): bool => $row->rankingState === RankingState::Pending),
            'nextWithoutTeacher' => self::nextWithoutTeacher($visible),
        ];
    }

    /**
     * LV-02: resuelve de una vez a qué materias y docentes puede ir quien mira (los grupos a la vista, los candidatos de
     * sus tres primeros lugares, los de los rankings abiertos y los de su historial), para que cada enlace no pregunte
     * uno por uno.
     *
     * @param  list<BoardGroup>  $visible
     * @param  array<string, GroupRanking>  $openRankings
     */
    private function primeLinks(EntityLinkUrls $links, array $visible, array $openRankings): void
    {
        $teachers = [];

        foreach ($visible as $row) {
            $teachers[] = $row->group->teacher_id;

            foreach ($row->candidates as $candidate) {
                $teachers[] = $candidate->teacherId;
            }
        }

        foreach ($openRankings as $ranking) {
            foreach ($ranking->rows as $candidate) {
                $teachers[] = $candidate->teacherId;
            }

            foreach ($ranking->history as $entry) {
                $teachers[] = $entry['assignment']->teacher_id;
            }
        }

        $links->prime(EntityType::Subject, array_map(fn (BoardGroup $row): string => $row->group->subject_id, $visible));
        $links->prime(EntityType::Teacher, $teachers);
    }

    /**
     * Resuelve con la credencial el periodo, la modalidad (la elegida, o la del grupo de `?grupo=`, o la de omisión,
     * MS30; queda fija en `?modalidad=`), el campus del filtro (uno que no es de la modalidad es «Todos») y el
     * departamento, y deja en propiedades bloqueadas con qué pinta y escribe la página (o por qué no hay tablero). Un
     * departamento pedido por la URL que el usuario no ve es 403; sin ninguna modalidad donde trabaje, 403.
     */
    private function resolve(Actor $context, AssignmentBoardQuery $query): void
    {
        $this->termId = $this->modalityId = $this->campusId = $this->departmentId = null;
        $this->departments = [];

        $term = $context->loadTerm();
        $this->followRequestedGroup($query, $term?->getKey());
        $modality = $this->requiredModality();
        $this->modalidad = $modality->code;
        $campus = $this->campusFilter();
        $this->campus = $campus?->code;

        if ($term === null) {
            $this->message = 'No hay un periodo activo: elige uno en tu credencial.';

            return;
        }

        $this->modalityId = $modality->getKey();
        $departments = $query->departmentsFor($context, $modality->getKey());
        $department = $this->department === ''
            ? $this->departmentOfRequestedGroup($departments, $query, (string) $term->getKey(), $modality->getKey()) ?? $departments->first()
            : $departments->first(fn (Department $department): bool => $department->code === $this->department);

        abort_if($this->department !== '' && $department === null, 403);

        $this->departments = $departments->map(fn (Department $department): array => ['code' => $department->code, 'name' => "{$department->code} · {$department->name}"])->all();

        if ($department === null) {
            $this->message = "No tienes un departamento con asignación docente en {$modality->name}.";

            return;
        }

        $this->department = $department->code;
        $this->termId = $term->getKey();
        $this->modalityId = $modality->getKey();
        $this->campusId = $campus?->getKey();
        $this->departmentId = $department->getKey();
        $this->message = null;
    }

    /**
     * Con `?grupo=` y sin `?modalidad=` (un aviso o un enlace viejo), la modalidad del grupo si es una de las que el
     * usuario trabaja; si no, la página toma la de omisión.
     */
    private function followRequestedGroup(AssignmentBoardQuery $query, ?string $termId): void
    {
        if ($this->groupId === '' || $termId === null || ! blank($this->modalidad)) {
            return;
        }

        $modalityId = $query->modalityIdOfGroup($termId, $this->groupId);
        $this->modalidad = $this->modalityOptions()->first(fn (Modality $option): bool => $option->getKey() === $modalityId)?->code;
    }

    /**
     * Con `?grupo=` y sin `?depto=` (un enlace del tablero de choques o de otra pantalla), el departamento del grupo,
     * si es uno de los que el usuario ve; si no, null y la página toma el primero.
     *
     * @param  Collection<int, Department>  $departments
     */
    private function departmentOfRequestedGroup(Collection $departments, AssignmentBoardQuery $query, string $termId, string $modalityId): ?Department
    {
        if ($this->groupId === '') {
            return null;
        }

        $departmentId = $query->departmentIdOfGroup($termId, $modalityId, $this->groupId);

        return $departmentId === null ? null : $departments->first(fn (Department $department): bool => $department->getKey() === $departmentId);
    }

    /**
     * `?grupo=` al entrar: en la vista por materia abre su ranking y lleva la página a él; en los dos paneles lo elige
     * y, en pantallas angostas, lo abre como hoja. Si el filtro de campus lo esconde, el filtro pasa a «Todos». Un grupo
     * que no es del tablero se ignora.
     */
    private function openRequestedGroup(AssignmentBoardQuery $query): void
    {
        if ($this->groupId === '') {
            return;
        }

        $group = $this->departmentId === null ? null : $query->findGroup((string) $this->termId, (string) $this->modalityId, $this->departmentId, $this->groupId);

        if ($group === null) {
            $this->groupId = '';

            return;
        }

        if ($this->campusId !== null && $group->campus_id !== $this->campusId) {
            $this->campus = $this->campusId = null;
        }

        if ($this->view === 'materia') {
            $this->expanded = [$group->id];
            $this->scrollTo = $group->id;
        } else {
            $this->sheet = true;
        }
    }

    /**
     * Sin `?estado=`, la vista por materia abre en «Sin docente» mientras la carga se asigna (asignación o ajustes) y
     * algún grupo no tiene docente; así la tarea queda arriba y los grupos con docente no la tapan. Con `?grupo=` no,
     * para que el grupo pedido se vea aunque tenga docente.
     */
    private function openOnGroupsWithoutTeacher(AssignmentBoardQuery $query): void
    {
        if (request()->query->has('estado') || $this->view !== 'materia' || $this->groupId !== '' || $this->departmentId === null) {
            return;
        }

        $load = $query->load((string) $this->termId, (string) $this->modalityId, $this->departmentId);

        if (($load?->status->acceptsTeacherAssignment() ?? false) && $query->hasGroupWithoutTeacher((string) $this->termId, (string) $this->modalityId, $this->departmentId, $this->campusId)) {
            $this->state = 'sin';
        }
    }

    /**
     * Si la carga está en propuesta y el usuario puede pasarla a asignación, lo que hoy la vetaría (choques duros,
     * grupos sin horario), para deshabilitar el botón con su motivo; si no, nada.
     */
    private function checkBlockers(AssignmentBoardQuery $query, StaffingBlockersQuery $blockers): void
    {
        $this->blockers = [];
        $load = $this->departmentId === null ? null : $query->load((string) $this->termId, (string) $this->modalityId, $this->departmentId);

        if ($load?->status !== LoadStatus::Proposed || ! Gate::allows('startStaffing', $load)) {
            return;
        }

        $this->blockers = array_filter($blockers->of($load));
    }

    /**
     * El tablero con el que entró la página, con la policy de ver el ranking: una petición puede llegar de una página
     * que abrió otro usuario.
     */
    private function board(AssignmentBoardQuery $query): AssignmentBoard
    {
        abort_if($this->departmentId === null, 403);
        $this->authorize('viewAny', [StaffingRanking::class, $this->scopeGroup()]);

        return $query->board((string) $this->termId, (string) $this->modalityId, $this->departmentId, $this->campusId);
    }

    /**
     * Un grupo del tablero por un id del cliente, con la policy de ver el ranking; 404 si no es del tablero.
     */
    private function groupOrFail(string $groupId, AssignmentBoardQuery $query): Group
    {
        abort_if($this->departmentId === null, 403);
        $this->authorize('viewAny', [StaffingRanking::class, $this->scopeGroup()]);

        return $query->groupOrFail((string) $this->termId, (string) $this->modalityId, $this->departmentId, $groupId, $this->campusId);
    }

    /**
     * Un grupo del tablero con la policy de asignarle docente.
     */
    private function assignableGroup(string $groupId, AssignmentBoardQuery $query): Group
    {
        $group = $this->groupOrFail($groupId, $query);
        $this->authorize('create', [GroupTeacherAssignment::class, $group]);

        return $group;
    }

    /**
     * Los campus de la modalidad donde el usuario asigna en el departamento (GroupTeacherAssignmentPolicy con un grupo
     * de cada campus, MS6), por id: todos para el jefe, el suyo para un jefe de proyecto docente con campus. En una
     * modalidad sin salones, el grupo va sin campus (MS4) y la llave es ''.
     *
     * @param  Collection<int, Campus>  $campuses
     * @return list<string>
     */
    private function assignableCampuses(Collection $campuses): array
    {
        $ids = $campuses->isEmpty() ? [null] : $campuses->modelKeys();

        return array_values(array_map(fn (?string $id): string => (string) $id, array_filter($ids, fn (?string $id): bool => Gate::allows('create', [GroupTeacherAssignment::class, new Group([
            'modality_id' => $this->modalityId,
            'campus_id' => $id,
            'department_id' => $this->departmentId,
        ])]))));
    }

    /**
     * Quien asigna en unos campus y no en otros que tienen grupos de la carga (un jefe de proyecto docente con campus):
     * los suyos y los demás, por clave («C2», «C1»), para decirlo en la página y en cada grupo; null si asigna en todos.
     *
     * @param  Collection<int, Campus>  $campuses
     * @param  list<string>  $writable
     * @param  array<string, int>  $counts
     * @return array{own: string, others: string}|null
     */
    private function limitedTo(Collection $campuses, array $writable, array $counts): ?array
    {
        $own = $campuses->filter(fn (Campus $campus): bool => in_array($campus->getKey(), $writable, true));
        $others = $campuses->reject(fn (Campus $campus): bool => in_array($campus->getKey(), $writable, true) || ($counts[$campus->code] ?? 0) === 0);

        return $own->isEmpty() || $others->isEmpty() ? null : ['own' => $own->pluck('code')->join(', ', ' y '), 'others' => $others->pluck('code')->join(', ', ' y ')];
    }

    /**
     * El alcance de la página como un grupo sin guardar (su modalidad, el campus del filtro y su departamento), para ver el
     * ranking (StaffingRankingPolicy, que no pide el campus); asignar se pregunta con cada grupo.
     */
    private function scopeGroup(): Group
    {
        return new Group([
            'modality_id' => $this->modalityId,
            'campus_id' => $this->campusId,
            'department_id' => $this->departmentId,
        ]);
    }

    private function run(Group $group, Teacher $teacher, ?string $reason, AssignTeacher $action, string $from): void
    {
        try {
            [$assignment, $notice] = $action->handleWithNotice($group, $teacher, auth()->user(), $reason);
        } catch (ValidationException $e) {
            $message = (string) collect($e->errors())->flatten()->first();

            if ($this->pending !== null) {
                foreach ($e->errors() as $field => $messages) {
                    $this->addError($field === 'reason' ? 'reason' : 'assignment', (string) $messages[0]);
                }
            } else {
                $this->failure = ['group' => $group->id, 'teacher' => $teacher->id, 'from' => $from, 'message' => $message];
            }

            $this->error('No se asignó', e($message));

            return;
        }

        $group->loadMissing('subject');
        $place = $assignment->ranking_position_at_assignment === null
            ? 'Fuera del ranking'
            : "Lugar {$assignment->ranking_position_at_assignment} de {$assignment->ranking_size_at_assignment}";

        $this->pending = $this->failure = null;
        $this->reason = '';
        $this->expanded = array_values(array_diff($this->expanded, [$group->id]));
        // HC-08 es aviso desde la tarea 1.50: se asigna, y el aviso que dio AssignTeacher dice que falta el oficio.
        $notice === null
            ? $this->success(e("Asignaste a {$teacher->name}"), e("{$group->code} · {$group->subject->name}. {$place}."))
            : $this->warning(e("Asignaste a {$teacher->name}"), e("{$group->code} · {$group->subject->name}. {$place}. {$notice}"));
    }

    /**
     * Los grupos que cumplen los filtros: estado (si `$byState`), materia, carrera, semestre y la búsqueda (clave,
     * materia, carrera o docente, sin importar acentos ni mayúsculas). Sin el estado, cuántos esconde el filtro de
     * docente cuando deja la lista vacía (F-09).
     *
     * @param  list<BoardGroup>  $groups
     * @return list<BoardGroup>
     */
    private function filtered(array $groups, bool $byState = true): array
    {
        $needle = self::fold(trim($this->search));
        $state = $byState ? $this->state : 'todos';

        return array_values(array_filter($groups, function (BoardGroup $row) use ($needle, $state): bool {
            $group = $row->group;

            return match (true) {
                $state === 'sin' && $row->hasTeacher(), $state === 'con' && ! $row->hasTeacher() => false,
                $this->subjectFilter !== '' && $group->subject?->code !== $this->subjectFilter => false,
                $this->careerFilter !== '' && $group->ownerCareer?->code !== $this->careerFilter => false,
                $this->semesterFilter !== '' && (string) $group->semester !== $this->semesterFilter => false,
                $needle !== '' => str_contains(self::fold(implode(' ', [$group->code, $group->subject?->code, $group->subject?->name, $group->ownerCareer?->code, $group->teacher?->name])), $needle),
                default => true,
            };
        }));
    }

    /**
     * El grupo abierto en los dos paneles: el elegido si está a la vista; si no, el primero sin docente o el primero.
     *
     * @param  list<BoardGroup>  $visible
     */
    private function selected(array $visible): ?BoardGroup
    {
        foreach ($visible as $row) {
            if ($row->group->id === $this->groupId) {
                return $row;
            }
        }

        foreach ($visible as $row) {
            if (! $row->hasTeacher()) {
                return $row;
            }
        }

        return $visible[0] ?? null;
    }

    /**
     * Las materias de la vista por materia, en el orden del tablero, con sus grupos a la vista y su avance (de todos
     * sus grupos, no solo los filtrados).
     *
     * @param  list<BoardGroup>  $visible
     * @return list<array{subject: mixed, semester: int, total: int, assigned: int, dots: list<bool>, rows: list<BoardGroup>}>
     */
    private function sections(AssignmentBoard $board, array $visible): array
    {
        $all = collect($board->groups)->groupBy(fn (BoardGroup $row): string => $row->group->subject_id);
        $sections = [];

        foreach ($visible as $row) {
            $subjectId = $row->group->subject_id;

            if (! isset($sections[$subjectId])) {
                $groups = $all->get($subjectId);
                $sections[$subjectId] = [
                    'subject' => $row->group->subject,
                    'semester' => (int) $groups->min(fn (BoardGroup $other): int => $other->group->semester),
                    'total' => $groups->count(),
                    'assigned' => $groups->filter(fn (BoardGroup $other): bool => $other->hasTeacher())->count(),
                    'dots' => $groups->map(fn (BoardGroup $other): bool => $other->hasTeacher())->values()->all(),
                    'rows' => [],
                ];
            }

            $sections[$subjectId]['rows'][] = $row;
        }

        return array_values($sections);
    }

    /**
     * Lo que dice la página sobre el estado de la carga cuando no se asigna; null en asignación o ajustes.
     */
    private function stateMessage(AssignmentBoard $board): ?string
    {
        $load = $board->load;

        return match (true) {
            $load === null => "{$board->department->code} no tiene carga en {$board->modality->name} para este periodo.",
            $load->status === LoadStatus::Proposed => 'La carga está en Propuesta. Los docentes se asignan cuando pasa a Asignación.',
            $load->status === LoadStatus::Draft => 'La carga está en Borrador: los docentes se asignan cuando pasa a Asignación.',
            $load->status->acceptsTeacherAssignment() => null,
            default => "La carga está en {$load->status->label()}: ya no se asignan docentes.",
        };
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function subjectOptions(AssignmentBoard $board): array
    {
        return collect($board->groups)
            ->map(fn (BoardGroup $row): array => ['id' => (string) $row->group->subject?->code, 'name' => (string) $row->group->subject?->name])
            ->unique('id')
            ->sortBy(fn (array $option): string => self::fold($option['name']))
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function careerOptions(AssignmentBoard $board): array
    {
        return collect($board->groups)
            ->map(fn (BoardGroup $row): string => (string) $row->group->ownerCareer?->code)
            ->unique()
            ->sort()
            ->map(fn (string $code): array => ['id' => $code, 'name' => $code])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function semesterOptions(AssignmentBoard $board): array
    {
        return collect($board->groups)
            ->map(fn (BoardGroup $row): int => $row->group->semester)
            ->unique()
            ->sort()
            ->map(fn (int $semester): array => ['id' => (string) $semester, 'name' => "Semestre {$semester}"])
            ->values()
            ->all();
    }

    /**
     * Para cada grupo a la vista, el siguiente sin docente en el orden de la lista (después del último, el primero);
     * un grupo sin otro después no aparece. Lo usa «Siguiente sin docente».
     *
     * @param  list<BoardGroup>  $visible
     * @return array<string, string> id del grupo => id del siguiente sin docente
     */
    private static function nextWithoutTeacher(array $visible): array
    {
        $count = count($visible);
        $next = [];
        $following = null;

        for ($index = 2 * $count - 1; $index >= 0; $index--) {
            $row = $visible[$index % $count];

            if ($index < $count && $following !== null && $following !== $row->group->id) {
                $next[$row->group->id] = $following;
            }

            if (! $row->hasTeacher()) {
                $following = $row->group->id;
            }
        }

        return $next;
    }

    /**
     * Un motivo sin el id de regla entre paréntesis («… antes de asignar docentes (HC-15).»): en pantalla va en palabras.
     */
    private static function withoutRuleIds(string $reason): string
    {
        return (string) preg_replace('/\s*\((?:HC|SC)-\d+\)/u', '', $reason);
    }

    private static function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
};

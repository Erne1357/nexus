<?php

use App\Modules\Academic\Actions\SetSubjectRequiredSpace;
use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Livewire\Concerns\WithModalityScope;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Scheduling\Actions\SetGroupCapacity;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\Validation\MarkGroupsReviewed;
use App\Modules\Staffing\Actions\Validation\ResolveLoadObservation;
use App\Modules\Staffing\Actions\Validation\UnmarkGroupReviewed;
use App\Modules\Staffing\Actions\Validation\ValidateDepartmentLoad;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Queries\ClosingStripQuery;
use App\Modules\Staffing\Queries\CurrentLoad;
use App\Modules\Staffing\Queries\CurrentLoadGroup;
use App\Modules\Staffing\Queries\CurrentLoadQuery;
use App\Modules\Staffing\Queries\CurrentLoadSubject;
use App\Modules\Staffing\Queries\DepartmentLoadReview;
use App\Modules\Staffing\Queries\DepartmentLoadReviewQuery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Validar la carga del departamento (tarea 1.94, VC-02 y VC-03; maqueta 2-depto-b «Tabla de revisión»): el jefe y el
 * JPD revisan grupo por grupo la carga actual de su departamento (marcan «revisado» uno, varios o con el teclado),
 * corrigen en el cajón del grupo (lo que corrigen queda revisado, VC-S3), atienden las observaciones de las
 * coordinaciones y validan, con confirmación si quedan grupos sin revisar. Lee con DepartmentLoadReviewQuery y escribe
 * con las Actions de Staffing/Validation, que no autorizan: cada método vuelve a revisar el departamento con
 * DepartmentLoadReviewQuery::departmentsFor (StaffingPermission::LoadValidationDepartment con el departamento, en todos
 * sus campus, VC-S1). Cambiar el espacio de la materia y el cupo copia la autorización de «Carga actual». No se oculta
 * con la carga académica (VC-01) y validar no bloquea nada (VC-04).
 */
new #[Title('Validar la carga')] class extends Component
{
    use Toast;
    use WithModalityScope;

    /** Los grupos que se marcan de una vez, como la lista de pendientes de la revisión de catálogos. */
    private const int MAX_SELECTED = 500;

    /** Clave del departamento; '' es el primero que puede validar. */
    #[Url]
    public string $depto = '';

    /** 'por-revisar', 'revisados', 'con-observacion' o 'todos'; '' elige según haya pendientes. */
    #[Url]
    public string $revision = '';

    /** Filtro rápido de «Carga actual»: 'todos', 'sin_docente', 'sin_salon', 'choque' o 'sin_espacio'. */
    #[Url]
    public string $estado = 'todos';

    /** Clave de la carrera dueña; '' todas. */
    #[Url]
    public string $carrera = '';

    #[Url]
    public string $q = '';

    /**
     * El cupo escrito en cada grupo (id → texto).
     *
     * @var array<string, string>
     */
    public array $capacities = [];

    public bool $showValidate = false;

    public bool $showResolve = false;

    public string $resolutionNote = '';

    #[Locked]
    public ?string $resolvingId = null;

    #[Locked]
    public ?string $termId = null;

    #[Locked]
    public ?string $modalityId = null;

    #[Locked]
    public ?string $departmentId = null;

    /**
     * @var list<array{code: string, name: string}>
     */
    #[Locked]
    public array $departments = [];

    #[Locked]
    public ?string $message = null;

    public function mount(Actor $context): void
    {
        abort_unless($context->allowsAny(StaffingPermission::LoadValidationDepartment), 403);

        $this->resolveScope($context, app(DepartmentLoadReviewQuery::class));
        $this->updatedEstado();
        $this->updatedRevision();

        if ($this->revision === '' && $this->departmentId !== null) {
            $board = $this->board(app(DepartmentLoadReviewQuery::class));
            $this->revision = $board->reviewed() < $board->total() ? 'por-revisar' : 'todos';
        }
    }

    public function updatedModalidad(Actor $context, DepartmentLoadReviewQuery $query): void
    {
        if (! $query->departmentsFor($context, $this->requiredModality()->getKey())->contains('code', $this->depto)) {
            $this->depto = '';
        }

        $this->updatedDepto($context, $query);
    }

    public function updatedDepto(Actor $context, DepartmentLoadReviewQuery $query): void
    {
        $this->reset('carrera', 'q', 'capacities', 'showValidate', 'showResolve', 'resolvingId', 'resolutionNote');
        $this->estado = 'todos';
        $this->resolveScope($context, $query);
    }

    public function updatedEstado(): void
    {
        $this->estado = in_array($this->estado, CurrentLoad::STATES, true) ? $this->estado : 'todos';
    }

    public function updatedRevision(): void
    {
        $this->revision = in_array($this->revision, DepartmentLoadReview::SEGMENTS, true) ? $this->revision : '';
    }

    /** Un filtro rápido: tocarlo otra vez lo quita. */
    public function toggleEstado(string $state): void
    {
        $this->estado = $this->estado === $state ? 'todos' : $state;
        $this->updatedEstado();
    }

    /**
     * Un enlace de «Lo que falta» del panel: deja a la vista justo esos grupos (todo el departamento, sin otros filtros).
     * `pending` es «Por revisar»; los demás son los valores de `estado`. Tocarlo otra vez quita el filtro.
     */
    public function showMissing(string $key): void
    {
        $this->q = '';
        $this->carrera = '';

        if ($key === 'por-revisar') {
            $this->estado = 'todos';
            $this->revision = 'por-revisar';

            return;
        }

        $this->revision = 'todos';
        $this->toggleEstado($key);
    }

    /**
     * VC-03: «Marcar revisados los N» de una materia. Se vuelve a armar lo que la pantalla muestra: solo vale si todo lo
     * visible es de una sola materia, y marca los grupos por revisar de esa lista (del departamento y no cancelados).
     */
    public function markSubject(DepartmentLoadReviewQuery $query, MarkGroupsReviewed $mark): void
    {
        $board = $this->board($query);
        $segment = $this->revision === '' ? 'todos' : $this->revision;
        $ids = $board->subjectBatchIds($segment, $this->estado, $this->carrera, $this->q);

        if ($ids === []) {
            return;
        }

        $count = $mark->handle(Auth::user(), (string) $this->termId, (string) $this->modalityId, (string) $this->departmentId, $ids);

        if ($count > 0) {
            $this->success($count === 1 ? 'Grupo marcado como revisado' : "{$count} grupos marcados como revisados");
        }
    }

    /** «Ver grupos» de una observación: busca la materia y muestra todos sus grupos, revisados o no. */
    public function showSubject(string $code): void
    {
        $this->q = $code;
        $this->revision = 'todos';
        $this->estado = 'todos';
        $this->carrera = '';
    }

    /** VC-03: marca o quita la marca de un grupo de este departamento. */
    public function setReviewed(string $id, bool $reviewed, DepartmentLoadReviewQuery $query, MarkGroupsReviewed $mark, UnmarkGroupReviewed $unmark): void
    {
        $this->authorizedScope($query);
        $group = $this->groupOrFail($id);

        if ($reviewed) {
            $mark->handle(Auth::user(), (string) $this->termId, (string) $this->modalityId, (string) $this->departmentId, [$group->getKey()]);

            return;
        }

        $unmark->handle(Auth::user(), $group);
    }

    /**
     * VC-03: marca varios grupos (la selección de la tabla). La Action solo cuenta los del departamento.
     *
     * @param  list<string>  $ids
     */
    public function markSelected(array $ids, DepartmentLoadReviewQuery $query, MarkGroupsReviewed $mark): void
    {
        $this->authorizedScope($query);
        $ids = array_slice(array_values(array_filter($ids, 'is_string')), 0, self::MAX_SELECTED);
        $count = $mark->handle(Auth::user(), (string) $this->termId, (string) $this->modalityId, (string) $this->departmentId, $ids);

        if ($count > 0) {
            $this->success($count === 1 ? 'Grupo marcado como revisado' : "{$count} grupos marcados como revisados");
        }
    }

    /** VC-S3: el cajón del grupo guardó algo (horario, salón, cupo, espacio o docente): corregirlo lo deja revisado. */
    #[On('current-load-changed')]
    public function corrected(?string $groupId = null): void
    {
        if ($groupId === null || $this->departmentId === null) {
            return;
        }

        $this->authorizedScope(app(DepartmentLoadReviewQuery::class));
        app(MarkGroupsReviewed::class)->handle(Auth::user(), (string) $this->termId, (string) $this->modalityId, $this->departmentId, [$groupId]);
    }

    /** Cambia el tipo de espacio de una materia (SEL-17), con la autorización de «Carga actual». */
    public function setSpace(string $subjectId, string $space, CurrentLoadQuery $query, SetSubjectRequiredSpace $action, DepartmentLoadReviewQuery $scope): void
    {
        $this->authorizedScope($scope);
        $subject = $query->subjectOrFail((string) $this->termId, (string) $this->modalityId, $this->departmentId, $subjectId);
        $this->authorize('setSpace', $subject);

        $choice = RequiredSpace::tryFrom($space);
        abort_if($choice === null, 422);

        $subject = $action->handle($subject, $choice, Auth::user());

        $this->success('Tipo de espacio guardado', e("{$subject->code} · {$choice->label()}. Aplica a todos sus grupos."));
    }

    /** Guarda el cupo de un grupo (HC-05, HC-07; GroupPolicy::setCapacity, VC-05), con la autorización de «Carga actual». */
    public function saveCapacity(string $groupId, CurrentLoadQuery $query, SetGroupCapacity $action, DepartmentLoadReviewQuery $scope): void
    {
        $this->authorizedScope($scope);
        $group = $query->groupOrFail((string) $this->termId, (string) $this->modalityId, $this->departmentId, $groupId, null);
        $this->authorize('setCapacity', $group);

        $this->resetErrorBag("capacities.{$group->id}");
        $value = trim((string) ($this->capacities[$group->id] ?? ''));

        if (! ctype_digit($value)) {
            $this->addError("capacities.{$group->id}", 'Escribe un número entero de lugares.');

            return;
        }

        try {
            $group = $action->handle($group, (int) $value, Auth::user());
        } catch (ValidationException $e) {
            $this->addError("capacities.{$group->id}", (string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->capacities[$group->id] = (string) $group->capacity;
        $this->success('Cupo guardado', e("Grupo {$group->code}: {$group->capacity} lugares."));
    }

    /** VC-02: abre «Marcar atendida» de una observación pendiente de este departamento. */
    public function openResolve(string $observationId, DepartmentLoadReviewQuery $query): void
    {
        $this->authorizedScope($query);
        $observation = $this->observationOrFail($observationId);

        if (! $observation->isPending()) {
            $this->error('La observación ya no está pendiente.');

            return;
        }

        $this->resolvingId = $observation->getKey();
        $this->resolutionNote = '';
        $this->resetErrorBag();
        $this->showResolve = true;
    }

    public function resolve(DepartmentLoadReviewQuery $query, ResolveLoadObservation $action): void
    {
        $this->authorizedScope($query);
        abort_if($this->resolvingId === null, 404);
        $observation = $this->observationOrFail($this->resolvingId);

        try {
            $action->handle($observation, Auth::user(), $this->resolutionNote);
        } catch (ValidationException $e) {
            $this->addError('resolutionNote', (string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->showResolve = false;
        $this->resolvingId = null;
        $this->resolutionNote = '';
        $this->success('Observación atendida', 'La coordinación recibe el aviso en su campana.');
    }

    /** VC-03: con grupos sin revisar pide confirmar; si no, valida de una vez. */
    public function confirmValidate(DepartmentLoadReviewQuery $query): void
    {
        $board = $this->board($query);

        if ($board->reviewed() < $board->total()) {
            $this->showValidate = true;

            return;
        }

        $this->validateLoad($query, app(ValidateDepartmentLoad::class));
    }

    public function validateLoad(DepartmentLoadReviewQuery $query, ValidateDepartmentLoad $action): void
    {
        $this->authorizedScope($query);
        $action->handle(Auth::user(), (string) $this->termId, (string) $this->modalityId, KeyLookup::findOrFail(Department::query(), $this->departmentId));

        $this->showValidate = false;
        $this->success('Carga validada', 'Si después cambia, puedes volver a validar.');
    }

    public function with(DepartmentLoadReviewQuery $query, EntityLinkUrls $links): array
    {
        $scope = ['modalityOptions' => $this->modalityOptions(), 'shownModality' => $this->requiredModality()];

        if ($this->departmentId === null) {
            return ['board' => null, ...$scope];
        }

        // Una petición puede llegar de una página que ya perdió el alcance: se vuelve a autorizar.
        $board = $this->board($query);
        $segment = $this->revision === '' ? 'todos' : $this->revision;
        $rows = $board->rows($segment, $this->estado, $this->carrera, $this->q);
        $this->primeLinks($links, $rows);
        $counts = $board->segmentCounts();
        $segments = [];

        foreach (['por-revisar' => 'Por revisar', 'revisados' => 'Revisados', 'con-observacion' => 'Con observación', 'todos' => 'Todos'] as $id => $label) {
            $segments[] = ['id' => $id, 'label' => $label, 'count' => $counts[$id]];
        }

        // La tabla va por semestre (encabezados de la maqueta); dentro de cada uno, el orden de la carga.
        $indexed = array_map(null, array_keys($rows), $rows);
        usort($indexed, fn (array $a, array $b): int => [$a[1]['row']->group->semester ?? 99, $a[0]] <=> [$b[1]['row']->group->semester ?? 99, $b[0]]);
        $rows = array_column($indexed, 1);

        $careerCodes = $board->load->careers();
        $careerLines = [];

        foreach ($careerCodes as $code => $name) {
            $careerLines[$code] = $board->careerValidations[$code] ?? null;
        }

        return [
            ...$scope,
            'board' => $board,
            'rows' => $rows,
            'segments' => $segments,
            'pendingIds' => array_slice($board->pendingIds($segment, $this->estado, $this->carrera, $this->q), 0, 500),
            'careerLines' => $careerLines,
            'careerGroups' => $board->careerGroups(),
            'missing' => $board->missingCounts(),
            'subjectBatch' => count($board->subjectBatchIds($segment, $this->estado, $this->carrera, $this->q)),
            'pendingGroups' => $board->total() - $board->reviewed(),
            'pendingObservations' => array_values(array_filter($board->observations, fn (LoadObservation $observation): bool => $observation->isPending())),
            'resolvedObservations' => array_values(array_filter($board->observations, fn (LoadObservation $observation): bool => ! $observation->isPending())),
            'activeSegment' => $segment,
            'multiCampus' => $board->load->campusCount() > 1,
            'estateLabels' => ['sin_docente' => 'Sin docente', 'sin_salon' => 'Sin salón', 'choque' => 'Con choque', 'sin_espacio' => 'Espacio sin marcar'],
            'semesterCounts' => collect($rows)->countBy(fn (array $line): string => (string) ($line['row']->group->semester ?? 'none'))->all(),
            'reviewByTeacher' => $this->reviewByTeacherLink($board),
        ];
    }

    /** El enlace «Revisar por docente» de la franja de cierre (VC-07), solo si esa persona puede usarlo; null si no. */
    private function reviewByTeacherLink(DepartmentLoadReview $board): ?string
    {
        $load = $board->load->load;

        if ($load === null) {
            return null;
        }

        $strip = app(ClosingStripQuery::class)->of(app(Actor::class), $load);
        $link = collect($strip['links'] ?? [])->firstWhere('label', 'Revisar por docente');

        return $link === null ? null : route($link['route'], $link['query'] ?? []);
    }

    /**
     * Prepara de una vez los enlaces de lo que se ve (LV-02): sin esto cada docente, salón y materia se resolvería solo.
     *
     * @param  list<array{subject: CurrentLoadSubject, row: CurrentLoadGroup}>  $rows
     */
    private function primeLinks(EntityLinkUrls $links, array $rows): void
    {
        $links->prime(EntityType::Subject, array_map(fn (array $line): string => $line['subject']->subject->getKey(), $rows));
        $links->prime(EntityType::Teacher, array_map(fn (array $line): ?string => $line['row']->group->teacher_id, $rows));
        $links->prime(EntityType::Room, array_merge(...array_map(fn (array $line): array => array_column($line['row']->chips, 'roomId'), $rows)));
    }

    /**
     * El alcance de la página, vuelto a revisar sin armar la carga: el departamento debe seguir entre los que el
     * usuario valida (DepartmentLoadReviewQuery::departmentsFor), o 403.
     */
    private function authorizedScope(DepartmentLoadReviewQuery $query): void
    {
        abort_if($this->termId === null || $this->modalityId === null || $this->departmentId === null, 403);
        abort_unless($query->departmentsFor(app(Actor::class), $this->modalityId)->contains(fn (Department $department): bool => $department->getKey() === $this->departmentId), 403);
    }

    /** La revisión del departamento de la página (alcance revisado con authorizedScope). */
    private function board(DepartmentLoadReviewQuery $query): DepartmentLoadReview
    {
        $this->authorizedScope($query);

        return $query->board((string) $this->termId, (string) $this->modalityId, (string) $this->departmentId);
    }

    /** Un grupo no cancelado de este periodo, modalidad y departamento, o 404. */
    private function groupOrFail(string $id): Group
    {
        /** @var Group $group */
        $group = KeyLookup::findOrFail(
            Group::query()->active()
                ->where('groups.term_id', $this->termId)
                ->where('groups.modality_id', $this->modalityId)
                ->taughtBy($this->departmentId),
            $id,
        );

        return $group;
    }

    /** Una observación de este periodo, modalidad y departamento que el usuario puede atender, o 404 / 403. */
    private function observationOrFail(string $id): LoadObservation
    {
        /** @var LoadObservation $observation */
        $observation = KeyLookup::findOrFail(
            LoadObservation::query()->visible()
                ->where('term_id', $this->termId)
                ->where('modality_id', $this->modalityId)
                ->where('department_id', $this->departmentId),
            $id,
        );
        $this->authorize('resolve', $observation);

        return $observation;
    }

    private function resolveScope(Actor $context, DepartmentLoadReviewQuery $query): void
    {
        $this->termId = $this->modalityId = $this->departmentId = null;
        $this->departments = [];

        $term = $context->loadTerm();
        $modality = $this->requiredModality();
        $this->modalidad = $modality->code;

        if ($term === null) {
            $this->message = 'No hay un periodo activo: elige uno en tu credencial.';

            return;
        }

        $departments = $query->departmentsFor($context, $modality->getKey());
        $department = $this->depto === ''
            ? $departments->first()
            : $departments->first(fn (Department $department): bool => $department->code === $this->depto);

        abort_if($this->depto !== '' && $department === null, 403);

        $this->departments = $departments->map(fn (Department $department): array => ['code' => $department->code, 'name' => "{$department->code} · {$department->name}"])->all();

        if ($department === null) {
            $this->message = "No tienes un departamento con carga en {$modality->name}.";

            return;
        }

        $this->depto = $department->code;
        $this->termId = $term->getKey();
        $this->modalityId = $modality->getKey();
        $this->departmentId = $department->getKey();
        $this->message = null;
    }
};

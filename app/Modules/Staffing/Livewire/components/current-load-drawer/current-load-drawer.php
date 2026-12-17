<?php

use App\Modules\Academic\Actions\SetSubjectRequiredSpace;
use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Scheduling\Actions\Sessions\ReplaceGroupSchedule;
use App\Modules\Scheduling\Actions\SetGroupCapacity;
use App\Modules\Scheduling\Livewire\Concerns\EditsGroupSchedule;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;
use App\Modules\Scheduling\Rules\QuotaRules;
use App\Modules\Staffing\Actions\AssignTeacher;
use App\Modules\Staffing\Actions\UnassignTeacher;
use App\Modules\Staffing\Actions\Validation\MarkGroupsReviewed;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\StaffingRanking;
use App\Modules\Staffing\Queries\AssignmentBoardQuery;
use App\Modules\Staffing\Queries\CurrentLoadQuery;
use App\Modules\Staffing\Queries\DepartmentLoadReviewQuery;
use App\Modules\Staffing\Queries\GroupRankingQuery;
use App\Modules\Staffing\Queries\LoadChangesQuery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * El cajón de un grupo de «Validar la carga» y «Carga actual» (fila 1.226; maqueta
 * `.impeccable/mocks/decision/validar-carga-2026-12/cajon.html`): sin pestañas, todo en una columna y **un solo
 * «Guardar»** abajo. Secciones:
 *
 * - «Horario»: el horario por patrón y el salón para todas las sesiones, el mismo del cajón del editor de horarios
 *   (trait `EditsGroupSchedule` y `<x-scheduling::group-schedule-fields>`, ReplaceGroupSchedule). Edita quien puede
 *   GroupPolicy::editSessions con la carga editable; el salón, quien además puede assignRoom (el JPD sin `room.assign` lo
 *   ve de solo lectura con su motivo).
 * - «Cupo» (SetGroupCapacity, GroupPolicy::setCapacity, HC-05, HC-07) con cuántos caben en su salón y de qué carrera es.
 * - «Espacio de la materia» (SetSubjectRequiredSpace, SubjectPolicy::setSpace, SEL-17): aplica a todos sus grupos.
 * - «Docente»: el actual con «Quitar» (pide motivo) y «Cambiar de docente», plegado, con el ranking del grupo y
 *   «Buscar otro docente» (`staffing::components.teacher-search`); otro que no sea el primer lugar pide el motivo (HC-16).
 *   Asigna quien puede GroupTeacherAssignmentPolicy::create con la carga en Asignación, Ajustes o Re-análisis.
 *
 * Orden de guardado (`save`): lo que pide motivo y el cupo se revisan antes de escribir; luego horario (si cambió; si el
 * validador lo rechaza —HC-01, HC-02— se detiene y nada más se guarda), cupo, espacio, docente y, si la página lo abrió
 * en modo revisión (`reviewing` en `open-load-group`, la de «Validar la carga»), marcar el grupo revisado (VC-03,
 * MarkGroupsReviewed). En «Carga actual» el pie dice solo «Guardar» y no marca. Cada paso va por su Action y cada una
 * autoriza. Al terminar avisa a la página con `current-load-changed` (groupId) y se cierra.
 *
 * El grupo se busca con CurrentLoadQuery::groupOrFail (el departamento, periodo y modalidad de la página; 404 si es de
 * otro) y cada método vuelve a autorizar.
 */
new class extends Component
{
    use EditsGroupSchedule;
    use Toast;

    #[Locked]
    public string $termId = '';

    #[Locked]
    public string $modalityId = '';

    #[Locked]
    public string $departmentId = '';

    public bool $show = false;

    #[Locked]
    public ?string $groupId = null;

    /** La página lo abrió para revisar: «Guardar y marcar revisado». */
    #[Locked]
    public bool $reviewing = false;

    public string $capacity = '';

    /** El tipo de espacio elegido de la materia ('' si no se ha revisado). */
    public string $space = '';

    /** El docente elegido para asignar al guardar ('' ninguno). */
    public string $newTeacher = '';

    /** «Quitar» al docente actual al guardar. */
    public bool $removing = false;

    /** El motivo de asignar fuera del primer lugar (HC-16) o de quitar al docente. */
    public string $reason = '';

    public function mount(string $termId, string $modalityId, string $departmentId): void
    {
        $this->termId = $termId;
        $this->modalityId = $modalityId;
        $this->departmentId = $departmentId;
    }

    #[On('open-load-group')]
    public function open(string $id, CurrentLoadQuery $query, bool $reviewing = false, ?int $day = null): void
    {
        $group = $this->groupOrFail($query, $id);
        $group->loadMissing(['subject' => fn ($relation) => $relation->withTrashed()]);

        $this->groupId = $group->id;
        $this->reviewing = $reviewing;
        $this->capacity = (string) $group->capacity;
        $this->space = (string) $group->subject->required_space?->value;
        $this->focusDay = $day;
        $this->resetTeacher();
        $this->loadSchedule($group);
        $this->show = true;
    }

    public function stepCapacity(int $by): void
    {
        $this->capacity = (string) max(1, (int) $this->capacity + $by);
    }

    public function setSpaceChoice(string $space): void
    {
        abort_if(RequiredSpace::tryFrom($space) === null, 422);
        $this->space = $space;
    }

    /** Un docente del ranking elegido; tocarlo otra vez lo deja como estaba. */
    public function chooseTeacher(string $teacherId): void
    {
        $this->newTeacher = $this->newTeacher === $teacherId ? '' : $teacherId;
        $this->removing = false;
        $this->reason = '';
        $this->resetErrorBag(['reason', 'assignment']);
    }

    /** Un docente elegido en «Buscar otro docente» (HC-21): como cualquiera, con el motivo de HC-16. */
    #[On('teacher-picked')]
    public function pickSearched(string $groupId, string $teacherId, CurrentLoadQuery $query): void
    {
        abort_unless($groupId === $this->groupId, 404);
        $this->assignableGroup($query);

        $this->newTeacher = $teacherId;
        $this->removing = false;
        $this->reason = '';
        $this->resetErrorBag(['reason', 'assignment']);
    }

    /** «Quitar» al docente actual al guardar (pide motivo). */
    public function toggleRemoving(CurrentLoadQuery $query): void
    {
        $group = $this->assignableGroup($query);
        abort_if($group->teacher_id === null, 404);

        $this->removing = ! $this->removing;
        $this->newTeacher = '';
        $this->reason = '';
        $this->resetErrorBag(['reason', 'assignment']);
    }

    public function discard(): void
    {
        $this->rows = $this->saved['rows'];
        $this->roomId = $this->saved['roomId'];
        $this->roomSearch = '';
        $this->resetErrorBag();
    }

    /**
     * El único «Guardar»: horario → cupo → espacio → docente → marcar revisado (si `reviewing`).
     */
    public function save(CurrentLoadQuery $query, ReplaceGroupSchedule $replace, SetGroupCapacity $setCapacity, SetSubjectRequiredSpace $setSpace, AssignTeacher $assign, UnassignTeacher $unassign, AssignmentBoardQuery $board, GroupRankingQuery $rankings, MarkGroupsReviewed $mark, Actor $context): void
    {
        $group = $this->groupOrFail($query, (string) $this->groupId);
        $group->loadMissing(['subject' => fn ($relation) => $relation->withTrashed(), 'teacher' => fn ($relation) => $relation->withTrashed()]);
        $user = $context->user();
        $this->resetErrorBag();

        // Lo que se puede rechazar sin escribir nada va primero.
        $capacity = null;

        if ($this->capacity !== (string) $group->capacity) {
            $this->authorize('setCapacity', $group);

            if (! ctype_digit(trim($this->capacity))) {
                $this->addError('capacity', 'Escribe un número entero de lugares.');

                return;
            }

            $capacity = (int) trim($this->capacity);

            if ($capacity < 1 || $capacity > QuotaRules::MAX_SEATS) {
                $this->addError('capacity', 'La capacidad va de 1 a '.QuotaRules::MAX_SEATS.' lugares.');

                return;
            }
        }

        $space = $this->space !== '' && $this->space !== (string) $group->subject->required_space?->value ? RequiredSpace::tryFrom($this->space) : null;

        if ($this->space !== '' && $this->space !== (string) $group->subject->required_space?->value) {
            abort_if($space === null, 422);
            $this->authorize('setSpace', $group->subject);
        }

        $teacher = null;
        $needsReason = false;

        if ($this->removing) {
            $this->assignableGroup($query);
            abort_if($group->teacher_id === null, 404);
            $needsReason = true;
        } elseif ($this->newTeacher !== '') {
            $this->assignableGroup($query);
            $teacher = $board->teacherOrFail($this->newTeacher);
            [$position] = $rankings->place($group, $teacher->id);
            $needsReason = $position !== 1;
        }

        if ($needsReason && trim($this->reason) === '') {
            $this->addError('reason', $this->removing ? 'Escribe el motivo para quitar al docente.' : 'Escribe por qué no eliges al primer lugar.');

            return;
        }

        if ($this->reviewing) {
            abort_unless(app(DepartmentLoadReviewQuery::class)->departmentsFor($context, $this->modalityId)->contains(fn ($department): bool => $department->getKey() === $this->departmentId), 403);
        }

        $wrote = false;

        // 1. Horario: si el validador lo rechaza (HC-01, HC-02) no se guarda nada más.
        if ($this->rows !== $this->saved['rows'] || ($this->roomId !== '' && $this->roomId !== $this->saved['roomId'])) {
            $result = $this->saveSchedule($group, $replace, $context);

            if ($result === null) {
                return;
            }

            $wrote = true;
        }

        // 2. Cupo.
        if ($capacity !== null) {
            try {
                $setCapacity->handle($group, $capacity, $user);
            } catch (ValidationException $exception) {
                $this->addError('capacity', (string) collect($exception->errors())->flatten()->first());
                $this->dispatchIfWrote($wrote, $group);

                return;
            }

            $wrote = true;
        }

        // 3. Espacio de la materia.
        if ($space !== null) {
            $setSpace->handle($group->subject, $space, $user);
            $wrote = true;
        }

        // 4. Docente.
        try {
            if ($this->removing) {
                $unassign->handle($group, $user, trim($this->reason));
            } elseif ($teacher !== null) {
                $assign->handle($group, $teacher, $user, $needsReason ? trim($this->reason) : null);
            }
        } catch (ValidationException $exception) {
            $message = (string) collect($exception->errors())->flatten()->first();
            $this->addError('assignment', $message);
            $this->error('No se guardó el docente', e($message));
            $this->dispatchIfWrote($wrote, $group);

            return;
        }

        // 5. Revisado.
        if ($this->reviewing) {
            $mark->handle($user, $this->termId, $this->modalityId, $this->departmentId, [$group->id]);
        }

        $this->dispatch('current-load-changed', groupId: $group->id);
        $this->success($this->reviewing ? 'Grupo guardado y revisado' : 'Grupo guardado', e("{$group->subject->code} · {$group->code}"));
        $this->show = false;
    }

    /** Un paso anterior ya escribió: la página debe recargar aunque el cajón se quede abierto con el error. */
    private function dispatchIfWrote(bool $wrote, Group $group): void
    {
        if ($wrote) {
            $this->dispatch('current-load-changed', groupId: $group->id);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(CurrentLoadQuery $query, ScheduleEditorQuery $editor, GroupRankingQuery $rankings, AssignmentBoardQuery $board, Actor $context): array
    {
        if (! $this->show || $this->groupId === null) {
            return ['group' => null];
        }

        $group = $this->groupOrFail($query, $this->groupId);
        $group->load([
            'campus' => fn ($relation) => $relation->withTrashed(),
            'subject' => fn ($relation) => $relation->withTrashed(),
            'ownerCareer' => fn ($relation) => $relation->withTrashed(),
            'teacher' => fn ($relation) => $relation->withTrashed(),
            'sessions' => fn ($relation) => $relation->where('is_active', true)->orderBy('day')->orderBy('starts_at'),
            'sessions.room' => fn ($relation) => $relation->withTrashed(),
        ]);
        $gate = Gate::forUser(auth()->user());
        $term = $editor->term($this->termId);
        $panel = $editor->groupPanel($group);
        $schedule = $this->scheduleView($group, $panel, $context);

        if ($group->campus_id === null) {
            $schedule = [...$schedule, 'canEdit' => false, 'canAssign' => false, 'editReason' => 'Esta modalidad no usa salones: sus sesiones se ven aquí y se cambian en Horarios.'];
        }

        $assignReason = $this->assignReason($group, $gate->allows('create', [GroupTeacherAssignment::class, $group]));
        $canRank = $gate->allows('viewAny', [StaffingRanking::class, $group]);
        $ranking = $canRank ? ($rankings->forGroups($term, [$group->id])[$group->id] ?? null) : null;
        $rooms = $group->sessions->pluck('room')->filter();
        $smallest = $rooms->sortBy('capacity')->first();
        $chosen = null;

        if ($this->newTeacher !== '') {
            $teacher = $board->teacherOrFail($this->newTeacher);
            [$position, $size] = $rankings->place($group, $teacher->id);
            $chosen = ['id' => $teacher->id, 'name' => $teacher->name, 'position' => $position, 'size' => $size];
        }

        // VC-08: en modo revisión, lo que cambió en el grupo desde que se revisó.
        $review = $this->reviewing ? LoadGroupReview::query()->where('group_id', $group->id)->first() : null;
        $changes = $review === null ? [] : (app(LoadChangesQuery::class)->sinceReviews(collect([$review]), collect([$group]))[$group->id] ?? []);

        $capacityChanged = $this->capacity !== (string) $group->capacity;
        $spaceChanged = $this->space !== (string) $group->subject->required_space?->value;
        $teacherChanged = $this->removing || $this->newTeacher !== '';

        return [
            'group' => $group,
            'panel' => $panel,
            'schedule' => $schedule,
            'conflicts' => $query->conflictsOf($group),
            'canCapacity' => $gate->allows('setCapacity', $group),
            'canSpace' => $gate->allows('setSpace', $group->subject),
            'fits' => $smallest === null ? null : ['seats' => $smallest->capacity, 'room' => $smallest->code],
            'spaces' => [[RequiredSpace::Aula, 'o-building-office'], [RequiredSpace::SalaComputo, 'o-computer-desktop'], [RequiredSpace::Laboratorio, 'o-beaker']],
            'assignReason' => $assignReason,
            'canAssign' => $assignReason === null,
            'canRank' => $canRank,
            'top' => $ranking === null ? [] : array_slice($ranking->eligible(), 0, 5),
            'chosen' => $chosen,
            'needsReason' => $this->removing || ($chosen !== null && $chosen['position'] !== 1),
            'changes' => $changes === [] ? null : implode(' · ', $changes),
            'dirty' => $schedule['dirty'] || $capacityChanged || $spaceChanged || $teacherChanged,
        ];
    }

    /**
     * Por qué no se asigna docente: quién sí asigna o el estado de la carga (igual que Asignación docente); null si sí.
     */
    private function assignReason(Group $group, bool $allowed): ?string
    {
        if (! $allowed) {
            return 'Solo lectura: asigna docentes el jefe del departamento y el jefe de proyecto docente.';
        }

        $load = app(CurrentLoadQuery::class)->loadOf($group);

        return match (true) {
            $load === null => 'El departamento no tiene carga en este periodo.',
            $load->status->acceptsTeacherAssignment() => null,
            default => "La carga está en {$load->status->label()}: los docentes se asignan en Asignación, Ajustes o Re-análisis.",
        };
    }

    private function resetTeacher(): void
    {
        $this->reset('newTeacher', 'removing', 'reason');
        $this->resetErrorBag();
    }

    private function groupOrFail(CurrentLoadQuery $query, string $id): Group
    {
        abort_unless(app(Actor::class)->allows(AcademicLoadPermission::LoadView, Target::of(modality: $this->modalityId, unit: $this->departmentId)), 403);

        return $query->groupOrFail($this->termId, $this->modalityId, $this->departmentId, $id);
    }

    private function assignableGroup(CurrentLoadQuery $query): Group
    {
        $group = $this->groupOrFail($query, (string) $this->groupId);
        $this->authorize('create', [GroupTeacherAssignment::class, $group]);

        return $group;
    }
};

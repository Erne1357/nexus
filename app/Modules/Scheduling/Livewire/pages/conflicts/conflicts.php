<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Livewire\Concerns\WithModalityCampusFilter;
use App\Modules\Scheduling\Enums\SchedulingPermission;
use App\Modules\Scheduling\Jobs\RecomputeScheduleConflicts;
use App\Modules\Scheduling\Queries\BoardCount;
use App\Modules\Scheduling\Queries\ConflictBoardQuery;
use App\Modules\Scheduling\Queries\GroupBoardStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Tablero de choques y avance (tarea 3.4): qué le falta a la carga de la modalidad de la página (`?modalidad=`,
 * WithModalityCampusFilter; M1: con los grupos de todos sus campus) en el periodo activo para cerrar (HC-15), con el campus
 * como filtro opcional (`?campus=`, «Todos» sin él): los campus de la modalidad, cada uno con los grupos que el usuario ve
 * ahí (maqueta U2, opción A). La modalidad que resuelve al abrir queda fija en la URL, para que no cambie si se abre otra
 * a media sesión (MS30). La vista principal es por carrera, retícula y semestre, y la otra, la matriz por departamento con su
 * drawer (decidido por el usuario el 7 de noviembre de 2026). Lo ven quienes ven la carga y el coordinador de su
 * carrera, de toda la modalidad aunque el puesto tenga un campus (MS6; `scheduling.schedule.view`); ConflictBoardQuery filtra por ese alcance. Cada método público
 * vuelve a autorizar, porque la petición puede llegar con una pantalla que abrió otra sesión.
 *
 * Cada pendiente enlaza a la pantalla que lo corrige: el editor de horarios (`scheduling.editor`, tarea 3.5) y la
 * asignación docente (`staffing.assign`, tarea 3.9), con `?grupo=<id>`. Mientras una no existe, su enlace queda
 * deshabilitado con el motivo.
 */
new #[Title('Choques y avance')] class extends Component
{
    use Toast;
    use WithModalityCampusFilter;

    /** 'reticula' (carrera, retícula y semestre) o 'departamentos' (matriz). */
    #[Url(as: 'vista', except: 'reticula')]
    public string $view = 'reticula';

    /** La carrera de la vista de retícula; vacío, la primera. */
    #[Url(as: 'carrera', except: '')]
    public string $career = '';

    /** La celda elegida, «<plan>:<semestre>». */
    #[Url(as: 'celda', except: '')]
    public string $cell = '';

    public bool $showDrawer = false;

    /** El departamento del drawer; el navegador no lo puede cambiar. */
    #[Locked]
    public ?string $departmentId = null;

    /** Hasta cuándo (marca Unix) la página se refresca sola tras «Recalcular». */
    public int $pollUntil = 0;

    public function mount(Actor $context): void
    {
        $this->authorizeView($context);
        $this->view = $this->normalizedView();
        $this->modalidad = $this->requiredModality()->code;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(ConflictBoardQuery $board, Actor $context, EntityLinkUrls $urls): array
    {
        $this->authorizeView($context);

        $term = $context->loadTerm();
        $modality = $this->requiredModality();
        $campus = $this->campusFilter();
        $links = ['editor' => Route::has('scheduling.editor'), 'assign' => Route::has('staffing.assign')];
        $scope = [...$this->scopeViewData(), 'campusCounts' => null];

        if ($term === null) {
            return ['term' => $term, 'summary' => null, 'links' => $links, ...$scope];
        }

        $scope['campusCounts'] = $scope['campusOptions']->count() > 1 ? $board->campusCounts($context, $term, $modality) : null;

        $statuses = $board->statuses($context, $term, $modality, $campus);
        $careers = $board->byCareer($statuses);
        $careerId = $this->careerIn($careers);
        $grid = $careerId === null ? null : $board->grid($statuses, $careerId);
        [$cellPlan, $cellSemester] = $this->cellIn($grid);
        $cellDetail = $cellPlan === null ? null : $board->detail($this->inCell($statuses, $careerId, $cellPlan['id'], $cellSemester));
        $drawer = $this->showDrawer ? $this->drawer($board, $statuses) : null;
        $this->primeLinks($urls, array_filter([$cellDetail, $drawer['detail'] ?? null]));

        return [
            'term' => $term,
            ...$scope,
            'links' => $links,
            'syncedAt' => $board->lastSyncedAt($term, $modality),
            'summary' => $board->summary($statuses),
            'careers' => $careers,
            'careerId' => $careerId,
            'careerCount' => $careerId === null ? null : BoardCount::of($statuses->filter(fn (GroupBoardStatus $status): bool => $status->countsFor($careerId))),
            'grid' => $grid,
            'cellPlan' => $cellPlan,
            'cellSemester' => $cellSemester,
            'cellDetail' => $cellDetail,
            'cellCount' => $cellPlan === null ? null : ($cellPlan['cells'][$cellSemester] ?? new BoardCount),
            'departments' => $this->normalizedView() === 'departamentos' ? $board->byDepartment($statuses) : [],
            'drawer' => $drawer,
        ];
    }

    /**
     * LV-02: el docente, la materia y los salones de lo que se ve, preguntados una sola vez.
     *
     * @param  list<array<string, mixed>>  $details  Lo que devuelve ConflictBoardQuery::detail().
     */
    private function primeLinks(EntityLinkUrls $urls, array $details): void
    {
        $groups = [];
        $rooms = [];

        foreach ($details as $detail) {
            $groups = [...$groups, ...array_column($detail['conflicts'], 'group'), ...$detail['unscheduled'], ...$detail['withoutTeacher'], ...$detail['withoutRoom'], ...$detail['mixedRooms']];

            foreach ($detail['mixedRooms'] as $group) {
                $rooms = [...$rooms, ...array_column($group['room_list'], 'id')];
            }
        }

        $urls->prime(EntityType::Subject, array_column($groups, 'subject_id'));
        $urls->prime(EntityType::Teacher, array_column($groups, 'teacher_id'));
        $urls->prime(EntityType::Room, $rooms);
    }

    /**
     * El campus es un filtro: cambiarlo vuelve a contar sin la celda ni el drawer del campus anterior.
     */
    public function updatedCampus(): void
    {
        $this->cell = '';
        $this->closeDrawer();
    }

    public function updatedModalidad(): void
    {
        $this->career = '';
        $this->cell = '';
        $this->closeDrawer();
    }

    public function updatedView(): void
    {
        $this->view = $this->normalizedView();
        $this->closeDrawer();
    }

    /**
     * Esc o el velo cierran el drawer por wire:model: entonces también se olvida el departamento.
     */
    public function updatedShowDrawer(bool $open): void
    {
        if (! $open) {
            $this->closeDrawer();
        }
    }

    /**
     * Lo que pide wire:poll mientras corre un recálculo: solo vuelve a pintar.
     */
    public function refreshBoard(): void
    {
        if (now()->getTimestamp() >= $this->pollUntil) {
            $this->pollUntil = 0;
        }
    }

    public function updatedCareer(): void
    {
        $this->cell = '';
    }

    public function selectCell(string $planId, int $semester, Actor $context): void
    {
        $this->authorizeView($context);
        $key = "{$planId}:{$semester}";
        $this->cell = $this->cell === $key ? '' : $key;
    }

    public function openDepartment(string $id, ConflictBoardQuery $board, Actor $context): void
    {
        $this->authorizeView($context);

        $term = $context->loadTerm() ?? abort(404);

        abort_unless($board->hasDepartment($context, $term, $this->requiredModality(), $this->campusFilter(), $id), 404);

        $this->departmentId = $id;
        $this->showDrawer = true;
    }

    public function closeDrawer(): void
    {
        $this->showDrawer = false;
        $this->departmentId = null;
    }

    public function recompute(Actor $context): void
    {
        $this->authorizeView($context);

        $term = $context->loadTerm() ?? abort(404);

        RecomputeScheduleConflicts::dispatch($term->id, $this->requiredModality()->id);
        $this->pollUntil = now()->addSeconds(30)->getTimestamp();

        $this->success('Recalculando los choques', 'Los conteos se actualizan en unos segundos.');
    }

    private function normalizedView(): string
    {
        return $this->view === 'departamentos' ? 'departamentos' : 'reticula';
    }

    private function authorizeView(Actor $context): void
    {
        abort_unless($context->allowsAny(SchedulingPermission::ScheduleView), 403);
    }

    /**
     * La carrera elegida si el usuario ve grupos suyos; si no, la primera.
     *
     * @param  list<array{id: string, code: string, name: string, count: BoardCount}>  $careers
     */
    private function careerIn(array $careers): ?string
    {
        $ids = array_column($careers, 'id');

        if (in_array($this->career, $ids, true)) {
            return $this->career;
        }

        return $ids[0] ?? null;
    }

    /**
     * El plan y semestre de la celda elegida, si existe en la cuadrícula.
     *
     * @param  array{plans: list<array<string, mixed>>, semesters: int}|null  $grid
     * @return array{0: array<string, mixed>|null, 1: int|null}
     */
    private function cellIn(?array $grid): array
    {
        if ($grid === null || ! str_contains($this->cell, ':')) {
            return [null, null];
        }

        [$planId, $semester] = explode(':', $this->cell, 2);
        $semester = (int) $semester;
        $plan = collect($grid['plans'])->firstWhere('id', $planId);

        return $plan === null || $semester < 1 || $semester > $grid['semesters'] ? [null, null] : [$plan, $semester];
    }

    /**
     * @param  Collection<int, GroupBoardStatus>  $statuses
     * @return Collection<int, GroupBoardStatus>
     */
    private function inCell(Collection $statuses, string $careerId, string $planId, int $semester): Collection
    {
        return $statuses->filter(fn (GroupBoardStatus $status): bool => $status->placedIn($careerId, $planId, $semester));
    }

    /**
     * @param  Collection<int, GroupBoardStatus>  $statuses
     * @return array<string, mixed>|null
     */
    private function drawer(ConflictBoardQuery $board, Collection $statuses): ?array
    {
        if ($this->departmentId === null) {
            return null;
        }

        $row = collect($board->byDepartment($statuses->where('departmentId', $this->departmentId)))->first();

        return $row === null ? null : [...$row, 'detail' => $board->detail($statuses->where('departmentId', $this->departmentId))];
    }
};

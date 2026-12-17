<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Support\WeekGrid;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Actions\MoveGroupToCampus;
use App\Modules\Scheduling\Actions\Sessions\ReplaceGroupSchedule;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Queries\RoomSuggestionQuery;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;
use App\Modules\Scheduling\Validation\Minutes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * El cajón de un grupo del editor de horarios (D4, «Cajón del grupo», variante A: maqueta
 * `.impeccable/mocks/decision/horarios-tanda1-2026-12/a-cajon.html`; DESIGN.md, "Editor de horarios"): arriba su
 * horario completo, editable de una vez; luego docente de solo lectura, quién imparte, capacidad, campus y «Cupos por
 * carrera» (`scheduling::components.group-quotas`, que avisa con `quotas-saved` y este cajón se vuelve a pintar).
 * Abrirlo (`open-group`, con `day` desde un bloque de la semana) no vuelve a pintar la semana. Pide ver el grupo
 * (ScheduleEditorQuery::sees).
 *
 * «Horario» (`rows`, de ScheduleEditorQuery::scheduleRows al abrir): un renglón por horario con sus días (toggleDay),
 * inicio, fin (al mover el inicio, el fin conserva la duración) y tipo; «Otro horario» (addRow) agrega uno y se quitan
 * con removeRow. «Salón para todas las sesiones» (`roomId`): las sugerencias de RoomSuggestionQuery::forSlots() con los
 * horarios sin guardar, libres en todos sus días; si el grupo ya tiene un solo salón, ese es el elegido; si no, «Cada
 * horario con su salón» ('') deja el que trae cada renglón. Un solo «Guardar» (save) escribe todo con
 * ReplaceGroupSchedule y avisa a la página con `schedule-changed`; dice «Guardar y pedir préstamo» y la nota «el dueño
 * decide día por día» si el salón es de otro departamento (HC-10). «Descartar» regresa a lo guardado. Los errores del
 * validador (HC-01, HC-02, que nombran el día) quedan arriba del pie y nada se guarda.
 *
 * «Cambiar un día» (`focusDay`, el día del bloque que lo abrió): las sesiones de ese día y «Cambiar solo el <día>», que
 * pasa al cajón de esa sesión (`scheduling::components.session-drawer`) para la excepción de un día.
 *
 * Acomoda quien puede GroupPolicy::editSessions con la carga editable; pone el salón quien además puede assignRoom (el
 * jefe o el jefe de proyecto docente). Si no, lo mismo de solo lectura con su motivo (ScheduleEditorQuery::groupEditing).
 * save() vuelve a autorizar: cambiar el salón pide assignRoom, y un renglón solo puede traer un salón que el grupo ya
 * tenía.
 *
 * «Campus» (M8, MS9; mínimo, la pantalla final es de U2): quien gestiona el grupo aquí y en otro campus que ofrece su
 * carrera (GroupPolicy::moveToCampus) lo cambia de campus con confirmación (MoveGroupToCampus). El grupo deja el campus
 * de la página: el cajón se cierra y la semana se vuelve a pintar (`schedule-changed`). Si de antemano se sabe que no se
 * puede (un acuerdo de grupo compartido vivo, MS25), el botón va deshabilitado con el motivo escrito al lado; un campus que
 * no ofrece la carrera de un cupo del grupo (M15) va deshabilitado en la lista con su motivo, y si son todos, también el
 * botón.
 */
new class extends Component
{
    use Toast;

    #[Locked]
    public string $termId = '';

    #[Locked]
    public string $campusId = '';

    public bool $show = false;

    #[Locked]
    public ?string $groupId = null;

    /** La clave del campus al que se cambia el grupo. */
    public string $targetCampus = '';

    /**
     * El horario que se edita, un renglón por horario.
     *
     * @var list<array{days: list<int>, starts_at: string, ends_at: string, kind: string, room_id: ?string}>
     */
    public array $rows = [];

    /** El salón para todas las sesiones, o '' para que cada horario conserve el suyo. */
    public string $roomId = '';

    public string $roomSearch = '';

    /** El día que «Cambiar un día» trae desplegado. */
    public ?int $focusDay = null;

    /**
     * Lo guardado: los renglones y el salón al abrir o al guardar.
     *
     * @var array{rows: list<array<string, mixed>>, roomId: string}
     */
    #[Locked]
    public array $saved = ['rows' => [], 'roomId' => ''];

    public function mount(string $termId, string $campusId): void
    {
        $this->termId = $termId;
        $this->campusId = $campusId;
    }

    #[On('open-group')]
    public function open(string $id, ScheduleEditorQuery $editor, Actor $context, ?int $day = null): void
    {
        $term = $editor->term($this->termId);
        $campus = $editor->campus($this->campusId);
        $group = $editor->groupOrFail($term, $campus, $id);
        abort_unless($editor->sees($context, $term, $campus, $group), 403);

        $this->groupId = $group->id;
        $this->targetCampus = '';
        $this->focusDay = $day;
        $this->loadSchedule($editor, $group);
        $this->show = true;
    }

    public function toggleDay(int $row, int $day): void
    {
        if (! isset($this->rows[$row])) {
            return;
        }

        $days = $this->rows[$row]['days'];
        $days = in_array($day, $days, true) ? array_values(array_diff($days, [$day])) : [...$days, $day];
        sort($days);
        $this->rows[$row]['days'] = $days;
    }

    /**
     * «Otro horario»: un renglón sin días, con las horas del último.
     */
    public function addRow(): void
    {
        $last = $this->rows[array_key_last($this->rows) ?? 0] ?? null;
        $this->rows[] = ['days' => [], 'starts_at' => $last['starts_at'] ?? '07:00', 'ends_at' => $last['ends_at'] ?? '08:00', 'kind' => SessionKind::Teoria->value, 'room_id' => null];
    }

    public function removeRow(int $row): void
    {
        unset($this->rows[$row]);
        $this->rows = array_values($this->rows);
    }

    /**
     * Al mover el inicio de un renglón, su fin conserva la duración.
     */
    public function updatingRows(mixed $value, string $key): void
    {
        [$row, $field] = array_pad(explode('.', $key), 2, null);

        if ($field !== 'starts_at' || ! isset($this->rows[(int) $row]) || ! is_string($value) || preg_match('/^\d{2}:\d{2}$/', $value) !== 1) {
            return;
        }

        $current = $this->rows[(int) $row];
        $this->rows[(int) $row]['ends_at'] = Minutes::format(Minutes::of($value) + Minutes::of($current['ends_at']) - Minutes::of($current['starts_at']));
    }

    public function discard(): void
    {
        $this->rows = $this->saved['rows'];
        $this->roomId = $this->saved['roomId'];
        $this->roomSearch = '';
        $this->resetErrorBag();
    }

    /**
     * El «Guardar» del horario (D4): todo el horario y el salón de una vez (ReplaceGroupSchedule).
     */
    public function save(ReplaceGroupSchedule $replace, ScheduleEditorQuery $editor, Actor $context): void
    {
        abort_if($this->groupId === null, 404);

        $group = $editor->groupOrFail($editor->term($this->termId), $editor->campus($this->campusId), $this->groupId);
        $this->authorize('editSessions', $group);

        // «Cada horario con su salón» (roomId '') no cambia salones: no es un cambio ni pide asignar.
        if ($this->roomId !== '' && $this->roomId !== $this->saved['roomId']) {
            $this->authorize('assignRoom', $group);
        }

        // Un renglón solo trae un salón que el grupo ya tenía: poner uno nuevo es de «Salón para todas las sesiones».
        $known = array_column($this->saved['rows'], 'room_id');
        abort_if(array_any($this->rows, fn (array $row): bool => ($row['room_id'] ?? null) !== null && ! in_array($row['room_id'], $known, true)), 403);

        $this->validateRows($group);
        $room = $this->roomId === '' || ! auth()->user()->can('assignRoom', $group) ? null : KeyLookup::findOrFail(Room::query()->with(['department' => fn ($query) => $query->withTrashed()]), $this->roomId);

        try {
            $result = $replace->handle($group, $this->typedRows(), $room, $context->user());
        } catch (ValidationException $exception) {
            $message = (string) collect($exception->errors())->flatten()->first();
            $this->addError('schedule', $message);
            $this->error('No se guardó el horario', e($message));

            return;
        }

        $editor->forget();
        $this->loadSchedule($editor, $group->fresh());

        if (! $result->changed) {
            return;
        }

        $this->dispatch('schedule-changed');
        $label = $editor->groupPanel($group)['code'];

        if ($result->loanBlocked) {
            $this->warning('Horario guardado', e("{$label}. Un día no pidió préstamo: otro grupo ya tiene el salón a esa hora."));
        } elseif ($result->loanRequested) {
            $this->success('Horario guardado', e("{$label}. Préstamo pedido a {$room?->department?->name}; el dueño decide día por día."));
        } else {
            $this->success('Horario guardado', e($label));
        }
    }

    /**
     * Cambia el grupo al campus elegido (M8): pide gestionarlo aquí y allá; la Action exige la carga abierta, sin
     * salones en sus sesiones y que el campus ofrezca su carrera (MS9).
     */
    public function moveToCampus(MoveGroupToCampus $move, ScheduleEditorQuery $editor, Actor $context): void
    {
        abort_if($this->groupId === null, 404);

        $term = $editor->term($this->termId);
        $campus = $editor->campus($this->campusId);
        $group = $editor->groupOrFail($term, $campus, $this->groupId);
        $target = $editor->campusOptions($context, $group)->firstWhere('code', $this->targetCampus);
        $this->authorize('moveToCampus', [$group, $target ?? abort(403)]);

        try {
            $move->handle($group, $target);
        } catch (ValidationException $exception) {
            $this->addError('campus', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        $editor->forget();
        $this->show = false;
        $this->groupId = null;
        $this->dispatch('schedule-changed');
        $this->success('Grupo cambiado de campus', e("Ahora es de {$target->name}."));
    }

    /**
     * Los cupos cambiaron: el cajón se vuelve a pintar.
     */
    #[On('quotas-saved')]
    public function quotasSaved(): void {}

    /**
     * @return array<string, mixed>
     */
    public function with(ScheduleEditorQuery $editor, EntityLinkUrls $links, Actor $context): array
    {
        if (! $this->show || $this->groupId === null) {
            return ['panel' => null];
        }

        $campus = $editor->campus($this->campusId);
        $group = $editor->groupOrFail($editor->term($this->termId), $campus, $this->groupId);
        $campuses = $editor->campusOptions(app(Actor::class), $group);
        $shared = $campuses->isEmpty() ? null : $editor->campusMoveBlockedReason($group);
        $blocks = $campuses->isEmpty() || $shared !== null ? [] : $editor->campusMoveBlocks($group, $campuses);
        $panel = $editor->groupPanel($group);
        // LV-02: el docente y la materia enlazan si quien mira puede abrirlos (las sesiones del cajón son botones: su salón va como texto).
        $links->prime(EntityType::Subject, [$panel['subjectId']]);
        $links->prime(EntityType::Teacher, [$panel['teacherId']]);

        return [
            'panel' => $panel,
            'schedule' => $this->schedule($editor, $context, $group, $panel),
            'campusOptions' => $campuses->map(fn ($option): array => ['id' => $option->code, 'name' => $option->name, 'disabled' => isset($blocks[$option->id])])->values()->all(),
            'currentCampus' => $campus,
            'moveReasons' => $shared !== null ? [$shared] : array_values($blocks),
            'moveBlocked' => $shared !== null || ($blocks !== [] && count($blocks) === $campuses->count()),
        ];
    }

    /**
     * El horario guardado del grupo en los renglones, y su salón si es uno solo para todas sus sesiones.
     */
    private function loadSchedule(ScheduleEditorQuery $editor, Group $group): void
    {
        $rows = $editor->scheduleRows($group);
        $rooms = array_values(array_unique(array_column($rows, 'room_id')));
        $this->rows = $rows;
        $this->roomId = count($rooms) === 1 && $rooms[0] !== null ? $rooms[0] : '';
        $this->saved = ['rows' => $rows, 'roomId' => $this->roomId];
        $this->roomSearch = '';
        $this->resetErrorBag();
    }

    /**
     * Días del perfil, horas en sus bloques (o las que el grupo ya traía), el fin después del inicio y al menos un día.
     *
     * @throws ValidationException
     */
    private function validateRows(Group $group): void
    {
        $grid = $group->modality()->withTrashed()->firstOrFail()->profile;
        $grid = WeekGrid::of($grid);
        $starts = [...array_column($grid->blocks, 'starts_at'), ...array_column($this->saved['rows'], 'starts_at')];
        $ends = [...array_column($grid->blocks, 'ends_at'), ...array_column($this->saved['rows'], 'ends_at')];

        $this->validate([
            'rows' => ['array'],
            'rows.*.days' => ['array'],
            'rows.*.days.*' => ['integer', Rule::in(array_column($grid->days, 'day'))],
            'rows.*.starts_at' => ['required', Rule::in($starts)],
            'rows.*.ends_at' => ['required', Rule::in($ends)],
            'rows.*.kind' => ['required', Rule::enum(SessionKind::class)],
        ], attributes: ['rows.*.days.*' => 'día', 'rows.*.starts_at' => 'inicio', 'rows.*.ends_at' => 'fin', 'rows.*.kind' => 'tipo']);

        foreach ($this->rows as $row) {
            if (Minutes::of($row['ends_at']) <= Minutes::of($row['starts_at'])) {
                throw ValidationException::withMessages(['schedule' => 'Cada horario termina después de empezar.']);
            }
        }
    }

    /**
     * @return list<array{days: list<int>, starts_at: string, ends_at: string, kind: SessionKind, room_id: ?string}>
     */
    private function typedRows(): array
    {
        return array_map(fn (array $row): array => [
            'days' => array_map(intval(...), $row['days']),
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'kind' => SessionKind::tryFrom((string) $row['kind']) ?? SessionKind::Teoria,
            'room_id' => $row['room_id'] ?? null,
        ], array_values($this->rows));
    }

    /**
     * Lo que pinta «Horario», «Cambiar un día» y «Salón para todas las sesiones».
     *
     * @param  array<string, mixed>  $panel
     * @return array<string, mixed>
     */
    private function schedule(ScheduleEditorQuery $editor, Actor $context, Group $group, array $panel): array
    {
        $editing = $editor->groupEditing($context, $group);
        $canEdit = $editing['editReason'] === null;
        $canAssign = $canEdit && $editing['roomReason'] === null;
        $typed = $this->typedRows();
        $minutes = array_sum(array_map(fn (array $row): int => count(array_unique($row['days'])) * max(0, Minutes::of($row['ends_at']) - Minutes::of($row['starts_at'])), $typed));
        $suggestions = null;
        $selected = null;

        if ($canAssign) {
            $query = app(RoomSuggestionQuery::class);
            $slots = ReplaceGroupSchedule::candidates(array_map(fn (array $row): array => [...$row, 'room_id' => $this->saved['roomId'] ?: null], $typed), null);
            $suggestions = $query->forSlots($group, $slots, search: $this->roomSearch);
            $listed = [...$suggestions['rooms'], ...$suggestions['results'], ...array_filter([$suggestions['current']])];
            $selected = $this->roomId === '' ? null : (collect($listed)->firstWhere('id', $this->roomId)
                ?? collect($query->forSlots($group, $slots, PHP_INT_MAX)['rooms'])->firstWhere('id', $this->roomId));
        }

        $loanDays = $selected['loanDays'] ?? [];
        $rooms = collect($panel['sessions'])->pluck('room', 'roomId')->filter()->all();

        return [
            'canEdit' => $canEdit,
            'canAssign' => $canAssign,
            'editReason' => $editing['editReason'],
            'roomReason' => $canEdit ? $editing['roomReason'] : null,
            'dirty' => $this->rows !== $this->saved['rows'] || ($this->roomId !== '' && $this->roomId !== $this->saved['roomId']),
            'manyRooms' => count(array_unique(array_filter(array_column($this->saved['rows'], 'room_id')))) > 1,
            'hours' => WeekGrid::hours($minutes),
            'kinds' => [[SessionKind::Teoria, 'o-book-open'], [SessionKind::Practica, 'o-beaker'], [SessionKind::Virtual, 'o-computer-desktop']],
            'summaries' => array_map(fn (array $row): string => $row['days'] === []
                ? 'Marca los días de este horario'
                : mb_ucfirst(Minutes::dayList($row['days'])).' de '.WeekGrid::clock($row['starts_at']).' a '.WeekGrid::clock($row['ends_at']).' · '.$row['kind']->label(), $typed),
            'rowRooms' => array_map(fn (array $row): ?string => $row['room_id'] === null ? null : ($rooms[$row['room_id']] ?? null), $typed),
            'starts' => array_values(array_unique([...$panel['grid']['starts'], ...array_column($this->saved['rows'], 'starts_at')])),
            'ends' => array_values(array_unique([...$panel['grid']['ends'], ...array_column($this->saved['rows'], 'ends_at')])),
            'suggestions' => $suggestions,
            'selected' => $selected,
            'loanNote' => $loanDays === [] ? null : 'Se pide préstamo a '.($selected['owner']['name'] ?? 'su departamento').' para '.Minutes::dayList($loanDays).'; el dueño decide día por día.',
            'roomOwner' => $selected['owner']['name'] ?? null,
            'days' => collect($panel['sessions'])->groupBy('weekday')->sortKeys()->map(fn ($sessions, int $day): array => [
                'day' => $day, 'name' => Minutes::dayLabel($day), 'sessions' => $sessions->values()->all(),
            ])->values()->all(),
        ];
    }
};

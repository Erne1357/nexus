<?php

namespace App\Modules\Scheduling\Livewire\Concerns;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Support\WeekGrid;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Actions\Sessions\GroupScheduleResult;
use App\Modules\Scheduling\Actions\Sessions\ReplaceGroupSchedule;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Queries\RoomSuggestionQuery;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;
use App\Modules\Scheduling\Validation\Minutes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * El horario de un grupo por patrón (D4, «Cajón del grupo»; fila 1.223 y 1.226), compartido por el cajón del editor de
 * horarios (`scheduling::components.group-drawer`) y el de «Validar la carga» / «Carga actual»
 * (otro módulo, a la derecha en el mapa); se pinta con `<x-scheduling::group-schedule-fields>`.
 *
 * Estado: `rows` (un renglón por horario con sus días, inicio, fin y tipo; de ScheduleEditorQuery::scheduleRows al abrir),
 * `roomId` (el salón para todas las sesiones, o '' para que cada horario conserve el suyo), `roomSearch`, `focusDay` y
 * `saved` (lo guardado, a donde regresa discard()). Quien lo usa llama loadSchedule() al abrir, trae `Toast` (mary) y
 * decide qué hacer con el GroupScheduleResult de saveSchedule(): este la deja en null y con el error de `schedule` si el
 * validador rechazó el horario (HC-01, HC-02, que nombran el día) y entonces nada se guardó.
 *
 * saveSchedule() vuelve a autorizar: cambiar los renglones pide GroupPolicy::editSessions, cambiar el salón pide
 * assignRoom, y un renglón solo puede traer un salón que el grupo ya tenía.
 */
trait EditsGroupSchedule
{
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

    /** El dueño del salón elegido, para el aviso del préstamo (HC-10) al guardar. */
    protected ?string $loanOwner = null;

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
     * El «Guardar» del horario (D4): todo el horario y el salón de una vez (ReplaceGroupSchedule). Null si el validador lo
     * rechazó (el error `schedule` queda arriba del pie y nada se guardó).
     */
    public function saveSchedule(Group $group, ReplaceGroupSchedule $replace, Actor $context): ?GroupScheduleResult
    {
        $editor = app(ScheduleEditorQuery::class);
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
        $this->loanOwner = $room?->department?->name;

        try {
            $result = $replace->handle($group, $this->typedRows(), $room, $context->user());
        } catch (ValidationException $exception) {
            $message = (string) collect($exception->errors())->flatten()->first();
            $this->addError('schedule', $message);
            $this->error('No se guardó el horario', e($message));

            return null;
        }

        $editor->forget();
        $this->loadSchedule($group->fresh());

        return $result;
    }

    /**
     * El horario guardado del grupo en los renglones, y su salón si es uno solo para todas sus sesiones.
     */
    protected function loadSchedule(Group $group): void
    {
        $rows = app(ScheduleEditorQuery::class)->scheduleRows($group);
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
    protected function validateRows(Group $group): void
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
    protected function typedRows(): array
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
    protected function scheduleView(Group $group, array $panel, Actor $context): array
    {
        $editor = app(ScheduleEditorQuery::class);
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
                ? 'Marque los días de este horario'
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
}

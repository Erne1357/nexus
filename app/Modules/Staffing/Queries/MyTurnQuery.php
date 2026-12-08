<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;

/**
 * El turno real del docente de la sesión en una orden de selección viva (publicada, en curso o en la ronda extra), para
 * la tarjeta «Tu turno real» de los tutoriales (TU-07): cuándo empieza y termina, su lugar en la cola y quién elige
 * justo antes (la lista de la orden la ven todos los de la cola, decisión 16). En la ronda extra, el turno de la ronda.
 * Null si no tiene ficha de docente o no tiene turno en ninguna viva (la elección previa no tiene turno, SEL-16).
 */
final class MyTurnQuery
{
    public function __construct(private SelectionTimetableQuery $timetable) {}

    /**
     * @return array{starts: CarbonImmutable, ends: ?CarbonImmutable, minutes: int, position: ?int, total: int, before: ?array{name: string, at: CarbonImmutable}}|null
     */
    public function forUser(User $user): ?array
    {
        $teacher = $this->timetable->activeTeacherOf($user);

        if ($teacher === null) {
            return null;
        }

        $live = array_map(fn (SelectionStatus $status): string => $status->value, SelectionStatus::live());
        $entries = SelectionEntry::query()
            ->where('teacher_id', $teacher->getKey())
            ->whereNull('prior_choice_at')
            ->whereHas('selection', fn ($selection) => $selection->whereIn('status', $live))
            ->with('selection:id,status,slot_minutes')
            ->get();

        $entry = $entries
            ->map(fn (SelectionEntry $entry): array => [$entry, $this->slotOf($entry)])
            ->filter(fn (array $pair): bool => $pair[1][0] !== null)
            ->sortBy(fn (array $pair): int => $pair[1][0]->getTimestamp())
            ->first();

        if ($entry === null) {
            return null;
        }

        [$entry, [$starts, $ends]] = $entry;
        $column = $entry->selection->status === SelectionStatus::ExtraRound ? 'extra_slot_starts_at' : 'slot_starts_at';
        $before = SelectionEntry::query()
            ->where('selection_id', $entry->selection_id)
            ->where($column, '<', $starts)
            ->with(['teacher' => fn ($teacher) => $teacher->withTrashed()->select(['id', 'name'])])
            ->orderByDesc($column)
            ->first();
        $tz = (string) config('app.timezone');

        return [
            'starts' => $starts->setTimezone($tz),
            'ends' => $ends?->setTimezone($tz),
            'minutes' => (int) $entry->selection->slot_minutes,
            'position' => $entry->position,
            'total' => SelectionEntry::query()->where('selection_id', $entry->selection_id)->whereNull('prior_choice_at')->count(),
            'before' => $before === null ? null : ['name' => $before->teacher->name ?? (string) $before->csv_name, 'at' => $before->{$column}->setTimezone($tz)],
        ];
    }

    /**
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    private function slotOf(SelectionEntry $entry): array
    {
        return $entry->selection->status === SelectionStatus::ExtraRound
            ? [$entry->extra_slot_starts_at, $entry->extra_slot_ends_at]
            : [$entry->slot_starts_at, $entry->slot_ends_at];
    }
}

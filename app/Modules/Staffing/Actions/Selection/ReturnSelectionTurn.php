<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\Concerns\ReschedulesSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SEL-34 (decisión del usuario del 11 de diciembre de 2026). El administrador le devuelve el turno a un docente que está
 * en «Lo carga el jefe» (SEL-27 desde el borrador, o SEL-33 ya publicada), con la selección publicada o en curso y antes
 * de la ronda extra, y escribe cuándo empieza. El docente queda en el último lugar del orden, con un turno propio (sin
 * empate) que dura lo que los demás (`slot_minutes`) y puede encimarse con otro; vuelve a esperar y elige en ese turno.
 * La hora se acepta como en MoveSelectionTurn (SEL-25): desde el minuto en curso. Conserva sus grupos y no se toca su
 * ficha (`teachers.loaded_by_head`).
 *
 * En una transacción: el inicio de la selección publicada y el fin de la primera ronda se recalculan como al cambiar un
 * turno (SEL-25) y queda la bitácora `selection_turn_returned` con el lugar y el turno que recibe. Ya confirmada, se le
 * avisa su turno con el aviso de la publicación (SelectionTurnPublished), y su correo sale con el envío `staffing.selection_turn_changed` encendido (CE-03).
 *
 * Toma primero el candado de la selección (`staffing_selection:{id}`), como las demás Actions de turno.
 */
final class ReturnSelectionTurn
{
    use ReschedulesSelectionTurns;

    public function __construct(private readonly RecomputeSelectionOrder $recompute) {}

    /**
     * @throws AuthorizationException si quien actúa no administra la selección
     * @throws ValidationException con la clave `starts_at`
     */
    public function handle(SelectionEntry $entry, CarbonImmutable $startsAt, User $actor): SelectionEntry
    {
        Gate::forUser($actor)->authorize('manage', $entry->selection);

        $startsAt = $startsAt->setTimezone(config('app.timezone'));

        [$selection, $entry] = DB::transaction(function () use ($entry, $startsAt, $actor): array {
            $selection = $this->lockSelectionTurns($entry->selection_id);
            $entry = SelectionEntry::query()->lockForUpdate()->findOrFail($entry->getKey())->load('teacher.user');

            $refusal = MoveSelectionTurn::selectionRefusal($selection)
                ?? ($entry->isLoadedByHead() ? null : 'No está en «Lo carga el jefe»: no hay turno que devolverle.')
                ?? MoveSelectionTurn::startRefusal($startsAt);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['starts_at' => $refusal]);
            }

            $queue = $selection->entries()->withTurn();
            $endsAt = $startsAt->addMinutes((int) $selection->slot_minutes);
            $to = ['position' => (int) $queue->max('position') + 1, 'starts_at' => $startsAt->toIso8601String(), 'ends_at' => $endsAt->toIso8601String()];

            $entry->update([
                'loaded_by_head' => false,
                'status' => SelectionEntryStatus::Waiting,
                'position' => $to['position'],
                'slot_index' => (int) ($queue->max('slot_index') ?? -1) + 1,
                'slot_starts_at' => $startsAt,
                'slot_ends_at' => $endsAt,
                'notified_soon_at' => self::soonNoticeMark($startsAt),
                'notified_start_at' => null,
            ]);

            [$start, $note] = $this->syncSelectionStart($selection);
            $this->recompute->refreshFirstRoundEnd($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_turn_returned')
                ->withProperties(['entry_id' => $entry->getKey(), 'teacher_id' => $entry->teacher_id, 'to' => $to, ...$start])
                ->log("Devolvió el turno a {$entry->teacher?->name}, que estaba en «Lo carga el jefe»: elige el ".self::turn($startsAt, $endsAt).", en el lugar {$to['position']} (SEL-34).{$note}");

            return [$selection, $entry];
        });

        $this->announceTurns($selection, [$entry]);

        return $entry;
    }
}

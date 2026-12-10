<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\Concerns\ReschedulesSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Models\SelectionEntry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SEL-33 (decisión del usuario del 10 de diciembre de 2026). El administrador pasa a «Lo carga el jefe» (SEL-27) a un
 * docente de una selección ya publicada o en curso, antes de la ronda extra, porque la jefatura ya eligió por él. El
 * renglón queda como los que carga el jefe desde el borrador (`loaded_by_head`, esperando, sin lugar ni turno ni marcas
 * de aviso): ya no elige, el reloj lo ignora y no cuenta en el avance. Aplica a quien se le puede cambiar el turno
 * (MoveSelectionTurn::refusal): espera su turno, está en él o se le pasó sin cerrar su carga. Conserva sus grupos. No
 * toca su ficha (`teachers.loaded_by_head`): la marca es de esta selección. No se le avisa, como a los de SEL-27.
 *
 * En una transacción: los que iban después recorren su lugar (`position`), para que «lugar X de N» siga cuadrando; el
 * inicio de la selección publicada y el fin de la primera ronda se recalculan como al cambiar un turno (SEL-25); y queda
 * la bitácora `selection_entry_loaded_by_head` con el lugar y el turno que tenía. Al único docente con turno no se le
 * quita: sin turnos, el reloj no arranca ni termina la selección.
 *
 * Toma primero el candado de la selección (`staffing_selection:{id}`), como las demás Actions de turno.
 */
final class MarkSelectionEntryLoadedByHead
{
    use ReschedulesSelectionTurns;

    public function __construct(private readonly RecomputeSelectionOrder $recompute) {}

    /**
     * @throws AuthorizationException si quien actúa no administra la selección
     * @throws ValidationException con la clave `entry`
     */
    public function handle(SelectionEntry $entry, User $actor): SelectionEntry
    {
        Gate::forUser($actor)->authorize('manage', $entry->selection);

        return DB::transaction(function () use ($entry, $actor): SelectionEntry {
            $selection = $this->lockSelectionTurns($entry->selection_id);
            $entry = SelectionEntry::query()->lockForUpdate()->findOrFail($entry->getKey())->load('teacher:id,name');

            $refusal = MoveSelectionTurn::refusal($selection, $entry)
                ?? ($selection->entries()->withTurn()->whereKeyNot($entry->getKey())->exists() ? null : 'Es el único docente con turno de la selección: no se le puede quitar.');

            if ($refusal !== null) {
                throw ValidationException::withMessages(['entry' => $refusal]);
            }

            $from = ['position' => $entry->position, 'starts_at' => $entry->slot_starts_at?->toIso8601String(), 'ends_at' => $entry->slot_ends_at?->toIso8601String()];
            $turn = $entry->slot_starts_at === null ? '' : ' (tenía el turno del '.self::turn($entry->slot_starts_at, $entry->slot_ends_at).')';

            $entry->update([
                'loaded_by_head' => true,
                'status' => SelectionEntryStatus::Waiting,
                'position' => 0,
                'slot_index' => 0,
                'slot_starts_at' => null,
                'slot_ends_at' => null,
                'notified_soon_at' => null,
                'notified_start_at' => null,
            ]);
            $selection->entries()->withTurn()->where('position', '>', $from['position'])->decrement('position');

            [$start, $note] = $this->syncSelectionStart($selection);
            $this->recompute->refreshFirstRoundEnd($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_entry_loaded_by_head')
                ->withProperties(['entry_id' => $entry->getKey(), 'teacher_id' => $entry->teacher_id, 'from' => $from, ...$start])
                ->log("Pasó a {$entry->teacher?->name} a «Lo carga el jefe»: ya no elige{$turn} (SEL-33).{$note}");

            return $entry;
        });
    }
}

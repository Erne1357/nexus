<?php

namespace App\Modules\Staffing\Actions\Selection\Concerns;

use App\Modules\Staffing\Actions\Selection\AdvanceSelections;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Para las Actions con que el administrador cambia turnos ya publicados (MoveSelectionTurn SEL-25, ExtendSelectionTurn
 * SEL-28, SwapSelectionTurns SEL-29): el candado de la selección, cómo se nombra un turno, la marca del «en 10 minutos»
 * de un turno nuevo y el aviso del turno nuevo.
 */
trait ReschedulesSelectionTurns
{
    /**
     * Toma el candado de la selección (pg_advisory_xact_lock sobre `staffing_selection:{id}`), el mismo que el reloj
     * (AdvanceSelections) y los turnos de los docentes, antes de cualquier bloqueo de fila, y relee la selección bloqueada.
     * Se llama al empezar la transacción.
     */
    private function lockSelectionTurns(string $selectionId): Selection
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["staffing_selection:{$selectionId}"]);

        return Selection::query()->lockForUpdate()->findOrFail($selectionId);
    }

    /** «lunes 4 de enero de 9:00 a 9:30». */
    private static function turn(CarbonImmutable $startsAt, CarbonImmutable $endsAt): string
    {
        return $startsAt->locale('es')->isoFormat('dddd D [de] MMMM [de] H:mm').' a '.$endsAt->format('G:i');
    }

    /**
     * La marca del aviso «Tu turno empieza en 10 minutos» (`notified_soon_at`) para un turno nuevo que empieza en
     * `$startsAt`: a menos de AdvanceSelections::SOON_MINUTES (o ya empezado) se da por dado, porque el reloj lo mandaría
     * con «10 minutos» que no son y al docente ya le llega el aviso del cambio con su hora; si no, queda por dar.
     */
    private static function soonNoticeMark(CarbonInterface $startsAt): ?CarbonImmutable
    {
        return $startsAt->lessThanOrEqualTo(CarbonImmutable::now()->addMinutes(AdvanceSelections::SOON_MINUTES)) ? CarbonImmutable::now() : null;
    }

    /**
     * Ya confirmada la transacción, avisa a cada docente su turno con el aviso de la publicación (SelectionTurnPublished),
     * por los canales que decide SEL-24. Un aviso que falla se reporta: no deshace el cambio ni detiene los demás.
     *
     * @param  iterable<SelectionEntry>  $entries  con `teacher.user` cargado
     */
    private function announceTurns(Selection $selection, iterable $entries): void
    {
        foreach ($entries as $entry) {
            $user = $entry->teacher?->user;

            if ($user === null) {
                continue;
            }

            try {
                $user->notify((new SelectionTurnPublished($selection->term_id, $selection->modality_id, (string) $selection->department()->value('name'), $entry->slot_starts_at, $entry->slot_ends_at))->ofSelection((string) $selection->getKey()));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}

<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Rules\SelectionSlotMinutes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SEL-08. Guarda cuándo empieza la selección, su ventana diaria (hora de inicio y fin, días de la semana ISO) y, si se da, la
 * duración del turno (10 a 120 minutos, enmienda de la tarea 1.127), y recalcula el turno de cada renglón y el fin de la primera ronda. Solo con la selección en borrador. La ventana diaria
 * debe durar al menos un turno (`slot_minutes`): si no, no cabe ninguno. Con el orden fijo del departamento (SEL-22) no
 * se programa: cada turno ya trae su hora.
 *
 * Toma primero el candado de la selección (`staffing_selection:{id}`) porque recalcula el orden.
 */
final class ScheduleSelection
{
    /**
     * @param  list<int>  $weekdays  1 = lunes … 7 = domingo
     *
     * @throws ValidationException
     */
    public function handle(Selection $selection, CarbonImmutable $startsAt, string $windowStarts, string $windowEnds, array $weekdays, User $actor, ?int $slotMinutes = null): Selection
    {
        $weekdays = array_values(array_unique(array_map('intval', $weekdays)));
        sort($weekdays);

        $errors = [];

        if ($weekdays === [] || array_diff($weekdays, [1, 2, 3, 4, 5, 6, 7]) !== []) {
            $errors['weekdays'] = 'Elige al menos un día de la semana válido.';
        }

        if ($slotMinutes !== null && ($slotMinutes < SelectionSlotMinutes::MIN || $slotMinutes > SelectionSlotMinutes::MAX)) {
            $errors['slot_minutes'] = 'El turno debe durar de '.SelectionSlotMinutes::MIN.' a '.SelectionSlotMinutes::MAX.' minutos.';
        }

        $slotMinutes ??= (int) ($selection->slot_minutes ?? SelectionSlotMinutes::DEFAULT);

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $windowStarts) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $windowEnds) !== 1 || $windowStarts >= $windowEnds) {
            $errors['window_starts'] = 'La ventana debe empezar antes de terminar (formato HH:MM).';
        } elseif (self::minutes($windowEnds) - self::minutes($windowStarts) < $slotMinutes) {
            // Sin lugar para un turno completo, SelectionSlots no encontraría ningún turno válido (SEL-08).
            $errors['window_starts'] = "La ventana diaria debe durar al menos {$slotMinutes} minutos, lo que dura un turno.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($selection, $startsAt, $windowStarts, $windowEnds, $weekdays, $actor, $slotMinutes): Selection {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["staffing_selection:{$selection->getKey()}"]);

            $selection->setRawAttributes(Selection::query()->lockForUpdate()->findOrFail($selection->getKey())->getAttributes(), sync: true);

            if ($selection->status !== SelectionStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Solo se programa una selección en borrador.']);
            }

            if ($selection->hasFixedOrder()) {
                throw ValidationException::withMessages(['status' => 'La selección tiene el orden fijo del departamento (SEL-22): cada turno ya trae su hora.']);
            }

            $selection->update([
                'starts_at' => $startsAt,
                'window_starts' => $windowStarts,
                'window_ends' => $windowEnds,
                'weekdays' => $weekdays,
                'slot_minutes' => $slotMinutes,
            ]);

            app(RecomputeSelectionOrder::class)->handle($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_scheduled')
                ->withProperties(['starts_at' => $startsAt->toIso8601String(), 'window' => "{$windowStarts}-{$windowEnds}", 'weekdays' => $weekdays, 'slot_minutes' => $slotMinutes])
                ->log('Programó la ventana de turnos de la selección');

            return $selection->refresh();
        });
    }

    private static function minutes(string $clock): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $clock));

        return $hours * 60 + $minutes;
    }
}

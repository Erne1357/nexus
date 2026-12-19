<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Events\TeachingHoursChanged;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SEL-22. Carga el orden fijo que armó el departamento en una selección en borrador (paquetes de datos, ADR-0042; tipo
 * `staffing.selection_fixed_order`): reemplaza la cola por los docentes dados, en ese orden, cada uno con su turno, y deja
 * la selección con `order_mode = fixed`, su inicio en el primer turno y la ventana diaria y los días que usará la ronda
 * extra (SEL-09). Los renglones van sin criterios (`appended`): el orden no sale del CSV. Después RecomputeSelectionOrder
 * agrega sin turno a los del departamento con elección previa (SEL-16) o que carga el jefe (SEL-27).
 *
 * Rechaza un docente dado de baja o inactivo, uno repetido, turnos encimados o desordenados, a quien tiene elección previa
 * que aplica a la selección (ese ya trae sus grupos y no lleva turno) y a quien su ficha dice «Lo carga el jefe» (SEL-27:
 * no lleva turno). «Según su plaza» no choca: el orden del departamento manda sobre lo que dicen sus plazas.
 *
 * Toma primero el candado de la selección (`staffing_selection:{id}`), como las demás Actions que cambian la cola.
 */
final class SetFixedSelectionOrder
{
    public function __construct(private readonly RecomputeSelectionOrder $recompute) {}

    /**
     * @param  list<array{teacher: Teacher, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>  $turns  en orden
     * @param  list<int>  $weekdays  1 = lunes … 7 = domingo
     * @return array{entries: int, prior: int}
     *
     * @throws ValidationException
     */
    public function handle(Selection $selection, array $turns, int $slotMinutes, string $windowStarts, string $windowEnds, array $weekdays, User $actor): array
    {
        $this->validate($turns, $slotMinutes, $windowStarts, $windowEnds, $weekdays);

        return DB::transaction(function () use ($selection, $turns, $slotMinutes, $windowStarts, $windowEnds, $weekdays, $actor): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["staffing_selection:{$selection->getKey()}"]);

            $selection->setRawAttributes(Selection::query()->lockForUpdate()->findOrFail($selection->getKey())->getAttributes(), sync: true);

            if ($selection->status !== SelectionStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'El orden fijo solo se carga con la selección en borrador.']);
            }

            // Otra escritura pudo dar de baja a un docente entre la lectura del paquete y este candado.
            $ids = array_map(fn (array $turn): string => (string) $turn['teacher']->getKey(), $turns);
            $gone = Teacher::query()->whereKey($ids)->where('is_active', true)->lockForUpdate()->pluck('id')->all();

            if (count($gone) !== count($ids)) {
                throw ValidationException::withMessages(['turns' => array_values(array_map(fn (array $turn): string => "{$turn['teacher']->name} está dado de baja: no puede elegir.", array_filter($turns, fn (array $turn): bool => ! in_array($turn['teacher']->getKey(), $gone, true))))]);
            }

            $prior = $this->recompute->priorTeachers($selection);
            $withPrior = array_values(array_filter($turns, fn (array $turn): bool => in_array($turn['teacher']->getKey(), $prior, true)));

            if ($withPrior !== []) {
                throw ValidationException::withMessages(['turns' => array_map(fn (array $turn): string => "{$turn['teacher']->name} tiene elección previa (SEL-16): ya trae sus grupos y no lleva turno; quítalo del orden.", $withPrior)]);
            }

            // SEL-27: el orden del departamento manda sobre «Según su plaza»; solo choca la ficha que dice «Lo carga el jefe».
            $heads = Teacher::query()->whereKey($ids)->where('loaded_by_head', true)->pluck('id')->all();
            $withHead = array_values(array_filter($turns, fn (array $turn): bool => in_array($turn['teacher']->getKey(), $heads, true)));

            if ($withHead !== []) {
                throw ValidationException::withMessages(['turns' => array_map(fn (array $turn): string => "{$turn['teacher']->name} lo carga el jefe (SEL-27): no lleva turno; quítalo del orden o cambia su ficha a «Elige en su turno» o «Según su plaza».", $withHead)]);
            }

            $before = $selection->entries()->whereNotNull('teacher_id')->pluck('teacher_id')->all();
            $selection->entries()->delete();

            foreach (array_values($turns) as $i => $turn) {
                $selection->entries()->create([
                    'teacher_id' => $turn['teacher']->getKey(),
                    'source' => SelectionEntrySource::Appended,
                    'hired_on' => $turn['teacher']->hired_on,
                    'position' => $i + 1,
                    'slot_index' => $i,
                    'slot_starts_at' => $turn['starts_at'],
                    'slot_ends_at' => $turn['ends_at'],
                    'status' => SelectionEntryStatus::Waiting,
                ]);
            }

            $selection->update([
                'order_mode' => SelectionOrderMode::Fixed,
                'starts_at' => $turns[0]['starts_at'],
                'window_starts' => $windowStarts,
                'window_ends' => $windowEnds,
                'weekdays' => $weekdays,
                'slot_minutes' => $slotMinutes,
            ]);

            $this->recompute->handle($selection);

            $added = $selection->entries()->whereNotNull('prior_choice_at')->count();
            $first = $turns[0]['starts_at'];
            $last = $turns[count($turns) - 1]['ends_at'];

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_fixed_order_set')
                ->withProperties(['entries' => count($turns), 'prior' => $added, 'slot_minutes' => $slotMinutes, 'first' => $first->toIso8601String(), 'last' => $last->toIso8601String()])
                ->log('Cargó el orden fijo del departamento: '.count($turns)." docentes con turno de {$slotMinutes} minutos (SEL-22)");

            // Las horas del CSV de respaldo (HC-08, tarea 1.50) se van con los renglones del CSV que se reemplazan.
            TeachingHoursChanged::dispatchFor($selection->term_id, array_values(array_unique([...$before, ...array_map(fn (array $turn): string => (string) $turn['teacher']->getKey(), $turns)])));

            return ['entries' => count($turns), 'prior' => $added];
        });
    }

    /**
     * @param  list<array{teacher: Teacher, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>  $turns
     * @param  list<int>  $weekdays
     *
     * @throws ValidationException
     */
    private function validate(array $turns, int $slotMinutes, string $windowStarts, string $windowEnds, array $weekdays): void
    {
        $errors = [];

        if ($turns === []) {
            $errors[] = 'El orden fijo no trae docentes.';
        }

        if ($weekdays === [] || array_diff($weekdays, [1, 2, 3, 4, 5, 6, 7]) !== []) {
            $errors[] = 'Elige al menos un día de la semana válido para la ronda extra.';
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $windowStarts) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $windowEnds) !== 1 || $windowStarts >= $windowEnds) {
            $errors[] = 'La ventana diaria debe empezar antes de terminar (formato HH:MM).';
        } elseif (self::minutes($windowEnds) - self::minutes($windowStarts) < $slotMinutes) {
            $errors[] = "La ventana diaria debe durar al menos {$slotMinutes} minutos, lo que dura un turno.";
        }

        $seen = [];
        $previous = null;

        foreach ($turns as $turn) {
            $teacher = $turn['teacher'];

            if ($teacher->trashed() || ! $teacher->is_active) {
                $errors[] = "{$teacher->name} está dado de baja: no puede elegir.";
            }

            if (isset($seen[$teacher->getKey()])) {
                $errors[] = "{$teacher->name} viene dos veces en el orden.";
            }

            $seen[$teacher->getKey()] = true;

            if ($turn['ends_at'] <= $turn['starts_at']) {
                $errors[] = "El turno de {$teacher->name} termina antes de empezar.";
            }

            if ($previous !== null && $turn['starts_at'] < $previous['ends_at']) {
                $errors[] = "El turno de {$teacher->name} empieza antes de que termine el de {$previous['teacher']->name}.";
            }

            $previous = $turn;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['turns' => $errors]);
        }
    }

    private static function minutes(string $clock): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $clock));

        return $hours * 60 + $minutes;
    }
}

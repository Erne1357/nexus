<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Actions\Selection\Concerns\ReschedulesSelectionTurns;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SEL-29. El administrador intercambia los turnos de dos docentes de la misma selección: cada uno se queda con el inicio
 * y el fin del otro. Los dos se pueden mover (MoveSelectionTurn::refusal, SEL-25) y ninguno de los dos turnos ha
 * empezado; no es el mismo renglón ni tienen el mismo turno (intercambiarlos no cambiaría nada). Cada uno conserva su
 * lugar y su empate (`position`, `slot_index`): el lugar es del orden, el turno es la hora. Igual con el orden fijo del
 * departamento (SEL-22).
 *
 * En una transacción, bajo el candado de la selección, escribe los dos turnos, deja los dos renglones en `waiting` sin
 * sus marcas de aviso (el reloj los avisa a su hora nueva), recalcula el fin de la primera ronda
 * (RecomputeSelectionOrder::refreshFirstRoundEnd) y deja la bitácora `selection_turns_swapped` con el turno anterior y
 * el nuevo de cada uno. Ya confirmada, avisa a los dos (SelectionTurnPublished; su correo, con el envío `staffing.selection_turn_changed` encendido, CE-03).
 */
final class SwapSelectionTurns
{
    use ReschedulesSelectionTurns;

    public function __construct(private readonly RecomputeSelectionOrder $recompute) {}

    /**
     * Por qué ese renglón no entra a un intercambio, o null si entra: las condiciones de SEL-25 (MoveSelectionTurn::refusal)
     * y que su turno no haya empezado. «Turnos del día» lo usa para ofrecer «Intercambiar con…» y su lista, y decir por
     * qué no.
     */
    public static function refusal(Selection $selection, SelectionEntry $entry, ?CarbonInterface $now = null): ?string
    {
        return MoveSelectionTurn::refusal($selection, $entry) ?? ($entry->slot_starts_at?->greaterThan($now ?? CarbonImmutable::now()) ? null : 'Su turno ya empezó: ya no se intercambia.');
    }

    /**
     * @throws AuthorizationException si quien actúa no administra la selección
     * @throws ValidationException con la clave `other`
     */
    public function handle(SelectionEntry $entry, SelectionEntry $other, User $actor): void
    {
        Gate::forUser($actor)->authorize('manage', $entry->selection);

        [$selection, $pair] = DB::transaction(function () use ($entry, $other, $actor): array {
            $selection = $this->lockSelectionTurns($entry->selection_id);
            $rows = SelectionEntry::query()->with('teacher.user')
                ->where('selection_id', $selection->getKey())
                ->whereKey([$entry->getKey(), $other->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $first = $rows->find($entry->getKey());
            $second = $rows->find($other->getKey());

            $refusal = match (true) {
                $entry->getKey() === $other->getKey() => 'Elige a otro docente: es el mismo docente.',
                $first === null || $second === null => 'El otro docente no está en esta selección.',
                default => self::refusalOf($selection, $first) ?? self::refusalOf($selection, $second) ?? (
                    $first->slot_starts_at->equalTo($second->slot_starts_at) && $first->slot_ends_at->equalTo($second->slot_ends_at)
                        ? 'Tienen el mismo turno: intercambiarlos no cambia nada.'
                        : null
                ),
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['other' => $refusal]);
            }

            $was = [self::span($first), self::span($second)];
            $log = "Intercambió los turnos de {$first->teacher?->name} (el ".self::turn($first->slot_starts_at, $first->slot_ends_at).") y {$second->teacher?->name} (el ".self::turn($second->slot_starts_at, $second->slot_ends_at).') (SEL-29)';
            [$startsAt, $endsAt] = [$first->slot_starts_at, $first->slot_ends_at];

            $first->update(self::takes($second->slot_starts_at, $second->slot_ends_at));
            $second->update(self::takes($startsAt, $endsAt));
            $this->recompute->refreshFirstRoundEnd($selection);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_turns_swapped')
                ->withProperties(['entries' => [
                    ['entry_id' => $first->getKey(), 'teacher_id' => $first->teacher_id, 'from' => $was[0], 'to' => $was[1]],
                    ['entry_id' => $second->getKey(), 'teacher_id' => $second->teacher_id, 'from' => $was[1], 'to' => $was[0]],
                ]])
                ->log($log);

            return [$selection, [$first, $second]];
        });

        $this->announceTurns($selection, $pair);
    }

    /**
     * Por qué ese renglón no entra al intercambio, con el nombre del docente, o null si entra.
     */
    private static function refusalOf(Selection $selection, SelectionEntry $entry): ?string
    {
        $refusal = self::refusal($selection, $entry);

        return $refusal === null ? null : ($entry->teacher?->name ?? $entry->csv_name).'. '.$refusal;
    }

    /**
     * @return array{starts_at: string, ends_at: string}
     */
    private static function span(SelectionEntry $entry): array
    {
        return ['starts_at' => $entry->slot_starts_at->toIso8601String(), 'ends_at' => $entry->slot_ends_at->toIso8601String()];
    }

    /**
     * El turno que recibe un renglón: vuelve a esperar sin marcas de aviso, para que el reloj lo avise a su hora nueva; si
     * empieza en menos de 10 minutos, el «en 10 minutos» se da por dado (soonNoticeMark).
     *
     * @return array<string, mixed>
     */
    private static function takes(CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        return [
            'slot_starts_at' => $startsAt->setTimezone(config('app.timezone')),
            'slot_ends_at' => $endsAt->setTimezone(config('app.timezone')),
            'status' => SelectionEntryStatus::Waiting,
            'notified_soon_at' => self::soonNoticeMark($startsAt),
            'notified_start_at' => null,
        ];
    }
}

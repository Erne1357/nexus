<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Rules\SelectionOrderPeersVisibility;
use Carbon\CarbonImmutable;

/**
 * El orden de selección con su desglose (tarea 1.33, diseño 6.4). Quién ve qué (SEL-26, enmienda de la decisión 16) lo
 * decide `detailFor()`: la jefatura, el jefe de proyecto docente y el administrador (`staffing.selection.view`) lo ven
 * completo; el docente ve completo su renglón y, de los demás, solo nombre, lugar, turno y estado, salvo que el parámetro
 * `staffing.selection_order_shows_peers` esté encendido. Lo que no ve llega nulo (los escalones, los criterios, la
 * antigüedad, las horas y la confirmación de la elección previa, el puesto administrativo) y `detail` es falso. Quien mira
 * siempre se pasa (también para «Asignar a…» del drawer del grupo); quien necesita todo pasa a alguien con
 * `staffing.selection.view`. Por lugar: el turno (y el de la ronda extra), el escalón de la plaza y el
 * escalón final (SEL-06: «TC → ¾» con un criterio fallido), los cuatro criterios del CSV, la antigüedad, el estado del
 * renglón, si comparte la media hora con otro (SEL-07) y si está en turno ahora. Quien no viene en el CSV (SEL-10) va
 * sin escalón ni criterios y con su fecha de ingreso. Quien tiene elección previa (SEL-16) va aparte, primero, sin lugar ni turno y con sus horas (`prior`, `hours`); no
 * comparte turno con nadie; `confirmation` es `pending` (falta confirmar sus horas de más, SEL-16 ampliada), `confirmed` o nulo. Quien
 * carga el jefe (SEL-27) también va aparte, sin lugar ni turno, con el estado `loaded_by_head` (`head`); un compañero lo ve
 * como a los demás: nombre y estado. Tres consultas. `admin_post` es el puesto administrativo guardado en el renglón (SEL-07, RecomputeSelectionOrder), o nulo. `last` dice si falla al
 * menos un criterio del CSV y por eso elige al final de todo (SEL-06, confirmado el 7 de diciembre de 2026). `fixed` dice que
 * el renglón viene del orden fijo del departamento (SEL-22): su lugar y su turno no salen de criterios.
 *
 * @phpstan-type OrderRow array{position: int, slot_index: int, name: string, slot: ?string, extra_slot: ?string, plaza_tier_label: ?string, tier_label: ?string, criteria: ?array{auto_eval: ?bool, prior_compliance: ?bool, partials_1: ?bool, partials_2: ?bool}, seniority: ?string, status: string, source: string, teacher_id: ?string, base_hours: ?int, failed_criteria: ?int, tier: ?int, hired_on: ?string, tie: bool, in_turn: bool, prior: bool, head: bool, hours: ?int, confirmation: ?string, admin_post: ?string, last: bool, fixed: bool, detail: bool}
 */
final class SelectionOrderQuery
{
    /** El nombre de cada escalón de plaza (SEL-06). */
    private const array PLAZAS = [0 => 'TC', 1 => '¾', 2 => '½', 3 => 'Asignatura'];

    public function __construct(private readonly SelectionTurnQuery $turns, private readonly PriorChoiceHoursQuery $priorHours) {}

    /**
     * @return list<OrderRow>
     */
    public function forSelection(Selection $selection, Actor $viewer, ?CarbonImmutable $now = null): array
    {
        $entries = SelectionEntry::query()
            ->where('selection_id', $selection->getKey())
            ->with('teacher:id,name,user_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $inTurn = $this->turns->entriesInTurn($selection, $now ?? CarbonImmutable::now())->keyBy('id')->all();
        $perSlot = $entries->filter(fn (SelectionEntry $entry): bool => $entry->hasTurn())->countBy('slot_index');
        $measured = $this->priorHours->forSelection($selection, $entries);
        $fixed = $selection->hasFixedOrder();
        $detailFor = $this->detailFor($selection, $viewer);

        return $entries->map(function (SelectionEntry $entry) use ($inTurn, $perSlot, $measured, $fixed, $detailFor): array {
            $prior = $entry->isPriorChoice();
            $head = $entry->isLoadedByHead();
            $turn = $entry->hasTurn();
            $detail = $detailFor($entry);
            $fromCsv = $entry->source === SelectionEntrySource::Csv && $detail;

            return [
                'position' => $entry->position,
                'slot_index' => $entry->slot_index,
                'name' => $entry->teacher?->name ?? (string) $entry->csv_name,
                'slot' => $entry->slot_starts_at?->toIso8601String(),
                'extra_slot' => $entry->extra_slot_starts_at?->toIso8601String(),
                'plaza_tier_label' => $fromCsv ? self::tierLabel($entry->plaza_tier) : null,
                'tier_label' => $fromCsv ? self::tierLabel($entry->tier) : null,
                'criteria' => $fromCsv ? [
                    'auto_eval' => $entry->auto_eval,
                    'prior_compliance' => $entry->prior_compliance,
                    'partials_1' => $entry->partials_1,
                    'partials_2' => $entry->partials_2,
                ] : null,
                'seniority' => $fromCsv && $entry->seniority_years !== null ? self::years($entry->seniority_years) : null,
                'status' => match (true) {
                    $prior => 'prior_choice',
                    $head => 'loaded_by_head',
                    default => $entry->status->value,
                },
                'source' => $entry->source->value,
                'teacher_id' => $entry->teacher_id,
                'base_hours' => $detail ? $entry->base_hours : null,
                'failed_criteria' => $detail ? ($fromCsv ? $entry->failed_criteria : 0) : null,
                'tier' => $fromCsv ? $entry->tier : null,
                'hired_on' => $fromCsv || ! $detail ? null : $entry->hired_on?->toDateString(),
                'tie' => $turn && ($perSlot[$entry->slot_index] ?? 0) > 1,
                'in_turn' => isset($inTurn[$entry->getKey()]),
                'prior' => $prior,
                'head' => $head,
                'admin_post' => ! $turn || ! $detail ? null : $entry->administrative_post,
                'last' => $detail && $turn && $entry->failsCriteria(),
                'fixed' => $fixed && $turn,
                'detail' => $detail,
                'hours' => $prior && $detail ? ($measured[$entry->getKey()]['hours'] ?? 0) : null,
                'confirmation' => match (true) {
                    ! $prior || ! $detail || ! isset($measured[$entry->getKey()]) => null,
                    $measured[$entry->getKey()]['confirmed_at'] !== null => 'confirmed',
                    $measured[$entry->getKey()]['needs_confirmation'] => 'pending',
                    default => null,
                },
            ];
        })->values()->all();
    }

    /**
     * SEL-26: quién ve el detalle de un renglón. Se decide una vez por consulta: quien tiene `staffing.selection.view` en
     * la modalidad y el departamento de la selección (jefatura, jefe de proyecto docente, administrador), el parámetro
     * encendido, o el renglón propio.
     *
     * @return \Closure(SelectionEntry): bool
     */
    private function detailFor(Selection $selection, Actor $viewer): \Closure
    {
        if (SelectionOrderPeersVisibility::shown()
            || $viewer->allows(StaffingPermission::SelectionView, Target::of(modality: $selection->modality_id, unit: $selection->department_id))) {
            return fn (SelectionEntry $entry): bool => true;
        }

        $userId = $viewer->user()?->getKey();

        return fn (SelectionEntry $entry): bool => $userId !== null && $entry->teacher?->user_id === $userId;
    }

    /**
     * El nombre de un escalón: TC, ¾, ½, Asignatura y, debajo, «Asignatura −1», «Asignatura −2»… (SEL-06, sin piso).
     */
    public static function tierLabel(int $tier): string
    {
        return self::PLAZAS[$tier] ?? 'Asignatura −'.($tier - 3);
    }

    /**
     * La antigüedad sin ceros de sobra: «28.5», «21».
     */
    private static function years(string $years): string
    {
        return str_contains($years, '.') ? rtrim(rtrim($years, '0'), '.') : $years;
    }
}

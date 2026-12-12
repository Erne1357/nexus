<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\CareerLevel;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Comando de una sola vez (1.163, cierra #281): llena lo que el SII sabe de cada plan (inicio, término, semestres,
 * créditos y carga) y de cada carrera (nivel) y Nexus tenía vacío. El renglón de `carreras` de un plan es el que el
 * curado asigna a su «carrera/retícula»; si el curado no lo cubre, el que coincide con su `clave_oficial`. Con varios
 * renglones para el mismo plan toma el de inicio más antiguo. Solo llena los campos vacíos: lo que Nexus ya tiene y
 * difiere se reporta, y una carga invertida o un término anterior al inicio no se escribe. Escribe por UpdateStudyPlan
 * y UpdateCareer (bitácora; sin cambios no escribe, así que es idempotente). Con `$dryRun` calcula y no escribe.
 */
final class FillPlanFactsFromSii
{
    public function __construct(private readonly UpdateStudyPlan $updatePlan, private readonly UpdateCareer $updateCareer) {}

    /**
     * @param  list<array{carrera: string, reticula: string, clave_oficial: string, nivel_escolar: string, carga_minima: string, carga_maxima: string, fecha_inicio: string, fecha_termino: string, creditos_totales: string}>  $rows
     * @param  array<string, string>  $curated  «carrera/retícula» → clave del plan
     * @param  array<string, int>  $semesters  «carrera/retícula» → mayor semestre_reticula
     * @return array{plans: array<string, list<string>>, careers: array<string, list<string>>, differs: list<string>, conflicts: list<string>, unmatched_rows: list<string>, plans_without_row: list<string>, unreadable_dates: list<string>}
     */
    public function handle(array $rows, array $curated, array $semesters, bool $dryRun = false): array
    {
        $plans = StudyPlan::query()->with('career')->get()->keyBy('code');
        $result = ['plans' => [], 'careers' => [], 'differs' => [], 'conflicts' => [], 'unmatched_rows' => [], 'plans_without_row' => [], 'unreadable_dates' => []];

        /** @var array<string, array{key: string, row: array<string, string>, start: ?string}> $chosen */
        $chosen = [];

        foreach ($rows as $row) {
            $key = trim($row['carrera']).'/'.trim($row['reticula']);
            $code = $curated[$key] ?? trim($row['clave_oficial']);

            if (! $plans->has($code)) {
                $result['unmatched_rows'][$key] = $key;

                continue;
            }

            $start = $this->date($row['fecha_inicio'])[0];
            $current = $chosen[$code] ?? null;

            if ($current === null || $this->earlier($start, $key, $current['start'], $current['key'])) {
                $chosen[$code] = ['key' => $key, 'row' => $row, 'start' => $start];
            }
        }

        $result['unmatched_rows'] = array_values($result['unmatched_rows']);
        $levels = [];

        foreach ($chosen as $code => $pick) {
            /** @var StudyPlan $plan */
            $plan = $plans[$code];
            $changes = $this->proposals($plan, $pick['row'], $semesters[$pick['key']] ?? 0, $result);

            if ($changes !== []) {
                $result['plans'][$code] = array_keys($changes);

                if (! $dryRun) {
                    $this->updatePlan->handle($plan, $changes);
                }
            }

            $level = CareerLevel::fromSii($pick['row']['nivel_escolar']);

            if ($level !== null) {
                $levels[$plan->career_id][$level->value] = $level;
            }
        }

        $this->fillCareers($levels, $dryRun, $result);

        $result['plans_without_row'] = $plans->keys()->diff(array_keys($chosen))->sort()->values()->all();

        return $result;
    }

    /**
     * Los campos vacíos del plan que el renglón propone; lo distinto y lo contradictorio va al resultado.
     *
     * @param  array<string, string>  $row
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function proposals(StudyPlan $plan, array $row, int $semesters, array &$result): array
    {
        $min = $this->integer($row['carga_minima']);
        $max = $this->integer($row['carga_maxima']);
        $credits = $this->integer($row['creditos_totales']);
        $from = $this->readDate($row['fecha_inicio'], "{$plan->code} fecha_inicio", $result);
        $until = $this->readDate($row['fecha_termino'], "{$plan->code} fecha_termino", $result);

        $wanted = [
            'valid_from' => $from,
            'valid_until' => $until,
            'semesters_count' => $semesters > 0 ? $semesters : null,
            'total_credits' => $credits !== null && $credits > 0 ? $credits : null,
            'min_load' => $min,
            'max_load' => $max,
        ];

        $changes = [];

        foreach ($wanted as $field => $value) {
            if ($value === null) {
                continue;
            }

            $current = $plan->{$field};
            $current = $current instanceof CarbonImmutable ? $current->toDateString() : $current;

            if ($current === null) {
                $changes[$field] = $value;
            } elseif ($current !== $value) {
                $result['differs'][] = "{$plan->code} {$field}: Nexus {$current}, SII {$value}";
            }
        }

        $effective = fn (string $field): mixed => $changes[$field] ?? $this->plain($plan->{$field});

        if (isset($changes['min_load']) || isset($changes['max_load'])) {
            if ($effective('min_load') !== null && $effective('max_load') !== null && $effective('min_load') > $effective('max_load')) {
                $result['conflicts'][] = "{$plan->code}: la carga mínima ({$effective('min_load')}) es mayor que la máxima ({$effective('max_load')}); no se escribió";
                unset($changes['min_load'], $changes['max_load']);
            }
        }

        if (isset($changes['valid_from']) || isset($changes['valid_until'])) {
            if ($effective('valid_from') !== null && $effective('valid_until') !== null && $effective('valid_until') < $effective('valid_from')) {
                $result['conflicts'][] = "{$plan->code}: el término ({$effective('valid_until')}) es anterior al inicio ({$effective('valid_from')}); no se escribió";
                unset($changes['valid_from'], $changes['valid_until']);
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, array<string, CareerLevel>>  $levels  carrera → niveles de los renglones de sus planes
     * @param  array<string, mixed>  $result
     */
    private function fillCareers(array $levels, bool $dryRun, array &$result): void
    {
        $careers = Career::query()->whereKey(array_keys($levels))->get()->keyBy('id');

        foreach ($levels as $careerId => $found) {
            $career = $careers[$careerId] ?? null;

            if ($career === null) {
                continue;
            }

            if (count($found) > 1) {
                $result['conflicts'][] = "{$career->code}: sus planes tienen niveles distintos en el SII (".implode(', ', array_keys($found)).'); no se tocó el nivel';

                continue;
            }

            $level = array_values($found)[0];

            if ($career->level === null) {
                $result['careers'][$career->code] = ['level'];

                if (! $dryRun) {
                    $this->updateCareer->handle($career, ['level' => $level]);
                }
            } elseif ($career->level !== $level) {
                $result['differs'][] = "{$career->code} level: Nexus {$career->level->value}, SII {$level->value}";
            }
        }
    }

    private function earlier(?string $start, string $key, ?string $otherStart, string $otherKey): bool
    {
        return [$start ?? '9999-99-99', $key] < [$otherStart ?? '9999-99-99', $otherKey];
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof CarbonImmutable ? $value->toDateString() : $value;
    }

    private function integer(string $value): ?int
    {
        $value = trim($value);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * La fecha de un renglón, o null si viene vacía, es el año 9999 («sin término») o no se entiende; esta última se
     * anota en `unreadable_dates`.
     *
     * @param  array<string, mixed>  $result
     */
    private function readDate(string $value, string $label, array &$result): ?string
    {
        [$date, $understood] = $this->date($value);

        if (! $understood) {
            $result['unreadable_dates'][] = "{$label}: «".trim($value).'»';
        }

        return $date;
    }

    /**
     * Estricta: solo `Y-m-d` o `d/m/Y`, sin desbordes (30/02 no vale). El año 9999 es «sin término» y vacío es nada.
     *
     * @return array{0: ?string, 1: bool} la fecha (Y-m-d) y si se entendió
     */
    private function date(string $value): array
    {
        $value = trim($value);

        if ($value === '') {
            return [null, true];
        }

        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
            } catch (InvalidFormatException) {
                continue;
            }

            if ($date !== null && $date !== false && $date->format($format) === $value) {
                return [$date->year >= 9999 ? null : $date->toDateString(), true];
            }
        }

        return [null, false];
    }
}

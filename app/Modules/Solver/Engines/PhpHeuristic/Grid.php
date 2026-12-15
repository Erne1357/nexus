<?php

namespace App\Modules\Solver\Engines\PhpHeuristic;

use App\Modules\Scheduling\Validation\Minutes;
use App\Modules\Solver\Contract\CampusGrid;
use App\Modules\Solver\Contract\OuterWindow;

/**
 * La rejilla de un campus para la heurística (tarea 6.6): la jornada partida en bloques de `block_minutes` desde
 * `day_start` (HC-04), con el índice de cada bloque. Traduce un rango de minutos a los bloques que toca, para que los
 * índices de ocupación sean exactos aunque una ocupación de fuera de la corrida no esté alineada.
 *
 * La «hora» de una sesión (la unidad que coloca el motor) dura 60 minutos si el bloque cabe exacto en una hora (60, 30,
 * 20, 15 min…); si no (50 o 90 min), la unidad es un bloque, y las horas semanales tienen que ser un número entero de
 * bloques (PS-06, supuesto por confirmar).
 */
final readonly class Grid
{
    /** El inicio de la jornada, en minutos desde la medianoche. */
    public int $start;

    /** Los bloques de la jornada: los que caben enteros entre `day_start` y `day_end`. */
    public int $blocks;

    /** Los minutos de una unidad (la «hora» de una sesión). */
    public int $unitMinutes;

    /** Los bloques de una unidad. */
    public int $blocksPerUnit;

    /** El primer bloque de la ventana propia del campus (HC-04), en los bloques de esta rejilla. */
    public int $windowFirst;

    /** Los bloques de la ventana propia del campus. */
    public int $windowBlocks;

    /** @var list<int> los días de la ventana propia del campus */
    public array $windowDays;

    /** El primer bloque del límite exterior de HC-04 (C13), en los bloques de esta rejilla; sin límite, el de la rejilla. */
    public int $outerFirst;

    /** Los bloques del límite exterior. */
    public int $outerBlocks;

    /** @var list<int> los días del límite exterior dentro de la rejilla */
    public array $outerDays;

    /**
     * @param  list<int>  $days
     * @param  list<int>|null  $windowDays
     */
    private function __construct(
        public string $code,
        public int $blockMinutes,
        public array $days,
        public bool $usesRooms,
        int $start,
        int $end,
        int $windowStart = -1,
        int $windowEnd = -1,
        ?array $windowDays = null,
        ?OuterWindow $outer = null,
    ) {
        $this->start = $start;
        $this->blocks = intdiv(max(0, $end - $start), $blockMinutes);
        $this->unitMinutes = 60 % $blockMinutes === 0 ? 60 : $blockMinutes;
        $this->blocksPerUnit = intdiv($this->unitMinutes, $blockMinutes);
        $this->windowFirst = $windowStart < 0 ? 0 : intdiv($windowStart - $start, $blockMinutes);
        $this->windowBlocks = $windowStart < 0 ? $this->blocks : intdiv(max(0, $windowEnd - $windowStart), $blockMinutes);
        $this->windowDays = $windowDays ?? $days;

        // M1 (C13): con HC-04 en Avisa o Apagado el motor usa exactamente la ventana exterior que valida
        // `OuterWindow::contains` (los bloques y días de la rejilla dentro de ella), no la unión con la del campus.
        $first = 0;
        $last = $this->blocks;
        $outerDays = $days;

        if ($outer !== null) {
            $first = max(0, intdiv(Minutes::of($outer->dayStart) - $start + $blockMinutes - 1, $blockMinutes));
            $last = min($this->blocks, intdiv(Minutes::of($outer->dayEnd) - $start, $blockMinutes));
            $outerDays = array_values(array_intersect($days, $outer->days));
        }

        $this->outerDays = $outerDays;
        $this->outerFirst = $first;
        $this->outerBlocks = max(0, $last - $first);
    }

    /**
     * La rejilla del campus; con `$outer`, la ancha: la unión de la ventana del campus y la exterior de HC-04 (art. 157,
     * C13), con los bloques alineados a los del campus y los días de las dos (como `Grid.of` del servicio CP-SAT). La
     * ventana propia del campus se conserva en `windowFirst`, `windowBlocks` y `windowDays`.
     */
    public static function of(CampusGrid $grid, ?OuterWindow $outer = null): self
    {
        $days = array_values(array_unique($grid->days));
        sort($days);
        $start = Minutes::of($grid->dayStart);
        $end = Minutes::of($grid->dayEnd);

        if ($outer === null) {
            return new self($grid->code, $grid->blockMinutes, $days, $grid->usesRooms, $start, $end);
        }

        $size = $grid->blockMinutes;
        $wideStart = $start - intdiv(max(0, $start - Minutes::of($outer->dayStart)), $size) * $size;
        $wideEnd = $end + intdiv(max(0, Minutes::of($outer->dayEnd) - $end), $size) * $size;
        $wideDays = array_values(array_unique([...$days, ...$outer->days]));
        sort($wideDays);

        return new self($grid->code, $size, $wideDays, $grid->usesRooms, $wideStart, $wideEnd, $start, $end, $days, $outer);
    }

    /**
     * Las unidades de unas horas semanales, o null si la rejilla no las da exactas (HC-12).
     */
    public function units(int $weeklyHours): ?int
    {
        $minutes = $weeklyHours * 60;

        return $minutes % $this->unitMinutes === 0 ? intdiv($minutes, $this->unitMinutes) : null;
    }

    /**
     * Los bloques de la jornada que toca el rango [from, to) en minutos.
     *
     * @return list<int>
     */
    public function touched(int $from, int $to): array
    {
        if ($to <= $from || $this->blocks === 0) {
            return [];
        }

        $first = max(0, intdiv(max(0, $from - $this->start), $this->blockMinutes));
        $last = min($this->blocks - 1, intdiv($to - $this->start + $this->blockMinutes - 1, $this->blockMinutes) - 1);

        return $last < $first || $to <= $this->start ? [] : range($first, $last);
    }

    /**
     * Los bloques que la unión de los rangos cubre por completo, como llaves.
     *
     * @param  list<array{int, int}>  $ranges  [inicio, fin] en minutos
     * @return array<int, true>
     */
    public function covered(array $ranges): array
    {
        usort($ranges, fn (array $a, array $b): int => $a <=> $b);
        $merged = [];

        foreach ($ranges as [$from, $to]) {
            $last = count($merged) - 1;

            if ($last >= 0 && $from <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $to);
            } else {
                $merged[] = [$from, $to];
            }
        }

        $covered = [];

        foreach ($merged as [$from, $to]) {
            for ($block = 0; $block < $this->blocks; $block++) {
                $blockStart = $this->minuteOf($block);

                if ($blockStart >= $from && $blockStart + $this->blockMinutes <= $to) {
                    $covered[$block] = true;
                }
            }
        }

        return $covered;
    }

    /**
     * El minuto del día en que empieza el bloque.
     */
    public function minuteOf(int $block): int
    {
        return $this->start + $block * $this->blockMinutes;
    }
}

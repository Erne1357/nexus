<?php

namespace App\Modules\Staffing\Rules;

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Facilities\Enums\RoomType;

/**
 * Qué salones puede elegir un docente para un grupo al seleccionar su carga (SEL-02, SEL-03 y SEL-04). Es pura: recibe
 * los salones ya revisados (libre y bloqueo, SEL-01) y la reserva de salas, y decide.
 *
 * - **SEL-02, tipo.** Laboratorio solo en `laboratorio`; sala solo en `sala_computo`; aula o materia sin revisar, en
 *   `aula` y, solo con reserva (SEL-04), en `sala_computo`; nunca `laboratorio`. `taller` y `auditorio` nunca se
 *   ofrecen.
 * - **SEL-03, capacidad en salas y laboratorios.** Basta capacidad ≥ cupo, como en aulas (HC-05). A una sala o un
 *   laboratorio con más de cupo + 10 lugares le sobran: se puede elegir, va después de los del rango (el más chico
 *   primero) y la pantalla lo marca con un aviso (`isOversized`; enmienda del 9 de diciembre de 2026: antes se
 *   rechazaba).
 * - **SEL-04, reserva de salas.** `$saleReserveBySlot` trae, por «día|hora», las salas libres ofrecidas menos los
 *   grupos de sala pendientes a esa hora. Una materia sin requisito solo toma sala si queda al menos 1 en todas sus
 *   horas.
 */
final class RoomEligibility
{
    public const int CAPACITY_MARGIN = 10;

    /**
     * @param  list<array{id: string, code: string, type: RoomType, capacity: int, free: bool, blocked: bool}>  $rooms
     * @param  array<string, int>  $saleReserveBySlot
     * @param  int  $roomOverbookingPct  el sobrecupo permitido de HC-05 (RC-01): al salón le cabe ese porcentaje de más
     * @return array{eligible: list<string>, rejected: array<string, string>}
     */
    public static function evaluate(?RequiredSpace $need, int $capacity, array $rooms, array $saleReserveBySlot, int $roomOverbookingPct = 0): array
    {
        $need ??= RequiredSpace::Aula;
        $reserved = $saleReserveBySlot !== [] && min($saleReserveBySlot) < 1;
        $eligible = [];
        $rejected = [];
        $oversized = [];

        foreach ($rooms as $room) {
            $reason = self::typeReason($need, $room['type'], $reserved);

            if ($reason === false) {
                continue;
            }

            if ($reason !== null) {
                $rejected[$room['id']] = $reason;

                continue;
            }

            if ($room['blocked']) {
                $rejected[$room['id']] = 'Bloqueado';
            } elseif (! $room['free']) {
                $rejected[$room['id']] = 'Ocupado a esa hora';
            } elseif (intdiv($room['capacity'] * (100 + $roomOverbookingPct), 100) < $capacity) {
                $rejected[$room['id']] = 'No le cabe el grupo';
            } elseif (self::isOversized($room['type'], $room['capacity'], $capacity)) {
                $oversized[] = $room;
            } else {
                $eligible[] = $room['id'];
            }
        }

        usort($oversized, fn (array $a, array $b): int => $a['capacity'] <=> $b['capacity']);

        return ['eligible' => [...$eligible, ...array_column($oversized, 'id')], 'rejected' => $rejected];
    }

    /**
     * SEL-03: a una sala o un laboratorio le sobran más de 10 lugares para ese cupo. Se puede elegir, con aviso.
     */
    public static function isOversized(RoomType $type, int $roomCapacity, int $capacity): bool
    {
        return $type !== RoomType::Aula && $roomCapacity > $capacity + self::CAPACITY_MARGIN;
    }

    /**
     * Nulo si el tipo sirve; el motivo si es un salón que se muestra rechazado; `false` si ni se muestra.
     */
    private static function typeReason(RequiredSpace $need, RoomType $type, bool $reserved): string|false|null
    {
        return match ($need) {
            RequiredSpace::Laboratorio => $type === RoomType::Laboratorio ? null : false,
            RequiredSpace::SalaComputo => $type === RoomType::SalaComputo ? null : false,
            RequiredSpace::Aula => match ($type) {
                RoomType::Aula => null,
                RoomType::SalaComputo => $reserved ? 'Apartada para materias de sala' : null,
                RoomType::Laboratorio => 'Solo para materias de laboratorio',
                RoomType::Taller, RoomType::Auditorio => false,
            },
        };
    }
}

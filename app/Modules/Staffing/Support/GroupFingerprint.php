<?php

namespace App\Modules\Staffing\Support;

use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Validation\Minutes;

/**
 * VC-08: la huella de un grupo, lo que «Validar la carga» compara para decir «Cambió» después de revisar o validar: letra,
 * si está cancelado, cupo, sesiones (día, horas y salón), docente y tipo de espacio de la materia. `of()` la saca del grupo
 * (con sus sesiones activas, salones, docente y materia; los carga si faltan), en orden estable para que dos huellas del mismo
 * estado sean iguales; `diff()` dice, en español, qué cambió de una a otra.
 */
final class GroupFingerprint
{
    /**
     * @return array{letter: string, canceled: bool, capacity: int, sessions: list<array{day: int, start: string, end: string, room: ?string}>, teacher_id: ?string, teacher: ?string, space: ?string}
     */
    public static function of(Group $group): array
    {
        $group->loadMissing([
            'subject' => fn ($relation) => $relation->withTrashed(),
            'teacher' => fn ($relation) => $relation->withTrashed(),
            'sessions' => fn ($relation) => $relation->where('is_active', true)->with('room:id,code'),
        ]);

        $sessions = $group->sessions->map(fn ($session): array => [
            'day' => (int) $session->day,
            'start' => substr((string) $session->starts_at, 0, 5),
            'end' => substr((string) $session->ends_at, 0, 5),
            'room' => $session->room?->code,
        ])->all();

        usort($sessions, fn (array $a, array $b): int => [$a['day'], $a['start'], $a['end'], (string) $a['room']] <=> [$b['day'], $b['start'], $b['end'], (string) $b['room']]);

        return [
            'letter' => (string) $group->code,
            'canceled' => $group->status === GroupStatus::Cancelled,
            'capacity' => (int) $group->capacity,
            'sessions' => $sessions,
            'teacher_id' => $group->teacher_id === null ? null : (string) $group->teacher_id,
            'teacher' => $group->teacher?->name,
            'space' => $group->subject?->required_space?->label(),
        ];
    }

    /**
     * Lo que cambió de `$before` a `$after`, uno por renglón; vacío si son iguales. Un grupo que se canceló solo dice eso.
     * Con `$career` (la coordinadora, VC-08) solo cuentan el grupo, el horario y el cupo: no el salón, el docente ni el espacio.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    public static function diff(array $before, array $after, bool $career = false): array
    {
        $letter = (string) ($after['letter'] ?? $before['letter'] ?? '');

        if (($after['canceled'] ?? false) && ! ($before['canceled'] ?? false)) {
            return ["Se canceló el grupo {$letter}"];
        }

        $changes = [];

        if (($before['letter'] ?? null) !== ($after['letter'] ?? null)) {
            $changes[] = 'Grupo '.($before['letter'] ?? '—').' → '.($after['letter'] ?? '—');
        }

        $times = fn (array $state): array => array_map(fn (array $session): array => [$session['day'], $session['start'], $session['end']], $state['sessions'] ?? []);

        if ($times($before) !== $times($after)) {
            $changes[] = self::scheduleChange($before['sessions'] ?? [], $after['sessions'] ?? []);
        }

        $rooms = fn (array $state): string => implode(', ', array_values(array_unique(array_filter(array_column($state['sessions'] ?? [], 'room'))))) ?: 'Sin salón';

        if (! $career && $rooms($before) !== $rooms($after)) {
            $changes[] = 'Salón '.$rooms($before).' → '.$rooms($after);
        }

        if (($before['capacity'] ?? null) !== ($after['capacity'] ?? null)) {
            $changes[] = 'Cupo '.($before['capacity'] ?? '—').' → '.($after['capacity'] ?? '—');
        }

        if (! $career && ($before['teacher_id'] ?? null) !== ($after['teacher_id'] ?? null)) {
            $changes[] = 'Docente '.($before['teacher'] ?? 'Sin docente').' → '.($after['teacher'] ?? 'Sin docente');
        }

        if (! $career && ($before['space'] ?? null) !== ($after['space'] ?? null)) {
            $changes[] = 'Espacio '.($before['space'] ?? 'Sin marcar').' → '.($after['space'] ?? 'Sin marcar');
        }

        return $changes;
    }

    /**
     * «Horario Lu–Vi 9–10 → 10–11» si los días son los mismos y cambian las horas; si no, cada horario completo.
     *
     * @param  list<array{day: int, start: string, end: string, room: ?string}>  $before
     * @param  list<array{day: int, start: string, end: string, room: ?string}>  $after
     */
    private static function scheduleChange(array $before, array $after): string
    {
        $was = self::lines($before);
        $is = self::lines($after);

        if (count($was) === 1 && count($is) === 1 && $was[0]['days'] === $is[0]['days']) {
            return "Horario {$was[0]['days']} {$was[0]['time']} → {$is[0]['time']}";
        }

        $text = fn (array $lines): string => $lines === [] ? 'Sin horario' : implode(' · ', array_map(fn (array $line): string => "{$line['days']} {$line['time']}", $lines));

        return 'Horario '.$text($was).' → '.$text($is);
    }

    /**
     * Las sesiones por horas, con los días seguidos como rango: «Lu–Vi 9–10».
     *
     * @param  list<array{day: int, start: string, end: string}>  $sessions
     * @return list<array{days: string, time: string}>
     */
    private static function lines(array $sessions): array
    {
        $byTime = [];

        foreach ($sessions as $session) {
            $byTime[self::hours($session['start'], $session['end'])][] = $session['day'];
        }

        $lines = [];

        foreach ($byTime as $time => $days) {
            $days = array_values(array_unique($days));
            sort($days);
            $parts = [];
            $start = $previous = $days[0];

            foreach (array_slice($days, 1) as $day) {
                if ($day === $previous + 1) {
                    $previous = $day;

                    continue;
                }

                $parts[] = self::range($start, $previous);
                $start = $previous = $day;
            }

            $parts[] = self::range($start, $previous);
            $lines[] = ['days' => implode(' ', $parts), 'time' => (string) $time];
        }

        return $lines;
    }

    private static function range(int $from, int $to): string
    {
        $name = fn (int $day): string => SessionLabels::DAYS[$day] ?? (string) $day;

        return $from === $to ? $name($from) : ($to === $from + 1 ? $name($from).' '.$name($to) : $name($from).'–'.$name($to));
    }

    /** «9–10» de dos horas `HH:MM`; con minutos, «9:30–10:30». */
    private static function hours(string $start, string $end): string
    {
        $clock = fn (string $time): string => str_ends_with($time, ':00') ? (string) (int) $time : Minutes::labelOf($time);

        return $clock($start).'–'.$clock($end);
    }
}

<?php

namespace App\Modules\Staffing\Rules;

use Carbon\CarbonImmutable;

/**
 * SEL-22. Turnos del orden fijo que armó el departamento: cada día trae su fecha, su hora de inicio y sus docentes en
 * orden; cada uno tiene un turno de `$minutes` minutos, uno tras otro desde esa hora, sin huecos. Los días van en orden y
 * ninguno empieza antes de que termine el anterior. Puro; zona America/Ciudad_Juarez.
 */
final readonly class FixedSelectionTurns
{
    /**
     * @param  list<array{date: string, starts: string, keys: list<string>}>  $days  fecha `Y-m-d`, hora `HH:MM`
     * @return list<array{key: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>
     *
     * @throws \InvalidArgumentException con el problema en español
     */
    public static function layout(array $days, int $minutes): array
    {
        if ($minutes < 1) {
            throw new \InvalidArgumentException('Los turnos deben durar al menos un minuto.');
        }

        $turns = [];
        $seen = [];
        $previousEnd = null;

        foreach ($days as $day) {
            $start = self::moment($day['date'], $day['starts']);

            if ($day['keys'] === []) {
                throw new \InvalidArgumentException("El día {$day['date']} no trae docentes.");
            }

            if ($previousEnd !== null && $start < $previousEnd) {
                throw new \InvalidArgumentException("El día {$day['date']} empieza antes de que termine el turno anterior.");
            }

            foreach ($day['keys'] as $key) {
                if (isset($seen[$key])) {
                    throw new \InvalidArgumentException("{$key} viene dos veces en el orden.");
                }

                $seen[$key] = true;
                $end = $start->addMinutes($minutes);
                $turns[] = ['key' => $key, 'starts_at' => $start, 'ends_at' => $end];
                $start = $end;
            }

            $previousEnd = $start;
        }

        return $turns;
    }

    private static function moment(string $date, string $time): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            throw new \InvalidArgumentException("La fecha «{$date}» o la hora «{$time}» no tienen el formato AAAA-MM-DD y HH:MM.");
        }

        $moment = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$date} {$time}", SelectionSlots::TIMEZONE);

        if ($moment === false || $moment->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException("La fecha «{$date}» no existe.");
        }

        return $moment;
    }
}

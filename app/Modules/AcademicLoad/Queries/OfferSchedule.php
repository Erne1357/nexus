<?php

namespace App\Modules\AcademicLoad\Queries;

use App\Modules\Core\Support\WeekTime;

/**
 * El horario de un grupo de la oferta en palabras: «Lun a jue 7:00–8:00, salón 203; vie 7:00–9:00, sin salón». Lee el texto
 * de `sp.sii_offer_review` («día/inicio/fin/aula», separado por comas; «-» sin aula, y vacía si el salón no se quiere decir).
 */
final class OfferSchedule
{
    private const array DAYS = [1 => 'lun', 2 => 'mar', 3 => 'mié', 4 => 'jue', 5 => 'vie', 6 => 'sáb'];

    public static function describe(?string $schedule): string
    {
        if (blank($schedule)) {
            return 'Sin horario';
        }

        $blocks = [];

        foreach (explode(',', $schedule) as $session) {
            [$day, $start, $end, $room] = explode('/', $session, 4);
            $place = match ($room) {
                '' => '',
                '-' => ', sin salón',
                default => ", salón {$room}",
            };
            $blocks[WeekTime::clock($start).'–'.WeekTime::clock($end).$place][] = (int) $day;
        }

        $lines = [];

        foreach ($blocks as $when => $days) {
            $lines[] = self::days($days).' '.$when;
        }

        return ucfirst(implode('; ', $lines));
    }

    /**
     * @param  list<int>  $days
     */
    private static function days(array $days): string
    {
        $days = array_values(array_unique($days));
        sort($days);
        $names = array_map(fn (int $day): string => self::DAYS[$day] ?? (string) $day, $days);

        if (count($days) > 2 && end($days) - $days[0] === count($days) - 1) {
            return $names[0].' a '.end($names);
        }

        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names).' y '.$last;
    }
}

<?php

namespace App\Modules\Scheduling\Rules;

use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Scheduling\Validation\Minutes;

/**
 * HC-04, límite exterior (art. 157 del Reglamento docente, C13): con la regla en Avisa o Apagado, una sesión no sale de
 * 7:00 a 22:00 de lunes a viernes. Una modalidad cuya ventana propia trae sábado la conserva completa. Es la única
 * definición: el validador y el contrato del motor leen estas constantes.
 */
final readonly class OuterWindow
{
    public const int START = 420;

    public const int END = 1320;

    public const array WEEKDAYS = [1, 2, 3, 4, 5];

    /**
     * @param  list<int>  $days
     */
    public function __construct(public array $days, public int $start, public int $end) {}

    public static function of(ModalityProfile $profile): self
    {
        if (in_array(6, $profile->days, true)) {
            return new self($profile->days, Minutes::of($profile->dayStart), Minutes::of($profile->dayEnd));
        }

        return new self(self::WEEKDAYS, self::START, self::END);
    }

    public function contains(int $day, int $start, int $end): bool
    {
        return in_array($day, $this->days, true) && $start >= $this->start && $end <= $this->end;
    }

    /**
     * @return array{day_start: string, day_end: string, days: list<int>}
     */
    public function toArray(): array
    {
        return [
            'day_start' => Minutes::format($this->start),
            'day_end' => Minutes::format($this->end),
            'days' => $this->days,
        ];
    }
}

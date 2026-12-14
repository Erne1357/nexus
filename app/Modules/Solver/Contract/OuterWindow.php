<?php

namespace App\Modules\Solver\Contract;

/** Límite exterior de HC-04 (art. 157, C13): de fábrica de 07:00 a 22:00, de lunes a viernes. Contrato v2. */
final readonly class OuterWindow
{
    /**
     * @param  list<int>  $days  De 1 (lunes) a 6 (sábado), ascendentes y sin repetir.
     */
    public function __construct(
        public string $dayStart = '07:00',
        public string $dayEnd = '22:00',
        public array $days = [1, 2, 3, 4, 5],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $path = ''): self
    {
        $dayStart = ContractFields::has($data, 'day_start') ? ContractFields::time($data, 'day_start', $path) : '07:00';
        $dayEnd = ContractFields::has($data, 'day_end') ? ContractFields::time($data, 'day_end', $path) : '22:00';
        ContractFields::assertOrdered($dayStart, $dayEnd, $path, 'day_end');

        $days = ContractFields::has($data, 'days') ? [] : [1, 2, 3, 4, 5];
        foreach (ContractFields::list($data, 'days', $path, false) as $i => $day) {
            $at = ContractFields::path(ContractFields::path($path, 'days'), $i);
            if (! is_int($day) || $day < 1 || $day > 6) {
                throw ContractException::at($at, 'debe ser un entero entre 1 y 6');
            }
            $days[] = $day;
        }
        if ($days === [] || $days !== array_values(array_unique($days)) || $days !== self::sorted($days)) {
            throw ContractException::at(ContractFields::path($path, 'days'), 'debe traer días distintos en orden ascendente');
        }

        return new self($dayStart, $dayEnd, $days);
    }

    /**
     * @param  list<int>  $days
     * @return list<int>
     */
    private static function sorted(array $days): array
    {
        sort($days);

        return $days;
    }

    /**
     * @return array{day_start: string, day_end: string, days: list<int>}
     */
    public function toArray(): array
    {
        return ['day_start' => $this->dayStart, 'day_end' => $this->dayEnd, 'days' => $this->days];
    }
}

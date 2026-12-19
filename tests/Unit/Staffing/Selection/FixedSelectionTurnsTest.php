<?php

use App\Modules\Staffing\Rules\FixedSelectionTurns;

it('SEL-22: cada docente tiene su turno, uno tras otro desde la hora de inicio de su día', function () {
    $turns = FixedSelectionTurns::layout([
        ['date' => '2030-01-09', 'starts' => '08:00', 'keys' => ['A', 'B', 'C']],
        ['date' => '2030-01-10', 'starts' => '08:00', 'keys' => ['D']],
    ], 40);

    expect(array_map(fn (array $turn): string => $turn['key'].' '.$turn['starts_at']->format('Y-m-d H:i').'-'.$turn['ends_at']->format('H:i'), $turns))->toBe([
        'A 2030-01-09 08:00-08:40',
        'B 2030-01-09 08:40-09:20',
        'C 2030-01-09 09:20-10:00',
        'D 2030-01-10 08:00-08:40',
    ])->and($turns[0]['starts_at']->getTimezone()->getName())->toBe('America/Ciudad_Juarez');
});

it('SEL-22: rechaza lo que no se puede acomodar', function (array $days, int $minutes, string $message) {
    expect(fn () => FixedSelectionTurns::layout($days, $minutes))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'repetido' => [[['date' => '2030-01-09', 'starts' => '08:00', 'keys' => ['A']], ['date' => '2030-01-10', 'starts' => '08:00', 'keys' => ['A']]], 40, 'A viene dos veces'],
    'día encimado' => [[['date' => '2030-01-09', 'starts' => '08:00', 'keys' => ['A', 'B']], ['date' => '2030-01-09', 'starts' => '08:30', 'keys' => ['C']]], 40, 'empieza antes de que termine'],
    'día vacío' => [[['date' => '2030-01-09', 'starts' => '08:00', 'keys' => []]], 40, 'no trae docentes'],
    'hora mal escrita' => [[['date' => '2030-01-09', 'starts' => '8:00', 'keys' => ['A']]], 40, 'no tienen el formato'],
    'fecha que no existe' => [[['date' => '2030-02-30', 'starts' => '08:00', 'keys' => ['A']]], 40, 'no existe'],
    'cero minutos' => [[['date' => '2030-01-09', 'starts' => '08:00', 'keys' => ['A']]], 0, 'al menos un minuto'],
]);

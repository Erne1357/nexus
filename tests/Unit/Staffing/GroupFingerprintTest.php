<?php

use App\Modules\Staffing\Support\GroupFingerprint;

/*
| VC-08: GroupFingerprint::diff() dice en español qué cambió entre dos huellas de un grupo. La huella sale de `of()`
| (prueba de Feature `LoadChangesQueryTest`, porque necesita grupos reales).
*/

function groupPrint(array $changes = []): array
{
    return array_replace([
        'letter' => 'A',
        'canceled' => false,
        'capacity' => 30,
        'sessions' => [
            ['day' => 1, 'start' => '09:00', 'end' => '10:00', 'room' => 'CC-01'],
            ['day' => 2, 'start' => '09:00', 'end' => '10:00', 'room' => 'CC-01'],
            ['day' => 3, 'start' => '09:00', 'end' => '10:00', 'room' => 'CC-01'],
            ['day' => 4, 'start' => '09:00', 'end' => '10:00', 'room' => 'CC-01'],
            ['day' => 5, 'start' => '09:00', 'end' => '10:00', 'room' => 'CC-01'],
        ],
        'teacher_id' => 't-1',
        'teacher' => 'Ana Pérez',
        'space' => 'Aula',
    ], $changes);
}

function shiftedSessions(array $changes = []): array
{
    return array_map(fn (array $session): array => [...$session, ...$changes], groupPrint()['sessions']);
}

it('VC-08: dos huellas iguales no dicen nada', function () {
    expect(GroupFingerprint::diff(groupPrint(), groupPrint()))->toBe([]);
});

it('VC-08: el horario dice los días una vez y las dos horas', function () {
    $after = groupPrint(['sessions' => shiftedSessions(['start' => '10:00', 'end' => '11:00'])]);

    expect(GroupFingerprint::diff(groupPrint(), $after))->toBe(['Horario Lu–Vi 9–10 → 10–11']);
});

it('VC-08: si cambian los días dice cada horario completo; las horas con minutos se escriben completas', function () {
    $after = groupPrint(['sessions' => [['day' => 1, 'start' => '09:30', 'end' => '10:30', 'room' => 'CC-01'], ['day' => 3, 'start' => '09:30', 'end' => '10:30', 'room' => 'CC-01']]]);

    expect(GroupFingerprint::diff(groupPrint(), $after))->toBe(['Horario Lu–Vi 9–10 → Lu Mi 9:30–10:30']);
});

it('VC-08: el salón, el cupo, el docente y el espacio dicen de qué a qué', function (array $changes, string $text) {
    expect(GroupFingerprint::diff(groupPrint(), groupPrint($changes)))->toBe([$text]);
})->with([
    'salón' => [['sessions' => shiftedSessions(['room' => 'CC-02'])], 'Salón CC-01 → CC-02'],
    'cupo' => [['capacity' => 35], 'Cupo 30 → 35'],
    'docente' => [['teacher_id' => 't-2', 'teacher' => 'Beto Ruiz'], 'Docente Ana Pérez → Beto Ruiz'],
    'sin docente' => [['teacher_id' => null, 'teacher' => null], 'Docente Ana Pérez → Sin docente'],
    'espacio' => [['space' => 'Sala de cómputo'], 'Espacio Aula → Sala de cómputo'],
]);

it('VC-08: de sin docente a un docente', function () {
    expect(GroupFingerprint::diff(groupPrint(['teacher_id' => null, 'teacher' => null]), groupPrint()))->toBe(['Docente Sin docente → Ana Pérez']);
});

it('VC-08: sin salón antes o después se dice «Sin salón»', function () {
    $without = groupPrint(['sessions' => array_map(fn (array $session): array => [...$session, 'room' => null], groupPrint()['sessions'])]);

    expect(GroupFingerprint::diff($without, groupPrint()))->toBe(['Salón Sin salón → CC-01']);
});

it('VC-08: varios cambios salen uno por renglón y un grupo cancelado solo dice eso', function () {
    expect(GroupFingerprint::diff(groupPrint(), groupPrint(['capacity' => 35, 'space' => 'Laboratorio'])))->toBe(['Cupo 30 → 35', 'Espacio Aula → Laboratorio'])
        ->and(GroupFingerprint::diff(groupPrint(), groupPrint(['canceled' => true, 'capacity' => 99])))->toBe(['Se canceló el grupo A']);
});

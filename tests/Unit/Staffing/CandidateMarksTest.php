<?php

use App\Modules\Scheduling\Validation\ValidationResult;
use App\Modules\Scheduling\Validation\Violation;
use App\Modules\Staffing\Rules\CandidateMarks;

/*
| Las marcas que el validador de Scheduling le pone a un candidato del ranking, por id de regla (reglas-de-negocio.md,
| «Ranking docente (desempate)»): HC-01 y HC-09 lo bajan al bloque final; HC-08 (aviso desde la tarea 1.50) a su bloque
| «Pasan su banda», asignable; el aviso SC-09 solo lo marca.
*/

function candidateViolation(string $rule, bool $hard = true): Violation
{
    return $hard
        ? Violation::hard($rule, "Rompe {$rule}.", 'teacher', 't', 'g')
        : Violation::soft($rule, "Avisa {$rule}.", 'teacher', 't', 'g');
}

it('HC-01 y HC-09 dan choque y no disponible; el aviso HC-08, «sin_horas» (pasa su banda), fuera del bloque final', function () {
    $result = new ValidationResult([candidateViolation('HC-09'), candidateViolation('HC-01'), candidateViolation('HC-08', hard: false)]);
    $marks = CandidateMarks::of($result);

    expect($marks)->toBe(['choque', 'no_disponible', 'sin_horas'])
        ->and(array_values(CandidateMarks::FINAL_TIER))->not->toContain('sin_horas');
});

it('HC-08: con la casilla que cubre sus horas marca además «banda_aceptada»; si algún aviso no está aceptado, no', function () {
    $accepted = Violation::soft('HC-08', 'Pasa su banda.', 'teacher', 't', 'g', ['accepted' => true]);
    $pending = Violation::soft('HC-08', 'Pasa su banda, sin oficio.', 'teacher', 't', 'g2', ['accepted' => false]);

    expect(CandidateMarks::of(new ValidationResult([$accepted])))->toBe(['sin_horas', 'banda_aceptada'])
        ->and(CandidateMarks::of(new ValidationResult([$accepted, $pending])))->toBe(['sin_horas']);
});

it('SC-09: el aviso de traslado justo entre campus da «traslado justo» sin marca del bloque final', function () {
    $marks = CandidateMarks::of(new ValidationResult([candidateViolation('SC-09', hard: false)]));

    expect($marks)->toBe(['traslado_justo'])
        ->and(array_intersect($marks, array_values(CandidateMarks::FINAL_TIER)))->toBe([]);
});

it('SC-09 solo cuenta como aviso y una regla que no conoce no marca', function () {
    expect(CandidateMarks::of(new ValidationResult([candidateViolation('SC-09'), candidateViolation('HC-05')])))->toBe([])
        ->and(CandidateMarks::of(new ValidationResult))->toBe([]);
});

it('HC-24: el aviso de más de 3 materias distintas solo marca al candidato, sin moverlo de bloque', function () {
    $marks = CandidateMarks::of(new ValidationResult([candidateViolation('HC-24', hard: false)]));

    expect($marks)->toBe(['materias_distintas'])
        ->and(array_intersect($marks, [...array_values(CandidateMarks::FINAL_TIER), CandidateMarks::SUBJECT_CAP]))->toBe([]);
});

it('HC-24: con la regla en Bloquea baja al candidato al bloque final con la marca tope_materias', function () {
    $marks = CandidateMarks::of(new ValidationResult([candidateViolation('HC-24', hard: true)]));

    expect($marks)->toBe(['tope_materias'])
        ->and(array_values(CandidateMarks::FINAL_TIER))->not->toContain('tope_materias');
});

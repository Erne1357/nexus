<?php

use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Rules\Constraints\ModalityWindow;
use App\Modules\Scheduling\Validation\RuleGate;
use App\Modules\Scheduling\Validation\ScheduleState;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Scheduling\Validation\Violation;
use Tests\Support\Scheduling\States;

/*
| HC-04: las sesiones deben caer dentro de la ventana de la modalidad del grupo y alinearse a `block_minutes`.
*/

/**
 * @return list<Violation>
 */
function modalityWindowViolationsIn(ScheduleState $state, ValidationScope $scope): array
{
    return [...(new ModalityWindow)->check($state, $scope)];
}

it('HC-04: una sesión en sábado, con una modalidad de lunes a viernes, es un choque duro', function () {
    $state = States::builder()
        ->subject(States::subject('S-A', 'Materia'))
        ->group(States::group('A'))
        ->session('A', 6, '08:00', '10:00')
        ->build();

    $violations = modalityWindowViolationsIn($state, ValidationScope::groups('A'));

    expect($violations)->toHaveCount(1)
        ->and($violations[0])
        ->rule->toBe('HC-04')
        ->subjectType->toBe('group')
        ->subjectId->toBe('A')
        ->groupId->toBe('A')
        ->message->toBe('La sesión del sábado de 8:00 a 10:00 de Materia, grupo A cae fuera de la ventana de la modalidad (lunes a viernes, 7:00 a 21:00).')
        ->and($violations[0]->related)->toMatchArray([
            'day' => 6,
            'starts_at' => '08:00',
            'ends_at' => '10:00',
            'window' => 'lunes a viernes, 7:00 a 21:00',
            'block_minutes' => 60,
        ]);
});

it('HC-04: empezar antes o terminar después de la jornada es un choque', function () {
    $state = States::builder()
        ->group(States::group('A'))
        ->session('A', 1, '06:00', '08:00')
        ->session('A', 2, '20:00', '22:00')
        ->build();

    expect(modalityWindowViolationsIn($state, ValidationScope::groups('A')))->toHaveCount(2);
});

it('HC-04: una sesión que no cae en la cuadrícula de bloques es un choque', function () {
    $state = States::builder()
        ->group(States::group('A'))
        ->session('A', 1, '07:30', '09:00')
        ->session('A', 2, '08:00', '09:30')
        ->build();

    expect(modalityWindowViolationsIn($state, ValidationScope::groups('A')))->toHaveCount(2);
});

it('HC-04: los bordes de la jornada alineados a bloques no violan', function () {
    $state = States::builder()
        ->group(States::group('A'))
        ->session('A', 1, '07:00', '09:00')
        ->session('A', 5, '19:00', '21:00')
        ->build();

    expect(modalityWindowViolationsIn($state, ValidationScope::groups('A')))->toBe([]);
});

it('HC-04: la cuadrícula se cuenta desde el inicio de la jornada de la modalidad', function () {
    $state = States::builder()
        ->profile('PRES', ModalityProfile::fromArray(['day_start' => '07:30', 'block_minutes' => 90, 'day_end' => '19:30']))
        ->group(States::group('A'))
        ->session('A', 1, '07:30', '10:30')
        ->session('A', 2, '09:00', '10:30')
        ->session('A', 3, '08:00', '09:30')
        ->build();

    $violations = modalityWindowViolationsIn($state, ValidationScope::groups('A'));

    expect($violations)->toHaveCount(1)
        ->and($violations[0]->related['day'])->toBe(3);
});

it('HC-04: una modalidad sin bloques de tiempo, un grupo cancelado o fuera del alcance no se revisan', function () {
    $state = States::builder()
        ->profile('TNMV', ModalityProfile::fromArray(['uses_time_blocks' => false]))
        ->group(States::group('A', modality: 'TNMV'))
        ->group(States::group('B', active: false))
        ->group(States::group('C'))
        ->session('A', 6, '05:00', '06:30')
        ->session('B', 6, '05:00', '06:30')
        ->session('C', 6, '05:00', '06:30')
        ->build();

    expect(modalityWindowViolationsIn($state, ValidationScope::groups('A', 'B')))->toBe([])
        ->and(modalityWindowViolationsIn($state, ValidationScope::groups('C')))->toHaveCount(1);
});

it('HC-04: la ventana es la de la modalidad del grupo: con sábado en su perfil, una sesión en sábado no es choque aunque otra modalidad del mismo campus no lo tenga', function () {
    $state = States::builder()
        ->profile('PRES', ModalityProfile::fromArray([]))
        ->profile('EAD', ModalityProfile::fromArray(['days' => [1, 2, 3, 4, 5, 6]]))
        ->group(States::group('A', campus: 'C1', modality: 'EAD'))
        ->group(States::group('B', campus: 'C1'))
        ->session('A', 6, '08:00', '10:00')
        ->session('B', 6, '08:00', '10:00')
        ->build();

    expect(modalityWindowViolationsIn($state, ValidationScope::groups('A')))->toBe([])
        ->and(modalityWindowViolationsIn($state, ValidationScope::groups('B')))->toHaveCount(1);
});

/**
 * @return list<Violation>
 */
function gatedWindowViolations(ScheduleState $state): array
{
    return [...RuleGate::apply($state, (new ModalityWindow)->check($state, ValidationScope::groups('A')))];
}

function windowConfig(string $state): RuleConfig
{
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base']['HC-04'] = $state;

    return RuleConfig::fromSnapshot($snapshot);
}

it('C13: con HC-04 en Avisa, una sesión fuera de la ventana pero dentro de 7:00-22:00 lunes a viernes es aviso', function () {
    $state = States::builder()
        ->profile('PRES', ModalityProfile::fromArray(['day_start' => '07:00', 'day_end' => '14:00']))
        ->group(States::group('A'))
        ->session('A', 1, '15:00', '17:00')
        ->ruleConfig(windowConfig('warns'))
        ->build();

    $violations = gatedWindowViolations($state);

    expect($violations)->toHaveCount(1)
        ->and($violations[0]->severity)->toBe(ConflictSeverity::Soft);
});

it('C13: con HC-04 apagado, salir de 7:00-22:00 sigue siendo choque duro con related.locked', function () {
    $state = States::builder()
        ->group(States::group('A'))
        ->session('A', 1, '06:00', '08:00')
        ->session('A', 6, '08:00', '10:00')
        ->ruleConfig(windowConfig('off'))
        ->build();

    $violations = gatedWindowViolations($state);

    expect($violations)->toHaveCount(2)
        ->and($violations[0]->severity)->toBe(ConflictSeverity::Hard)
        ->and($violations[0]->related['locked'])->toBeTrue()
        ->and($violations[1]->severity)->toBe(ConflictSeverity::Hard);
});

it('C13: una modalidad cuya ventana trae sábado la conserva completa', function () {
    $state = States::builder()
        ->profile('PRES', ModalityProfile::fromArray(['days' => [1, 2, 3, 4, 5, 6]]))
        ->group(States::group('A'))
        ->session('A', 6, '09:00', '11:00')
        ->ruleConfig(windowConfig('off'))
        ->build();

    expect(gatedWindowViolations($state))->toBe([]);
});

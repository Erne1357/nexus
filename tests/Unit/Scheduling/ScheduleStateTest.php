<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Validation\Minutes;
use App\Modules\Scheduling\Validation\SessionCandidate;
use App\Modules\Scheduling\Validation\ValidationResult;
use App\Modules\Scheduling\Validation\Violation;
use Tests\Support\Scheduling\States;

/*
| La foto en memoria que leen las reglas del validador (tarea 3.2) y el resultado que devuelve.
*/

it('indexa las sesiones de los grupos activos por docente, por salón y por modalidad, campus, plan y semestre', function () {
    $state = States::builder()
        ->group(States::group('A', teacher: 'T1', semester: 3))
        ->group(States::group('B', teacher: 'T1', active: false, semester: 3))
        ->group(States::group('C', campus: 'C1', semester: 3))
        ->group(States::group('D', modality: 'EAD', semester: 3))
        ->session('A', 1, '07:00', '09:00', 'R1')
        ->session('B', 1, '07:00', '09:00', 'R1')
        ->build();

    expect($state->teacherSessions('T1'))->toHaveCount(1)
        ->and($state->roomSessions('R1'))->toHaveCount(1)
        ->and($state->sessionsOf('B'))->toHaveCount(1)
        ->and(array_map(fn ($group) => $group->id, $state->groupsOfSemester('PRES', 'C2', 'P1', 3)))->toBe(['A'])
        ->and(array_map(fn ($group) => $group->id, $state->groupsOfSemester('EAD', 'C2', 'P1', 3)))->toBe(['D'])
        ->and($state->semestersOf('PRES', 'C2'))->toBe([['P1', 3]]);
});

it('withSession agrega una candidata o mueve la sesión que reemplaza, sin tocar la foto original', function () {
    $state = States::builder()
        ->group(States::group('A'))
        ->session('A', 1, '07:00', '09:00', 'R1', id: 's1')
        ->build();

    $added = $state->withSession('A', new SessionCandidate(2, '07:00', '09:00', 'R2', SessionKind::Practica));
    $moved = $state->withSession('A', new SessionCandidate(3, '10:00', '11:00', replacesSessionId: 's1'));

    expect($state->sessionsOf('A'))->toHaveCount(1)
        ->and($added->sessionsOf('A'))->toHaveCount(2)
        ->and($added->roomSessions('R2')[0]->kind)->toBe(SessionKind::Practica)
        ->and($moved->sessionsOf('A'))->toHaveCount(1)
        ->and($moved->sessionsOf('A')[0])->day->toBe(3)->start->toBe(600)->end->toBe(660)->id->toBe('s1');
});

it('withTeacher cambia el docente del grupo y reindexa sus sesiones', function () {
    $state = States::builder()
        ->group(States::group('A', teacher: 'T1'))
        ->session('A', 1, '07:00', '09:00')
        ->build();

    $other = $state->withTeacher('A', 'T2');

    expect($other->teacherSessions('T1'))->toBe([])
        ->and($other->teacherSessions('T2'))->toHaveCount(1)
        ->and($state->teacherSessions('T1'))->toHaveCount(1)
        ->and($other->withTeachers([States::teacher('T2', 'Luis')])->teacher('T2')->name)->toBe('Luis');
});

it('sin perfil cargado usa el de omisión y nombra los grupos con su materia', function () {
    $state = States::builder()
        ->subject(States::subject('S-A', 'Cálculo Integral'))
        ->group(States::group('A', code: 'D'))
        ->build();

    expect($state->profile('C2')->days)->toBe([1, 2, 3, 4, 5])
        ->and($state->labelOf('A'))->toBe('Cálculo Integral, grupo D')
        ->and(fn () => $state->groupOrFail('Z'))->toThrow(LogicException::class);
});

it('las horas se comparan en minutos y dos horas contiguas no se empalman', function () {
    expect(Minutes::of('07:30:00'))->toBe(450)
        ->and(Minutes::format(450))->toBe('07:30')
        ->and(Minutes::clock('07:30:00'))->toBe('07:30')
        ->and(Minutes::dayName(6))->toBe('sábado')
        ->and(Minutes::overlap(420, 540, 540, 600))->toBeFalse()
        ->and(Minutes::overlap(420, 540, 480, 600))->toBeTrue();
});

it('escribe las horas para leerlas sin cero a la izquierda, como la semana del editor', function () {
    expect(Minutes::label(420))->toBe('7:00')
        ->and(Minutes::label(13 * 60 + 30))->toBe('13:30')
        ->and(Minutes::label(5))->toBe('0:05')
        ->and(Minutes::labelOf('07:30:00'))->toBe('7:30')
        ->and(States::builder()->group(States::group('A'))->session('A', 1, '07:00', '09:00')->build()->sessionsOf('A')[0]->describe())
        ->toBe('lunes de 7:00 a 9:00');
});

it('el resultado quita las violaciones repetidas y las filtra por regla, grupo y gravedad', function () {
    $hard = Violation::hard('HC-02', 'Ocupado', 'room', 'R1', 'A');
    $soft = Violation::soft('HC-12', 'Faltan horas', 'group', 'B', 'B');

    $result = new ValidationResult([$hard, $hard, $soft]);

    expect($result->violations())->toBe([$hard, $soft])
        ->and($result->hasHard())->toBeTrue()
        ->and($result->forRule('HC-12'))->toBe([$soft])
        ->and($result->forGroup('A'))->toBe([$hard])
        ->and($result->messages())->toBe(['Ocupado', 'Faltan horas'])
        ->and((new ValidationResult([$soft]))->hasHard())->toBeFalse()
        ->and((new ValidationResult)->isEmpty())->toBeTrue()
        ->and($soft->severity)->toBe(ConflictSeverity::Soft);
});

it('withSession y withTeacher dejan los mismos índices que una foto armada desde cero', function () {
    $builder = fn (string $teacher, string $start) => States::builder()
        ->group(States::group('A', teacher: $teacher))
        ->group(States::group('B', teacher: 'T1'))
        ->session('A', 1, $start, '10:00', 'R1', id: 'a1')
        ->session('B', 2, '07:00', '09:00', 'R1', id: 'b1')
        ->build();

    $patched = $builder('T1', '08:00')->withTeacher('A', 'T2')->withSession('A', new SessionCandidate(1, '09:00', '10:00', 'R1', replacesSessionId: 'a1'));
    $fresh = $builder('T2', '09:00');

    expect($patched->teacherSessions('T1'))->toEqual($fresh->teacherSessions('T1'))
        ->and($patched->teacherSessions('T2'))->toEqual($fresh->teacherSessions('T2'))
        ->and($patched->roomSessions('R1'))->toEqualCanonicalizing($fresh->roomSessions('R1'));
});

it('withSessions reemplaza todas las sesiones del grupo: las que no aparecen se quitan y la foto original no cambia', function () {
    $state = States::builder()
        ->group(States::group('A', teacher: 'T1'))
        ->session('A', 1, '07:00', '09:00', 'R1', id: 's1')
        ->session('A', 3, '07:00', '09:00', 'R1', id: 's2')
        ->build();

    $next = $state->withSessions('A', [new SessionCandidate(2, '10:00', '11:00', 'R2', replacesSessionId: 's1')]);

    expect($state->sessionsOf('A'))->toHaveCount(2)
        ->and($next->sessionsOf('A'))->toHaveCount(1)
        ->and($next->sessionsOf('A')[0])->day->toBe(2)->id->toBe('s1')
        ->and($next->teacherSessions('T1'))->toHaveCount(1)
        ->and($next->roomSessions('R1'))->toBe([])
        ->and($next->roomSessions('R2'))->toHaveCount(1);
});

it('HC-03: la foto puede decir en qué semestres del alumno tipo cuenta un grupo, en otros además del suyo o en ninguno', function () {
    $state = States::builder()
        ->group(States::group('A', plan: 'P1'))
        ->group(States::group('B', plan: 'P1'))
        ->group(States::group('C', plan: 'P2'))
        ->group(States::group('D', plan: 'P2', active: false))
        ->typicalStudentSemesters('A', [['PRES', 'C2', 'P1', 1], ['PRES', 'C2', 'P2', 1]])
        ->typicalStudentSemesters('B', [])
        ->typicalStudentSemesters('D', [['PRES', 'C2', 'P2', 1]])
        ->build();

    $ids = fn (array $groups): array => array_map(fn ($group) => $group->id, $groups);

    expect($ids($state->groupsOfSemester('PRES', 'C2', 'P1', 1)))->toBe(['A'])
        ->and($ids($state->groupsOfSemester('PRES', 'C2', 'P2', 1)))->toBe(['A', 'C'])
        ->and($ids($state->withTeacher('A', 'T1')->withSession('C', new SessionCandidate(1, '07:00', '08:00'))->groupsOfSemester('PRES', 'C2', 'P2', 1)))->toBe(['A', 'C']);
});

function configWith(string $rule, RuleState $state): RuleConfig
{
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['base'][$rule] = $state->value;

    return RuleConfig::fromSnapshot($snapshot);
}

it('RC-05: una carga publicada usa su foto congelada y la reabierta usa la viva', function () {
    $state = States::builder()
        ->ruleConfig(configWith('HC-03', RuleState::Blocks))
        ->load('PRES', 'D1', 'L-pub', configWith('HC-03', RuleState::Off))
        ->load('PRES', 'D2', 'L-viva')
        ->build();

    expect($state->ruleConfigFor('L-pub')->stateFor('HC-03'))->toBe(RuleState::Off)
        ->and($state->ruleConfigFor('L-viva')->stateFor('HC-03'))->toBe(RuleState::Blocks)
        ->and($state->ruleConfigFor(null)->stateFor('HC-03'))->toBe(RuleState::Blocks);
});

it('S9: una carga publicada antes de la función usa la configuración de fábrica', function () {
    $state = States::builder()
        ->ruleConfig(configWith('HC-03', RuleState::Blocks))
        ->load('PRES', 'D1', 'L-vieja', RuleConfig::factory())
        ->build();

    expect($state->ruleConfigFor('L-vieja')->stateFor('HC-03'))->toBe(RuleState::Warns);
});

it('sin configuración viva en la foto, ruleConfigFor devuelve la de fábrica', function () {
    expect(States::builder()->build()->ruleConfigFor(null)->stateFor('HC-03'))->toBe(RuleState::Warns);
});

it('loadIdOf e isFrozen salen del departamento que imparte y la modalidad del grupo', function () {
    $state = States::builder()
        ->group(States::group('A', department: 'D1'))
        ->group(States::group('B', department: 'D2'))
        ->group(States::group('C', department: 'D3'))
        ->load('PRES', 'D1', 'L-pub', RuleConfig::factory())
        ->load('PRES', 'D2', 'L-viva')
        ->build();

    expect($state->loadIdOf('A'))->toBe('L-pub')
        ->and($state->isFrozen('A'))->toBeTrue()
        ->and($state->loadIdOf('B'))->toBe('L-viva')
        ->and($state->isFrozen('B'))->toBeFalse()
        ->and($state->loadIdOf('C'))->toBeNull()
        ->and($state->isFrozen('C'))->toBeFalse();
});

it('C5: ruleStateOf toma el más estricto entre las cargas y departamentos de los grupos', function () {
    $state = States::builder()
        ->ruleConfig(configWith('HC-03', RuleState::Blocks))
        ->group(States::group('A', department: 'D1'))
        ->group(States::group('B', department: 'D2'))
        ->load('PRES', 'D1', 'L-pub', configWith('HC-03', RuleState::Off))
        ->load('PRES', 'D2', 'L-viva')
        ->build();

    expect($state->ruleStateOf('HC-03', $state->groupOrFail('A')))->toBe(RuleState::Off)
        ->and($state->ruleStateOf('HC-03', $state->groupOrFail('B')))->toBe(RuleState::Blocks)
        ->and($state->ruleStateOf('HC-03', $state->groupOrFail('A'), $state->groupOrFail('B')))->toBe(RuleState::Blocks);
});

it('C5: con la carga de A apagada y la de B viva en Avisa, manda el más estricto', function () {
    $state = States::builder()
        ->group(States::group('A', department: 'D1'))
        ->group(States::group('B', department: 'D2'))
        ->load('PRES', 'D1', 'L-pub', configWith('HC-03', RuleState::Off))
        ->load('PRES', 'D2', 'L-viva')
        ->build();

    expect($state->ruleStateForGroups('HC-03', ['A']))->toBe(RuleState::Off)
        ->and($state->ruleStateForGroups('HC-03', ['A', 'B']))->toBe(RuleState::Warns);
});

it('S8: ruleStateForGroups cuenta el departamento extra', function () {
    $snapshot = RuleConfig::factory()->snapshot();
    $snapshot['departments']['D9']['HC-10'] = 'off';
    $relaxed = RuleConfig::fromSnapshot($snapshot);

    $state = States::builder()
        ->ruleConfig($relaxed)
        ->group(States::group('A', department: 'D1'))
        ->build();

    expect($state->ruleStateForGroups('HC-10', ['A']))->toBe(RuleState::Blocks)
        ->and($state->ruleStateForGroups('HC-10', ['A'], ['D9']))->toBe(RuleState::Blocks)
        ->and($state->ruleStateForGroups('HC-10', [], ['D9']))->toBe(RuleState::Off);
});

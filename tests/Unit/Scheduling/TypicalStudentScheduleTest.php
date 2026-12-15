<?php

use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Rules\ConflictParameters;
use App\Modules\Scheduling\Rules\Constraints\TypicalStudentSchedule;
use App\Modules\Scheduling\Validation\ScheduleState;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Scheduling\Validation\Violation;
use Tests\Support\Scheduling\States;

/*
| HC-03: dos grupos de materias del mismo semestre reticular del mismo plan y campus no deben empalmarse si son los
| únicos grupos de esas materias para esa carrera: el alumno tipo debe tener al menos una combinación sin empalme.
*/

/**
 * @return list<Violation>
 */
function typicalStudentViolations(ScheduleState $state, ValidationScope $scope): array
{
    return [...(new TypicalStudentSchedule)->check($state, $scope)];
}

it('HC-03: dos materias de un solo grupo que se empalman en el mismo semestre dan un choque duro en cada grupo', function () {
    $state = States::builder()
        ->subject(States::subject('CAL', 'Cálculo Diferencial'))
        ->subject(States::subject('QUI', 'Química'))
        ->group(States::group('A', subject: 'CAL', semester: 1, code: 'B'))
        ->group(States::group('B', subject: 'QUI', semester: 1, code: 'C'))
        ->session('A', 1, '08:00', '10:00')
        ->session('B', 1, '09:00', '11:00')
        ->build();

    $violations = typicalStudentViolations($state, ValidationScope::groups('A'));

    expect($violations)->toHaveCount(2)
        ->and(array_map(fn (Violation $violation): ?string => $violation->groupId, $violations))->toBe(['A', 'B'])
        ->and($violations[0])
        ->rule->toBe('HC-03')
        ->subjectType->toBe('group')
        ->subjectId->toBe('A')
        ->message->toBe('Se empalma con Química, grupo C el lunes de 9:00 a 11:00, la única opción de su materia en el semestre 1: el alumno tipo no puede llevar las dos.')
        ->and($violations[0]->related)->toMatchArray(['study_plan_id' => 'P1', 'semester' => 1, 'other_group_id' => 'B', 'session_id' => 'A-0', 'other_session_id' => 'B-0'])
        ->and($violations[1]->related)->toMatchArray(['other_group_id' => 'A', 'session_id' => 'B-0', 'other_session_id' => 'A-0']);
});

it('HC-03: si la materia tiene otro grupo que no choca, el alumno tipo tiene combinación', function () {
    $state = States::builder()
        ->group(States::group('A', subject: 'CAL'))
        ->group(States::group('A2', subject: 'CAL'))
        ->group(States::group('B', subject: 'QUI'))
        ->session('A', 1, '08:00', '10:00')
        ->session('A2', 2, '08:00', '10:00')
        ->session('B', 1, '09:00', '11:00')
        ->build();

    expect(typicalStudentViolations($state, ValidationScope::load($state, 'PRES')))->toBe([]);
});

it('HC-03: otro semestre, otro plan, otro campus, otra modalidad, un grupo cancelado o uno sin sesiones no cuentan', function () {
    $state = States::builder()
        ->group(States::group('A', subject: 'CAL'))
        ->group(States::group('B', subject: 'QUI', semester: 2))
        ->group(States::group('C', subject: 'FIS', plan: 'P2'))
        ->group(States::group('D', subject: 'ETI', campus: 'C1'))
        ->group(States::group('E', subject: 'ALG', active: false))
        ->group(States::group('F', subject: 'PRO'))
        ->group(States::group('G', subject: 'MAT', modality: 'EAD'))
        ->session('A', 1, '08:00', '10:00')
        ->session('B', 1, '08:00', '10:00')
        ->session('C', 1, '08:00', '10:00')
        ->session('D', 1, '08:00', '10:00')
        ->session('E', 1, '08:00', '10:00')
        ->session('G', 1, '08:00', '10:00')
        ->build();

    expect(typicalStudentViolations($state, ValidationScope::groups('A', 'B', 'C', 'D', 'E', 'F', 'G')))->toBe([]);
});

it('HC-03: sin choques de grupos únicos pero sin combinación, marca los grupos de las materias que se estorban', function () {
    $state = States::builder()
        ->subject(States::subject('A', 'Álgebra'))
        ->subject(States::subject('B', 'Biología'))
        ->subject(States::subject('C', 'Cálculo'))
        ->group(States::group('a1', subject: 'A'))
        ->group(States::group('a2', subject: 'A'))
        ->group(States::group('b1', subject: 'B'))
        ->group(States::group('b2', subject: 'B'))
        ->group(States::group('c1', subject: 'C'))
        ->session('a1', 1, '07:00', '08:00')
        ->session('a2', 1, '08:00', '09:00')
        ->session('b1', 1, '07:00', '08:00')
        ->session('b2', 1, '08:00', '09:00')
        ->session('c1', 1, '07:00', '09:00')
        ->build();

    $violations = typicalStudentViolations($state, ValidationScope::groups('c1'));

    expect(array_map(fn (Violation $violation): ?string => $violation->groupId, $violations))->toEqualCanonicalizing(['b1', 'b2', 'c1'])
        ->and($violations[0]->message)->toBe('En el semestre 1 el alumno tipo no tiene una combinación sin empalmes entre Biología y Cálculo.')
        ->and($violations[0]->related['subjects'])->toEqualCanonicalizing(['B', 'C'])
        ->and($violations[0]->related['groups'])->toEqualCanonicalizing(['b1', 'b2', 'c1']);
});

it('HC-03: solo revisa los semestres de los grupos del alcance', function () {
    $state = States::builder()
        ->group(States::group('A', subject: 'CAL', semester: 3))
        ->group(States::group('B', subject: 'QUI', semester: 3))
        ->group(States::group('C', subject: 'FIS', semester: 4))
        ->session('A', 1, '08:00', '10:00')
        ->session('B', 1, '08:00', '10:00')
        ->build();

    expect(typicalStudentViolations($state, ValidationScope::groups('C')))->toBe([])
        ->and(typicalStudentViolations($state, ValidationScope::groups('B')))->toHaveCount(2);
});

it('HC-03 sigue por campus dentro de la carga de una modalidad (MS10): el grupo de C1 no le sirve al alumno tipo de C2', function () {
    $state = States::builder()
        ->subject(States::subject('CAL', 'Cálculo Diferencial'))
        ->subject(States::subject('QUI', 'Química'))
        ->group(States::group('A', subject: 'CAL', campus: 'C2', code: 'B'))
        ->group(States::group('A1', subject: 'CAL', campus: 'C1', code: 'E'))
        ->group(States::group('B', subject: 'QUI', campus: 'C2', code: 'C'))
        ->session('A', 1, '08:00', '10:00')
        ->session('A1', 2, '08:00', '10:00')
        ->session('B', 1, '09:00', '11:00')
        ->build();

    $violations = typicalStudentViolations($state, ValidationScope::load($state, 'PRES'));

    expect(array_map(fn (Violation $violation): ?string => $violation->groupId, $violations))->toEqualCanonicalizing(['A', 'B'])
        ->and(array_column(array_map(fn (Violation $violation): array => $violation->related, $violations), 'other_group_id'))->not->toContain('A1');
});

it('HC-03: dos grupos de la misma instancia de un paquete que se empalman dan un choque duro en cada uno, aunque la materia tenga otro grupo', function () {
    $state = States::builder()
        ->subject(States::subject('CAL', 'Cálculo Diferencial'))
        ->subject(States::subject('QUI', 'Química'))
        ->group(States::group('A', subject: 'CAL', code: 'B', package: 'PK', packageNumber: 2))
        ->group(States::group('A-otro', subject: 'CAL', code: 'Z'))
        ->group(States::group('B', subject: 'QUI', code: 'C', package: 'PK', packageNumber: 2))
        ->session('A', 1, '07:00', '09:00')
        ->session('A-otro', 3, '07:00', '09:00')
        ->session('B', 1, '08:00', '10:00')
        ->build();

    $violations = typicalStudentViolations($state, ValidationScope::groups('A'));

    expect($violations)->toHaveCount(2)
        ->and(array_map(fn (Violation $violation): ?string => $violation->groupId, $violations))->toBe(['A', 'B'])
        ->and($violations[0])
        ->rule->toBe('HC-03')
        ->message->toBe('Paquete #2 en C2: Cálculo Diferencial, grupo B se empalma con Química, grupo C el lunes de 8:00 a 10:00; los alumnos del paquete no pueden llevar las dos.')
        ->and($violations[0]->related)->toMatchArray(['package_id' => 'PK', 'package_number' => 2, 'other_group_id' => 'B']);
});

it('HC-03: instancias distintas del paquete, otro campus o un grupo cancelado no chocan entre sí', function () {
    $state = States::builder()
        ->subject(States::subject('CAL', 'Cálculo Diferencial'))
        ->subject(States::subject('QUI', 'Química'))
        ->group(States::group('A', subject: 'CAL', package: 'PK', packageNumber: 1))
        ->group(States::group('B', subject: 'QUI', semester: 2, package: 'PK', packageNumber: 2))
        ->group(States::group('C', subject: 'QUI', campus: 'C1', package: 'PK', packageNumber: 1))
        ->group(States::group('D', subject: 'QUI', active: false, package: 'PK', packageNumber: 1))
        ->session('A', 1, '07:00', '09:00')
        ->session('B', 1, '07:00', '09:00')
        ->session('C', 1, '07:00', '09:00')
        ->session('D', 1, '07:00', '09:00')
        ->build();

    expect(typicalStudentViolations($state, ValidationScope::groups('A', 'B', 'C')))->toBe([]);
});

it('HC-03: el choque de paquete se reporta una vez por lado aunque los dos grupos estén en el alcance', function () {
    $state = States::builder()
        ->subject(States::subject('CAL'))
        ->subject(States::subject('QUI'))
        ->group(States::group('A', subject: 'CAL', package: 'PK', packageNumber: 1))
        ->group(States::group('B', subject: 'QUI', semester: 2, package: 'PK', packageNumber: 1))
        ->session('A', 1, '07:00', '09:00')
        ->session('B', 1, '08:00', '10:00')
        ->build();

    expect(typicalStudentViolations($state, ValidationScope::groups('A', 'B')))->toHaveCount(2);
});

it('HC-03: un par que es alumno tipo por plan y misma instancia de paquete se reporta una sola vez por lado', function () {
    $state = States::builder()
        ->subject(States::subject('CAL'))
        ->subject(States::subject('QUI'))
        ->group(States::group('A', subject: 'CAL', package: 'PK', packageNumber: 1))
        ->group(States::group('B', subject: 'QUI', package: 'PK', packageNumber: 1))
        ->session('A', 1, '07:00', '09:00')
        ->session('B', 1, '08:00', '10:00')
        ->build();

    $violations = typicalStudentViolations($state, ValidationScope::groups('A', 'B'));

    expect($violations)->toHaveCount(2)
        ->and(array_map(fn (Violation $violation): ?string => $violation->groupId, $violations))->toBe(['A', 'B']);
});

function typicalStudentConfig(array $params): RuleConfig
{
    return RuleConfig::fromSnapshot(['version' => RuleConfig::SNAPSHOT_VERSION, 'params' => $params]);
}

it('HC-03: con «solo grupos únicos» en no, un empalme se reporta aunque la materia tenga otro grupo sin empalme', function () {
    $build = fn (bool $uniqueOnly) => States::builder()
        ->ruleConfig(typicalStudentConfig([ConflictParameters::TYPICAL_STUDENT_UNIQUE_ONLY_SETTING => $uniqueOnly]))
        ->subject(States::subject('CAL', 'Cálculo'))
        ->subject(States::subject('QUI', 'Química'))
        ->group(States::group('A1', subject: 'CAL', semester: 1))
        ->group(States::group('A2', subject: 'CAL', semester: 1))
        ->group(States::group('B1', subject: 'QUI', semester: 1))
        ->session('A1', 1, '07:00', '09:00')
        ->session('A2', 2, '07:00', '09:00')
        ->session('B1', 1, '08:00', '10:00')
        ->build();

    $scope = fn (ScheduleState $state): ValidationScope => ValidationScope::groups('A1', 'B1');
    $with = $build(true);
    $without = $build(false);
    $violations = typicalStudentViolations($without, $scope($without));

    expect(typicalStudentViolations($with, $scope($with)))->toBe([])
        ->and(array_map(fn (Violation $violation): ?string => $violation->groupId, $violations))->toBe(['A1', 'B1'])
        ->and($violations[0]->related)->toMatchArray(['other_group_id' => 'B1'])
        ->and($violations[0]->message)->toContain('aunque su materia tiene otros grupos');
});

it('HC-03: con «incluye paquetes de primer semestre» en no, los grupos de un mismo paquete que se empalman no dan choque', function () {
    $build = fn (bool $packages) => States::builder()
        ->ruleConfig(typicalStudentConfig([ConflictParameters::TYPICAL_STUDENT_PACKAGES_SETTING => $packages]))
        ->group(States::group('A', subject: 'CAL', semester: 2, package: 'PK1', packageNumber: 1))
        ->group(States::group('B', subject: 'QUI', semester: 3, package: 'PK1', packageNumber: 1))
        ->session('A', 1, '08:00', '10:00')
        ->session('B', 1, '09:00', '11:00')
        ->build();

    $on = $build(true);
    $off = $build(false);

    expect(typicalStudentViolations($on, ValidationScope::groups('A', 'B')))->toHaveCount(2)
        ->and(typicalStudentViolations($off, ValidationScope::groups('A', 'B')))->toBe([]);
});

it('HC-03: un semestre con cargas de configuración distinta usa la más estricta, sin importar el orden de los grupos', function () {
    $strict = typicalStudentConfig([ConflictParameters::TYPICAL_STUDENT_UNIQUE_ONLY_SETTING => false]);
    $lenient = typicalStudentConfig([ConflictParameters::TYPICAL_STUDENT_UNIQUE_ONLY_SETTING => true]);
    $build = fn (array $order) => (function () use ($strict, $lenient, $order) {
        $builder = States::builder()
            ->load('PRES', 'D1', 'L1', $lenient)
            ->load('PRES', 'D2', 'L2', $strict)
            ->subject(States::subject('CAL', 'Cálculo'))
            ->subject(States::subject('QUI', 'Química'));
        $groups = [
            'A1' => States::group('A1', subject: 'CAL', semester: 1, department: 'D1'),
            'A2' => States::group('A2', subject: 'CAL', semester: 1, department: 'D1'),
            'B1' => States::group('B1', subject: 'QUI', semester: 1, department: 'D2'),
        ];

        foreach ($order as $id) {
            $builder->group($groups[$id]);
        }

        return $builder->session('A1', 1, '07:00', '09:00')->session('A2', 2, '07:00', '09:00')->session('B1', 1, '08:00', '10:00')->build();
    })();

    foreach ([['A1', 'A2', 'B1'], ['B1', 'A1', 'A2']] as $order) {
        $state = $build($order);

        expect(array_map(fn (Violation $violation): ?string => $violation->groupId, typicalStudentViolations($state, ValidationScope::groups('A1', 'B1'))))->toBe(['A1', 'B1']);
    }
});

<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Rules\Constraints\DistinctSubjects;
use App\Modules\Scheduling\Validation\RuleGate;
use App\Modules\Scheduling\Validation\ScheduleState;
use App\Modules\Scheduling\Validation\ScheduleStateBuilder;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Scheduling\Validation\Violation;
use Tests\Support\Scheduling\States;

/*
| HC-24 (arts. 155 y 156 del Reglamento docente; confirmado el 14 de diciembre de 2026): un docente de carrera o de
| asignatura no imparte más de 3 materias distintas, contadas por clave TecNM, de todos los campus y modalidades y sin
| las que no suman horas (PL-02). De fábrica avisa.
*/

/**
 * @return list<Violation>
 */
function distinctSubjectsIn(ScheduleState $state, ValidationScope $scope): array
{
    return [...(new DistinctSubjects)->check($state, $scope)];
}

/**
 * Un docente y un grupo por cada clave indicada (la clave es la de la materia).
 *
 * @param  list<string>  $codes
 */
function distinctSubjectsBuilder(array $codes, bool $limits = true, string $campus = 'C2', string $modality = 'PRES'): ScheduleStateBuilder
{
    $builder = States::builder()->teacher(States::teacher('T1', 'Ana Pérez', limitsSubjects: $limits));

    foreach ($codes as $index => $code) {
        $builder->subject(States::subject("S{$index}", code: $code))
            ->group(States::group("G{$index}", teacher: 'T1', subject: "S{$index}", campus: $campus, modality: $modality));
    }

    return $builder;
}

it('HC-24: cuatro materias distintas de un docente de carrera dan un aviso en cada uno de sus grupos', function () {
    $violations = distinctSubjectsIn(distinctSubjectsBuilder(['ACF-0901', 'ACF-0902', 'ACF-0903', 'ACF-0904'])->build(), ValidationScope::teacher('T1'));

    expect($violations)->toHaveCount(4)
        ->and($violations[0])
        ->rule->toBe('HC-24')
        ->severity->toBe(ConflictSeverity::Soft)
        ->subjectType->toBe('teacher')
        ->subjectId->toBe('T1')
        ->message->toContain('4 materias distintas')->toContain('arts. 155 y 156')->toContain('ACF-0901, ACF-0902, ACF-0903, ACF-0904')
        ->and($violations[0]->related)->toMatchArray(['distinct_subjects' => 4, 'max' => 3, 'subject_codes' => ['ACF-0901', 'ACF-0902', 'ACF-0903', 'ACF-0904']])
        ->and(array_map(fn (Violation $violation): ?string => $violation->groupId, $violations))->toBe(['G0', 'G1', 'G2', 'G3']);
});

it('HC-24: un grupo del alcance solo reporta su propio grupo', function () {
    $violations = distinctSubjectsIn(distinctSubjectsBuilder(['A-1', 'A-2', 'A-3', 'A-4'])->build(), ValidationScope::groups('G2'));

    expect($violations)->toHaveCount(1)->and($violations[0]->groupId)->toBe('G2');
});

it('HC-24: tres materias distintas o menos no dan nada', function () {
    expect(distinctSubjectsIn(distinctSubjectsBuilder(['A-1', 'A-2', 'A-3'])->build(), ValidationScope::teacher('T1')))->toBe([]);
});

it('HC-24: varios grupos de la misma materia cuentan una vez', function () {
    $builder = distinctSubjectsBuilder(['A-1', 'A-2', 'A-3']);

    foreach (['X', 'Y'] as $extra) {
        $builder->group(States::group($extra, teacher: 'T1', subject: 'S0'));
    }

    expect(distinctSubjectsIn($builder->build(), ValidationScope::teacher('T1')))->toBe([]);
});

it('HC-24: la misma clave TecNM en dos materias (dos planes) cuenta una vez', function () {
    $builder = States::builder()->teacher(States::teacher('T1', 'Ana Pérez', limitsSubjects: true));

    foreach ([['S-A', 'ACF-0901'], ['S-B', 'acf-0901 '], ['S-C', 'ACF-0902'], ['S-D', 'ACF-0903']] as [$id, $code]) {
        $builder->subject(States::subject($id, code: $code))->group(States::group("G-{$id}", teacher: 'T1', subject: $id));
    }

    expect(distinctSubjectsIn($builder->build(), ValidationScope::teacher('T1')))->toBe([]);
});

it('HC-24: las materias que no suman horas (PL-02) no cuentan', function () {
    $builder = distinctSubjectsBuilder(['A-1', 'A-2', 'A-3']);
    $builder->subject(States::subject('TUT', code: 'TUT-01', countsTeacherHours: false))
        ->group(States::group('GT', teacher: 'T1', subject: 'TUT'));

    expect(distinctSubjectsIn($builder->build(), ValidationScope::teacher('T1')))->toBe([]);
});

it('HC-24: cuenta los grupos de todos los campus y modalidades del docente', function () {
    $builder = States::builder()->teacher(States::teacher('T1', 'Ana Pérez', limitsSubjects: true));

    foreach ([['S0', 'C1', 'PRES'], ['S1', 'C2', 'PRES'], ['S2', 'C1', 'EAD'], ['S3', 'C2', 'EAD']] as [$id, $campus, $modality]) {
        $builder->subject(States::subject($id, code: "K-{$id}"))->group(States::group("G{$id}", teacher: 'T1', subject: $id, campus: $campus, modality: $modality));
    }

    expect(distinctSubjectsIn($builder->build(), ValidationScope::teacher('T1')))->toHaveCount(4);
});

it('HC-24: no aplica a honorarios, plaza administrativa ni a quien no tiene plaza docente', function () {
    $state = distinctSubjectsBuilder(['A-1', 'A-2', 'A-3', 'A-4', 'A-5', 'A-6'], limits: false)->build();

    expect(distinctSubjectsIn($state, ValidationScope::teacher('T1')))->toBe([]);
});

it('HC-24: no cuenta los grupos cancelados', function () {
    $builder = distinctSubjectsBuilder(['A-1', 'A-2', 'A-3']);
    $builder->subject(States::subject('OLD', code: 'A-4'))->group(States::group('GX', teacher: 'T1', subject: 'OLD', active: false));

    expect(distinctSubjectsIn($builder->build(), ValidationScope::teacher('T1')))->toBe([]);
});

it('HC-24: con la regla en Bloquea es choque duro y, por su candado (arts. 155 y 156), no se puede apagar', function () {
    $codes = ['A-1', 'A-2', 'A-3', 'A-4'];
    $with = fn (string $state) => distinctSubjectsBuilder($codes)
        ->ruleConfig(RuleConfig::fromSnapshot(['version' => RuleConfig::SNAPSHOT_VERSION, 'base' => ['HC-24' => $state]]))
        ->build();

    $blocks = distinctSubjectsIn($with('blocks'), ValidationScope::teacher('T1'));

    expect($blocks)->toHaveCount(4)
        ->and($blocks[0]->severity)->toBe(ConflictSeverity::Hard)
        ->and(distinctSubjectsIn($with('off'), ValidationScope::teacher('T1')))->toHaveCount(4);
});

it('HC-24: de fábrica es Avisa y el catálogo la deja con candado del art. 155 o 156', function () {
    $definition = ConflictRuleCatalog::get('HC-24');

    expect($definition->defaultState)->toBe(RuleState::Warns)
        ->and($definition->lock?->guidelineArticle)->toStartWith('reglamento-docente-tecnm#art-15');
});

it('HC-24: con grupos de dos departamentos, Avisa en uno y Bloquea en otro, todos sus grupos son choque duro y el RuleGate no los relaja (C5)', function () {
    $builder = States::builder()->teacher(States::teacher('T1', 'Ana Pérez', limitsSubjects: true))
        ->ruleConfig(RuleConfig::fromSnapshot([
            'version' => RuleConfig::SNAPSHOT_VERSION,
            'base' => ['HC-24' => 'warns'],
            'departments' => ['D1' => ['HC-24' => 'warns'], 'D2' => ['HC-24' => 'blocks']],
        ]));

    foreach (['D1', 'D1', 'D2', 'D2'] as $index => $department) {
        $builder->subject(States::subject("S{$index}", code: "K-{$index}"))
            ->group(States::group("G{$index}", teacher: 'T1', subject: "S{$index}", department: $department));
    }

    $state = $builder->build();
    $violations = distinctSubjectsIn($state, ValidationScope::teacher('T1'));
    $gated = [...RuleGate::apply($state, $violations)];

    expect($violations)->toHaveCount(4)
        ->and(array_map(fn (Violation $violation): ConflictSeverity => $violation->severity, $violations))->each->toBe(ConflictSeverity::Hard)
        ->and($gated)->toHaveCount(4)
        ->and(array_map(fn (Violation $violation): ConflictSeverity => $violation->severity, $gated))->each->toBe(ConflictSeverity::Hard);
});

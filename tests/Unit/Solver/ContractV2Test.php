<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Solver\Contract\ContractException;
use App\Modules\Solver\Contract\OuterWindow;
use App\Modules\Solver\Contract\RuleSettings;
use App\Modules\Solver\Contract\RuleWarning;
use App\Modules\Solver\Contract\SolverInput;
use App\Modules\Solver\Contract\SolverOutput;
use App\Modules\Solver\Engines\CpSat\CpSatEngine;
use App\Modules\Solver\Queries\NewGroupSlotQuery;

/**
 * @return array<string, mixed>
 */
function contractV2Fixture(string $name): array
{
    return json_decode(file_get_contents(__DIR__.'/../../Fixtures/solver/v2/tiny/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
}

it('contrato v2: lee las versiones 1 y 2 y rechaza la 3', function () {
    $v1 = json_decode(file_get_contents(__DIR__.'/../../Fixtures/solver/v1/tiny/input.json'), true, flags: JSON_THROW_ON_ERROR);

    expect(SolverInput::fromArray($v1)->version)->toBe(1)
        ->and(SolverInput::fromArray(contractV2Fixture('input'))->version)->toBe(2)
        ->and(SolverInput::VERSION)->toBe(2);

    SolverInput::fromArray([...contractV2Fixture('input'), 'version' => 3]);
})->throws(ContractException::class, 'se soporta 1 o 2');

it('contrato v2: una entrada v1 deriva los estados de hard_rules', function () {
    $data = json_decode(file_get_contents(__DIR__.'/../../Fixtures/solver/v1/tiny/input.json'), true, flags: JSON_THROW_ON_ERROR);
    $data['hard_rules'] = ['HC-01', 'HC-02'];
    $rules = SolverInput::fromArray($data)->rules();

    expect($rules->stateOf('HC-01'))->toBe(RuleState::Blocks)
        ->and($rules->stateOf('HC-05'))->toBe(RuleState::Off);
});

it('RC-02: el departamento más estricto manda', function () {
    $rules = SolverInput::fromArray(contractV2Fixture('input'))->rules();

    // Base de HC-09 en Avisa; d1 la apaga y d2 no tiene excepción (hereda Avisa).
    $rules = new RuleSettings(['HC-09' => RuleState::Warns], ['d1' => ['HC-09' => RuleState::Off], 'd2' => ['HC-09' => RuleState::Blocks]]);

    expect($rules->stateOf('HC-09'))->toBe(RuleState::Warns)
        ->and($rules->stateOf('HC-09', ['d1']))->toBe(RuleState::Off)
        ->and($rules->stateOf('HC-09', ['d3']))->toBe(RuleState::Warns)
        ->and($rules->stateOf('HC-09', ['d1', 'd3']))->toBe(RuleState::Warns)
        ->and($rules->stateOf('HC-09', ['d1', 'd2']))->toBe(RuleState::Blocks);
});

it('RC-03: HC-01 y HC-02 no admiten avisa', function (string $rule) {
    $data = contractV2Fixture('input');
    $data['rule_states'][$rule] = 'warns';

    try {
        SolverInput::fromArray($data);
    } catch (ContractException $e) {
        expect($e->getMessage())->toContain("rule_states.{$rule}")->and($e->getMessage())->toContain('físico');

        return;
    }

    $this->fail('debió rechazar warns');
})->with(['HC-01', 'HC-02']);

it('contrato v2: el peso de aviso va de 0 a 100 y vale 50 de fábrica', function () {
    $data = contractV2Fixture('input');
    $rules = SolverInput::fromArray($data)->rules();

    expect($rules->warnWeight('HC-05'))->toBe(70)
        ->and($rules->warnWeight('HC-09'))->toBe(50);

    $data['warn_weights']['HC-05'] = 101;
    expect(fn () => SolverInput::fromArray($data))->toThrow(ContractException::class, 'warn_weights.HC-05');
});

it('contrato v2: viaja y vuelve igual (round trip)', function () {
    $data = contractV2Fixture('input');
    $input = SolverInput::fromArray($data);

    expect($input->toArray())->toBe($data)
        ->and($input->rules()->capacityOveragePercent)->toBe(10)
        ->and($input->rules()->practiceSpaceTypes)->toBe(['laboratorio', 'taller'])
        ->and($input->outerWindow)->toEqual(new OuterWindow('07:00', '22:00', [1, 2, 3, 4, 5]));
});

it('contrato v2: la ventana exterior vale de fábrica y rechaza fin anterior al inicio', function () {
    expect(OuterWindow::fromArray([]))->toEqual(new OuterWindow);

    OuterWindow::fromArray(['day_start' => '22:00', 'day_end' => '07:00']);
})->throws(ContractException::class, 'day_end');

it('contrato v2: la salida acepta warnings y los omite vacíos', function () {
    $data = contractV2Fixture('output');
    expect(SolverOutput::fromArray($data)->toArray())->not->toHaveKey('warnings');

    $data['warnings'] = [['rule' => 'HC-05', 'group_ids' => ['g1'], 'message' => 'Grupo de 32 en salón de 30.', 'room_id' => 'r1']];
    $output = SolverOutput::fromArray($data);

    expect($output->warnings)->toEqual([new RuleWarning('HC-05', ['g1'], 'Grupo de 32 en salón de 30.', null, 'r1')])
        ->and($output->toArray())->toEqual($data);
});

it('contrato v2: una copia del input no pierde los estados', function () {
    $input = SolverInput::fromArray(contractV2Fixture('input'));

    $copy = (new ReflectionMethod(CpSatEngine::class, 'copy'))->invoke((new ReflectionClass(CpSatEngine::class))->newInstanceWithoutConstructor(), $input, 5, []);
    expect($copy->ruleSettings)->toBe($input->ruleSettings)->and($copy->outerWindow)->toBe($input->outerWindow);

    $query = (new ReflectionClass(NewGroupSlotQuery::class))->newInstanceWithoutConstructor();
    $virtual = $input->groups[0];
    $only = (new ReflectionMethod(NewGroupSlotQuery::class, 'withOnlyMovable'))->invoke($query, $input, $virtual, []);
    expect($only->ruleSettings)->toBe($input->ruleSettings)->and($only->outerWindow)->toBe($input->outerWindow)
        ->and($only->version)->toBe(2);
});

it('contrato v2: una v2 sin llaves de estados sobrevive al round trip y deriva de hard_rules', function () {
    $data = contractV2Fixture('input');
    foreach (['rule_states', 'department_rule_states', 'warn_weights', 'rule_params'] as $key) {
        unset($data[$key]);
    }
    $data['hard_rules'] = ['HC-01', 'HC-05'];

    $input = SolverInput::fromArray($data);
    $again = SolverInput::fromArray($input->toArray());

    expect($again->version)->toBe(2)
        ->and($again->rules()->stateOf('HC-05'))->toBe(RuleState::Blocks)
        ->and($again->rules()->stateOf('HC-03'))->toBe(RuleState::Off);
});

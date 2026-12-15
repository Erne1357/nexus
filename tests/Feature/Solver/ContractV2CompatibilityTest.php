<?php

use App\Modules\Solver\Contract\SolverInput;
use App\Modules\Solver\Engines\CpSat\CpSatClient;
use App\Modules\Solver\Engines\CpSat\SolverServiceUnavailable;
use Illuminate\Support\Facades\Http;

/*
| Compatibilidad de despliegue del contrato v2 (SV-08; docs/operacion/motor.md): el servicio Python entiende v1 y v2 y se
| despliega antes que PHP. Si PHP manda v2 a un servicio que solo anuncia v1, la corrida falla con un mensaje claro en
| vez de un 422 por campos desconocidos.
*/

it('SV-08: el cliente distingue un servicio caído de uno que no anuncia la versión del contrato', function () {
    $client = new CpSatClient('http://solver.test', 'secreto-de-prueba');
    $ok = ['status' => 'ok', 'version' => '1.0.0', 'runs_in_progress' => 0];

    Http::fake(['solver.test/health' => Http::sequence()
        ->push([...$ok, 'contract_versions' => [1, 2]])
        ->push([...$ok, 'contract_versions' => [1]])
        ->push(['status' => 'error'], 500)
        ->pushFailedConnection()]);

    expect($client->healthProblem())->toBeNull()
        ->and($client->healthProblem())->toBe('contract')
        ->and($client->healthProblem())->toBe('unreachable')
        ->and($client->healthProblem())->toBe('unreachable');
});

it('SV-08: el mensaje de una versión no anunciada pide desplegar primero el servicio', function () {
    expect(SolverServiceUnavailable::contractVersion()->getMessage())
        ->toBe('El servicio del motor no entiende la versión '.SolverInput::VERSION.' del contrato: despliega primero el servicio.');
});

it('contrato v2: una entrada v1 sigue siendo válida para el mismo servicio (se despliega Python antes que PHP)', function () {
    $data = json_decode(file_get_contents(__DIR__.'/../../Fixtures/solver/v1/tiny/input.json'), true, flags: JSON_THROW_ON_ERROR);

    expect(SolverInput::fromArray($data)->version)->toBe(1)
        ->and(SolverInput::SUPPORTED_VERSIONS)->toContain(1, 2);
});

it('contrato v2: el fixture v2 trae los campos nuevos que el modelo de pydantic lee (services/solver/tests/test_contract_v2.py)', function () {
    $data = json_decode(file_get_contents(__DIR__.'/../../Fixtures/solver/v2/warns/input.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($data['version'])->toBe(2)
        ->and($data['rule_states']['HC-09'])->toBe('warns')
        ->and(SolverInput::fromArray($data)->toArray())->toBe($data);
});

<?php

use App\Modules\Core\Actions\DataPackages\ApplyDataPackage;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\Enums\ProcedureState;
use App\Modules\Core\Models\DataPackageRun;
use App\Modules\Core\Models\User;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Procedures\StoredProcedure;
use App\Modules\Core\Queries\StoredProcedureStatusQuery;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Yaml\Yaml;

/*
| Procedimientos almacenados de las cargas masivas (ADR-0044, tarea 1.230): su código llega en un paquete de datos con la
| operación `core.stored_procedure` y solo entra si coincide con la huella del catálogo. El procedimiento es de prueba.
*/

const PROCEDURE_SQL = "create or replace function sp.fixture_sum(a int, b int) returns int\nlanguage sql as \$\$ select a + b \$\$;\n";

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
    procedureCatalog(PROCEDURE_SQL);
});

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/nexus-procedimientos-*.yaml') ?: [] as $file) {
        @unlink($file);
    }
});

function procedureCatalog(string $sql, int $version = 1): void
{
    app()->instance(ProcedureRegistry::class, ProcedureRegistry::fromList([
        new StoredProcedure('fixture_sum', $version, StoredProcedure::fingerprint($sql), 'Suma de prueba', 'Probar el instalador'),
    ]));
}

function installProcedure(string $sql, bool $dryRun = false, string $name = 'fixture_sum'): DataPackageRun
{
    $path = sys_get_temp_dir().'/nexus-procedimientos-'.bin2hex(random_bytes(6)).'.yaml';
    file_put_contents($path, Yaml::dump(['motivo' => 'Prueba', 'operaciones' => [
        ['tipo' => 'core.stored_procedure', 'nombre' => $name, 'sql' => $sql],
    ]], 4, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK));

    return app(ApplyDataPackage::class)->handle($path, test()->actor, $dryRun)->run;
}

function procedureState(): ProcedureState
{
    return app(StoredProcedureStatusQuery::class)->run()[0]->state;
}

it('instala el procedimiento del catálogo, lo deja listo para usarse y registra la corrida', function () {
    expect(procedureState())->toBe(ProcedureState::Missing);

    $run = installProcedure(PROCEDURE_SQL);

    expect(DB::scalar('select sp.fixture_sum(2, 3)'))->toBe(5)
        ->and(procedureState())->toBe(ProcedureState::Current)
        ->and($run->user_id)->toBe($this->actor->id)
        ->and($run->outcomes[0]['changed'])->toBeTrue()
        ->and($run->outcomes[0]['line'])->toContain('sp.fixture_sum, versión 1');
});

it('repetir el paquete no cambia nada, y los saltos de línea de Windows no cuentan como otro código', function () {
    installProcedure(PROCEDURE_SQL);

    expect(installProcedure(str_replace("\n", "\r\n", PROCEDURE_SQL))->outcomes[0]['changed'])->toBeFalse();
});

it('el simulacro no instala nada', function () {
    expect(installProcedure(PROCEDURE_SQL, dryRun: true)->outcomes[0]['changed'])->toBeTrue()
        ->and(procedureState())->toBe(ProcedureState::Missing);
});

it('rechaza el código cuya huella no es la del catálogo', function () {
    expect(fn () => installProcedure(str_replace('a + b', 'a - b', PROCEDURE_SQL)))
        ->toThrow(InvalidDataPackage::class, 'no coincide con la huella del catálogo');

    expect(procedureState())->toBe(ProcedureState::Missing);
});

it('rechaza un procedimiento que no está en el catálogo', function () {
    expect(fn () => installProcedure(PROCEDURE_SQL, name: 'otro'))
        ->toThrow(InvalidDataPackage::class, 'no está en el catálogo');
});

it('rechaza un código que no crea el procedimiento que dice', function () {
    $sql = str_replace('fixture_sum', 'fixture_other', PROCEDURE_SQL);
    procedureCatalog($sql);

    expect(fn () => installProcedure($sql))->toThrow(InvalidDataPackage::class, 'debe crear una sola función');
    expect(DB::scalar("select to_regproc('sp.fixture_other')"))->toBeNull();
});

it('rechaza una versión con otra firma: quedarían dos funciones con el mismo nombre', function () {
    installProcedure(PROCEDURE_SQL);
    $sql = "create or replace function sp.fixture_sum(a int) returns int\nlanguage sql as \$\$ select a \$\$;\n";
    procedureCatalog($sql, 2);

    expect(fn () => installProcedure($sql))->toThrow(InvalidDataPackage::class, 'debe crear una sola función');
    expect(DB::scalar('select sp.fixture_sum(2, 3)'))->toBe(5);
});

it('distingue el desactualizado y el que se editó directo en la base, y reinstalar corrige los dos', function () {
    installProcedure(PROCEDURE_SQL);
    $new = str_replace('a + b', 'a + b + 0', PROCEDURE_SQL);
    procedureCatalog($new, 2);

    expect(procedureState())->toBe(ProcedureState::Outdated);
    installProcedure($new);
    expect(procedureState())->toBe(ProcedureState::Current);

    DB::unprepared(str_replace('a + b', 'a * b', PROCEDURE_SQL));
    expect(procedureState())->toBe(ProcedureState::Altered);
    installProcedure($new);
    expect(procedureState())->toBe(ProcedureState::Current)
        ->and(DB::scalar('select sp.fixture_sum(2, 3)'))->toBe(5);
});

it('`/health` avisa sin tirar el servicio y `procedures:status` sale con error si falta alguno', function () {
    $this->getJson('/health')->assertOk()->assertJsonPath('checks.procedures.status', 'degraded');
    $this->artisan('procedures:status')->expectsOutputToContain('Falta instalarlo')->assertFailed();

    installProcedure(PROCEDURE_SQL);

    $this->getJson('/health')->assertOk()->assertJsonPath('checks.procedures.status', 'ok');
    $this->artisan('procedures:status')->expectsOutputToContain('Al día')->assertSuccessful();
});

it('el catálogo rechaza nombres repetidos, nombres inválidos y huellas mal formadas', function () {
    $entry = fn (string $name, string $sha): StoredProcedure => new StoredProcedure($name, 1, $sha, 'x', 'y');
    $sha = str_repeat('a', 64);

    expect(fn () => ProcedureRegistry::fromList([$entry('uno', $sha), $entry('uno', $sha)]))->toThrow(LogicException::class, 'repetido')
        ->and(fn () => ProcedureRegistry::fromList([$entry('Uno; drop', $sha)]))->toThrow(LogicException::class, 'nombre')
        ->and(fn () => ProcedureRegistry::fromList([$entry('uno', 'corta')]))->toThrow(LogicException::class, 'huella');
});

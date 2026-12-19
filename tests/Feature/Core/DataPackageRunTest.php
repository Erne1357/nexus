<?php

use App\Modules\Core\Models\DataPackageRun;
use App\Modules\Core\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| La bitácora de paquetes de datos (`data_package_runs`) es inmutable como `activity_log`: PostgreSQL rechaza UPDATE,
| DELETE y TRUNCATE. Cada intento va dentro de DB::transaction() para que el error revierta solo hasta su savepoint y la
| prueba pueda comprobar después que la fila sigue intacta. Archivo y motivo ficticios.
*/

function dataPackageRunRow(): DataPackageRun
{
    return DataPackageRun::create([
        'file_name' => 'correccion.yaml',
        'file_sha256' => str_repeat('a', 64),
        'reason' => 'Corrección de prueba',
        'user_id' => User::factory()->create()->id,
        'dry_run' => true,
        'status' => 'succeeded',
        'started_at' => now(),
        'finished_at' => now(),
        'outcomes' => [['index' => 1, 'type' => 'core.prueba', 'changed' => true, 'line' => 'Cambió algo']],
    ]);
}

it('guarda una corrida con su resultado por operación', function () {
    $run = dataPackageRunRow()->fresh();

    expect($run->id)->toBeString()
        ->and($run->dry_run)->toBeTrue()
        ->and($run->outcomes)->toEqual([['index' => 1, 'type' => 'core.prueba', 'changed' => true, 'line' => 'Cambió algo']])
        ->and($run->started_at)->toBeInstanceOf(DateTimeImmutable::class)
        ->and($run->user)->toBeInstanceOf(User::class);
});

it('la bitácora de paquetes no se edita', function (Closure $edit) {
    $run = dataPackageRunRow();

    expect(fn () => DB::transaction(fn () => $edit($run)))->toThrow(QueryException::class, 'data_package_runs es inmutable');

    expect($run->fresh()->reason)->toBe('Corrección de prueba');
})->with([
    'con Eloquent' => fn (DataPackageRun $run) => $run->update(['reason' => 'Otro motivo']),
    'con el query builder' => fn () => DB::table('data_package_runs')->update(['reason' => 'Otro motivo']),
]);

it('la bitácora de paquetes no se borra', function (Closure $delete) {
    $run = dataPackageRunRow();

    expect(fn () => DB::transaction(fn () => $delete($run)))->toThrow(QueryException::class, 'data_package_runs es inmutable');

    expect(DataPackageRun::whereKey($run->id)->exists())->toBeTrue();
})->with([
    'con Eloquent' => fn (DataPackageRun $run) => $run->delete(),
    'con el query builder' => fn () => DB::table('data_package_runs')->delete(),
    'con truncate' => fn () => DB::table('data_package_runs')->truncate(),
]);

it('solo acepta los estados succeeded y failed', function () {
    expect(fn () => DB::transaction(fn () => DataPackageRun::create([
        'file_name' => 'x.yaml', 'file_sha256' => str_repeat('b', 64), 'reason' => 'x', 'user_id' => User::factory()->create()->id,
        'dry_run' => false, 'status' => 'pending', 'started_at' => now(), 'finished_at' => now(), 'outcomes' => [],
    ])))->toThrow(QueryException::class);
});

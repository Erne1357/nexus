<?php

use App\Modules\Core\Actions\DataPackages\ApplyDataPackage;
use App\Modules\Core\DataPackages\DataOperationRegistry;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\Models\DataPackageRun;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\DataPackages\AfterCommitFailureOperation;
use Tests\Fixtures\DataPackages\FailingOperation;
use Tests\Fixtures\DataPackages\NoisyPrepareOperation;
use Tests\Fixtures\DataPackages\NoopOperation;
use Tests\Fixtures\DataPackages\SettingChangedNotice;
use Tests\Fixtures\DataPackages\SettingOperation;

/*
| Paquetes de datos (`data:apply`, ADR-0042) con tipos de operación de prueba: `fixture.setting` escribe una fila en
| `settings` y, si cambia algo, avisa por campana y correo, encola un trabajo y escribe en la caché; `fixture.fail` lo
| bloquea una regla. Todo o nada, simulacro sin efectos fuera del proceso y bitácora de corridas. Datos ficticios.
*/

beforeEach(function () {
    app()->instance(DataOperationRegistry::class, DataOperationRegistry::fromClasses([
        SettingOperation::class, FailingOperation::class, NoopOperation::class, AfterCommitFailureOperation::class, NoisyPrepareOperation::class,
    ]));
});

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/nexus-paquete-*.yaml') ?: [] as $file) {
        @unlink($file);
    }
});

/**
 * Escribe un paquete en un archivo temporal y devuelve su ruta.
 */
function dataPackageFile(string $yaml): string
{
    $path = sys_get_temp_dir().'/nexus-paquete-'.bin2hex(random_bytes(6)).'.yaml';
    file_put_contents($path, $yaml);

    return $path;
}

/**
 * Un paquete con las operaciones dadas, cada una como YAML de una línea.
 *
 * @param  list<string>  $operations
 */
function dataPackageWith(array $operations, ?string $user = null): string
{
    return dataPackageFile("motivo: Corrección de prueba\n".($user === null ? '' : "usuario: {$user}\n")."operaciones:\n".implode("\n", array_map(fn (string $op): string => "  - {$op}", $operations))."\n");
}

function dataPackageSettings(): array
{
    return Setting::query()->where('key', 'like', 'fixture.%')->orderBy('key')->pluck('value', 'key')->all();
}

it('aplica el paquete en orden, registra la corrida y deja salir los avisos y los trabajos', function () {
    Notification::fake();
    $actor = User::factory()->create(['username' => 'operador']);
    $path = dataPackageWith(['{tipo: fixture.setting, clave: uno, valor: "1"}', '{tipo: fixture.noop}', '{tipo: fixture.setting, clave: dos, valor: "2"}']);

    $result = app(ApplyDataPackage::class)->handle($path, $actor, dryRun: false);

    expect(dataPackageSettings())->toBe(['fixture.dos' => '2', 'fixture.uno' => '1'])
        ->and($result->succeeded)->toBeTrue()
        ->and(array_map(fn ($outcome): bool => $outcome->changed, $result->outcomes))->toBe([true, false, true])
        ->and(Cache::get(SettingOperation::cacheKey('fixture.uno')))->toBe('1');

    $run = DataPackageRun::sole();
    expect($run)
        ->file_name->toBe(basename($path))
        ->file_sha256->toBe(hash_file('sha256', $path))
        ->reason->toBe('Corrección de prueba')
        ->user_id->toBe($actor->id)
        ->dry_run->toBeFalse()
        ->status->toBe(DataPackageRun::SUCCEEDED)
        ->error->toBeNull()
        ->and($run->outcomes)->toEqual([
            ['index' => 1, 'type' => 'fixture.setting', 'changed' => true, 'line' => 'fixture.uno vale 1'],
            ['index' => 2, 'type' => 'fixture.noop', 'changed' => false, 'line' => 'Nada que hacer'],
            ['index' => 3, 'type' => 'fixture.setting', 'changed' => true, 'line' => 'fixture.dos vale 2'],
        ]);

    Notification::assertSentTo($actor, SettingChangedNotice::class);
    expect(Cache::get(SettingOperation::jobKey('fixture.uno')))->toBeTrue()
        ->and(Cache::get(SettingOperation::jobKey('fixture.dos')))->toBeTrue();
    expect(Activity::query()->where('event', 'data_package_applied')->sole())
        ->causer_id->toBe($actor->id)
        ->subject_id->toBe($run->id)
        ->and(Activity::query()->where('event', 'fixture_setting_changed')->where('causer_id', $actor->id)->count())->toBe(2);
});

it('el simulacro aplica de verdad, lo revierte y no deja salir avisos, correos, trabajos ni caché', function () {
    Notification::fake();
    Queue::fake();
    Bus::fake();
    Mail::fake();
    $actor = User::factory()->create();
    $path = dataPackageWith(['{tipo: fixture.setting, clave: uno, valor: "1"}', '{tipo: fixture.setting, clave: dos, valor: "2"}']);

    $result = app(ApplyDataPackage::class)->handle($path, $actor, dryRun: true);

    expect($result->succeeded)->toBeTrue()
        ->and(array_map(fn ($outcome): string => $outcome->line, $result->outcomes))->toBe(['fixture.uno vale 1', 'fixture.dos vale 2'])
        ->and(dataPackageSettings())->toBe([])
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('mail_log')->count())->toBe(0)
        ->and(Cache::has(SettingOperation::cacheKey('fixture.uno')))->toBeFalse()
        ->and(Activity::query()->where('event', 'fixture_setting_changed')->exists())->toBeFalse();

    Notification::assertNothingSent();
    Queue::assertNothingPushed();
    Bus::assertNothingDispatched();
    Mail::assertNothingOutgoing();

    expect(DataPackageRun::sole())->dry_run->toBeTrue()->status->toBe(DataPackageRun::SUCCEEDED)
        ->and(Activity::query()->where('event', 'data_package_simulated')->sole()->causer_id)->toBe($actor->id);
});

it('después del simulacro vuelven las fachadas y la caché de siempre', function () {
    $queue = Queue::getFacadeRoot();
    $notifications = Notification::getFacadeRoot();
    $cache = app('cache.store');

    app(ApplyDataPackage::class)->handle(dataPackageWith(['{tipo: fixture.noop}']), User::factory()->create(), dryRun: true);

    expect(Queue::getFacadeRoot())->toBe($queue)
        ->and(Notification::getFacadeRoot())->toBe($notifications)
        ->and(app('cache.store'))->toBe($cache)
        ->and(config('cache.default'))->toBe('array');
});

it('una falla en la operación 3 de 5 revierte todo, también avisos y trabajos, registra la corrida fallida y dice cuál fue', function () {
    Notification::fake();
    $actor = User::factory()->create();
    $path = dataPackageWith([
        '{tipo: fixture.setting, clave: uno, valor: "1"}',
        '{tipo: fixture.setting, clave: dos, valor: "2"}',
        '{tipo: fixture.fail}',
        '{tipo: fixture.setting, clave: cuatro, valor: "4"}',
        '{tipo: fixture.noop}',
    ]);

    expect(fn () => app(ApplyDataPackage::class)->handle($path, $actor, dryRun: false))
        ->toThrow(InvalidDataPackage::class, 'operación 3 (fixture.fail): La regla de prueba lo impide.');

    expect(dataPackageSettings())->toBe([])
        ->and(Activity::query()->where('event', 'fixture_setting_changed')->exists())->toBeFalse()
        ->and(DataPackageRun::sole())
        ->status->toBe(DataPackageRun::FAILED)
        ->failed_index->toBe(3)
        ->error->toBe('La regla de prueba lo impide.')
        ->and(DataPackageRun::sole()->outcomes)->toHaveCount(2);

    Notification::assertNothingSent();
    expect(Cache::has(SettingOperation::jobKey('fixture.uno')))->toBeFalse()
        ->and(Cache::has(SettingOperation::cacheKey('fixture.uno')))->toBeTrue('la caché no es transaccional: por eso el simulacro la aísla');
});

it('en la corrida real los trabajos corren hasta el commit del paquete, y después la cola vuelve a como estaba', function () {
    Notification::fake();
    $levels = [];
    Event::listen(JobProcessing::class, function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });
    $baseline = DB::transactionLevel();
    $config = config('queue.connections');

    app(ApplyDataPackage::class)->handle(dataPackageWith(['{tipo: fixture.setting, clave: uno, valor: "1"}']), User::factory()->create(), dryRun: false);

    expect($levels)->toBe([$baseline])
        ->and(config('queue.connections'))->toBe($config)
        ->and((fn () => $this->dispatchAfterCommit)->call(Queue::connection()))->toBeFalse();
});

it('una clave que no existe falla antes de tocar nada y no registra corrida', function () {
    $path = dataPackageWith([
        '{tipo: fixture.setting, clave: uno, valor: "1"}',
        '{tipo: fixture.setting, clave: dos, valor: "2", usuario: nadie}',
    ]);

    expect(fn () => app(ApplyDataPackage::class)->handle($path, User::factory()->create(), dryRun: false))
        ->toThrow(InvalidDataPackage::class, 'operación 2 (fixture.setting): no existe el usuario nadie');

    expect(dataPackageSettings())->toBe([])
        ->and(DataPackageRun::query()->exists())->toBeFalse();
});

it('valida los campos de cada operación con sus reglas y rechaza los desconocidos', function (string $operation, string $message) {
    $path = dataPackageWith([$operation]);

    expect(fn () => app(ApplyDataPackage::class)->handle($path, User::factory()->create(), dryRun: false))
        ->toThrow(InvalidDataPackage::class, $message);

    expect(DataPackageRun::query()->exists())->toBeFalse();
})->with([
    'falta un campo' => ['{tipo: fixture.setting, clave: uno}', 'operación 1 (fixture.setting):'],
    'campo con otro formato' => ['{tipo: fixture.setting, clave: Uno-Dos, valor: "1"}', 'operación 1 (fixture.setting):'],
    'campo que el tipo no tiene' => ['{tipo: fixture.setting, clave: uno, valor: "1", valr: "2"}', 'operación 1 (fixture.setting): campo desconocido «valr»'],
    'tipo desconocido' => ['{tipo: fixture.desconocido}', 'operación 1 (fixture.desconocido): tipo desconocido'],
    'sin tipo' => ['{clave: uno}', 'operación 1: falta «tipo»'],
]);

it('rechaza un archivo que no es YAML o que no tiene la forma de un paquete', function (string $yaml, string $message) {
    expect(fn () => app(ApplyDataPackage::class)->handle(dataPackageFile($yaml), User::factory()->create(), dryRun: false))
        ->toThrow(InvalidDataPackage::class, $message);

    expect(DataPackageRun::query()->exists())->toBeFalse();
})->with([
    'YAML mal formado' => ["motivo: Prueba\noperaciones:\n  - {tipo: fixture.noop\n", 'line'],
    'sin motivo' => ["operaciones:\n  - {tipo: fixture.noop}\n", '«motivo»'],
    'sin operaciones' => ["motivo: Prueba\noperaciones: []\n", '«operaciones»'],
    'campo desconocido' => ["motivo: Prueba\nmotvo: Otro\noperaciones:\n  - {tipo: fixture.noop}\n", 'campo desconocido «motvo»'],
]);

it('una clave escrita como número falla y pide comillas, para no cambiarla en silencio', function (string $value, string $message) {
    $path = dataPackageWith(["{tipo: fixture.setting, clave: uno, valor: {$value}}"]);

    expect(fn () => app(ApplyDataPackage::class)->handle($path, User::factory()->create(), dryRun: false))
        ->toThrow(InvalidDataPackage::class, $message);

    expect(dataPackageSettings())->toBe([])
        ->and(DataPackageRun::query()->exists())->toBeFalse();
})->with([
    'con guion bajo' => ['1_01', 'operación 1: «valor» es un número (101): ponga la clave entre comillas'],
    'entero' => ['20271', 'operación 1: «valor» es un número (20271): ponga la clave entre comillas'],
    'hexadecimal' => ['0x1F', 'ponga la clave entre comillas'],
    'decimal' => ['1.50', 'ponga la clave entre comillas'],
]);

it('un campo anidado con una errata falla y lo nombra', function (string $operation, string $message) {
    expect(fn () => app(ApplyDataPackage::class)->handle(dataPackageWith([$operation]), User::factory()->create(), dryRun: false))
        ->toThrow(InvalidDataPackage::class, $message);
})->with([
    'en un mapa' => ['{tipo: fixture.noisy_prepare, grupo: {materia: XYZ-1001, codgo: C}}', 'operación 1 (fixture.noisy_prepare): campo desconocido «grupo.codgo»'],
    'en una lista' => ['{tipo: fixture.noisy_prepare, grupo: {materia: XYZ-1001, codigo: C}, grupos: [{materia: XYZ-1002, codigo: D, campo: C1}]}', 'campo desconocido «grupos.0.campo»'],
]);

it('el simulacro ya está aislado mientras se resuelven las claves', function () {
    app(ApplyDataPackage::class)->handle(dataPackageWith(['{tipo: fixture.noisy_prepare, grupo: {materia: XYZ-1001, codigo: C}}']), User::factory()->create(), dryRun: true);

    expect(Cache::has(NoisyPrepareOperation::CACHE_KEY))->toBeFalse();
});

it('si un efecto falla después del commit, los datos ya quedaron: lo reporta y la corrida queda aplicada con un aviso', function () {
    Exceptions::fake();
    $actor = User::factory()->create();

    $result = app(ApplyDataPackage::class)->handle(dataPackageWith(['{tipo: fixture.after_commit_failure}']), $actor, dryRun: false);

    expect($result->succeeded)->toBeTrue()
        ->and($result->warning)->toContain('la cola no respondió')
        ->and(Setting::query()->where('key', 'fixture.after_commit')->exists())->toBeTrue()
        ->and(DataPackageRun::sole())->status->toBe(DataPackageRun::SUCCEEDED)->dry_run->toBeFalse()
        ->and(Activity::query()->where('event', 'data_package_applied')->count())->toBe(1);

    Exceptions::assertReported(RuntimeException::class);
});

it('repetir el paquete da «sin cambios» y solo deja la nueva corrida', function () {
    Notification::fake();
    $actor = User::factory()->create();
    $path = dataPackageWith(['{tipo: fixture.setting, clave: uno, valor: "1"}']);
    app(ApplyDataPackage::class)->handle($path, $actor, dryRun: false);
    $activities = Activity::query()->count();

    $again = app(ApplyDataPackage::class)->handle($path, $actor, dryRun: false);

    expect($again->outcomes[0]->changed)->toBeFalse()
        ->and(DataPackageRun::query()->count())->toBe(2)
        ->and(Activity::query()->count())->toBe($activities + 1);
});

describe('data:apply', function () {
    it('aplica con --user, imprime una línea por operación y sale con 0', function () {
        Notification::fake();
        User::factory()->create(['username' => 'operador']);
        $path = dataPackageWith(['{tipo: fixture.setting, clave: uno, valor: "1"}', '{tipo: fixture.noop}']);

        $this->artisan('data:apply', ['file' => $path, '--user' => 'operador'])
            ->expectsOutputToContain('[cambia] fixture.setting: fixture.uno vale 1')
            ->expectsOutputToContain('[sin cambios] fixture.noop: Nada que hacer')
            ->expectsOutputToContain('Aplicado')
            ->assertExitCode(0);

        expect(dataPackageSettings())->toBe(['fixture.uno' => '1']);
    });

    it('con --dry-run dice que no guardó nada', function () {
        User::factory()->create(['username' => 'operador']);

        $this->artisan('data:apply', ['file' => dataPackageWith(['{tipo: fixture.setting, clave: uno, valor: "1"}']), '--user' => 'operador', '--dry-run' => true])
            ->expectsOutputToContain('[cambia] fixture.setting: fixture.uno vale 1')
            ->expectsOutputToContain('Simulacro: no se guardó nada')
            ->assertExitCode(0);

        expect(dataPackageSettings())->toBe([])
            ->and(DataPackageRun::sole()->dry_run)->toBeTrue();
    });

    it('toma el usuario del archivo si no llega --user, y --user manda', function () {
        $file = User::factory()->create(['username' => 'del_archivo']);
        $option = User::factory()->create(['username' => 'de_la_opcion']);
        $path = dataPackageWith(['{tipo: fixture.noop}'], user: 'del_archivo');

        $this->artisan('data:apply', ['file' => $path])->assertExitCode(0);
        $this->artisan('data:apply', ['file' => $path, '--user' => 'de_la_opcion'])->assertExitCode(0);

        expect(DataPackageRun::query()->orderBy('id')->pluck('user_id')->all())->toBe([$file->id, $option->id]);
    });

    it('sale con 1 sin registrar corrida si el usuario no existe o falta', function (array $options, string $message) {
        $this->artisan('data:apply', ['file' => dataPackageWith(['{tipo: fixture.noop}']), ...$options])
            ->expectsOutputToContain($message)
            ->assertExitCode(1);

        expect(DataPackageRun::query()->exists())->toBeFalse();
    })->with([
        'usuario inexistente' => [['--user' => 'nadie'], 'No existe el usuario nadie'],
        'sin usuario' => [[], '--user'],
    ]);

    it('sale con 1 y dice la línea si el YAML está mal formado', function () {
        User::factory()->create(['username' => 'operador']);

        $this->artisan('data:apply', ['file' => dataPackageFile("motivo: Prueba\noperaciones:\n  - {tipo: fixture.noop\n"), '--user' => 'operador'])
            ->expectsOutputToContain('line')
            ->assertExitCode(1);

        expect(DataPackageRun::query()->exists())->toBeFalse();
    });

    it('sale con 1 y nombra el tipo desconocido', function () {
        User::factory()->create(['username' => 'operador']);

        $this->artisan('data:apply', ['file' => dataPackageWith(['{tipo: fixture.desconocido}']), '--user' => 'operador'])
            ->expectsOutputToContain('operación 1 (fixture.desconocido): tipo desconocido')
            ->assertExitCode(1);
    });

    it('sale con 1 y registra la corrida fallida si una regla bloquea', function () {
        User::factory()->create(['username' => 'operador']);

        $this->artisan('data:apply', ['file' => dataPackageWith(['{tipo: fixture.noop}', '{tipo: fixture.fail}']), '--user' => 'operador'])
            ->expectsOutputToContain('operación 2 (fixture.fail): La regla de prueba lo impide.')
            ->assertExitCode(1);

        expect(DataPackageRun::sole()->status)->toBe(DataPackageRun::FAILED);
    });

    it('si un efecto falla después del commit sale con 0 y lo avisa', function () {
        Exceptions::fake();
        User::factory()->create(['username' => 'operador']);

        $this->artisan('data:apply', ['file' => dataPackageWith(['{tipo: fixture.after_commit_failure}']), '--user' => 'operador'])
            ->expectsOutputToContain('la cola no respondió')
            ->assertExitCode(0);
    });

    it('sale con 1 si el archivo no existe', function () {
        $this->artisan('data:apply', ['file' => '/no/existe.yaml', '--user' => 'operador'])
            ->expectsOutputToContain('No se encontró el archivo')
            ->assertExitCode(1);
    });
});

it('data:operations lista cada tipo con su resumen y sus campos', function () {
    expect(Artisan::call('data:operations'))->toBe(0);

    $rows = collect(explode("\n", Artisan::output()));

    expect($rows->first(fn (string $row): bool => str_contains($row, 'fixture.setting')))
        ->toContain('Deja un parámetro de prueba con un valor.')
        ->toContain('clave, valor, usuario')
        ->and($rows->first(fn (string $row): bool => str_contains($row, 'fixture.fail')))->toContain('—');
});

<?php

use Symfony\Component\Process\Process;

/*
| Guardas de `.github/scripts/entorno-local.sh` (1.90, docs/operacion/entornos-locales.md): los entornos locales que se
| restauran desde un respaldo de producción. Corren las funciones del script con bash, sin Docker (el script se carga
| con ENTORNO_LOCAL_LIB=1 y no ejecuta nada), y fijan lo que no debe cambiar por descuido: qué base toca cada entorno,
| que el correo nunca salga a personas reales y que 8095, compartido con los agentes, no se restaure sin confirmar.
*/

const LOCAL_ENV_SCRIPT = '.github/scripts/entorno-local.sh';

/** Corre `$snippet` en bash con las funciones del script cargadas. */
function localEnvLib(string $snippet): Process
{
    $process = new Process(['bash', '-c', 'ENTORNO_LOCAL_LIB=1 source '.LOCAL_ENV_SCRIPT.' && '.$snippet], dirname(__DIR__, 3));
    $process->run();

    return $process;
}

/** Corre el script como lo corre una persona. */
function localEnvCli(string ...$arguments): Process
{
    $process = new Process(['bash', LOCAL_ENV_SCRIPT, ...$arguments], dirname(__DIR__, 3));
    $process->run();

    return $process;
}

it('pruebas es 8095 con la demo de hoy y espejo es 8090 con su propia base', function (string $environment, string $expected) {
    $process = localEnvLib("env_load {$environment} && echo \"\$PORT \$WORKTREE \$DATABASE \$CONTAINER \$DEFAULT_REF\"");

    expect($process->isSuccessful())->toBeTrue($process->getErrorOutput())
        ->and(trim($process->getOutput()))->toBe($expected);
})->with([
    'pruebas' => ['pruebas', '8095 .worktrees/demo nexus_sii_demo nexus-preview-8095 origin/develop'],
    'espejo' => ['espejo', '8090 .worktrees/espejo nexus_espejo nexus-preview-8090 origin/main'],
]);

it('un entorno desconocido termina con error', function () {
    $process = localEnvLib('env_load produccion');

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('pruebas')->toContain('espejo');
});

it('nunca toca las bases de desarrollo, de pruebas ni del sistema', function (string $database) {
    expect(localEnvLib("guard_database {$database}")->isSuccessful())->toBeFalse();
})->with(['nexus', 'nexus_test', 'postgres', 'template0', 'template1', '']);

it('acepta las bases de los entornos y su base temporal', function (string $database) {
    expect(localEnvLib("guard_database {$database}")->isSuccessful())->toBeTrue();
})->with(['nexus_sii_demo', 'nexus_espejo', 'nexus_espejo_restaurando']);

it('el contenedor fuerza el correo a Mailpit y usa su propia base, cookie, prefijos y cola', function () {
    $lines = explode("\n", trim(localEnvLib('container_env 8090 nexus_espejo')->getOutput()));

    expect($lines)->toContain(
        'MAIL_MAILER=smtp',
        'MAIL_HOST=mailpit',
        'MAIL_PORT=1025',
        'DB_DATABASE=nexus_espejo',
        'APP_URL=http://localhost:8090',
        'APP_DEBUG=false',
        'SESSION_COOKIE=nexus_preview_8090_session',
        'REDIS_PREFIX=nexus-preview-8090-database-',
        'CACHE_PREFIX=nexus-preview-8090-cache-',
        'QUEUE_CONNECTION=database',
        'SOLVER_URL=http://solver:8000',
        'REDIS_DB=0',
        'REDIS_CACHE_DB=1',
        'DB_URL=',
        'MAIL_URL=',
        'REDIS_URL=',
    );
});

it('el contenedor mantiene vivos el servidor, el worker y el scheduler, y se reinicia solo', function () {
    $command = localEnvLib('supervisor_command 8090')->getOutput();

    expect($command)
        ->toContain('queue:work database --queue=default,bulk --tries=3 --backoff=10 --timeout=1830 --max-time=3600')
        ->toContain('memory_limit=1G')
        ->toContain('schedule:work')
        ->toContain('artisan serve --host=0.0.0.0 --port=8000')
        ->toContain('worker-8090.log')
        ->toContain('scheduler-8090.log')
        ->and(file_get_contents(dirname(__DIR__, 3).'/'.LOCAL_ENV_SCRIPT))->toContain('--restart unless-stopped');
});

it('restaurar pruebas sin --confirmar no hace nada', function () {
    $process = localEnvCli('restaurar', 'pruebas', '/no/existe.dump');

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('sin --confirmar no se restaura pruebas')
        ->not->toContain('docker');
});

it('un comando desconocido muestra la ayuda', function () {
    $process = localEnvCli('borrar-todo');

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('restaurar')->toContain('actualizar')->toContain('estado');
});

it('restaura en una base temporal para que una falla deje el entorno como estaba', function () {
    expect(trim(localEnvLib('env_load espejo && temp_database')->getOutput()))->toBe('nexus_espejo_restaurando');
});

it('conserva solo los últimos 3 respaldos previos del entorno', function () {
    $process = localEnvLib('dir=$(mktemp -d) && for f in 20261101 20261102 20261103 20261104 20261105; do touch "$dir/nexus_espejo-$f-030000.dump"; done && prune_backups "$dir" && ls "$dir" && rm -rf "$dir"');

    expect(explode("\n", trim($process->getOutput())))->toBe([
        'nexus_espejo-20261103-030000.dump',
        'nexus_espejo-20261104-030000.dump',
        'nexus_espejo-20261105-030000.dump',
    ]);
});

it('restaurar con un archivo que no se puede leer no toca nada', function () {
    $process = localEnvCli('restaurar', 'espejo', '/no/existe.dump');

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('no se puede leer /no/existe.dump')
        ->not->toContain('docker');
});

it('restaurar valida el archivo, restaura y neutraliza la temporal, respalda, intercambia y solo al final borra la anterior', function () {
    $body = localEnvLib('declare -f cmd_restaurar')->getOutput();
    $steps = ['pg_restore --list', 'pg_restore -U nexus --no-owner', 'neutralizar.sql', 'backup_database', 'swap_in_database', 'migrate --force', 'health_wait', 'drop_previous_database'];
    $positions = array_map(fn (string $step) => strpos($body, $step), $steps);

    expect($positions)->each->not->toBeFalse()
        ->and($positions)->toBe(collect($positions)->sort()->values()->all());
});

it('si Postgres no responde no respalda ni sigue adelante', function () {
    $process = localEnvLib('env_load espejo && psql_admin() { return 2; } && backup_database && echo siguio');

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('no se pudo consultar Postgres')
        ->and($process->getOutput())->not->toContain('siguio');
});

it('para volver de una actualización fallida pide primero la versión anterior y luego el respaldo', function (string $environment, string $restore) {
    $hint = localEnvLib("env_load {$environment} && recovery_hint /respaldos/previo.dump 1a2b3c4d")->getOutput();

    expect($hint)->toContain("entorno-local.sh actualizar {$environment} 1a2b3c4d")
        ->toContain($restore)
        ->and(strpos($hint, 'actualizar'))->toBeLessThan(strpos($hint, 'restaurar'));
})->with([
    'pruebas lleva --confirmar' => ['pruebas', 'entorno-local.sh restaurar pruebas /respaldos/previo.dump --confirmar'],
    'espejo no' => ['espejo', 'entorno-local.sh restaurar espejo /respaldos/previo.dump'],
]);

it('borra en Valkey solo las llaves de su prefijo, sin partirlas en los espacios y sin callar un error', function () {
    $script = localEnvLib('valkey_clear_script 8090 1')->getOutput();

    expect($script)->toContain("--scan --pattern 'nexus-preview-8090-*'")
        ->toContain('|| exit 1')
        ->toContain('xargs -0')
        ->toContain('valkey-cli -n 1 unlink');
});

it('los respaldos y archivos que escribe solo los puede leer quien los creó', function () {
    expect(trim(localEnvLib('umask')->getOutput()))->toBe('0077');
});

it('no corre un entorno con la configuración en caché, que se saltaría la base y el correo forzados', function () {
    $process = localEnvLib('WORKTREE=$(mktemp -d) && mkdir -p "$WORKTREE/bootstrap/cache" && touch "$WORKTREE/bootstrap/cache/config.php" && ENVIRONMENT=espejo && require_worktree');

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('config:clear');
});

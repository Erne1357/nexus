<?php

use App\Modules\Core\Models\HeldPositionMail;
use App\Modules\Core\Models\MailConnection;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| La neutralización de una copia local de producción (1.90, docs/operacion/entornos-locales.md): el script
| `.github/scripts/entorno-local.sh` aplica este SQL a la base restaurada antes de servirla, para que nada salga de la
| máquina hacia personas reales ni corra trabajo pendiente de producción.
*/

/** Las tablas que la neutralización vacía. */
const NEUTRALIZED_TABLES = ['mail_connections', 'held_position_mails', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'cache', 'cache_locks'];

function neutralizeLocalCopy(): void
{
    DB::unprepared(file_get_contents(base_path('.github/scripts/entorno-local/neutralizar.sql')));
}

function seedProductionLeftovers(): void
{
    MailConnection::factory()->create();
    HeldPositionMail::factory()->create();
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]);
    DB::table('job_batches')->insert(['id' => 'lote', 'name' => 'lote', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => now()->timestamp]);
    DB::table('failed_jobs')->insert(['uuid' => (string) str()->uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x']);
    DB::table('sessions')->insert(['id' => 'sesion', 'payload' => 'x', 'last_activity' => now()->timestamp]);
    DB::table('cache')->insert(['key' => 'llave', 'value' => 'x', 'expiration' => now()->addHour()->timestamp]);
    DB::table('cache_locks')->insert(['key' => 'candado', 'owner' => 'x', 'expiration' => now()->addHour()->timestamp]);
}

it('la neutralización de un entorno local quita la conexión de Microsoft 365, los avisos retenidos y vacía colas, sesiones y caché', function () {
    seedProductionLeftovers();

    neutralizeLocalCopy();

    foreach (NEUTRALIZED_TABLES as $table) {
        expect(DB::table($table)->count())->toBe(0, "{$table} debía quedar vacía");
    }
});

it('la neutralización no toca usuarios, notificaciones ni bitácora', function () {
    seedProductionLeftovers();
    activity()->log('registro de producción');
    $before = ['users' => User::query()->count(), 'notifications' => DB::table('notifications')->count(), 'activity_log' => DB::table('activity_log')->count()];

    neutralizeLocalCopy();

    expect(['users' => User::query()->count(), 'notifications' => DB::table('notifications')->count(), 'activity_log' => DB::table('activity_log')->count()])
        ->toBe($before)
        ->and($before['users'])->toBeGreaterThan(0)
        ->and($before['activity_log'])->toBeGreaterThan(0);
});

it('la neutralización corre dos veces sin error', function () {
    seedProductionLeftovers();

    neutralizeLocalCopy();
    neutralizeLocalCopy();

    expect(MailConnection::query()->count())->toBe(0);
});

it('la neutralización salta las tablas que el respaldo todavía no tiene', function () {
    seedProductionLeftovers();
    Schema::drop('held_position_mails');

    neutralizeLocalCopy();

    expect(MailConnection::query()->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
});

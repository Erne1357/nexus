<?php

namespace App\Modules\Core\Actions\Procedures;

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\Enums\ProcedureState;
use App\Modules\Core\Procedures\StoredProcedure;
use App\Modules\Core\Queries\StoredProcedureStatusQuery;
use Illuminate\Support\Facades\DB;

/**
 * Instala en el esquema `sp` un procedimiento del catálogo (ADR-0044). Solo ejecuta el código cuya huella está en el
 * catálogo, comprueba que creó una sola función con ese nombre y le deja en el comentario con qué se instaló. Devuelve
 * `false` si ya estaba al día. La corrida y quién la hizo quedan en `data_package_runs`.
 */
final class InstallStoredProcedure
{
    public function __construct(private readonly StoredProcedureStatusQuery $status) {}

    /**
     * @throws InvalidDataPackage
     */
    public function handle(StoredProcedure $procedure, string $sql): bool
    {
        if (StoredProcedure::fingerprint($sql) !== $procedure->sha256) {
            throw new InvalidDataPackage("el código de {$procedure->name} no coincide con la huella del catálogo (versión {$procedure->version})");
        }

        if ($this->status->statusOf($procedure)->state === ProcedureState::Current) {
            return false;
        }

        DB::transaction(function () use ($procedure, $sql): void {
            DB::statement('create schema if not exists '.StoredProcedure::SCHEMA);
            DB::unprepared(StoredProcedure::normalize($sql));

            $created = DB::select(<<<'SQL'
                select p.oid::regprocedure::text as signature,
                       encode(sha256(convert_to(pg_get_functiondef(p.oid), 'UTF8')), 'hex') as definition
                from pg_proc p
                join pg_namespace n on n.oid = p.pronamespace
                where n.nspname = ? and p.proname = ? and p.prokind in ('f', 'p')
                SQL, [StoredProcedure::SCHEMA, $procedure->name]);

            if (count($created) !== 1) {
                throw new InvalidDataPackage("el código de {$procedure->name} debe crear una sola función con ese nombre en el esquema ".StoredProcedure::SCHEMA.'; una firma distinta lleva nombre nuevo');
            }

            $mark = json_encode(['version' => $procedure->version, 'sha256' => $procedure->sha256, 'definition' => $created[0]->definition], JSON_THROW_ON_ERROR);
            DB::statement("comment on routine {$created[0]->signature} is ".DB::getPdo()->quote($mark));
        });

        return true;
    }
}

<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Enums\ProcedureState;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Procedures\StoredProcedure;
use App\Modules\Core\Procedures\StoredProcedureStatus;
use Illuminate\Support\Facades\DB;

/**
 * Compara el catálogo de procedimientos con lo instalado en el esquema `sp` (ADR-0044). InstallStoredProcedure deja en el
 * comentario de la función su versión, la huella de su código y la de su definición en la base: si la definición ya no
 * coincide, alguien la cambió directo en el servidor.
 */
final class StoredProcedureStatusQuery
{
    public function __construct(private readonly ProcedureRegistry $registry) {}

    /**
     * @return list<StoredProcedureStatus>
     */
    public function run(): array
    {
        return array_map($this->statusOf(...), $this->registry->all());
    }

    /**
     * El primero de la lista que no está instalado con la versión de este código; null si todos sirven.
     *
     * @param  list<string>  $names
     */
    public function firstUnavailable(array $names): ?string
    {
        $procedures = array_column($this->registry->all(), null, 'name');

        foreach ($names as $name) {
            $procedure = $procedures[$name] ?? null;

            if ($procedure === null || $this->statusOf($procedure)->state !== ProcedureState::Current) {
                return $name;
            }
        }

        return null;
    }

    public function statusOf(StoredProcedure $procedure): StoredProcedureStatus
    {
        $installed = DB::select(<<<'SQL'
            select encode(sha256(convert_to(pg_get_functiondef(p.oid), 'UTF8')), 'hex') as definition,
                   obj_description(p.oid, 'pg_proc') as comment
            from pg_proc p
            join pg_namespace n on n.oid = p.pronamespace
            where n.nspname = ? and p.proname = ? and p.prokind in ('f', 'p')
            SQL, [StoredProcedure::SCHEMA, $procedure->name]);

        if ($installed === []) {
            return new StoredProcedureStatus($procedure, ProcedureState::Missing, null);
        }

        $mark = json_decode($installed[0]->comment ?? '', true);
        $mark = is_array($mark) ? $mark : [];

        return new StoredProcedureStatus($procedure, match (true) {
            count($installed) > 1, ($mark['definition'] ?? null) !== $installed[0]->definition => ProcedureState::Altered,
            ($mark['sha256'] ?? null) !== $procedure->sha256 => ProcedureState::Outdated,
            default => ProcedureState::Current,
        }, isset($mark['version']) ? (int) $mark['version'] : null);
    }
}

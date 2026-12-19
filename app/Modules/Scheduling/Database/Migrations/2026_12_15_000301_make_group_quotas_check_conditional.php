<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Expand (ADR-0033) de HC-07: la suma de cupos contra la capacidad solo se revisa si la transacción no pidió relajarla
 * con `set_config('nexus.hc07_enforce', 'off', true)` (variable local a la transacción). El release anterior nunca la
 * pone, así que mientras conviven las dos versiones el trigger sigue completo; no cambia columnas ni tablas. La rama
 * del cupo dueño no se relaja. El retiro del trigger es un contract del release siguiente.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function group_quotas_check_group(target uuid) returns void language plpgsql as $$
            declare
                seats bigint;
                group_capacity integer;
            begin
                select capacity into group_capacity from groups where id = target for no key update;

                if coalesce(current_setting('nexus.hc07_enforce', true), 'on') <> 'off' then
                    select coalesce(sum(max_seats), 0) into seats from group_quotas where group_id = target;

                    if seats > group_capacity then
                        raise exception 'HC-07: los cupos del grupo suman % y su capacidad es %', seats, group_capacity
                            using errcode = '23514', constraint = 'group_quotas_within_capacity';
                    end if;
                end if;

                if exists (
                    select 1 from group_quotas q join groups g on g.id = q.group_id
                     where q.group_id = target and q.is_owner and q.career_id <> g.owner_career_id
                ) then
                    raise exception 'El cupo dueño del grupo debe ser de su carrera dueña'
                        using errcode = '23514', constraint = 'group_quotas_owner_career';
                end if;
            end
            $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function group_quotas_check_group(target uuid) returns void language plpgsql as $$
            declare
                seats bigint;
                group_capacity integer;
            begin
                select capacity into group_capacity from groups where id = target for no key update;
                select coalesce(sum(max_seats), 0) into seats from group_quotas where group_id = target;

                if seats > group_capacity then
                    raise exception 'HC-07: los cupos del grupo suman % y su capacidad es %', seats, group_capacity
                        using errcode = '23514', constraint = 'group_quotas_within_capacity';
                end if;

                if exists (
                    select 1 from group_quotas q join groups g on g.id = q.group_id
                     where q.group_id = target and q.is_owner and q.career_id <> g.owner_career_id
                ) then
                    raise exception 'El cupo dueño del grupo debe ser de su carrera dueña'
                        using errcode = '23514', constraint = 'group_quotas_owner_career';
                end if;
            end
            $$;
            SQL);
    }
};

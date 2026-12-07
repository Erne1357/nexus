<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La bitácora de los paquetes de datos (`php artisan data:apply`, ADR-0042): una fila por corrida, real o simulacro, con el
 * nombre del archivo y su huella sha256 (el archivo nunca entra al repositorio), el motivo, quién la corrió, si fue
 * simulacro, cómo terminó (`succeeded` o `failed`), cuándo empezó y terminó, el resultado de cada operación
 * (`[{index, type, changed, line}]`) y, si falló, el error y el número de la operación que lo dio.
 *
 * Es bitácora, así que es inmutable como `activity_log`: PostgreSQL rechaza UPDATE, DELETE y TRUNCATE venga de donde
 * venga. `create or replace` porque `migrate:fresh` borra las tablas (y con ellas los triggers) pero no las funciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_package_runs', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->string('file_name');
            $table->char('file_sha256', 64);
            $table->text('reason');
            $table->foreignUuid('user_id')->constrained('users');
            $table->boolean('dry_run');
            $table->string('status', 16);
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at');
            $table->jsonb('outcomes')->default(DB::raw("'[]'::jsonb"));
            $table->text('error')->nullable();
            $table->smallInteger('failed_index')->nullable();
            $table->timestampsTz();

            $table->index('started_at');
        });

        DB::unprepared(<<<'SQL'
            alter table data_package_runs add constraint data_package_runs_status_check check (status in ('succeeded', 'failed'));

            create or replace function data_package_runs_reject_changes() returns trigger
            language plpgsql as $$
            begin
                raise exception 'data_package_runs es inmutable: no se permite %', tg_op;
            end;
            $$;

            create trigger data_package_runs_immutable_rows
                before update or delete on data_package_runs
                for each row execute function data_package_runs_reject_changes();

            create trigger data_package_runs_immutable_truncate
                before truncate on data_package_runs
                for each statement execute function data_package_runs_reject_changes();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('data_package_runs');
        DB::unprepared('drop function if exists data_package_runs_reject_changes()');
    }
};

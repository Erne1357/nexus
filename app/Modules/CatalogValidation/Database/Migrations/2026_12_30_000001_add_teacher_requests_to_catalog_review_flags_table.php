<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las solicitudes del jefe a Recursos Humanos (CV26): `request` dice que la observación es una solicitud y
 * `request_reason`, el motivo de una baja. Solo agrega (ADR-0033): el release anterior no escribe ni lee estas columnas
 * y sigue leyendo `flag`, que no gana valores nuevos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_review_flags', function (Blueprint $table) {
            $table->string('request')->nullable();
            $table->string('request_reason')->nullable();
        });

        DB::statement("alter table catalog_review_flags add constraint catalog_review_flags_request_check check (request is null or (request = 'discharge_request' and flag = 'inactive') or (request = 'missing_position' and flag = 'missing_data'))");
        DB::statement("alter table catalog_review_flags add constraint catalog_review_flags_request_reason_check check (request_reason is null or request_reason in ('retirement', 'resignation', 'department_change', 'no_longer_works', 'deceased', 'other'))");
        DB::statement("alter table catalog_review_flags add constraint catalog_review_flags_request_reason_present_check check ((request is not distinct from 'discharge_request') = (request_reason is not null))");
        DB::statement("alter table catalog_review_flags add constraint catalog_review_flags_request_comment_check check ((request is distinct from 'missing_position' and request_reason is distinct from 'other') or btrim(coalesce(comment, '')) <> '')");
    }

    public function down(): void
    {
        foreach (['request_check', 'request_reason_check', 'request_reason_present_check', 'request_comment_check'] as $check) {
            DB::statement("alter table catalog_review_flags drop constraint if exists catalog_review_flags_{$check}");
        }

        Schema::table('catalog_review_flags', function (Blueprint $table) {
            $table->dropColumn(['request', 'request_reason']);
        });
    }
};

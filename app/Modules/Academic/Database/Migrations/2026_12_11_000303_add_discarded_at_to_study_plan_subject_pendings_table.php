<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «No es de este plan» (1.168, CV24): un pendiente de la migración del SII que Servicios Escolares descarta queda resuelto
 * sin lugar. `discarded_at` solo existe con `resolved_at` (CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_plan_subject_pendings', function (Blueprint $table) {
            $table->timestampTz('discarded_at')->nullable();
        });

        DB::statement('alter table study_plan_subject_pendings add constraint study_plan_subject_pendings_discarded_check check (discarded_at is null or resolved_at is not null)');
    }

    public function down(): void
    {
        DB::statement('alter table study_plan_subject_pendings drop constraint if exists study_plan_subject_pendings_discarded_check');

        Schema::table('study_plan_subject_pendings', function (Blueprint $table) {
            $table->dropColumn('discarded_at');
        });
    }
};

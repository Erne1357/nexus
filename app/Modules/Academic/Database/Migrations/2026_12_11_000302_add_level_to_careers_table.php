<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nivel de la carrera (1.163): licenciatura o posgrado. Lo llena `academic:fill-plan-facts-from-sii` desde el
 * `nivel_escolar` del SII (L o P).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('careers', function (Blueprint $table) {
            $table->string('level', 20)->nullable();
        });

        DB::statement("alter table careers add constraint careers_level_check check (level is null or level in ('licenciatura','posgrado'))");
    }

    public function down(): void
    {
        DB::statement('alter table careers drop constraint if exists careers_level_check');

        Schema::table('careers', function (Blueprint $table) {
            $table->dropColumn('level');
        });
    }
};

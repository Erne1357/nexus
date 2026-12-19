<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que el SII sabe de un plan y Nexus no tenía (1.163): el término de su vigencia (null = sin término) y la carga
 * de créditos mínima y máxima por semestre. Las llena `academic:fill-plan-facts-from-sii` y se editan por UpdateStudyPlan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_plans', function (Blueprint $table) {
            $table->date('valid_until')->nullable();
            $table->smallInteger('min_load')->nullable();
            $table->smallInteger('max_load')->nullable();
        });

        DB::statement('alter table study_plans add constraint study_plans_loads_check check ((min_load is null or min_load >= 0) and (max_load is null or max_load >= 0) and (min_load is null or max_load is null or min_load <= max_load))');
        DB::statement('alter table study_plans add constraint study_plans_validity_check check (valid_until is null or valid_from is null or valid_until >= valid_from)');
    }

    public function down(): void
    {
        DB::statement('alter table study_plans drop constraint if exists study_plans_loads_check');
        DB::statement('alter table study_plans drop constraint if exists study_plans_validity_check');

        Schema::table('study_plans', function (Blueprint $table) {
            $table->dropColumn(['valid_until', 'min_load', 'max_load']);
        });
    }
};

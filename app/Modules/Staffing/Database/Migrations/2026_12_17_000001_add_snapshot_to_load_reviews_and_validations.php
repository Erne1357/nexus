<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VC-08 (tarea 1.228): la foto de cada grupo al revisarlo (`load_group_reviews.snapshot`) y de los grupos de la carga al validar
 * (`load_validations.snapshot`), para decir qué cambió después. Nulas: las marcas y validaciones anteriores no la tienen y se
 * leen con la bitácora. Aditiva (expand).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('load_group_reviews', function (Blueprint $table): void {
            $table->jsonb('snapshot')->nullable();
        });

        Schema::table('load_validations', function (Blueprint $table): void {
            $table->jsonb('snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('load_validations', function (Blueprint $table): void {
            $table->dropColumn('snapshot');
        });

        Schema::table('load_group_reviews', function (Blueprint $table): void {
            $table->dropColumn('snapshot');
        });
    }
};

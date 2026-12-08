<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EXP-02 (tarea 1.118): la llave del nombre normalizado de la materia (SubjectNameKey), con la que casan las materias
 * que se llaman igual en otras retículas. La escribe el modelo al guardar el nombre; las que ya existen la reciben con
 * `academic:subject-name-keys`, no aquí. Nula y con índice: compatible con el release anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('name_key')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropIndex(['name_key']);
            $table->dropColumn('name_key');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El avance de cada usuario en los tutoriales (TU-05, diseño de tutoriales del 7 de diciembre de 2026): un renglón por
 * usuario y llave (`eleccion`, `credencial`, `presentacion` o `invitacion`, el aviso del primer ingreso), con su estado
 * (TutorialStatus), el último paso al que llegó y cuándo lo empezó, lo terminó o lo dejó para después. No es catálogo
 * ni bitácora: se crea y se actualiza; nunca se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tutorial_progress', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('tutorial', 40);
            $table->string('status', 20);
            $table->unsignedSmallInteger('step')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('dismissed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'tutorial']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutorial_progress');
    }
};

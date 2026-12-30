<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La solicitud a la que pertenece un préstamo de salón (docs/dominio/modelo-de-datos.md, `interdepartmental_agreements`;
 * D9 de «Acuerdos entre departamentos»). Los renglones que se piden juntos al asignar un salón a un grupo (uno por día
 * y rango de horas) comparten este uuid, y la pantalla Acuerdos los muestra como una tarjeta con decisión por día.
 * Fase expand: nulo para los préstamos de antes y para los grupos compartidos; la pantalla agrupa los de antes por
 * grupo y salón.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interdepartmental_agreements', function (Blueprint $table) {
            $table->uuid('request_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('interdepartmental_agreements', function (Blueprint $table) {
            $table->dropIndex(['request_id']);
            $table->dropColumn('request_id');
        });
    }
};

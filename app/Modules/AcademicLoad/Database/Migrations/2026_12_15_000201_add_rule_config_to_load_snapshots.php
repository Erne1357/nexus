<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La foto de la configuración de choques con que se publicó cada versión (RC-05, docs/dominio/modelo-de-datos.md,
 * `load_snapshots`). Se escribe al crear la fila, en la misma transacción que la publicación; el trigger de
 * inmutabilidad no cambia. Las versiones anteriores quedan con nulo y valen la configuración de fábrica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('load_snapshots', function (Blueprint $table) {
            $table->jsonb('rule_config')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('load_snapshots', function (Blueprint $table) {
            $table->dropColumn('rule_config');
        });
    }
};

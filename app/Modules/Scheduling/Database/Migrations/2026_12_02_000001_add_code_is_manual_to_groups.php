<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El nombre propio de un grupo (tarea 1.91; reglas-de-negocio.md, GN-01): `code_is_manual` marca que la clave se puso a
 * mano y AssignGroupCode ya no la recalcula por la hora. Expand-safe: la columna nace con default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('code_is_manual')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('code_is_manual');
        });
    }
};

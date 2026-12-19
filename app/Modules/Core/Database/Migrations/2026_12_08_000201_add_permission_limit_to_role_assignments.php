<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las pestañas del personal de área (CO-14, CO-15, tarea 1.114): `role_assignments.permission_limit` (jsonb, nula).
 * Nula es «todo lo que el puesto concede» (los nombramientos de hoy y los que hace el admin); un arreglo de claves de
 * permiso deja al nombramiento solo esas (Actor::contributing()). Por ahora solo el puesto `personal` la lleva (CHECK
 * `role_assignments_permission_limit_check`).
 *
 * Solo agrega una columna nula y un CHECK que todas las filas cumplen: el release anterior no la conoce, no la escribe
 * y la lee como si no existiera, que es «sin límite» (expand/contract, ADR-0033). El trigger de `role_assignments` ya
 * sube `users.authz_version` en cada cambio, así que el snapshot cacheado se invalida solo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_assignments', function (Blueprint $table) {
            $table->jsonb('permission_limit')->nullable();
        });

        DB::statement("ALTER TABLE role_assignments ADD CONSTRAINT role_assignments_permission_limit_check CHECK (permission_limit IS NULL OR (jsonb_typeof(permission_limit) = 'array' AND role = 'personal'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE role_assignments DROP CONSTRAINT IF EXISTS role_assignments_permission_limit_check');

        Schema::table('role_assignments', function (Blueprint $table) {
            $table->dropColumn('permission_limit');
        });
    }
};

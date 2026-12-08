<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Enviar credenciales» (CF-11): `users.credentials_sent_at` (timestamptz, nula) es cuándo se le mandaron por última vez
 * su usuario y una contraseña temporal (SendTemporaryCredentials). Solo agrega una columna nula (expand/contract,
 * ADR-0033): el release anterior la ignora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('credentials_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('credentials_sent_at');
        });
    }
};

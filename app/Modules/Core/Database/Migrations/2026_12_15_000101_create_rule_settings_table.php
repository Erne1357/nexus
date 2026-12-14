<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `rule_settings`: el estado (Bloquea, Avisa o Apagado) de cada choque, en la base global (`department_id` nulo) o como
 * excepción de un departamento académico (RC-01, RC-02). Solo agrega una tabla (expand/contract, ADR-0033). Sin fila, el
 * choque está en su estado de fábrica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_settings', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->string('rule', 8);
            $table->foreignUuid('department_id')->nullable()->constrained('org_units');
            $table->string('state');
            $table->text('reason');
            $table->foreignUuid('updated_by')->constrained('users');
            $table->timestampsTz();
        });

        DB::statement('create unique index rule_settings_rule_department_unique on rule_settings (rule, department_id) nulls not distinct');
        DB::statement("alter table rule_settings add constraint rule_settings_state_check check (state in ('blocks','warns','off'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_settings');
    }
};

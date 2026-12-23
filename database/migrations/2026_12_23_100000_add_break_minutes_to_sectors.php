<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Intervalo por setor na escala (23/12/2026) — ver
 * docs/funcionalidades/escala-funcionarios.md.
 *
 * `sectors.work_schedule_break_minutes`: o intervalo de refeição do setor,
 * em minutos (ex.: 90 = 1h30). Nulo = o da regra vigente
 * (`work_schedule_rules.break_minutes`). Marcado só pelo RH em Regras da
 * Escala, entre o intervalo da regra e o máximo da CLT
 * (`Limits::BREAK_MAX`). Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sectors', 'work_schedule_break_minutes')) {
            Schema::table('sectors', function (Blueprint $table) {
                $table->unsignedSmallInteger('work_schedule_break_minutes')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sectors', 'work_schedule_break_minutes')) {
            Schema::table('sectors', function (Blueprint $table) {
                $table->dropColumn('work_schedule_break_minutes');
            });
        }
    }
};

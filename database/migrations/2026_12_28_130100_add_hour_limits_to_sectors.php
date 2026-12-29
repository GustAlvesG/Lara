<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Limite de horas por setor na escala (28/12/2026), em minutos: por dia e por
 * semana (segunda a domingo). Nulo = o da regra vigente
 * (`work_schedule_rules`). Marcados só pelo RH em Regras da Escala, nunca acima
 * da regra — e, se a regra baixar depois, vale o menor dos dois
 * (Limits::withSectorHours). Idempotente.
 */
return new class extends Migration
{
    private const COLUMNS = ['work_schedule_daily_minutes', 'work_schedule_weekly_minutes'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            if (!Schema::hasColumn('sectors', $column)) {
                Schema::table('sectors', fn (Blueprint $table) => $table->unsignedSmallInteger($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('sectors', $column)) {
                Schema::table('sectors', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};

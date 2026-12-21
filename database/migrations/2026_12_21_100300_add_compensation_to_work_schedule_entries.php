<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compensação marcada na montagem da escala (21/12/2026) — ver
 * docs/funcionalidades/escala-funcionarios.md.
 *
 * `work_schedule_entries.compensation_minutes`: ajuste da saída do dia, em
 * minutos, sobre o turno (+6 = sai 6 minutos depois; -24 = sai 24 antes).
 * O setor marca o dia na grade em vez de cadastrar um turno especial
 * ("08:00–17:30"). O `end_time` do dia já vem com o ajuste; esta coluna diz
 * que o dia é de compensação e quanto. 0 = dia normal. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('work_schedule_entries', 'compensation_minutes')) {
            Schema::table('work_schedule_entries', function (Blueprint $table) {
                $table->smallInteger('compensation_minutes')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('work_schedule_entries', 'compensation_minutes')) {
            Schema::table('work_schedule_entries', function (Blueprint $table) {
                $table->dropColumn('compensation_minutes');
            });
        }
    }
};

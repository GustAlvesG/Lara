<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compensação semanal da escala (21/12/2026) — ver
 * docs/funcionalidades/escala-funcionarios.md.
 *
 * - `sectors.work_schedule_compensation`: o setor tem acordo de compensação
 *   (ex.: 4 dias de 8h30 e 1 de 8h00 = 42h). Marcado pelo RH em
 *   Funcionários › Regras da Escala, não pelo próprio setor.
 * - `work_schedule_rules.compensation_extra_minutes`: quanto o dia pode passar
 *   do limite diário no setor com compensação (CLT art. 59: até 2h). Fica na
 *   regra, com a vigência dela, e não no código; as linhas que já existem
 *   recebem as 2h.
 *
 * A semana (limite semanal de segunda a domingo) continua valendo igual.
 * Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sectors', 'work_schedule_compensation')) {
            Schema::table('sectors', function (Blueprint $table) {
                $table->boolean('work_schedule_compensation')->default(false);
            });
        }

        if (!Schema::hasColumn('work_schedule_rules', 'compensation_extra_minutes')) {
            Schema::table('work_schedule_rules', function (Blueprint $table) {
                $table->unsignedSmallInteger('compensation_extra_minutes')->default(120);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('work_schedule_rules', 'compensation_extra_minutes')) {
            Schema::table('work_schedule_rules', function (Blueprint $table) {
                $table->dropColumn('compensation_extra_minutes');
            });
        }

        if (Schema::hasColumn('sectors', 'work_schedule_compensation')) {
            Schema::table('sectors', function (Blueprint $table) {
                $table->dropColumn('work_schedule_compensation');
            });
        }
    }
};

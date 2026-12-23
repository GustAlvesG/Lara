<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regra de locação (bloqueio de quadra) ↔ agendamento de luz do Home Assistant
 * (23/12/2026). Bloqueio costuma ser evento, e evento precisa de luz: ao criar
 * a regra de exclusão, quem tem permissão de luz pode pedir que o Lara crie o
 * agendamento "Por horário" das quadras dela. A coluna amarra os dois, para
 * editar e excluir juntos (ScheduleRuleWriter).
 *
 * Sem chave estrangeira: a regra usa SoftDeletes, e quem apaga o agendamento
 * junto é o ScheduleRuleWriter. Idempotente, com índice de nome curto (MySQL
 * limita a 64 caracteres).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('home_assistant_overrides', 'schedule_rule_id')) {
            return;
        }

        Schema::table('home_assistant_overrides', function (Blueprint $table) {
            $table->unsignedBigInteger('schedule_rule_id')->nullable()->after('origin');
            $table->index('schedule_rule_id', 'hao_schedule_rule_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('home_assistant_overrides', 'schedule_rule_id')) {
            return;
        }

        Schema::table('home_assistant_overrides', function (Blueprint $table) {
            $table->dropIndex('hao_schedule_rule_idx');
            $table->dropColumn('schedule_rule_id');
        });
    }
};

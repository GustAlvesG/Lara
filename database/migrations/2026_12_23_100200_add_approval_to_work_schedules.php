<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aprovação do RH na escala (23/12/2026) — ver
 * docs/funcionalidades/escala-funcionarios.md.
 *
 * O setor monta e ENVIA ao RH (status `pending`, grade travada); o RH aprova
 * (vira a versão publicada) ou devolve com motivo.
 *
 * work_schedules:
 * - submitted_by / submitted_at: quem enviou e quando (só enquanto `pending`);
 * - submit_justification / submit_change_reason: a justificativa dos avisos
 *   e o motivo da alteração escritos no envio (vão para a versão na aprovação);
 * - returned_by / returned_at / return_reason: a última devolução do RH
 *   (some no envio seguinte).
 *
 * work_schedule_versions:
 * - submitted_by / submitted_at: quem enviou; `published_by` passa a ser quem
 *   aprovou. Versões de antes ficam com nulo.
 *
 * Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_schedules', function (Blueprint $table) {
            if (!Schema::hasColumn('work_schedules', 'submitted_by')) {
                $table->unsignedBigInteger('submitted_by')->nullable();
            }
            if (!Schema::hasColumn('work_schedules', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
            }
            if (!Schema::hasColumn('work_schedules', 'submit_justification')) {
                $table->text('submit_justification')->nullable();
            }
            if (!Schema::hasColumn('work_schedules', 'submit_change_reason')) {
                $table->text('submit_change_reason')->nullable();
            }
            if (!Schema::hasColumn('work_schedules', 'returned_by')) {
                $table->unsignedBigInteger('returned_by')->nullable();
            }
            if (!Schema::hasColumn('work_schedules', 'returned_at')) {
                $table->timestamp('returned_at')->nullable();
            }
            if (!Schema::hasColumn('work_schedules', 'return_reason')) {
                $table->text('return_reason')->nullable();
            }
        });

        Schema::table('work_schedule_versions', function (Blueprint $table) {
            if (!Schema::hasColumn('work_schedule_versions', 'submitted_by')) {
                $table->unsignedBigInteger('submitted_by')->nullable();
            }
            if (!Schema::hasColumn('work_schedule_versions', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach ([
            'work_schedules' => ['submitted_by', 'submitted_at', 'submit_justification', 'submit_change_reason', 'returned_by', 'returned_at', 'return_reason'],
            'work_schedule_versions' => ['submitted_by', 'submitted_at'],
        ] as $tableName => $columns) {
            $existing = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($tableName, $c)));
            if ($existing !== []) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($existing));
            }
        }
    }
};

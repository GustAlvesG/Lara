<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Escala de funcionários (21/12/2026) — ver
 * docs/funcionalidades/escala-funcionarios.md.
 *
 * - `work_schedule_rules`: os limites da lei com data de vigência (EC 141/2026:
 *   42h desde 16/12/2026, 40h desde 16/12/2027). Nenhum número fica no código:
 *   decisão nova do STF ou da convenção vira linha nova nesta tabela, pela tela.
 * - `holidays`: feriados (aviso de trabalho em feriado).
 * - `work_shifts`: os turnos de cada setor (entrada e saída).
 * - `work_schedules`: a escala de um setor num mês; `work_schedule_entries`
 *   são os dias de trabalho do rascunho (dia sem linha = folga).
 * - `work_schedule_versions`: cada publicação, congelada (nunca muda).
 *
 * Idempotente e com nomes de índice curtos (MySQL corta em 64 caracteres).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('work_schedule_rules')) {
            Schema::create('work_schedule_rules', function (Blueprint $table) {
                $table->id();
                $table->date('valid_from')->unique('wsr_valid_from_unique');
                $table->unsignedSmallInteger('weekly_minutes');
                $table->unsignedSmallInteger('daily_minutes');
                $table->unsignedSmallInteger('break_minutes');
                $table->unsignedTinyInteger('rest_days_per_week');
                $table->string('notes')->nullable();
                $table->timestamps();
            });

            // Os dois degraus da EC 141/2026. Antes de 16/12/2026 vale o
            // primeiro (não há escala anterior a esta função).
            DB::table('work_schedule_rules')->insert([
                [
                    'valid_from' => '2026-12-16',
                    'weekly_minutes' => 42 * 60,
                    'daily_minutes' => 8 * 60 + 24,
                    'break_minutes' => 60,
                    'rest_days_per_week' => 2,
                    'notes' => 'EC 141/2026: 42 horas semanais e 2 repousos; 8h24 por dia (liminar do STF nas ADIs 8041/8042).',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'valid_from' => '2027-12-16',
                    'weekly_minutes' => 40 * 60,
                    'daily_minutes' => 8 * 60,
                    'break_minutes' => 60,
                    'rest_days_per_week' => 2,
                    'notes' => 'EC 141/2026: 40 horas semanais.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (!Schema::hasTable('holidays')) {
            Schema::create('holidays', function (Blueprint $table) {
                $table->id();
                $table->date('date')->unique('holidays_date_unique');
                $table->string('name', 120);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('work_shifts')) {
            Schema::create('work_shifts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sector_id')->constrained('sectors', 'id', 'work_shifts_sector_fk')->cascadeOnDelete();
                $table->string('name', 60);
                $table->string('code', 4);
                $table->string('start_time', 5);
                $table->string('end_time', 5);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('work_schedules')) {
            Schema::create('work_schedules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sector_id')->constrained('sectors', 'id', 'work_schedules_sector_fk')->restrictOnDelete();
                $table->date('month');
                $table->string('status', 12)->default('draft');
                $table->unsignedInteger('current_version')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['sector_id', 'month'], 'work_schedules_sector_month_unique');
            });
        }

        if (!Schema::hasTable('work_schedule_entries')) {
            Schema::create('work_schedule_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_schedule_id')->constrained('work_schedules', 'id', 'wse_schedule_fk')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees', 'id', 'wse_employee_fk')->cascadeOnDelete();
                $table->date('date');
                $table->foreignId('work_shift_id')->nullable()->constrained('work_shifts', 'id', 'wse_shift_fk')->nullOnDelete();
                $table->string('start_time', 5);
                $table->string('end_time', 5);
                $table->timestamps();
                $table->unique(['work_schedule_id', 'employee_id', 'date'], 'wse_schedule_employee_date_unique');
                $table->index(['employee_id', 'date'], 'wse_employee_date_index');
            });
        }

        if (!Schema::hasTable('work_schedule_versions')) {
            Schema::create('work_schedule_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_schedule_id')->constrained('work_schedules', 'id', 'wsv_schedule_fk')->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->json('snapshot');
                $table->text('justification')->nullable();
                $table->text('change_reason')->nullable();
                $table->unsignedBigInteger('published_by')->nullable();
                $table->timestamp('published_at');
                $table->timestamps();
                $table->unique(['work_schedule_id', 'version'], 'wsv_schedule_version_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedule_versions');
        Schema::dropIfExists('work_schedule_entries');
        Schema::dropIfExists('work_schedules');
        Schema::dropIfExists('work_shifts');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('work_schedule_rules');
    }
};

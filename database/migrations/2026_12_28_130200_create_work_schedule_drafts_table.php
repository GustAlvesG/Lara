<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rascunhos guardados da escala (28/12/2026): cópias da grade, com nome, que
 * quem monta salva para comparar ou voltar atrás. A grade em uso continua em
 * `work_schedule_entries`; abrir um rascunho a substitui. `is_backup` é a cópia
 * automática da grade feita ao abrir um rascunho (uma por escala). Gravar só
 * pelo WorkScheduleService. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_schedule_drafts')) {
            return;
        }

        Schema::create('work_schedule_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_schedule_id')->constrained('work_schedules', 'id', 'wsd_schedule_fk')->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('entries');
            $table->boolean('is_backup')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedule_drafts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entradas do ingresso nos locais de entrada múltipla (24/12/2026) — ver
 * docs/funcionalidades/locais-de-acesso.md e ingressos.md.
 *
 * O check-in do Clube continua em `ticket_checkins` (único por ingresso e
 * dia: entrou, queimou). No Parque Aquático o ingresso entra, sai e volta:
 * cada entrada é uma linha aqui, sem trava de unicidade, e o status do
 * ingresso não muda. Idempotente; nomes curtos (MySQL limita a 64).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ticket_area_entries') || !Schema::hasTable('tickets') || !Schema::hasTable('access_areas')) {
            return;
        }

        Schema::create('ticket_area_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ticket_id');
            $table->unsignedBigInteger('access_area_id');
            $table->unsignedBigInteger('ticket_event_day_id')->nullable();
            $table->unsignedBigInteger('day_key')->default(0);
            $table->dateTime('entered_at');
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->string('source', 20);
            $table->timestamps();

            $table->index(['ticket_id', 'access_area_id', 'day_key'], 'tae_ticket_area_idx');
            $table->foreign('ticket_id', 'tae_ticket_fk')->references('id')->on('tickets')->cascadeOnDelete();
            $table->foreign('access_area_id', 'tae_area_fk')->references('id')->on('access_areas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_area_entries');
    }
};

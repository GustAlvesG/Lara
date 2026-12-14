<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SIV — motos e scooters elétricas (14/12/2026). Elas não têm placa, então a
 * câmera não as identifica: a secretaria cadastra o sócio, o chassi e de 1 a
 * 3 fotos.
 *
 * Matrícula e nome são cópia do MultiClubes no momento do cadastro: a busca
 * funciona mesmo com ele fora do ar.
 *
 * `active_chassis` repete o chassi só enquanto o cadastro está ativo (nulo na
 * baixa e no "sem chassi"). É nele que fica o índice único: o mesmo chassi
 * não entra em dois cadastros ativos, nem com dois envios ao mesmo tempo, e
 * pode voltar no nome de outro sócio depois da baixa.
 *
 * Idempotente (hasTable). Nomes de índice curtos (MySQL: até 64).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('electric_vehicles')) {
            Schema::create('electric_vehicles', function (Blueprint $table) {
                $table->id();
                // Id do sócio no MultiClubes (dbo.Members.Id) — banco externo, sem FK.
                $table->unsignedBigInteger('member_id');
                $table->string('member_name', 160);
                $table->string('title_code', 20);
                $table->boolean('member_titular')->default(false);
                // Maiúsculas, só letras e números. Nulo = sem chassi / ilegível.
                $table->string('chassis', 30)->nullable();
                $table->string('active_chassis', 30)->nullable();
                $table->string('no_chassis_reason', 255)->nullable();
                $table->string('brand_model', 80)->nullable();
                $table->string('color', 40)->nullable();
                $table->text('notes')->nullable();
                // Quem fez, com o nome copiado (o usuário pode ser removido depois).
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->string('updated_by_name', 120)->nullable();
                // Baixa (vendeu, trocou…): o registro fica, fora da busca da guarita.
                $table->timestamp('retired_at')->nullable();
                $table->unsignedBigInteger('retired_by')->nullable();
                $table->string('retired_by_name', 120)->nullable();
                $table->string('retired_reason', 255)->nullable();
                $table->timestamps();

                $table->unique('active_chassis', 'ev_active_chassis_uq');
                $table->index('chassis', 'ev_chassis_idx');
                $table->index('title_code', 'ev_title_idx');
                $table->index('member_id', 'ev_member_idx');
            });
        }

        if (! Schema::hasTable('electric_vehicle_photos')) {
            Schema::create('electric_vehicle_photos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('electric_vehicle_id')->constrained('electric_vehicles', 'id', 'ev_photos_vehicle_fk')->cascadeOnDelete();
                // Caminhos no disco privado `local`.
                $table->string('file', 160);
                $table->string('thumb', 160);
                $table->unsignedTinyInteger('position')->default(1);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('electric_vehicle_photos');
        Schema::dropIfExists('electric_vehicles');
    }
};

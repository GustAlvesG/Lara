<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SIV — busca por pessoa e por horário (07/12/2026): as duas buscas leem
 * `parkings` por faixa de horário. A tabela passava de 1,2 milhão de linhas
 * sem índice nenhum além do id; a busca de placa (placa + dia) também ganha.
 *
 * Idempotente: em produção o índice pode ter sido criado à mão.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('parkings', 'parkings_entry_date_idx')) {
            Schema::table('parkings', function (Blueprint $table) {
                $table->index('entry_date', 'parkings_entry_date_idx');
            });
        }

        if (! Schema::hasIndex('parkings', 'parkings_plate_entry_idx')) {
            Schema::table('parkings', function (Blueprint $table) {
                $table->index(['plate', 'entry_date'], 'parkings_plate_entry_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::table('parkings', function (Blueprint $table) {
            $table->dropIndex('parkings_entry_date_idx');
            $table->dropIndex('parkings_plate_entry_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contrato da reserva social assinado no Lara (01/12/2026).
 *
 * - `place_groups.social_contract_template_id` e `places.social_contract_template_id`:
 *   o modelo de Assinaturas do contrato — no grupo, com exceção no espaço.
 *   Guarda a RAIZ do modelo (`signature_templates.root_id`): uma versão nova
 *   do modelo vale sozinha para as próximas reservas.
 * - `social_bookings.signature_document_id`: o documento de assinatura gerado
 *   a partir da reserva (o último; um cancelado dá lugar a outro).
 *   Assinado, a reserva fica "contrato ok" sozinha.
 *
 * Sem FK: os módulos se ligam por id solto, como o resto de Assinaturas.
 * Idempotente (homologação pode já ter as colunas).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('place_groups', 'social_contract_template_id')) {
            Schema::table('place_groups', function (Blueprint $table) {
                $table->unsignedBigInteger('social_contract_template_id')->nullable();
            });
        }

        if (! Schema::hasColumn('places', 'social_contract_template_id')) {
            Schema::table('places', function (Blueprint $table) {
                $table->unsignedBigInteger('social_contract_template_id')->nullable();
            });
        }

        if (! Schema::hasColumn('social_bookings', 'signature_document_id')) {
            Schema::table('social_bookings', function (Blueprint $table) {
                $table->unsignedBigInteger('signature_document_id')->nullable();
                $table->index('signature_document_id', 'social_bookings_sig_doc_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('social_bookings', 'signature_document_id')) {
            Schema::table('social_bookings', function (Blueprint $table) {
                $table->dropIndex('social_bookings_sig_doc_idx');
                $table->dropColumn('signature_document_id');
            });
        }

        foreach (['places', 'place_groups'] as $tabela) {
            if (Schema::hasColumn($tabela, 'social_contract_template_id')) {
                Schema::table($tabela, function (Blueprint $table) {
                    $table->dropColumn('social_contract_template_id');
                });
            }
        }
    }
};

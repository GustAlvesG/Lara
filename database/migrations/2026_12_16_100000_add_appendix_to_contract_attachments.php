<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anexos do contrato como parte do documento (16/12/2026, decisão do usuário).
 *
 *  - `signature_contract_attachments.with_initials`: o anexo recebe o visto
 *    de página (Gerência e quem assina), como as folhas do contrato.
 *  - `signature_attachments.appendix`: o anexo está DENTRO do PDF do
 *    documento, depois do texto (só os que vêm de um contrato);
 *    `appendix_initials` diz se as páginas dele levam o visto.
 *
 * Idempotente: pode rodar de novo sem quebrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('signature_contract_attachments') && !Schema::hasColumn('signature_contract_attachments', 'with_initials')) {
            Schema::table('signature_contract_attachments', function (Blueprint $table) {
                $table->boolean('with_initials')->default(true)->after('sha256');
            });
        }

        if (Schema::hasTable('signature_attachments') && !Schema::hasColumn('signature_attachments', 'appendix')) {
            Schema::table('signature_attachments', function (Blueprint $table) {
                $table->boolean('appendix')->default(false)->after('sha256');
                $table->boolean('appendix_initials')->default(false)->after('appendix');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('signature_attachments', 'appendix')) {
            Schema::table('signature_attachments', function (Blueprint $table) {
                $table->dropColumn(['appendix', 'appendix_initials']);
            });
        }

        if (Schema::hasColumn('signature_contract_attachments', 'with_initials')) {
            Schema::table('signature_contract_attachments', function (Blueprint $table) {
                $table->dropColumn('with_initials');
            });
        }
    }
};

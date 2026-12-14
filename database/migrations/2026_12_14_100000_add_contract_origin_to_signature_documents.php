<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contratos × Assinaturas (14/12/2026): cada documento de contrato aparece só
 * no módulo Contratos.
 *
 * `signature_contracts.signature_document_id` aponta só para o documento ATUAL
 * do contrato: reaberto ou recusado, o contrato solta o documento antigo, e o
 * documento cancelado/recusado cairia na lista de Assinaturas. A origem agora
 * fica no próprio documento (`signature_contract_id`), gravada pelo
 * ContractDocumentGenerator e nunca apagada. Sem FK: contrato cancelado pode
 * ser excluído e o documento de assinatura fica (11/12/2026).
 *
 * O preenchimento dos documentos que já existem usa, nesta ordem: o documento
 * atual de cada contrato, o evento `document_generated` da trilha do contrato
 * e a descrição do modelo de uso único que o gerador cria
 * ("… (contrato #N).").
 *
 * Idempotente (hasColumn; o preenchimento só toca documento sem origem).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('signature_documents', 'signature_contract_id')) {
            Schema::table('signature_documents', function (Blueprint $table) {
                $table->unsignedBigInteger('signature_contract_id')->nullable()->after('signature_template_id');
                $table->index('signature_contract_id', 'sig_docs_contract_idx');
            });
        }

        $this->backfill();
    }

    public function down(): void
    {
        if (Schema::hasColumn('signature_documents', 'signature_contract_id')) {
            Schema::table('signature_documents', function (Blueprint $table) {
                $table->dropIndex('sig_docs_contract_idx');
                $table->dropColumn('signature_contract_id');
            });
        }
    }

    private function backfill(): void
    {
        if (!Schema::hasTable('signature_contracts')) {
            return;
        }

        $marca = function (int $documento, int $contrato): void {
            DB::table('signature_documents')
                ->where('id', $documento)
                ->whereNull('signature_contract_id')
                ->update(['signature_contract_id' => $contrato]);
        };

        // 1. O documento atual de cada contrato.
        DB::table('signature_contracts')->whereNotNull('signature_document_id')
            ->orderBy('id')
            ->get(['id', 'signature_document_id'])
            ->each(fn($c) => $marca((int) $c->signature_document_id, (int) $c->id));

        // 2. Os gerados antes (reaberto, recusado, gerado de novo): a trilha do contrato.
        if (Schema::hasTable('signature_contract_events')) {
            DB::table('signature_contract_events')->where('event', 'document_generated')
                ->orderBy('id')
                ->get(['signature_contract_id', 'payload'])
                ->each(function ($e) use ($marca) {
                    $dados = json_decode((string) $e->payload, true);

                    if (is_array($dados) && isset($dados['documento']) && is_numeric($dados['documento'])) {
                        $marca((int) $dados['documento'], (int) $e->signature_contract_id);
                    }
                });
        }

        // 3. O modelo de uso único do gerador traz o número do contrato na descrição.
        DB::table('signature_templates')
            ->where('single_use', true)
            ->where('description', 'like', 'Contrato redigido no módulo Contratos (contrato #%')
            ->get(['id', 'description'])
            ->each(function ($t) {
                if (!preg_match('/\(contrato #(\d+)\)/', (string) $t->description, $m)) {
                    return;
                }

                DB::table('signature_documents')
                    ->where('signature_template_id', $t->id)
                    ->whereNull('signature_contract_id')
                    ->update(['signature_contract_id' => (int) $m[1]]);
            });
    }
};

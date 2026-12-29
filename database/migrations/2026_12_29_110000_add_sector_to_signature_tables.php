<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Assinaturas por setor (29/12/2026).
 *
 *  - o documento é de UM setor (`sector_id` + o nome em retrato, como nos
 *    contratos). Documento de contrato fica sem: vale o setor do contrato;
 *  - o modelo é de UM OU MAIS setores, pela RAIZ das versões: revisar o
 *    modelo não mexe em quem o usa;
 *  - o termo de menores diz o setor dos documentos que gera (o tablet e o
 *    site não têm atendente de quem herdar).
 *
 * Os que já existiam (decisão do usuário): vão para o Atendimento, menos os de
 * modelo criado por alguém da TI, que vão para a TI. O PDF enviado pronto tem
 * um modelo próprio, criado por quem enviou, e segue a mesma regra. Acesso
 * total troca depois, na tela.
 *
 * Idempotente, sem FK (como as outras tabelas da assinatura): só preenche o
 * que está sem setor. Setor "Atendimento" ou "TI" inexistente = fica sem.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('signature_documents', 'sector_id')) {
            Schema::table('signature_documents', function (Blueprint $table) {
                $table->unsignedBigInteger('sector_id')->nullable()->index('sig_documents_sector_idx');
                $table->string('sector_name', 120)->nullable();
            });
        }

        if (!Schema::hasColumn('signature_minor_terms', 'sector_id')) {
            Schema::table('signature_minor_terms', function (Blueprint $table) {
                $table->unsignedBigInteger('sector_id')->nullable();
                $table->string('sector_name', 120)->nullable();
            });
        }

        if (!Schema::hasTable('signature_template_sectors')) {
            Schema::create('signature_template_sectors', function (Blueprint $table) {
                $table->unsignedBigInteger('template_root_id');
                $table->unsignedBigInteger('sector_id')->index('sig_template_sectors_sector_idx');
                $table->primary(['template_root_id', 'sector_id'], 'sig_template_sectors_pk');
            });
        }

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('signature_template_sectors');

        Schema::table('signature_documents', function (Blueprint $table) {
            $table->dropIndex('sig_documents_sector_idx');
            $table->dropColumn(['sector_id', 'sector_name']);
        });

        Schema::table('signature_minor_terms', function (Blueprint $table) {
            $table->dropColumn(['sector_id', 'sector_name']);
        });
    }

    private function backfill(): void
    {
        if (!Schema::hasTable('sectors') || !Schema::hasTable('user_sector')) {
            return;
        }

        $setor = fn(string $nome) => DB::table('sectors')->whereRaw('LOWER(name) = ?', [mb_strtolower($nome)])->first(['id', 'name']);
        $atendimento = $setor('Atendimento');
        $ti = $setor('TI');
        $daTi = $ti ? DB::table('user_sector')->where('sector_id', $ti->id)->pluck('user_id')->map(fn($id) => (int) $id)->all() : [];

        $versoes = DB::table('signature_templates')->orderBy('version')->orderBy('id')->get(['id', 'root_id', 'single_use', 'created_by']);

        foreach ($versoes->groupBy(fn($t) => (int) ($t->root_id ?? $t->id)) as $raiz => $linhas) {
            // Quem criou o modelo é quem criou a primeira versão.
            $destino = in_array((int) $linhas->first()->created_by, $daTi, true) ? $ti : $atendimento;

            if (!$destino) {
                continue;
            }

            if (!$linhas->first()->single_use && !DB::table('signature_template_sectors')->where('template_root_id', $raiz)->exists()) {
                DB::table('signature_template_sectors')->insert(['template_root_id' => $raiz, 'sector_id' => $destino->id]);
            }

            $ids = $linhas->pluck('id')->all();
            $valores = ['sector_id' => $destino->id, 'sector_name' => $destino->name];

            DB::table('signature_documents')
                ->whereIn('signature_template_id', $ids)
                ->whereNull('sector_id')
                ->whereNull('signature_contract_id')
                ->whereNotExists(fn($q) => $q->select(DB::raw(1))->from('signature_contracts')
                    ->whereColumn('signature_contracts.signature_document_id', 'signature_documents.id'))
                ->update($valores);

            DB::table('signature_minor_terms')
                ->whereIn('signature_template_id', $ids)
                ->whereNull('sector_id')
                ->update($valores);
        }
    }
};

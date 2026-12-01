<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Docs (02/12/2026): os conjuntos criados pelo `docs:sync-repo` (uma pasta de
 * docs/ cada) passaram a se editar pela tela — nome, descrição, ordem, tirar e
 * pôr. `source_seen` guarda os arquivos que o deploy já ofereceu ao conjunto:
 * só os novos entram, no fim, e o que a pessoa tirou não volta.
 *
 * Migration à parte (e não na 2026_12_01_110000) porque aquela já pode ter
 * rodado em algum banco. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('doc_collections') && ! Schema::hasColumn('doc_collections', 'source_seen')) {
            Schema::table('doc_collections', function (Blueprint $table) {
                $table->json('source_seen')->nullable()->after('source_key');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('doc_collections', 'source_seen')) {
            Schema::table('doc_collections', fn (Blueprint $table) => $table->dropColumn('source_seen'));
        }
    }
};

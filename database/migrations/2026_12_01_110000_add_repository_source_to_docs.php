<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Docs: documentações e conjuntos que vêm dos `.md` do repositório (a antiga
 * tela "Documentação" do menu da conta), mantidos pelo `docs:sync-repo` a cada
 * deploy — ver docs/funcionalidades/docs.md, "Documentações do repositório".
 *
 * `docs.source_path` (ex.: `docs/guias/ingressos.md`) marca a documentação do
 * repositório: não se edita pela tela, só pelo arquivo.
 * `doc_collections.source_key` marca o conjunto de uma pasta (esse se edita
 * pela tela — ver 2026_12_02_100000). Idempotente, nomes de índice curtos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('docs') && ! Schema::hasColumn('docs', 'source_path')) {
            Schema::table('docs', function (Blueprint $table) {
                $table->string('source_path', 255)->nullable()->after('legacy_id');
                $table->unique('source_path', 'docs_source_uq');
            });
        }

        if (Schema::hasTable('doc_collections') && ! Schema::hasColumn('doc_collections', 'source_key')) {
            Schema::table('doc_collections', function (Blueprint $table) {
                $table->string('source_key', 80)->nullable()->after('description');
                $table->unique('source_key', 'doc_coll_source_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('doc_collections', 'source_key')) {
            Schema::table('doc_collections', function (Blueprint $table) {
                $table->dropUnique('doc_coll_source_uq');
                $table->dropColumn('source_key');
            });
        }

        if (Schema::hasColumn('docs', 'source_path')) {
            Schema::table('docs', function (Blueprint $table) {
                $table->dropUnique('docs_source_uq');
                $table->dropColumn('source_path');
            });
        }
    }
};

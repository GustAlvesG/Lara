<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Docs › Importar pacote (29/12/2026): de qual pacote e arquivo a documentação
 * veio, para o reenvio reconhecê-la — ver docs/funcionalidades/docs.md,
 * "Importar pacote".
 *
 * NÃO é o `source_path`: aquele é do `docs:sync-repo`, trava a edição pela
 * tela e faz o deploy arquivar o que não está no repositório.
 *
 * `docs.package_key` = `<pacote>/<arquivo sem número>`; `package_version_id` =
 * a versão gravada pela última importação (se não é a atual, alguém editou
 * pela tela); `package_hash` = o conteúdo do arquivo na última importação.
 * Idempotente, nomes de índice curtos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('docs') && ! Schema::hasColumn('docs', 'package_key')) {
            Schema::table('docs', function (Blueprint $table) {
                $table->string('package_key', 191)->nullable()->after('source_path');
                $table->unsignedBigInteger('package_version_id')->nullable()->after('package_key');
                $table->char('package_hash', 40)->nullable()->after('package_version_id');
                $table->unique('package_key', 'docs_package_uq');
            });
        }

        if (Schema::hasTable('doc_collections') && ! Schema::hasColumn('doc_collections', 'package_key')) {
            Schema::table('doc_collections', function (Blueprint $table) {
                $table->string('package_key', 80)->nullable()->after('source_seen');
                $table->unique('package_key', 'doc_coll_package_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('doc_collections', 'package_key')) {
            Schema::table('doc_collections', function (Blueprint $table) {
                $table->dropUnique('doc_coll_package_uq');
                $table->dropColumn('package_key');
            });
        }

        if (Schema::hasColumn('docs', 'package_key')) {
            Schema::table('docs', function (Blueprint $table) {
                $table->dropUnique('docs_package_uq');
                $table->dropColumn(['package_key', 'package_version_id', 'package_hash']);
            });
        }
    }
};

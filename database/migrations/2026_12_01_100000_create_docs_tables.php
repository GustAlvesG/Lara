<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Docs (docs/funcionalidades/docs.md): documentação dos processos do
 * clube, com setores, tags, conjuntos, histórico e progresso de leitura.
 *
 * - `docs`: o agrupador. Título, resumo e texto puro da versão vigente ficam
 *   copiados aqui (busca e lista sem subconsulta); o conteúdo de verdade mora
 *   em `doc_versions`, uma linha por salvamento — nada é sobrescrito.
 * - `doc_sector`: setores que leem a documentação (`visibility = setores`).
 * - `doc_tag`: as tags (tabela `tags` compartilhada com Avisos e InfoClube).
 * - `doc_links`: quem cita quem, refeito a cada salvamento.
 * - `doc_collections` + `doc_collection_items`: conjuntos por assunto, em ordem.
 * - `doc_reads`: progresso de cada pessoa em cada documentação.
 *
 * `created_by`/`user_id` sem FK: `users` vive noutra conexão. `legacy_id`
 * guarda o _id do site antigo (docs.clubedosfuncionarios.com.br) para a
 * importação ser repetível sem duplicar. Nomes de índice curtos (limite de 64
 * do MySQL) e a migration idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('docs')) {
            Schema::create('docs', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 160)->unique('docs_slug_uq');
                $table->string('title', 200);
                $table->string('summary', 500)->nullable();
                $table->longText('search_text')->nullable();
                $table->string('status', 20)->default('draft');
                $table->string('visibility', 20)->default('general');
                $table->unsignedBigInteger('current_version_id')->nullable();
                // Última versão que NÃO foi "correção pequena": quem concluiu
                // antes dela vê "Atualizada desde a sua leitura".
                $table->unsignedBigInteger('major_version_id')->nullable();
                $table->unsignedInteger('versions_count')->default(0);
                $table->string('legacy_id', 40)->nullable()->unique('docs_legacy_uq');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['status', 'visibility'], 'docs_status_idx');
            });
        }

        if (! Schema::hasTable('doc_versions')) {
            Schema::create('doc_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('doc_id')->constrained('docs', 'id', 'docv_doc_fk')->cascadeOnDelete();
                $table->unsignedInteger('number');
                $table->string('title', 200);
                $table->string('summary', 500)->nullable();
                $table->string('format', 20);
                $table->longText('source');
                $table->longText('html');
                $table->string('note', 300)->nullable();
                $table->boolean('minor')->default(false);
                $table->unsignedBigInteger('restored_from_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->unique(['doc_id', 'number'], 'docv_number_uq');
            });
        }

        if (! Schema::hasTable('doc_sector')) {
            Schema::create('doc_sector', function (Blueprint $table) {
                $table->foreignId('doc_id')->constrained('docs', 'id', 'docs_sector_doc_fk')->cascadeOnDelete();
                $table->foreignId('sector_id')->constrained('sectors', 'id', 'docs_sector_sec_fk')->cascadeOnDelete();
                $table->primary(['doc_id', 'sector_id'], 'doc_sector_pk');
            });
        }

        if (! Schema::hasTable('doc_tag')) {
            Schema::create('doc_tag', function (Blueprint $table) {
                $table->foreignId('doc_id')->constrained('docs', 'id', 'doc_tag_doc_fk')->cascadeOnDelete();
                $table->foreignId('tag_id')->constrained('tags', 'id', 'doc_tag_tag_fk')->cascadeOnDelete();
                $table->primary(['doc_id', 'tag_id'], 'doc_tag_pk');
            });
        }

        if (! Schema::hasTable('doc_links')) {
            Schema::create('doc_links', function (Blueprint $table) {
                $table->foreignId('from_doc_id')->constrained('docs', 'id', 'doc_links_from_fk')->cascadeOnDelete();
                $table->foreignId('to_doc_id')->constrained('docs', 'id', 'doc_links_to_fk')->cascadeOnDelete();
                $table->primary(['from_doc_id', 'to_doc_id'], 'doc_links_pk');
                $table->index('to_doc_id', 'doc_links_to_idx');
            });
        }

        if (! Schema::hasTable('doc_collections')) {
            Schema::create('doc_collections', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 160)->unique('doc_coll_slug_uq');
                $table->string('title', 200);
                $table->string('description', 1000)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('doc_collection_items')) {
            Schema::create('doc_collection_items', function (Blueprint $table) {
                $table->foreignId('doc_collection_id')->constrained('doc_collections', 'id', 'doc_ci_coll_fk')->cascadeOnDelete();
                $table->foreignId('doc_id')->constrained('docs', 'id', 'doc_ci_doc_fk')->cascadeOnDelete();
                $table->unsignedInteger('position')->default(0);
                $table->primary(['doc_collection_id', 'doc_id'], 'doc_ci_pk');
            });
        }

        if (! Schema::hasTable('doc_reads')) {
            Schema::create('doc_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('doc_id')->constrained('docs', 'id', 'doc_reads_doc_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->unsignedTinyInteger('percent')->default(0);
                $table->timestamp('opened_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->unsignedBigInteger('completed_version_id')->nullable();
                $table->timestamps();

                $table->unique(['doc_id', 'user_id'], 'doc_reads_uq');
                $table->index('user_id', 'doc_reads_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_reads');
        Schema::dropIfExists('doc_collection_items');
        Schema::dropIfExists('doc_collections');
        Schema::dropIfExists('doc_links');
        Schema::dropIfExists('doc_tag');
        Schema::dropIfExists('doc_sector');
        Schema::dropIfExists('doc_versions');
        Schema::dropIfExists('docs');
    }
};

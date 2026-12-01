<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Docs (03/12/2026): arquivos anexos a uma documentação (planilha, PDF,
 * script, manual do fornecedor). O arquivo fica no FTP (disco
 * `docs_attachments`, config/filesystems.php), com nome UUID; `path` é o
 * caminho inteiro lá e `name`, o nome original. Tirar um anexo não apaga o
 * arquivo: `deleted_at` + `removed_by` (o histórico persiste e quem edita
 * ainda baixa). `uploaded_by`/`removed_by` sem FK: `users` vive noutra
 * conexão. Idempotente, nomes de índice curtos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('doc_attachments')) {
            return;
        }

        Schema::create('doc_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doc_id')->constrained('docs', 'id', 'doc_att_doc_fk')->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('path', 255)->unique('doc_att_path_uq');
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['doc_id', 'deleted_at'], 'doc_att_doc_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_attachments');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contratos (10/12/2026): novo contrato a partir de um Word.
 *
 * Cada envio de .docx vira uma importação: o arquivo original (guardado no
 * disco das assinaturas, para "Ver original" e auditoria), os parágrafos
 * como foram lidos, o papel de cada um (automático ou marcado pela pessoa) e
 * o relatório do que ficou duvidoso. O contrato criado aponta de volta por
 * `signature_contract_id` — é dele que o editor tira a aba Importação.
 *
 * Idempotente (hasTable). Nomes de índice curtos (MySQL: até 64).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('signature_contract_imports')) {
            return;
        }

        Schema::create('signature_contract_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sector_id');
            $table->string('sector_name', 120)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name', 120)->nullable();
            $table->unsignedBigInteger('signature_contract_id')->nullable();
            $table->string('original_name', 255);
            $table->string('path', 255)->nullable();
            $table->unsignedInteger('size')->default(0);
            // auto = o Lara organizou; manual = a pessoa marcou onde começa e termina cada parte.
            $table->string('mode', 10)->default('auto');
            // Os parágrafos como foram lidos do Word (texto, HTML, número original, pistas).
            $table->longText('paragraphs');
            // O papel final de cada parágrafo e os trechos marcados (modo manual).
            $table->longText('roles')->nullable();
            $table->longText('segments')->nullable();
            // Dúvidas, avisos e o mapa parágrafo → cláusula/item do contrato.
            $table->longText('report')->nullable();
            $table->timestamps();

            $table->index('signature_contract_id', 'sc_imports_contract_idx');
            $table->index('user_id', 'sc_imports_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signature_contract_imports');
    }
};

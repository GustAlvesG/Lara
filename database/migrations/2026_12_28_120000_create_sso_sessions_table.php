<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Login integrado (SSO) com a Plataforma (28/12/2026): cada entrada pelo
 * Lara vira uma linha. `sid` é o que a Plataforma guarda; o código de uso
 * único fica só como hash e morre na troca. `session_id` amarra a entrada à
 * sessão do Lara, para "saiu de um, saiu do outro".
 *
 * Idempotente e com nomes curtos de índice (limite de 64 do MySQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sso_sessions')) {
            return;
        }

        Schema::create('sso_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('sid', 64)->unique('sso_sessions_sid_uq');
            $table->unsignedBigInteger('user_id');
            $table->string('session_id', 255)->nullable();
            $table->string('code_hash', 64)->nullable()->unique('sso_sessions_code_uq');
            $table->timestamp('code_expires_at')->nullable();
            $table->timestamp('exchanged_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 40)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index('user_id', 'sso_sessions_user_idx');
            $table->index('session_id', 'sso_sessions_session_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_sessions');
    }
};

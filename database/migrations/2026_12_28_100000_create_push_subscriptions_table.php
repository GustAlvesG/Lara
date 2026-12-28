<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Computadores inscritos na notificação push (28/12/2026): um por navegador
 * em que o usuário ligou "Receber avisos no computador". Idempotente.
 *
 * Na conexão padrão, como a `users` (0001_01_01_000000): em produção é a
 * mesma `mysql` do User. Não cite `mysql` aqui — nos testes a padrão é o
 * SQLite e a `mysql` só passa a apontar para ele depois de migrar
 * (SharesSqliteWithUserConnection); citar levaria a migration ao banco real.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('push_subscriptions')) {
            return;
        }

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->morphs('subscribable', 'push_subs_subscribable_idx');
            $table->string('endpoint', 500)->unique('push_subs_endpoint_unique');
            $table->string('public_key')->nullable();
            $table->string('auth_token')->nullable();
            $table->string('content_encoding')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};

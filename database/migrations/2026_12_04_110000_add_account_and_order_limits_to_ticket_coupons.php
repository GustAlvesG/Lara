<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Limites novos do cupom de ingressos (04/12/2026).
 *
 * - `max_uses_per_account`: quantas compras (pedidos) a mesma conta (CPF de
 *   quem compra) pode fazer com o cupom. Nulo = sem limite. O formulário
 *   sugere 1 no cupom novo; os cupons que já existem ficam nulos, para não
 *   mudar o que já foi divulgado.
 * - `max_tickets_per_order`: quantos ingressos de uma compra levam o
 *   desconto. Nulo = todos os ingressos a que o cupom se aplica.
 *
 * Idempotente (homologação pode já ter as colunas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_coupons', function (Blueprint $table) {
            if (! Schema::hasColumn('ticket_coupons', 'max_uses_per_account')) {
                $table->unsignedInteger('max_uses_per_account')->nullable();
            }
            if (! Schema::hasColumn('ticket_coupons', 'max_tickets_per_order')) {
                $table->unsignedInteger('max_tickets_per_order')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['max_uses_per_account', 'max_tickets_per_order'] as $column) {
            if (Schema::hasColumn('ticket_coupons', $column)) {
                Schema::table('ticket_coupons', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};

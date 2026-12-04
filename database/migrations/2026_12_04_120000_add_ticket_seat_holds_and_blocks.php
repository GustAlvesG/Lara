<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lugar marcado (04/12/2026):
 *
 *   ticket_seat_holds: a mesa "vendida por fora" — vendida antes de o evento
 *     estar no Lara (ou por outro canal), só com o nome de quem ficou com ela
 *     e se é sócio. Não gera ingresso nem entra no financeiro: só ocupa o
 *     lugar no dia (`day_key`, como em ticket_seat_claims: o dia da diária,
 *     0 no evento sem dias) e diz de quem é.
 *   ticket_seats.block_mode / block_from / block_until: o lugar bloqueado
 *     para a venda — `total` (ninguém vende), `online` (o site não vende) ou
 *     `local` (O Lara não vende) — o tempo todo ou só no período (de/até,
 *     cada ponta opcional).
 *
 * Idempotente, nomes curtos (64 do MySQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ticket_seat_holds')) {
            Schema::create('ticket_seat_holds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ticket_event_id')->constrained('ticket_events', 'id', 'tsh_event_fk')->cascadeOnDelete();
                // Sem cascade: lugar com reserva por fora não é apagado (o código recusa).
                $table->foreignId('ticket_seat_id')->constrained('ticket_seats', 'id', 'tsh_seat_fk');
                $table->unsignedBigInteger('day_key')->default(0);
                $table->string('holder_name', 120);
                $table->boolean('member')->default(false);
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('created_by_name', 255)->nullable();
                $table->timestamps();

                $table->unique(['ticket_seat_id', 'day_key'], 'tsh_seat_day_uq');
            });
        }

        if (! Schema::hasColumn('ticket_seats', 'block_mode')) {
            Schema::table('ticket_seats', function (Blueprint $table) {
                $table->string('block_mode', 10)->nullable()->after('active');
                $table->dateTime('block_from')->nullable()->after('block_mode');
                $table->dateTime('block_until')->nullable()->after('block_from');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_seat_holds');

        if (Schema::hasColumn('ticket_seats', 'block_mode')) {
            Schema::table('ticket_seats', fn (Blueprint $table) => $table->dropColumn(['block_mode', 'block_from', 'block_until']));
        }
    }
};

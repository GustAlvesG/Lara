<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Folgas concedidas pelo clube (29/12/2026): dias que o RH cadastra em Regras
 * da Escala e que, para quem está de folga neles, não entram na conta do
 * máximo de folgas da semana. Separada de `holidays` porque trabalhar numa
 * folga concedida não é trabalhar em feriado. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('granted_days_off')) {
            return;
        }

        Schema::create('granted_days_off', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique('granted_days_off_date_unique');
            $table->string('name', 120);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('granted_days_off');
    }
};

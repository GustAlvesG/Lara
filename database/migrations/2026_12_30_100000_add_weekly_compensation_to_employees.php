<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compensação semanal por funcionário (30/12/2026): exceção para quem tem o
 * acordo num setor que não compensa (ex.: o administrativo do Comercial, com
 * 8h30 por dia). Soma-se à marca do setor; a semana não muda. Nasce falso para
 * todos; o RH marca na ficha. Ver docs/funcionalidades/escala-funcionarios.md.
 * Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employees', 'work_schedule_compensation')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->boolean('work_schedule_compensation')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'work_schedule_compensation')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('work_schedule_compensation');
            });
        }
    }
};

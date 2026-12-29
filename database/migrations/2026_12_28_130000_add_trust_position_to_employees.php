<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cargo de confiança (28/12/2026): quem tem horário livre fica de fora das
 * escalas (WorkSchedule::employees) e não precisa de modelo de trabalho. Nasce
 * falso para todos; o RH marca na ficha ou pela planilha. Ver
 * docs/funcionalidades/escala-funcionarios.md. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employees', 'trust_position')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->boolean('trust_position')->default(false)->after('position');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'trust_position')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('trust_position');
            });
        }
    }
};

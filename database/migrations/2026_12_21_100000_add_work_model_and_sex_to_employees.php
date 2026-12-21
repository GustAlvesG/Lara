<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Escala de funcionários (21/12/2026): o perfil do funcionário ganha o
 * **modelo de trabalho** (5x2 ou 12x36) e o **sexo** (M/F). Os dois decidem
 * quais travas da escala valem para a pessoa — ver
 * docs/funcionalidades/escala-funcionarios.md.
 *
 * Nascem nulos: quem já está cadastrado é completado pelo RH na ficha ou pela
 * planilha. Enquanto faltar, a escala dessa pessoa não é publicada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (!Schema::hasColumn('employees', 'work_model')) {
                $table->string('work_model', 10)->nullable()->after('position');
            }

            if (!Schema::hasColumn('employees', 'sex')) {
                $table->char('sex', 1)->nullable()->after('work_model');
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            foreach (['work_model', 'sex'] as $column) {
                if (Schema::hasColumn('employees', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

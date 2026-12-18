<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Termo de Menores só para pai e mãe (18/12/2026): quem assina declara se é o
 * pai ou a mãe ('pai' | 'mae'). Nulo nos termos de antes, que não tinham a
 * declaração. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('signature_minor_authorizations', 'responsible_relationship')) {
            Schema::table('signature_minor_authorizations', function (Blueprint $table) {
                $table->string('responsible_relationship', 10)->nullable()->after('responsible_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('signature_minor_authorizations', 'responsible_relationship')) {
            Schema::table('signature_minor_authorizations', function (Blueprint $table) {
                $table->dropColumn('responsible_relationship');
            });
        }
    }
};

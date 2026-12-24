<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Locais de acesso do Monitor de Acesso (24/12/2026) — ver
 * docs/funcionalidades/locais-de-acesso.md.
 *
 * - `access_areas`: o catálogo (Clube, Parque Aquático). `single_entry` diz
 *   se a liberação que se gasta (o ingresso) entra uma vez só ali (Clube) ou
 *   entra, sai e volta (Parque). Terceirizado, freelancer e liberação pontual
 *   nunca se gastam, em local nenhum.
 * - `access_area_includes`: um local que inclui outro (Parque inclui Clube).
 * - `access_area_grants`: os locais que cada liberação libera (polimórfico).
 *   Liberação sem linha aqui libera só o Clube — o comportamento de antes.
 * - `company_access_logs.access_area_id`: onde a entrada foi registrada.
 *
 * Os dois locais nascem aqui (insertOrIgnore). Idempotente; nomes de índice
 * e FK curtos (MySQL limita a 64).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('access_areas')) {
            Schema::create('access_areas', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique('acar_code_uq');
                $table->string('name', 80);
                $table->boolean('single_entry')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('access_area_includes')) {
            Schema::create('access_area_includes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('access_area_id');
                $table->unsignedBigInteger('included_area_id');
                $table->timestamps();

                $table->unique(['access_area_id', 'included_area_id'], 'aai_pair_uq');
                $table->foreign('access_area_id', 'aai_area_fk')->references('id')->on('access_areas')->cascadeOnDelete();
                $table->foreign('included_area_id', 'aai_included_fk')->references('id')->on('access_areas')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('access_area_grants')) {
            Schema::create('access_area_grants', function (Blueprint $table) {
                $table->id();
                $table->string('grantable_type', 120);
                $table->unsignedBigInteger('grantable_id');
                $table->unsignedBigInteger('access_area_id');
                $table->timestamps();

                $table->unique(['grantable_type', 'grantable_id', 'access_area_id'], 'aag_grant_uq');
                $table->index(['grantable_type', 'grantable_id'], 'aag_grantable_idx');
                $table->foreign('access_area_id', 'aag_area_fk')->references('id')->on('access_areas')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('company_access_logs') && !Schema::hasColumn('company_access_logs', 'access_area_id')) {
            Schema::table('company_access_logs', function (Blueprint $table) {
                $table->unsignedBigInteger('access_area_id')->nullable();
                $table->foreign('access_area_id', 'cal_area_fk')->references('id')->on('access_areas')->nullOnDelete();
            });
        }

        $now = now();
        DB::table('access_areas')->insertOrIgnore([
            ['code' => 'clube', 'name' => 'Clube', 'single_entry' => true, 'sort_order' => 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'parque_aquatico', 'name' => 'Parque Aquático', 'single_entry' => false, 'sort_order' => 2, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $clube = DB::table('access_areas')->where('code', 'clube')->value('id');
        $parque = DB::table('access_areas')->where('code', 'parque_aquatico')->value('id');

        if ($clube && $parque) {
            DB::table('access_area_includes')->insertOrIgnore([
                ['access_area_id' => $parque, 'included_area_id' => $clube, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_access_logs', 'access_area_id')) {
            Schema::table('company_access_logs', function (Blueprint $table) {
                $table->dropForeign('cal_area_fk');
                $table->dropColumn('access_area_id');
            });
        }

        Schema::dropIfExists('access_area_grants');
        Schema::dropIfExists('access_area_includes');
        Schema::dropIfExists('access_areas');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Termo de Menores, fases 2 a 6 (18/12/2026): balcão, link fixo no site,
 * acompanhante autorizado e conferência na entrada pelo site.
 *
 *  - `signature_minor_terms`: o segundo modelo (acompanhante), o link fixo
 *    do evento no site (`online_code`) e o dia em que ele abre.
 *  - `signature_kiosk_devices`: `kind` separa o tablet de autoatendimento
 *    (`tablet`) do aparelho da entrada, que usa o site (`entrada`); o último
 *    operador que se identificou no aparelho (nome e CPF digitados).
 *  - `signature_minor_authorizations`: de onde veio o termo (`origin`), o
 *    tipo (`kind`: responsável ou acompanhante), a chave do menor (o id do
 *    MultiClubes não existe para quem não é sócio), o comprovante, quem
 *    emitiu (balcão) e quem conferiu na entrada.
 *
 * Os ids do MultiClubes passam a ser opcionais: o termo declarado no site e o
 * do balcão podem ser de quem não é sócio. Os termos antigos ganham a chave
 * `mc:<id>` e a origem `tablet`.
 *
 * Retomável: cada coluna confere se já existe (MySQL não desfaz DDL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signature_minor_terms', function (Blueprint $table) {
            if (!Schema::hasColumn('signature_minor_terms', 'companion_template_id')) {
                $table->unsignedBigInteger('companion_template_id')->nullable()->after('signature_template_id');
            }
            if (!Schema::hasColumn('signature_minor_terms', 'online_enabled')) {
                $table->boolean('online_enabled')->default(false)->after('active');
            }
            if (!Schema::hasColumn('signature_minor_terms', 'online_code')) {
                $table->string('online_code', 16)->nullable()->unique('sig_minor_terms_online_code_uq')->after('online_enabled');
            }
            if (!Schema::hasColumn('signature_minor_terms', 'online_opens_on')) {
                $table->date('online_opens_on')->nullable()->after('online_code');
            }
        });

        Schema::table('signature_kiosk_devices', function (Blueprint $table) {
            if (!Schema::hasColumn('signature_kiosk_devices', 'kind')) {
                $table->string('kind', 10)->default('tablet')->after('name');
            }
            if (!Schema::hasColumn('signature_kiosk_devices', 'operator_name')) {
                $table->string('operator_name', 150)->nullable()->after('last_ip');
            }
            if (!Schema::hasColumn('signature_kiosk_devices', 'operator_cpf')) {
                $table->char('operator_cpf', 11)->nullable()->after('operator_name');
            }
        });

        Schema::table('signature_minor_authorizations', function (Blueprint $table) {
            $colunas = [
                'kind' => fn() => $table->string('kind', 15)->default('responsavel')->after('signature_kiosk_device_id'),
                'origin' => fn() => $table->string('origin', 20)->default('tablet')->after('kind'),
                'minor_key' => fn() => $table->string('minor_key', 80)->nullable()->after('minor_member_id'),
                'minor_cpf' => fn() => $table->char('minor_cpf', 11)->nullable()->after('minor_key'),
                'responsible_cpf' => fn() => $table->char('responsible_cpf', 11)->nullable()->after('responsible_name'),
                'responsible_email' => fn() => $table->string('responsible_email', 150)->nullable()->after('responsible_cpf'),
                'companion_name' => fn() => $table->string('companion_name', 150)->nullable()->after('responsible_relationship'),
                'companion_cpf' => fn() => $table->char('companion_cpf', 11)->nullable()->after('companion_name'),
                'receipt_code' => fn() => $table->string('receipt_code', 12)->nullable()->unique('sig_minor_auth_receipt_uq'),
                'receipt_sent_at' => fn() => $table->timestamp('receipt_sent_at')->nullable(),
                'issued_by' => fn() => $table->unsignedBigInteger('issued_by')->nullable(),
                'issued_by_name' => fn() => $table->string('issued_by_name', 150)->nullable(),
                'checked_at' => fn() => $table->timestamp('checked_at')->nullable(),
                'checked_by_name' => fn() => $table->string('checked_by_name', 150)->nullable(),
                'checked_by_cpf' => fn() => $table->char('checked_by_cpf', 11)->nullable(),
                'checked_device_id' => fn() => $table->unsignedBigInteger('checked_device_id')->nullable(),
            ];

            foreach ($colunas as $nome => $cria) {
                if (!Schema::hasColumn('signature_minor_authorizations', $nome)) {
                    $cria();
                }
            }
        });

        // Quem não é sócio não tem id no MultiClubes nem título. Repetir é inofensivo.
        Schema::table('signature_minor_authorizations', function (Blueprint $table) {
            $table->string('title_code', 20)->nullable()->change();
            $table->unsignedBigInteger('minor_member_id')->nullable()->change();
            $table->unsignedBigInteger('responsible_member_id')->nullable()->change();
        });

        if (!$this->hasIndex('signature_minor_authorizations', 'sig_minor_auth_term_key_idx')) {
            Schema::table('signature_minor_authorizations', function (Blueprint $table) {
                $table->index(['signature_minor_term_id', 'minor_key'], 'sig_minor_auth_term_key_idx');
            });
        }

        // Os termos do tablet de antes desta migration: chave pelo id do MultiClubes.
        DB::table('signature_minor_authorizations')
            ->whereNull('minor_key')
            ->whereNotNull('minor_member_id')
            ->orderBy('id')
            ->chunkById(500, function ($linhas) {
                foreach ($linhas as $linha) {
                    DB::table('signature_minor_authorizations')
                        ->where('id', $linha->id)
                        ->update(['minor_key' => 'mc:' . $linha->minor_member_id]);
                }
            });
    }

    public function down(): void
    {
        if ($this->hasIndex('signature_minor_authorizations', 'sig_minor_auth_term_key_idx')) {
            Schema::table('signature_minor_authorizations', fn(Blueprint $t) => $t->dropIndex('sig_minor_auth_term_key_idx'));
        }

        foreach ([
            'signature_minor_authorizations' => [
                'kind', 'origin', 'minor_key', 'minor_cpf', 'responsible_cpf', 'responsible_email', 'companion_name',
                'companion_cpf', 'receipt_code', 'receipt_sent_at', 'issued_by', 'issued_by_name', 'checked_at',
                'checked_by_name', 'checked_by_cpf', 'checked_device_id',
            ],
            'signature_kiosk_devices' => ['kind', 'operator_name', 'operator_cpf'],
            'signature_minor_terms' => ['companion_template_id', 'online_enabled', 'online_code', 'online_opens_on'],
        ] as $tabela => $colunas) {
            foreach ($colunas as $coluna) {
                if (Schema::hasColumn($tabela, $coluna)) {
                    if (in_array($coluna, ['receipt_code', 'online_code'], true)) {
                        $indice = $coluna === 'receipt_code' ? 'sig_minor_auth_receipt_uq' : 'sig_minor_terms_online_code_uq';
                        Schema::table($tabela, fn(Blueprint $t) => $t->dropUnique($indice));
                    }
                    Schema::table($tabela, fn(Blueprint $t) => $t->dropColumn($coluna));
                }
            }
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn(array $i) => $i['name'] === $name);
    }
};

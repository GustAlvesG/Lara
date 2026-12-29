<?php

namespace Tests\Concerns;

use App\Authorization\Permissions as P;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Banco mínimo do módulo Docs, no SQLite :memory: da suíte: o acesso de
 * verdade (usuários, setores, catálogo), as tabelas que o layout consulta em
 * toda tela, as tags e A MIGRATION DE VERDADE do módulo — o teste também
 * prova que ela aplica.
 */
trait CreatesDocsSchema
{
    use MigratesAccessSchema;
    use SharesSqliteWithUserConnection;

    protected function createDocsSchema(): void
    {
        $this->migrateAccessSchema();
        Artisan::call('migrate', ['--path' => [
            // O layout consulta notificações e avisos em toda tela.
            'database/migrations/2026_06_10_000001_create_notifications_table.php',
            'database/migrations/2026_06_10_000002_create_avisos_table.php',
            'database/migrations/2026_06_10_000003_avisos_privacy_and_lembretes.php',
            'database/migrations/2026_06_10_000004_create_aviso_views_table.php',
            'database/migrations/2026_06_10_000006_create_tags_tables.php',
            'database/migrations/2026_06_12_000002_create_aviso_user_table.php',
            'database/migrations/2026_07_31_120000_add_mandatory_reading_to_avisos.php',
            'database/migrations/2026_12_01_100000_create_docs_tables.php',
            'database/migrations/2026_12_01_110000_add_repository_source_to_docs.php',
            'database/migrations/2026_12_02_100000_add_source_seen_to_doc_collections.php',
            'database/migrations/2026_12_03_100000_create_doc_attachments_table.php',
            'database/migrations/2026_12_29_120000_add_package_to_docs.php',
            // O Logout consulta as sessões da Plataforma (SsoBroker::handleLogout).
            'database/migrations/2026_12_28_120000_create_sso_sessions_table.php',
        ]]);

        $this->shareSqliteWithUserConnection();

        // As telas carregam resources/js/docs.js pelo @vite: o teste não pode
        // depender do public/build local (ignorado pelo git).
        $this->withoutVite();
    }

    /**
     * Setor novo (sem acesso total) com as permissões dadas — TI, Gerência e
     * Diretoria nascem com acesso total, e aí tudo passa.
     *
     * @param list<string> $permissions
     */
    protected function sectorWith(string $name, array $permissions = []): int
    {
        $id = DB::table('sectors')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($permissions as $permission) {
            DB::table('sector_permission')->insert([
                'sector_id' => $id,
                'permission_id' => DB::table('permissions')->where('name', $permission)->value('id'),
                'coordinators_only' => false,
            ]);
        }

        return $id;
    }

    /** Pessoa num setor novo, com as permissões dadas ao setor. */
    protected function personIn(string $name, string $sector, array $permissions = []): User
    {
        if (! DB::table('sectors')->where('name', $sector)->exists()) {
            $this->sectorWith($sector, $permissions);
        }

        $user = $this->makeUser($name);
        $this->joinSector($user, $sector);

        return $user;
    }

    protected function editorIn(string $name, string $sector): User
    {
        return $this->personIn($name, $sector, [P::DOCUMENTACOES_EDITAR]);
    }
}

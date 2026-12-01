<?php

namespace App\Console\Commands;

use App\Services\Docs\RepositoryDocsSync;
use Illuminate\Console\Command;

/**
 * Traz para o módulo Docs os .md de docs/ (guias para todos, o resto só para
 * a TI) e os mantém iguais ao arquivo. Roda no deploy, depois das migrations
 * e do PermissionCatalogSeeder; pode rodar de novo à vontade — só cria versão
 * do que mudou. Ver docs/funcionalidades/docs.md.
 */
class SyncRepositoryDocs extends Command
{
    protected $signature = 'docs:sync-repo';

    protected $description = 'Atualiza no módulo Docs as documentações que vêm dos .md do repositório (docs/)';

    public function handle(RepositoryDocsSync $sync): int
    {
        $stats = $sync->run();

        $this->info(sprintf(
            'Docs do repositório: %d novas, %d atualizadas, %d sem mudança, %d arquivadas (arquivo removido).',
            $stats['created'], $stats['updated'], $stats['unchanged'], $stats['archived'],
        ));

        if ($stats['missing_sector']) {
            $this->warn('Setor "' . RepositoryDocsSync::TECH_SECTOR . '" não encontrado: as documentações técnicas ficaram sem setor (só quem gerencia as documentações lê).');
        }

        return self::SUCCESS;
    }
}

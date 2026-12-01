<?php

namespace App\Console\Commands;

use App\Services\Docs\LegacyDocsImport;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * F7 do Docs: importa as documentações do site antigo
 * (docs.clubedosfuncionarios.com.br) a partir do export do Mongo. Roda à mão,
 * uma vez — não está no deploy. Primeiro `--dry-run`, que não grava nem
 * baixa nada. Pode rodar de novo: o que já veio (docs.legacy_id) fica como
 * está. Ver docs/funcionalidades/docs.md, "Importação do site antigo".
 *
 * Nunca imprime o texto das documentações: as senhas aparecem só como
 * "tipo, linha".
 */
class ImportLegacyDocs extends Command
{
    protected $signature = 'docs:import-legacy
        {dir? : Pasta do export (padrão: storage/app/legacy-docs/export-docs)}
        {--dry-run : Só mostra o que faria, sem gravar nem baixar}
        {--sem-imagens : Não baixa as imagens (ficam apontando para fora)}';

    protected $description = 'Importa no módulo Docs as documentações do site antigo (export do MongoDB)';

    private const ACTIONS = [
        'import' => 'importa',
        'archive' => 'importa arquivada',
        'skip' => 'fica de fora',
        'exists' => 'já está no Docs',
        'error' => 'ERRO',
    ];

    public function handle(LegacyDocsImport $import): int
    {
        $dir = $this->argument('dir') ?: $this->defaultDir();
        $dry = (bool) $this->option('dry-run');

        try {
            $result = $dry ? $import->plan($dir) : $import->run($dir, ! $this->option('sem-imagens'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $entries = $result['entries'];

        $this->table(
            ['Documento (site antigo)', 'O que acontece', 'Endereço no Docs', 'Quem lê', 'Autor', 'Tags', 'Imagens', 'Links', 'Senhas'],
            array_map(fn (array $e) => [
                $e['legacy_slug'],
                self::ACTIONS[$e['action']] . ($e['reason'] && $e['action'] !== 'import' ? ' — ' . $e['reason'] : ''),
                $e['slug'] ?? '—',
                isset($e['visibility']) ? ($e['sectors'] ? implode(' + ', $e['sectors']) : 'Geral') : '—',
                isset($e['visibility']) ? ($e['author']?->name ?? '(sem conta: ' . ($e['author_name'] ?? '?') . ')') : '—',
                isset($e['tags']) ? count($e['tags']) : '—',
                isset($e['images']) ? count($e['images']) . ($e['dropped_images'] ? ' (−' . $e['dropped_images'] . ' sem endereço)' : '') : '—',
                $e['links'] ?? '—',
                isset($e['redacted']) ? ($e['redact_rules'] ? $e['redacted'] . ' mascarada(s)' : '—') : '—',
            ], $entries),
        );

        $count = fn (array $actions) => count(array_filter($entries, fn ($e) => in_array($e['action'], $actions, true)));
        $this->line(sprintf(
            '%d importa(m), %d arquivada(s), %d de fora, %d já no Docs, %d com erro.',
            $count(['import']), $count(['archive']), $count(['skip']), $count(['exists']), $count(['error']),
        ));

        // Regra de senha que não achou nada: o texto mudou, revise à mão.
        foreach ($entries as $e) {
            if (($e['redact_rules'] ?? 0) > 0 && ($e['redacted'] ?? 0) === 0) {
                $this->warn('A senha de "' . $e['legacy_slug'] . '" não foi encontrada para mascarar — confira o texto antes de importar.');
            }
        }

        if ($result['missing_authors']) {
            $this->warn('Sem conta no Lara (a documentação fica sem autor): ' . implode(', ', $result['missing_authors']) . '.');
        }

        foreach ($result['image_failures'] ?? [] as $failure) {
            $this->warn('Imagem não baixada (fica o endereço de fora): ' . $failure['url'] . ' — ' . $failure['reason']);
        }

        foreach ($entries as $e) {
            foreach ($e['warnings'] ?? [] as $w) {
                $this->warn(sprintf('Possível senha em "%s", linha %d (%s): revise no Docs.', $e['slug'], $w['line'], $w['kind']));
            }
        }

        if ($dry) {
            $images = array_sum(array_map(fn ($e) => count($e['images'] ?? []), $entries));
            $this->info('Ensaio: nada foi gravado. ' . $images . ' imagem(ns) seriam baixadas. Rode sem --dry-run para importar.');

            return $count(['error']) ? self::FAILURE : self::SUCCESS;
        }

        $this->info('Importação concluída.');

        return self::SUCCESS;
    }

    private function defaultDir(): string
    {
        $base = storage_path('app/legacy-docs');

        return is_file($base . '/export-docs/documents.json') ? $base . '/export-docs' : $base;
    }
}

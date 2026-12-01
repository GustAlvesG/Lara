<?php

namespace App\Services\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocCollection;
use App\Models\Sector;
use App\Services\Guides\GuideMarkdown;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Traz para o módulo Docs os `.md` do repositório que a antiga tela
 * "Documentação" (menu da conta) mostrava, e os mantém iguais ao arquivo.
 * Roda no deploy (`php artisan docs:sync-repo`) e pode rodar quantas vezes
 * quiser: só cria versão quando o arquivo mudou.
 *
 * | Pasta                     | Quem lê | Conjunto                           |
 * |---------------------------|---------|------------------------------------|
 * | docs/guias/*.md           | Geral   | Guias de uso                       |
 * | docs/*.md                 | Só TI   | O Lara — documentação técnica      |
 * | docs/funcionalidades/*.md | Só TI   | O Lara — funcionalidades           |
 *
 * (decisão do usuário em 01/12/2026: guias para todos os setores, o resto só
 * para a TI). O arquivo é a fonte: a documentação do repositório não se edita
 * pela tela (Doc::isEditableBy). Arquivo apagado → documentação arquivada.
 * Os conjuntos, ao contrário, editam-se pela tela (ver syncCollections).
 *
 * O texto entra como Markdown com o HTML cru escapado (o leitor antigo fazia
 * igual). Nos guias saem o cabeçalho e as anotações `<!-- telas: -->`. O
 * primeiro `#` vira o título (e sai do corpo); o primeiro parágrafo, o
 * resumo. Links para outro .md trazido viram `doc:slug#ancora`.
 */
class RepositoryDocsSync
{
    public const TECH_SECTOR = 'TI';

    /** pasta (relativa a docs/) => [conjunto, título do conjunto, descrição, só TI?, tags] */
    public const SOURCES = [
        'guias' => ['repo-guias', 'Guias de uso', 'Como usar cada módulo do Lara, passo a passo. Os mesmos guias de onde o HAL tira as respostas de "como faço…".', false, ['guia de uso']],
        '' => ['repo-tecnica', 'O Lara — documentação técnica', 'Instalação, arquitetura, banco, rotas, integrações e solução de problemas do Lara.', true, ['o lara', 'técnica']],
        'funcionalidades' => ['repo-funcionalidades', 'O Lara — funcionalidades', 'Como cada funcionalidade do Lara foi construída: regras, telas, tabelas e integrações.', true, ['o lara', 'funcionalidade']],
    ];

    public function __construct(
        private DocWriter $writer,
        private ?string $base = null,
    ) {}

    public function base(): string
    {
        return rtrim($this->base ?? base_path('docs'), '/\\');
    }

    /**
     * @return array{created: int, updated: int, unchanged: int, archived: int, missing_sector: bool}
     */
    public function run(): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'archived' => 0, 'missing_sector' => false];

        $tech = Sector::whereRaw('LOWER(name) = ?', [mb_strtolower(self::TECH_SECTOR)])->value('id');
        $stats['missing_sector'] = $tech === null;

        $files = $this->files();

        // 1ª passada: toda documentação existe (e tem slug) antes de compilar,
        // para os links entre os arquivos resolverem já na primeira vez.
        $docs = [];
        $created = [];
        foreach ($files as $path => $file) {
            $doc = Doc::withTrashed()->where('source_path', $path)->first();

            if ($doc?->trashed()) {
                continue; // excluída por quem gerencia: o deploy respeita
            }

            if ($doc === null) {
                $doc = Doc::create([
                    'slug' => Doc::uniqueSlug($file['title']),
                    'title' => $file['title'],
                    'status' => Doc::STATUS_PUBLISHED,
                    'visibility' => $file['tech'] ? Doc::VISIBILITY_SECTORS : Doc::VISIBILITY_GENERAL,
                    'source_path' => $path,
                ]);
                $created[$path] = true;
            }

            $docs[$path] = $doc;
        }

        $slugs = array_map(fn (Doc $d) => $d->slug, $docs);

        // 2ª passada: o conteúdo.
        foreach ($docs as $path => $doc) {
            $file = $files[$path];
            $new = isset($created[$path]);

            $changed = $this->writer->saveFromRepository($doc, [
                'title' => $file['title'],
                'summary' => $file['summary'],
                'source' => $this->rewriteLinks($file['body'], $path, $slugs),
                'visibility' => $file['tech'] ? Doc::VISIBILITY_SECTORS : Doc::VISIBILITY_GENERAL,
                'tags' => $file['tags'],
                'note' => 'Atualizada pelo deploy (' . $path . ')',
            ], $file['tech'] && $tech ? [(int) $tech] : []);

            $stats[$new ? 'created' : ($changed ? 'updated' : 'unchanged')]++;
        }

        // Arquivo que saiu do repositório: a documentação fica, arquivada.
        $stats['archived'] = Doc::whereNotNull('source_path')
            ->whereNotIn('source_path', array_keys($files) ?: [''])
            ->where('status', '!=', Doc::STATUS_ARCHIVED)
            ->update(['status' => Doc::STATUS_ARCHIVED, 'updated_at' => now()]);

        $this->syncCollections($files, $docs);

        return $stats;
    }

    /**
     * Os arquivos, na ordem da antiga tela (número no título ou no nome
     * primeiro; depois, alfabética), com "Primeiros passos" à frente dos guias.
     *
     * @return array<string, array{folder: string, title: string, summary: ?string, body: string, tech: bool, tags: list<string>, order: string}>
     */
    public function files(): array
    {
        $out = [];

        foreach (self::SOURCES as $folder => [, , , $tech, $tags]) {
            $dir = $this->base() . ($folder === '' ? '' : '/' . $folder);
            $items = [];

            foreach (glob($dir . '/*.md') ?: [] as $file) {
                $name = pathinfo($file, PATHINFO_FILENAME);
                $path = 'docs/' . ($folder === '' ? '' : $folder . '/') . $name . '.md';
                $items[$path] = $this->parse((string) file_get_contents($file), $name, $folder === 'guias') + [
                    'folder' => $folder,
                    'tech' => $tech,
                ];
                $items[$path]['tags'] = array_values(array_unique(array_merge($tags, $items[$path]['tags'])));
            }

            uasort($items, fn ($a, $b) => $a['order'] <=> $b['order']);
            $out += $items;
        }

        return $out;
    }

    /** @return array{title: string, summary: ?string, body: string, tags: list<string>, order: string} */
    private function parse(string $markdown, string $name, bool $guide): array
    {
        [$meta, $body] = GuideMarkdown::splitFrontMatter($markdown);
        if ($guide) {
            $body = GuideMarkdown::forDisplay($markdown);
        }

        $title = null;
        $lines = explode("\n", $body);
        $fence = false;
        foreach ($lines as $i => $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $fence = ! $fence;
            }
            if (! $fence && preg_match('/^#\s+(.+?)\s*#*\s*$/', $line, $m)) {
                $title = trim($m[1]);
                unset($lines[$i]);
                break;
            }
        }
        $body = trim(implode("\n", $lines));
        $title = Str::limit($title ?: Str::headline($name), 200, '');

        $tags = [];
        if ($guide && ! empty($meta['modulo'])) {
            $tags[] = mb_strtolower($meta['modulo']);
        }

        return [
            'title' => $title,
            'summary' => self::summaryOf($body),
            'body' => $body,
            'tags' => $tags,
            'order' => $this->order($title, $name, $guide),
        ];
    }

    /** O primeiro parágrafo de texto, em texto puro (até 300 caracteres). */
    public static function summaryOf(string $body): ?string
    {
        foreach (preg_split("/\n\s*\n/", $body) as $block) {
            $block = trim($block);
            if ($block === '' || preg_match('/^(#|\||```|<|-{3}|>|[-*+] |\d+\. )/', $block)) {
                continue;
            }

            $text = trim(preg_replace('/\s+/', ' ', GuideMarkdown::toPlainText($block)));

            return $text === '' ? null : Str::limit($text, 297, '…');
        }

        return null;
    }

    private function order(string $title, string $name, bool $guide): string
    {
        if ($guide && $name === 'primeiros-passos') {
            return '0000';
        }
        if (preg_match('/^(\d+)[\.\s]/', $title, $m) || preg_match('/^(\d+)/', $name, $m)) {
            return str_pad($m[1], 4, '0', STR_PAD_LEFT);
        }

        return 'zzzz_' . Str::ascii(mb_strtolower($title));
    }

    /**
     * `[texto](outro.md#secao)` → `[texto](doc:slug#secao)` quando o outro
     * arquivo também foi trazido. Link para o que não veio (resumo-modulos,
     * prompts, código) fica como estava e some na limpeza — fica o texto.
     *
     * @param array<string, string> $slugs source_path => slug
     */
    private function rewriteLinks(string $markdown, string $path, array $slugs): string
    {
        $dir = dirname($path);

        return preg_replace_callback('/\]\(\s*<?([^)\s#>]+\.md)>?(#[A-Za-z0-9_-]*)?\s*\)/i', function (array $m) use ($dir, $slugs) {
            if (preg_match('#^[a-z]+:#i', $m[1])) {
                return $m[0];
            }

            $target = $this->normalize($dir . '/' . $m[1]);
            if (! isset($slugs[$target])) {
                return $m[0];
            }

            return '](doc:' . $slugs[$target] . ($m[2] ?? '') . ')';
        }, $markdown);
    }

    private function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    /**
     * Um conjunto por pasta. Criado na primeira vez com todos os arquivos, na
     * ordem da pasta; depois disso é de quem edita (nome, descrição, ordem,
     * tirar e pôr), e o deploy só acrescenta no fim os arquivos que ainda não
     * tinha oferecido (`source_seen`). O que a pessoa tirou não volta;
     * conjunto excluído não é recriado. O conjunto não tem setor: quem não é
     * da TI vê nele só o que lê.
     *
     * @param array<string, array> $files
     * @param array<string, Doc> $docs
     */
    private function syncCollections(array $files, array $docs): void
    {
        foreach (self::SOURCES as $folder => [$key, $title, $description]) {
            $collection = DocCollection::withTrashed()->where('source_key', $key)->first();

            if ($collection?->trashed()) {
                continue;
            }

            $collection ??= DocCollection::create([
                'slug' => DocCollection::uniqueSlug($title),
                'title' => $title,
                'description' => $description,
                'source_key' => $key,
                'source_seen' => [],
            ]);

            $seen = (array) ($collection->source_seen ?? []);
            $current = $collection->docs()->pluck('docs.id')->map(fn ($id) => (int) $id)->all();
            $position = (int) DB::table('doc_collection_items')->where('doc_collection_id', $collection->id)->max('position');

            $add = [];
            foreach ($files as $path => $file) {
                if ($file['folder'] !== $folder || ! isset($docs[$path]) || in_array($path, $seen, true)) {
                    continue;
                }
                $seen[] = $path;
                if (! in_array((int) $docs[$path]->id, $current, true)) {
                    $add[$docs[$path]->id] = ['position' => ++$position];
                }
            }

            DB::transaction(function () use ($collection, $add, $seen) {
                $collection->docs()->syncWithoutDetaching($add);
                $collection->forceFill(['source_seen' => array_values($seen)])->save();
            });
        }
    }
}

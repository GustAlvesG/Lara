<?php

namespace App\Services\Docs\Package;

use App\Services\Docs\DocFiles;
use App\Services\Docs\RepositoryDocsSync;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * Entende o pacote de documentações, sem tocar no banco: a ficha de cada
 * arquivo (cabeçalho entre `---`; na falta, a tabela do README; na falta, o
 * nome do arquivo e o primeiro parágrafo), a ordem de leitura e o conjunto, e
 * reescreve links e imagens. O formato está em
 * docs/prompts/docs-documentar-no-padrao-prompt.md e, para quem mantém, em
 * docs/funcionalidades/docs.md ("Importar pacote").
 */
class DocPackageParser
{
    /** Nome aceito na ficha => campo. */
    private const FIELDS = [
        'titulo' => 'title', 'title' => 'title',
        'resumo' => 'summary', 'summary' => 'summary',
        'quem_le' => 'who', 'setor' => 'who', 'setores' => 'who',
        'tags' => 'tags', 'tag' => 'tags',
        'ordem' => 'order',
        'pacote' => 'package',
        'conjunto' => 'collection',
        'descricao' => 'description',
    ];

    /**
     * @param array<string, string> $docs caminho => Markdown
     * @return array{package: ?string, collection: ?string, description: ?string,
     *               files: array<string, array{key: string, path: string, title: string, summary: ?string, who: ?string, tags: ?list<string>, body: string, content: string}>}
     */
    public function parse(array $docs): array
    {
        $readme = $this->readmePath(array_keys($docs));
        $info = [];
        $table = [];

        if ($readme !== null) {
            [$info, $readmeBody] = $this->frontMatter($docs[$readme]);
            $table = $this->table($readmeBody);
        }

        $packages = array_filter([$info['package'] ?? null]);
        $files = [];
        $tableOrder = array_flip(array_keys($table));

        foreach ($docs as $path => $content) {
            if ($path === $readme) {
                continue;
            }

            [$meta, $body] = $this->frontMatter($content);
            $row = $table[mb_strtolower(basename($path))] ?? [];
            [$heading, $body] = $this->pullHeading($body);
            $name = pathinfo($path, PATHINFO_FILENAME);
            $key = self::fileKey($name);

            if (isset($files[$key])) {
                throw new DocPackageException('"' . $files[$key]['path'] . '" e "' . $path . '" têm o mesmo nome (o número da frente não conta). Renomeie um deles.');
            }

            if (! empty($meta['package'])) {
                $packages[] = $meta['package'];
            }

            $number = preg_match('/^(\d+)/', $name, $m) ? (int) $m[1] : null;
            $order = isset($meta['order']) && ctype_digit($meta['order']) ? (int) $meta['order'] : $number;
            $tags = $meta['tags'] ?? $row['tags'] ?? null;

            $files[$key] = [
                'key' => $key,
                'path' => $path,
                'title' => mb_substr($meta['title'] ?? $row['title'] ?? $heading ?? Str::ucfirst(str_replace(['-', '_'], ' ', self::withoutNumber($name))), 0, 200),
                'summary' => mb_substr((string) ($meta['summary'] ?? $row['summary'] ?? RepositoryDocsSync::summaryOf($body)), 0, 500) ?: null,
                'who' => $meta['who'] ?? $row['who'] ?? null,
                'tags' => $tags === null ? null : self::tags($tags),
                'body' => $body,
                'content' => $content,
                'sort' => [$order ?? PHP_INT_MAX, $tableOrder[mb_strtolower(basename($path))] ?? PHP_INT_MAX, mb_strtolower($path)],
            ];
        }

        if ($files === []) {
            throw new DocPackageException('O envio só tem o README. Junte os arquivos .md das documentações.');
        }

        $packages = array_values(array_unique(array_map(self::packageKey(...), $packages)));
        if (count($packages) > 1) {
            throw new DocPackageException('Os arquivos são de pacotes diferentes (' . implode(', ', $packages) . '). Envie um pacote por vez.');
        }

        uasort($files, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return [
            'package' => $packages[0] ?? (isset($info['collection']) ? self::packageKey($info['collection']) : null),
            'collection' => isset($info['collection']) ? mb_substr($info['collection'], 0, 200) : null,
            'description' => isset($info['description']) ? mb_substr($info['description'], 0, 1000) : null,
            'files' => array_map(fn ($f) => array_diff_key($f, ['sort' => 0]), $files),
        ];
    }

    public static function packageKey(string $name): string
    {
        return Str::limit(Str::slug($name), 80, '') ?: 'pacote';
    }

    /** Nome do arquivo sem o número da ordem: renumerar não cria outra documentação. */
    public static function fileKey(string $name): string
    {
        $key = Str::limit(Str::slug(self::withoutNumber($name)) ?: 'documentacao', 100, '');

        // Só dígitos viraria chave inteira nos arrays do PHP.
        return ctype_digit($key) ? 'doc-' . $key : $key;
    }

    private static function withoutNumber(string $name): string
    {
        return preg_replace('/^\d+[\s._-]+(?=.)/u', '', $name);
    }

    /**
     * Reescreve os links entre arquivos e as imagens, fora dos trechos de
     * código. `[x](02-outro.md#secao)` vira `[x](pacote:outro#secao)` — o
     * importador troca por `doc:slug` quando a documentação existe. Imagem do
     * pacote vira o endereço que ela terá no Lara; a que não veio (ou
     * `PRINT:`) vira o quadro "Print pendente".
     *
     * @param list<string> $known chaves de arquivo que existem (no envio ou já importadas)
     * @param array<string, string> $images caminho => conteúdo
     * @return array{source: string, links: list<array{key: string, anchor: ?string}>, missing: list<string>, images: array<string, string>, prints: list<string>}
     */
    public function rewrite(string $body, string $path, array $known, array $images): array
    {
        $out = ['links' => [], 'missing' => [], 'images' => [], 'prints' => []];
        $dir = dirname($path) === '.' ? '' : dirname($path) . '/';

        $link = function (string $target, string $anchor) use ($known, &$out): ?string {
            $target = rawurldecode($target);
            if (preg_match('#^([a-z][a-z0-9+.-]*:|/)#i', $target)) {
                return null;
            }

            $key = self::fileKey(pathinfo($target, PATHINFO_FILENAME));
            if (! in_array($key, $known, true)) {
                $out['missing'][] = $target;

                return null;
            }

            $anchor = Str::slug(rawurldecode(ltrim($anchor, '#')));
            $out['links'][] = ['key' => $key, 'anchor' => $anchor ?: null];

            return 'pacote:' . $key . ($anchor !== '' ? '#' . $anchor : '');
        };

        $image = function (string $target) use ($dir, $images, &$out): ?string {
            $target = rawurldecode($target);
            $found = $this->findImage($dir, $target, $images);
            if ($found === null) {
                return null;
            }

            $extension = strtolower(pathinfo($found, PATHINFO_EXTENSION));
            // O nome sai do conteúdo: reenviar a mesma imagem dá o mesmo
            // endereço, e a documentação não muda à toa.
            $name = Uuid::uuid5(Uuid::NAMESPACE_OID, sha1($images[$found])) . '.' . $extension;
            $out['images'][$name] = $found;

            return DocFiles::imageUrl($name);
        };

        $pending = function (string $alt, string $what) use (&$out): string {
            $text = trim(implode(' — ', array_filter([trim($alt), trim($what)])));
            $out['prints'][] = $text ?: 'sem descrição';

            return '**Print pendente:** ' . ($text ?: 'sem descrição');
        };

        $source = $this->outsideFences($body, function (string $text) use ($link, $image, $pending) {
            $print = '!\[(?<palt>[^\]]*)\]\(\s*PRINT:(?<what>(?:[^()]|\([^()]*\))*)\)';
            $picture = '!\[(?<alt>[^\]]*)\]\(\s*<?(?<src>[^)\s>]+)>?(?<ititle>\s+"[^"]*")?\s*\)';
            $file = '(?<file>[^)\s#>"]+\.(?:md|markdown))';

            $text = $this->outsideInlineCode($text, [
                $print,
                $picture,
                '\]\(\s*<?' . $file . '>?(?<hash>#[^)\s>]*)?(?<ltitle>\s+"[^"]*")?\s*\)',
                '(?<=\n|^)(?<ref>\[[^\]]+\]:\s*)' . str_replace('<file>', '<rfile>', $file) . '(?<rhash>#\S*)?',
                '(?<href>href=")' . str_replace('<file>', '<hfile>', $file) . '(?<hhash>#[^"]*)?"',
                '(?<srcattr><img\b[^>]*?\bsrc=")(?<hsrc>[^"]+)"',
            ], function (array $m) use ($link, $image, $pending) {
                if (isset($m['what'])) {
                    return $pending($m['palt'] ?? '', $m['what']);
                }
                if (isset($m['src'])) {
                    if (preg_match('#^([a-z][a-z0-9+.-]*:|/)#i', $m['src'])) {
                        return $m[0];
                    }
                    $url = $image($m['src']);

                    return $url === null
                        ? $pending($m['alt'] ?? '', basename(rawurldecode($m['src'])))
                        : '![' . ($m['alt'] ?? '') . '](' . $url . ($m['ititle'] ?? '') . ')';
                }
                if (isset($m['file'])) {
                    $to = $link($m['file'], $m['hash'] ?? '');

                    return $to === null ? $m[0] : '](' . $to . ($m['ltitle'] ?? '') . ')';
                }
                if (isset($m['rfile'])) {
                    $to = $link($m['rfile'], $m['rhash'] ?? '');

                    return $to === null ? $m[0] : rtrim($m['ref']) . ' ' . $to;
                }
                if (isset($m['hfile'])) {
                    $to = $link($m['hfile'], $m['hhash'] ?? '');

                    return $to === null ? $m[0] : 'href="' . $to . '"';
                }

                $url = preg_match('#^([a-z][a-z0-9+.-]*:|/)#i', $m['hsrc']) ? null : $image($m['hsrc']);

                return $url === null ? $m[0] : $m['srcattr'] . $url . '"';
            });

            // Print sozinho na linha vira quadro; no meio do texto, fica em negrito.
            return preg_replace('/^([ \t]*)(\*\*Print pendente:\*\* .*)$/mu', "$1> [!NOTA]\n$1> $2\n", $text) ?? $text;
        });

        $out['missing'] = array_values(array_unique($out['missing']));

        return ['source' => $source] + $out;
    }

    /**
     * Troca `pacote:chave` pelo link definitivo (`doc:slug`). O que não tem
     * destino fica como está: a limpeza deixa só o texto, e o próximo envio
     * acha e refaz.
     *
     * @param array<string, string> $slugs chave => slug
     */
    public function resolveLinks(string $source, array $slugs): string
    {
        return $this->outsideFences($source, fn (string $text) => $this->outsideInlineCode(
            $text,
            ['(?<=\]\(|\]: |href=")pacote:(?<key>[a-z0-9-]+)'],
            fn (array $m) => isset($slugs[$m['key']]) ? 'doc:' . $slugs[$m['key']] : $m[0],
        ));
    }

    /** @return list<string> as chaves de `pacote:` que ficaram sem destino */
    public static function unresolved(string $source): array
    {
        preg_match_all('/(?:\]\(|\]: |href=")pacote:([a-z0-9-]+)/', $source, $m);

        return array_values(array_unique($m[1]));
    }

    /** @param array<string, string> $images */
    private function findImage(string $dir, string $target, array $images): ?string
    {
        foreach ([DocPackageReader::normalize($dir . $target), DocPackageReader::normalize($target)] as $path) {
            if (isset($images[$path])) {
                return $path;
            }
        }

        // Arquivos soltos chegam sem a pasta: vale o nome, se for um só.
        $same = array_values(array_filter(array_keys($images), fn ($p) => mb_strtolower(basename($p)) === mb_strtolower(basename($target))));

        return count($same) === 1 ? $same[0] : null;
    }

    /** Aplica `$fn` a cada trecho fora dos blocos de código (``` ou ~~~). */
    private function outsideFences(string $markdown, callable $fn): string
    {
        $out = [];
        $text = [];
        $fence = null;

        $flush = function () use (&$out, &$text, $fn) {
            if ($text !== []) {
                $out[] = $fn(implode("\n", $text));
                $text = [];
            }
        };

        foreach (explode("\n", $markdown) as $line) {
            if ($fence === null && preg_match('/^\s*(?:>\s*|[-*+]\s+|\d+[.)]\s+)*(`{3,}|~{3,})/', $line, $m)) {
                $flush();
                $fence = $m[1];
                $out[] = $line;
            } elseif ($fence !== null) {
                $out[] = $line;
                if (preg_match('/^[\s>]*(`{3,}|~{3,})\s*$/', $line, $m) && $m[1][0] === $fence[0] && strlen($m[1]) >= strlen($fence)) {
                    $fence = null;
                }
            } else {
                $text[] = $line;
            }
        }
        $flush();

        return implode("\n", $out);
    }

    /** @param list<string> $patterns */
    private function outsideInlineCode(string $text, array $patterns, callable $fn): string
    {
        return preg_replace_callback(
            '~(?<code>(?<!`)(?<ticks>`+)(?!`)(?:(?!\n\n).)*?(?<!`)\k<ticks>(?!`))|' . implode('|', $patterns) . '~su',
            function (array $m) use ($fn) {
                // Com UNMATCHED_AS_NULL, só o grupo que casou não é nulo.
                return $m['code'] !== null ? $m[0] : $fn($m);
            },
            $text,
            flags: PREG_UNMATCHED_AS_NULL,
        ) ?? $text;
    }

    /** @param list<string> $paths */
    private function readmePath(array $paths): ?string
    {
        $found = array_filter($paths, fn ($p) => preg_match('/^readme\.(md|markdown)$/i', basename($p)));
        usort($found, fn ($a, $b) => substr_count($a, '/') <=> substr_count($b, '/'));

        return $found[0] ?? null;
    }

    /**
     * A ficha no topo do arquivo. Aceita `campo: valor`, valor entre aspas,
     * `[a, b]` e lista em linhas `- a`. Sem nenhum campo conhecido, não é
     * ficha: o texto fica inteiro.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function frontMatter(string $markdown): array
    {
        if (! preg_match('/^\s*---[ \t]*\n(.*?)\n---[ \t]*(?:\n|$)/s', $markdown, $m)) {
            return [[], $markdown];
        }

        $meta = [];
        $current = null;
        foreach (explode("\n", $m[1]) as $line) {
            if (preg_match('/^\s*-\s+(.+)$/u', $line, $item) && $current !== null) {
                $meta[$current] = ltrim(($meta[$current] ?? '') . ', ' . self::unquote($item[1]), ', ');
            } elseif (preg_match('/^([\p{L}_ ]+?)\s*:\s*(.*)$/u', $line, $kv)) {
                $current = self::FIELDS[Str::slug($kv[1], '_')] ?? null;
                if ($current !== null) {
                    $meta[$current] = self::unquote($kv[2]);
                }
            }
        }

        if ($meta === []) {
            return [[], $markdown];
        }

        return [array_filter($meta, fn ($v) => $v !== ''), substr($markdown, strlen($m[0]))];
    }

    private static function unquote(string $value): string
    {
        $value = trim($value);

        return preg_match('/^(["\'])(.*)\1$/su', $value, $m) ? trim($m[2]) : $value;
    }

    /** @return list<string> */
    private static function tags(string $value): array
    {
        $tags = array_map(
            fn ($t) => mb_substr(ltrim(self::unquote(trim($t, " \t`")), '#'), 0, 50),
            preg_split('/[,;]/', trim($value, " \t[]")),
        );

        return array_slice(array_values(array_unique(array_filter($tags, fn ($t) => $t !== ''))), 0, 15);
    }

    /** O `#` do começo do texto é o título repetido: sai do corpo. */
    private function pullHeading(string $body): array
    {
        $body = trim($body, "\n");

        if (preg_match('/^#[ \t]+(.+?)[ \t]*#*[ \t]*(?:\n|$)/u', $body, $m)) {
            return [trim(str_replace(['**', '`'], '', $m[1])), trim(substr($body, strlen($m[0])), "\n")];
        }

        return [null, $body];
    }

    /**
     * A tabela "Arquivo | Título | Resumo | Quem lê | Tags" do README (o
     * formato dos pacotes gerados antes da ficha em cada arquivo).
     *
     * @return array<string, array<string, string>> nome do arquivo => campos
     */
    private function table(string $markdown): array
    {
        $columns = null;
        $rows = [];

        foreach (explode("\n", $markdown) as $line) {
            $line = trim($line);
            if (! str_starts_with($line, '|')) {
                if ($columns !== null) {
                    break;
                }
                continue;
            }

            $cells = array_map(
                fn ($c) => trim(str_replace('\|', '|', $c)),
                preg_split('/(?<!\\\\)\|/', preg_replace('/(?<!\\\\)\|$/', '', substr($line, 1))),
            );

            if ($columns === null) {
                $names = array_map(fn ($c) => Str::slug(str_replace(['*', '`'], '', $c), '_'), $cells);
                if (in_array('arquivo', $names, true)) {
                    $columns = array_map(fn ($n) => match (true) {
                        $n === 'arquivo' => 'file',
                        str_starts_with($n, 'resumo') => 'summary',
                        default => self::FIELDS[$n] ?? null,
                    }, $names);
                }
                continue;
            }

            if (preg_match('/^:?-+:?$/', $cells[0])) {
                continue;
            }

            $row = [];
            foreach ($cells as $i => $cell) {
                if (! empty($columns[$i]) && $cell !== '' && $cell !== '…') {
                    $row[$columns[$i]] = $cell;
                }
            }

            if (preg_match('/([^\s`\[\]()\/]+\.(?:md|markdown))/i', $row['file'] ?? '', $m)) {
                $rows[mb_strtolower($m[1])] = array_diff_key($row, ['file' => 0]);
            }
        }

        return $rows;
    }
}

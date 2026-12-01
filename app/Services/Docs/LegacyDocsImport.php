<?php

namespace App\Services\Docs;

use App\Models\Docs\Doc;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * F7 do Docs: traz as documentações do site antigo
 * (docs.clubedosfuncionarios.com.br — NestJS + MongoDB) a partir do export
 * do Mongo em JSON (`documents.json`, `tags.json`, `sectors.json`,
 * `users.json`; o `progresses.json` fica de fora: decisão do usuário em
 * 01/12/2026, todo mundo começa do zero). Rodado à mão pelo
 * `php artisan docs:import-legacy` — primeiro com `--dry-run`.
 *
 * O caso a caso foi decidido com o usuário em 01/12/2026 e mora nas
 * constantes abaixo (o que fica de fora, o que entra arquivado, os setores
 * trocados e as senhas mascaradas). Idempotente pelo `docs.legacy_id` (o
 * `_id` do Mongo): o que já veio não é tocado de novo, nem se foi excluído.
 *
 * O texto entra como Markdown com o HTML do autor permitido (o site antigo
 * usava `marked` com HTML) e passa pelo DocContent (sanitizador). Os links
 * para o site antigo, que sai do ar, viram links entre documentações; as
 * imagens externas são baixadas para o FTP do Lara (só abrem para quem está
 * logado).
 */
class LegacyDocsImport
{
    public const SITE_HOST = 'docs.clubedosfuncionarios.com.br';

    public const MASK = '********';

    public const NOTE = 'Importada do site antigo (docs.clubedosfuncionarios.com.br)';

    /** Ficam de fora: slug antigo => motivo. */
    public const SKIP = [
        'esta-plataforma' => 'explica o site antigo, que sai do ar',
        'o-que-e-markdown' => 'tutorial do editor antigo (o guia do Docs cobre)',
        'adicionando-imagem' => 'ensina a subir imagem no imgur (o Docs tem o botão Imagem)',
        'glpi' => 'vazia (só o título)',
        'sistema-de-identificacao-veicular' => 'vazia (só o título; o guia do SIV cobre)',
        'eventos-final-de-semana' => 'programação de eventos que já passou (seria um aviso)',
    ];

    /** Entram arquivadas: slug antigo => motivo. */
    public const ARCHIVE = [
        'lara' => 'fala do próprio Lara, que já tem a documentação técnica do repositório',
    ];

    /** Setores trocados na importação: slug antigo => nomes dos setores no Lara. */
    public const SECTORS = [
        'grafana---integracao-com-zabbix' => ['TI'],
        'token-gpos' => ['Comercial', 'TI'],
    ];

    /** Link para documentação que fica de fora => source_path da que a substitui no Docs. */
    public const LINK_REPLACEMENTS = [
        'sistema-de-identificacao-veicular' => 'docs/guias/siv.md',
    ];

    /**
     * Senhas que estavam no texto: slug antigo => regex com o que vem antes
     * no grupo 1 e o que vem depois no grupo 2; o valor do meio vira
     * `********` e nunca entra no Lara (nem no histórico).
     */
    public const REDACT = [
        'esp' => ['/(password\s*=\s*")(?!\*{8}")[^"\n]+(")/'],
        'suporte-do-leitor-facial' => ['/(password:\s*")(?!\*{8}")[^"\n]+(")/'],
        'migrando-ap-de-local---eventos' => ['/(usu[aá]rio\s+\S+\s+e\s+senha\s+)(?!\*{8})[^\s.,;]+()/iu'],
    ];

    /** Tags do site antigo que não fazem sentido no Lara (já normalizadas). */
    public const SKIP_TAGS = ['cfcsn docs'];

    private const IMAGE_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    private const IMAGE_MAX_BYTES = 5 * 1024 * 1024;

    /** @var array<string, ?User> */
    private array $authors = [];

    /** @var ?\Illuminate\Support\Collection<int, User> */
    private $users = null;

    /** @var ?\Illuminate\Support\Collection<int, Sector> */
    private $sectors = null;

    public function __construct(private DocWriter $writer) {}

    /**
     * O que a importação faria, documento a documento — sem gravar nem
     * baixar nada (é o `--dry-run`).
     *
     * @return array{entries: list<array>, missing_authors: list<string>}
     */
    public function plan(string $dir): array
    {
        $data = $this->load($dir);
        $tags = collect($data['tags'])->mapWithKeys(fn ($t) => [self::oid($t['_id']) => (string) $t['name']]);
        $sectors = collect($data['sectors'])->mapWithKeys(fn ($s) => [self::oid($s['_id']) => (string) $s['name']]);
        $legacyUsers = collect($data['users'])->keyBy(fn ($u) => self::oid($u['_id']));

        $existing = Doc::withTrashed()->whereNotNull('legacy_id')->get(['id', 'slug', 'legacy_id', 'deleted_at'])->keyBy('legacy_id');

        // 1ª passada: destino de cada slug antigo (para os links entre elas).
        $entries = [];
        $taken = [];
        foreach ($data['documents'] as $raw) {
            $legacyId = self::oid($raw['_id']);
            $oldSlug = (string) ($raw['slug'] ?? '');
            $entry = [
                'legacy_id' => $legacyId,
                'legacy_slug' => $oldSlug,
                'title' => Str::limit(trim((string) ($raw['title'] ?? '')) ?: Str::headline($oldSlug), 200, ''),
                'action' => 'import',
                'reason' => null,
                'slug' => null,
                'doc_id' => null,
            ];

            if ($doc = $existing->get($legacyId)) {
                $entry['action'] = 'exists';
                $entry['reason'] = $doc->trashed() ? 'já importada (e excluída depois)' : 'já importada';
                $entry['slug'] = $doc->slug;
                $entry['doc_id'] = $doc->id;
            } elseif (isset(self::SKIP[$oldSlug])) {
                $entry['action'] = 'skip';
                $entry['reason'] = self::SKIP[$oldSlug];
            } else {
                if (isset(self::ARCHIVE[$oldSlug])) {
                    $entry['action'] = 'archive';
                    $entry['reason'] = self::ARCHIVE[$oldSlug];
                }
                $entry['slug'] = $this->freeSlug($oldSlug ?: $entry['title'], $taken);
                $taken[] = $entry['slug'];
            }

            $entries[] = ['raw' => $raw] + $entry;
        }

        $targets = [];
        foreach ($entries as $e) {
            if ($e['slug'] !== null && $e['legacy_slug'] !== '' && ! str_contains((string) $e['reason'], 'excluída')) {
                $targets[$e['legacy_slug']] = $e['slug'];
            }
        }
        foreach (self::LINK_REPLACEMENTS as $old => $path) {
            if (! isset($targets[$old]) && ($slug = Doc::where('source_path', $path)->value('slug'))) {
                $targets[$old] = $slug;
            }
        }

        // 2ª passada: setores, autor, tags e o texto já transformado.
        $missingAuthors = [];
        foreach ($entries as $i => $e) {
            $raw = $e['raw'];
            unset($entries[$i]['raw']);

            if (! in_array($e['action'], ['import', 'archive'], true)) {
                continue;
            }

            [$visibility, $sectorIds, $sectorNames, $sectorError] = $this->sectorsFor($e['legacy_slug'], $raw['targetSector'] ?? null, $sectors->all());
            if ($sectorError !== null) {
                $entries[$i]['action'] = 'error';
                $entries[$i]['reason'] = $sectorError;
                continue;
            }

            $author = $this->author(self::oid($raw['authorId'] ?? null), $legacyUsers->all());
            $editor = isset($raw['updatedBy']) ? $this->author(self::oid($raw['updatedBy']), $legacyUsers->all()) : null;
            foreach (array_filter([self::oid($raw['authorId'] ?? null), self::oid($raw['updatedBy'] ?? null)]) as $lid) {
                if ($this->author($lid, $legacyUsers->all()) === null) {
                    $missingAuthors[$lid] = (string) ($legacyUsers[$lid]['name'] ?? 'pessoa ' . $lid);
                }
            }

            $tagNames = collect($raw['tags'] ?? [])
                ->map(fn ($t) => $tags[self::oid($t)] ?? null)
                ->filter()
                ->map(fn ($t) => Tag::normalize($t))
                ->reject(fn ($t) => $t === '' || in_array($t, self::SKIP_TAGS, true))
                ->unique()->values()->all();

            $content = $this->transform((string) ($raw['content'] ?? ''), $e['legacy_slug'], $targets);

            $entries[$i] += [
                'visibility' => $visibility,
                'sector_ids' => $sectorIds,
                'sectors' => $sectorNames,
                'author' => $author,
                'author_name' => $author?->name ?? ($legacyUsers[self::oid($raw['authorId'] ?? null)]['name'] ?? null),
                'editor' => $editor ?? $author,
                'tags' => $tagNames,
                'source' => $content['source'],
                'summary' => RepositoryDocsSync::summaryOf($content['source']),
                'images' => $content['images'],
                'dropped_images' => $content['dropped_images'],
                'links' => $content['links'],
                'redacted' => $content['redacted'],
                'redact_rules' => count(self::REDACT[$e['legacy_slug']] ?? []),
                'created_at' => self::date($raw['createdAt'] ?? null),
                'updated_at' => self::date($raw['updatedAt'] ?? null) ?? self::date($raw['createdAt'] ?? null),
            ];
        }

        return ['entries' => array_values($entries), 'missing_authors' => array_values(array_unique($missingAuthors))];
    }

    /**
     * Importa de verdade. Baixa as imagens antes (fora da transação) e grava
     * tudo numa transação só: ou entra tudo, ou nada.
     *
     * @return array{entries: list<array>, missing_authors: list<string>, image_failures: list<array{url: string, reason: string}>}
     */
    public function run(string $dir, bool $downloadImages = true): array
    {
        $plan = $this->plan($dir);

        $errors = array_filter($plan['entries'], fn ($e) => $e['action'] === 'error');
        if ($errors) {
            throw new RuntimeException('Nada foi importado: ' . implode('; ', array_map(fn ($e) => $e['legacy_slug'] . ' — ' . $e['reason'], $errors)) . '. Rode o --dry-run e resolva antes.');
        }

        $failures = [];
        $local = [];

        if ($downloadImages) {
            foreach ($plan['entries'] as $e) {
                foreach ($e['images'] ?? [] as $url) {
                    if (array_key_exists($url, $local)) {
                        continue;
                    }
                    [$local[$url], $reason] = $this->download($url);
                    if ($local[$url] === null) {
                        $failures[] = ['url' => $url, 'reason' => $reason];
                    }
                }
            }
        }

        DB::transaction(function () use (&$plan, $local) {
            $docs = [];

            // 1ª passada: toda documentação existe antes de compilar, para os
            // links `doc:slug` entre elas resolverem já na primeira versão.
            foreach ($plan['entries'] as $i => $e) {
                if (! in_array($e['action'], ['import', 'archive'], true)) {
                    continue;
                }

                $doc = new Doc;
                $doc->forceFill([
                    'slug' => $e['slug'],
                    'title' => $e['title'],
                    'status' => $e['action'] === 'archive' ? Doc::STATUS_ARCHIVED : Doc::STATUS_PUBLISHED,
                    'visibility' => $e['visibility'],
                    'legacy_id' => $e['legacy_id'],
                    'created_by' => $e['author']?->id,
                    'updated_by' => $e['editor']?->id,
                    'published_at' => $e['created_at'] ?? now(),
                    'created_at' => $e['created_at'] ?? now(),
                    'updated_at' => $e['updated_at'] ?? now(),
                ])->save();

                $docs[$i] = $doc;
                $plan['entries'][$i]['doc_id'] = $doc->id;
            }

            // 2ª passada: o texto, com as imagens já no Lara.
            foreach ($docs as $i => $doc) {
                $e = $plan['entries'][$i];
                $source = $e['source'];
                foreach ($e['images'] as $url) {
                    if (! empty($local[$url])) {
                        $source = str_replace($url, $local[$url], $source);
                    }
                }

                $plan['entries'][$i]['warnings'] = $this->writer->saveImported($doc, [
                    'title' => $e['title'],
                    'summary' => $e['summary'],
                    'source' => $source,
                    'tags' => $e['tags'],
                    'note' => self::NOTE,
                ], $e['sector_ids'], $e['editor']?->id, $e['updated_at'] ?? now());

                // As gravações acima tocaram o updated_at: volta a data de lá.
                DB::table('docs')->where('id', $doc->id)->update(['updated_at' => $e['updated_at'] ?? now()]);
            }
        });

        return $plan + ['image_failures' => $failures];
    }

    /** @return array{documents: list<array>, tags: list<array>, sectors: list<array>, users: list<array>} */
    public function load(string $dir): array
    {
        $dir = rtrim($dir, '/\\');
        $out = [];

        foreach (['documents', 'tags', 'sectors', 'users'] as $name) {
            $file = $dir . DIRECTORY_SEPARATOR . $name . '.json';
            if (! is_file($file)) {
                if ($name === 'documents') {
                    throw new RuntimeException('Não achei documents.json em ' . $dir . '. O export não vai pelo git nem pelo deploy (tem senhas): copie os .json do export para essa pasta (ex.: scp) e apague-os depois de importar.');
                }
                $out[$name] = [];
                continue;
            }

            $json = json_decode((string) file_get_contents($file), true);
            if (! is_array($json)) {
                throw new RuntimeException($name . '.json não é um JSON válido (' . json_last_error_msg() . ').');
            }
            $out[$name] = array_values($json);
        }

        return $out;
    }

    /**
     * Texto do site antigo → texto do Docs.
     *
     * @param array<string, string> $targets slug antigo => slug no Docs
     * @return array{source: string, images: list<string>, dropped_images: int, links: int, redacted: int}
     */
    public function transform(string $markdown, string $legacySlug, array $targets): array
    {
        $markdown = str_replace("\r\n", "\n", $markdown);
        $redacted = 0;
        $links = 0;
        $dropped = 0;

        foreach (self::REDACT[$legacySlug] ?? [] as $regex) {
            $markdown = preg_replace($regex, '${1}' . self::MASK . '${2}', $markdown, -1, $n);
            $redacted += $n;
        }

        // `src="[https://x](https://www.google.com/search?q=…)"` (colado de chat).
        $markdown = preg_replace('/src="\[(https?:\/\/[^\]\s"]+)\]\([^)"]*\)"/i', 'src="$1"', $markdown);

        // Selo do shields.io (ou imagem sem endereço) dentro de link → link de texto.
        $markdown = preg_replace_callback('/\[!\[([^\]]*)\]\(([^)]*)\)\]\(\s*<?([^)\s>]+)>?\s*\)/', function (array $m) {
            if (preg_match('#^https?://#i', $m[2]) && ! str_contains($m[2], 'img.shields.io')) {
                return $m[0];
            }
            if ($this->isOldSite($m[3]) && ! str_contains($m[3], '#/docs/')) {
                return ''; // "Ver documentação" do site que sai do ar
            }

            return '[' . trim($m[1]) . '](' . $m[3] . ')';
        }, $markdown);

        // Selo solto: fica o texto.
        $markdown = preg_replace('/!\[([^\]]*)\]\(\s*https?:\/\/img\.shields\.io[^)]*\)/i', '`$1`', $markdown);

        // Links para o site antigo → documentação do Docs (ou só o texto).
        $markdown = preg_replace_callback(
            '/\[([^\]]*)\]\(\s*<?((?:https?:\/\/)?' . preg_quote(self::SITE_HOST, '/') . '[^)\s>]*)>?\s*\)/i',
            function (array $m) use ($targets, &$links) {
                $links++;
                if (preg_match('~#/docs/([A-Za-z0-9_-]+)~', $m[2], $s) && isset($targets[$s[1]])) {
                    return '[' . $m[1] . '](doc:' . $targets[$s[1]] . ')';
                }

                return $m[1];
            },
            $markdown,
        );

        // Imagem sem endereço de verdade ("img", "caminho/para/x.png"): sai.
        $markdown = preg_replace('/!\[[^\]]*\]\(\s*(?!https?:\/\/|\/)[^)]*\)/i', '', $markdown, -1, $dropped);

        preg_match_all('/!\[[^\]]*\]\(\s*<?(https?:\/\/[^\s)>]+)/i', $markdown, $md);
        preg_match_all('/<img\b[^>]*\bsrc=["\'](https?:\/\/[^"\']+)["\']/i', $markdown, $tags);

        return [
            'source' => trim($markdown),
            'images' => array_values(array_unique(array_merge($md[1], $tags[1]))),
            'dropped_images' => $dropped,
            'links' => $links,
            'redacted' => $redacted,
        ];
    }

    private function isOldSite(string $url): bool
    {
        return (bool) preg_match('#^(?:https?://)?' . preg_quote(self::SITE_HOST, '#') . '#i', $url);
    }

    /**
     * Baixa uma imagem para o FTP (DocFiles, como o botão Imagem do
     * editor). Devolve [caminho no Lara, null] ou [null, motivo].
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function download(string $url): array
    {
        try {
            $response = Http::timeout(20)->withHeaders(['User-Agent' => 'Lara-Docs-Import'])->get($url);
        } catch (Throwable $e) {
            return [null, 'não respondeu'];
        }

        if (! $response->successful()) {
            return [null, 'HTTP ' . $response->status()];
        }

        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if (! isset(self::IMAGE_TYPES[$type])) {
            return [null, 'não é PNG, JPG, GIF ou WEBP (' . ($type ?: 'sem tipo') . ')'];
        }

        $body = $response->body();
        if (strlen($body) > self::IMAGE_MAX_BYTES) {
            return [null, 'maior que 5 MB'];
        }

        try {
            $name = DocFiles::storeImage($body, self::IMAGE_TYPES[$type]);
        } catch (Throwable $e) {
            return [null, 'o FTP não gravou'];
        }

        return [DocFiles::imageUrl($name), null];
    }

    /**
     * @param mixed $target `targetSector` do site antigo (id do setor ou nulo = geral)
     * @param array<string, string> $legacySectors
     * @return array{0: string, 1: list<int>, 2: list<string>, 3: ?string} visibilidade, ids, nomes, erro
     */
    private function sectorsFor(string $slug, mixed $target, array $legacySectors): array
    {
        $names = self::SECTORS[$slug] ?? null;

        if ($names === null) {
            $id = self::oid($target);
            if ($id === null || $id === '') {
                return [Doc::VISIBILITY_GENERAL, [], [], null];
            }
            if (! isset($legacySectors[$id])) {
                return ['', [], [], 'setor do site antigo não está no export (' . $id . ')'];
            }
            $names = [$legacySectors[$id]];
        }

        $ids = [];
        $found = [];
        foreach ($names as $name) {
            $sector = $this->sector($name);
            if ($sector === null) {
                return ['', [], [], 'setor "' . $name . '" não existe no Lara'];
            }
            $ids[] = (int) $sector->id;
            $found[] = $sector->name;
        }

        return [Doc::VISIBILITY_SECTORS, array_values(array_unique($ids)), array_values(array_unique($found)), null];
    }

    /** Pelo nome; senão pela sigla ("Tecnologia da Informação" → TI, "Recursos Humanos" → RH). */
    private function sector(string $name): ?Sector
    {
        $all = $this->sectors ??= Sector::get(['id', 'name']);
        $key = fn (string $s) => mb_strtolower(Str::ascii(trim($s)));

        if ($hit = $all->first(fn ($s) => $key($s->name) === $key($name))) {
            return $hit;
        }

        $words = array_filter(preg_split('/\s+/', $key($name)), fn ($w) => ! in_array($w, ['da', 'de', 'do', 'das', 'dos', 'e'], true));
        $acronym = implode('', array_map(fn ($w) => $w[0] ?? '', $words));

        return strlen($acronym) >= 2 ? $all->first(fn ($s) => $key($s->name) === $acronym) : null;
    }

    /**
     * Autor no Lara: pelo e-mail; senão pelo nome, quando um só usuário tem
     * todos os nomes dentro do nome de lá ("Fulano Silva" ⊂ "Fulano de Tal
     * Silva"), começando pelo mesmo.
     *
     * @param array<string, array> $legacyUsers
     */
    private function author(?string $legacyId, array $legacyUsers): ?User
    {
        if ($legacyId === null || ! isset($legacyUsers[$legacyId])) {
            return null;
        }
        if (array_key_exists($legacyId, $this->authors)) {
            return $this->authors[$legacyId];
        }

        $legacy = $legacyUsers[$legacyId];
        $email = mb_strtolower(trim((string) ($legacy['email'] ?? '')));
        $user = $email !== '' ? User::whereRaw('LOWER(email) = ?', [$email])->first() : null;

        if ($user === null && ($tokens = self::nameTokens((string) ($legacy['name'] ?? '')))) {
            $this->users ??= User::get(['id', 'name']);
            $matches = $this->users->filter(function (User $u) use ($tokens) {
                $mine = self::nameTokens((string) $u->name);

                return count($mine) >= 2 && $mine[0] === $tokens[0] && array_diff($mine, $tokens) === [];
            });
            $user = $matches->count() === 1 ? $matches->first() : null;
        }

        return $this->authors[$legacyId] = $user;
    }

    /** @return list<string> */
    private static function nameTokens(string $name): array
    {
        $words = preg_split('/\s+/', mb_strtolower(Str::ascii(trim($name))), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($words, fn ($w) => ! in_array($w, ['da', 'de', 'do', 'das', 'dos', 'e'], true)));
    }

    /** @param list<string> $taken */
    private function freeSlug(string $base, array $taken): string
    {
        $slug = Doc::uniqueSlug($base);
        if (! in_array($slug, $taken, true)) {
            return $slug;
        }

        $root = $slug;
        $n = 2;
        while (in_array($slug, $taken, true) || Doc::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $root . '-' . $n++;
        }

        return $slug;
    }

    /** `{"$oid": "…"}` ou o id em texto. */
    public static function oid(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['$oid'] ?? null;
        }

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /** `{"$date": "2026-…Z"}`, `{"$date": {"$numberLong": "…"}}` ou texto. */
    public static function date(mixed $value): ?CarbonImmutable
    {
        if (is_array($value)) {
            $value = $value['$date'] ?? null;
            if (is_array($value)) {
                $value = isset($value['$numberLong']) ? (int) $value['$numberLong'] : null;
            }
        }

        try {
            return match (true) {
                is_int($value) => CarbonImmutable::createFromTimestampMs($value)->setTimezone(config('app.timezone')),
                is_string($value) && $value !== '' => CarbonImmutable::parse($value)->setTimezone(config('app.timezone')),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }
}

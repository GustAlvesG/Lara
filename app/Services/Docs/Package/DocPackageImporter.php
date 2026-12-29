<?php

namespace App\Services\Docs\Package;

use App\Models\Docs\Doc;
use App\Models\Docs\DocCollection;
use App\Models\Docs\DocVersion;
use App\Models\Sector;
use App\Models\User;
use App\Services\Docs\DocContent;
use App\Services\Docs\DocFiles;
use App\Services\Docs\DocWriter;
use App\Services\Docs\SecretScanner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Docs › Importar pacote: confere (`analyze`, não grava nada) e importa
 * (`import`) várias documentações de uma vez, com os links entre elas e o
 * conjunto na ordem de leitura. Ver docs/funcionalidades/docs.md.
 *
 * - Reenvio: `docs.package_key` = `<pacote>/<arquivo sem número>`. Se a versão
 *   atual não é a que a importação gravou (`package_version_id`), alguém
 *   editou pela tela, e o padrão é MANTER a edição.
 * - Setor que falta ou que não existe nunca vira Geral: a pessoa escolhe.
 * - Grava só pelo DocWriter, tudo numa transação: entra o pacote todo ou nada.
 * - A conferência e a importação recebem os mesmos arquivos (o navegador os
 *   reenvia; nada fica guardado no servidor entre uma e outra), e a
 *   `fingerprint` garante que nem eles nem o Lara mudaram no meio.
 */
class DocPackageImporter
{
    public const NEW = 'new';
    public const CHANGED = 'changed';
    public const UNCHANGED = 'unchanged';
    public const CONFLICT = 'conflict';
    public const BLOCKED = 'blocked';

    public function __construct(
        private DocPackageParser $parser,
        private DocWriter $writer,
        private DocContent $content,
        private SecretScanner $secrets,
    ) {}

    /**
     * @param array{docs: array<string, string>, images: array<string, string>, ignored: list<string>} $entries
     */
    public function analyze(array $entries, User $user, ?string $name = null): array
    {
        $plan = $this->plan($entries, $user, $name);

        if ($plan['package'] === null) {
            return ['needs_name' => true, 'packages' => $this->packageTitles()];
        }

        return [
            'needs_name' => false,
            'package' => $plan['package'],
            'fingerprint' => $plan['fingerprint'],
            'collection' => $plan['collection'],
            'items' => array_values(array_map(
                fn (array $item) => array_diff_key($item, ['doc' => 0, 'images' => 0, 'hash' => 0]),
                $plan['items'],
            )),
            'notices' => $plan['notices'],
        ];
    }

    /**
     * @param array{fingerprint: string, items: array<string, array>, collection: array{make: bool, title: ?string, description: ?string}} $input
     *        `items`: chave do arquivo => action (import|skip), title, summary, visibility, sector_ids, tags, status
     * @return array{created: int, updated: int, collection: ?DocCollection, docs: list<Doc>}
     */
    public function import(array $entries, User $user, ?string $name, array $input): array
    {
        $plan = $this->plan($entries, $user, $name);

        if ($plan['package'] === null) {
            throw new DocPackageException('Dê um nome ao conjunto.');
        }
        if (! hash_equals($plan['fingerprint'], $input['fingerprint'])) {
            throw new DocPackageException('Os arquivos ou as documentações mudaram depois da conferência. Confira de novo antes de importar.');
        }

        $chosen = $this->chosen($plan['items'], $input['items'], $user);
        if ($chosen === []) {
            throw new DocPackageException('Nenhuma documentação marcada para importar.');
        }

        // Antes da transação: sem o FTP, nada é gravado. Se a transação
        // falhar, a imagem fica lá e a próxima tentativa a reaproveita.
        foreach ($chosen as $key => $data) {
            foreach ($plan['items'][$key]['images'] as $file => $path) {
                DocFiles::storeImageAs($file, $entries['images'][$path]);
            }
        }

        return DB::transaction(function () use ($plan, $chosen, $input, $user) {
            $package = $plan['package'];
            $docs = array_filter(array_map(fn ($i) => $i['doc'], $plan['items']));
            $created = 0;

            // Excluída antes por quem gerencia: solta a chave para a nova.
            Doc::onlyTrashed()
                ->whereIn('package_key', array_map(fn ($k) => $package . '/' . $k, array_keys($chosen)))
                ->update(['package_key' => null]);

            // 1ª passada: toda documentação existe (e tem slug) antes de
            // gravar os textos — a primeira pode citar a última. Nasce
            // rascunho e sem setor: ninguém a vê até a 2ª passada.
            foreach ($chosen as $key => $data) {
                if (! isset($docs[$key])) {
                    $docs[$key] = Doc::create([
                        'slug' => Doc::uniqueSlug($data['title']),
                        'title' => $data['title'],
                        'status' => Doc::STATUS_DRAFT,
                        'visibility' => Doc::VISIBILITY_SECTORS,
                        'package_key' => $package . '/' . $key,
                        'created_by' => $user->id,
                    ]);
                    $created++;
                }
            }

            $slugs = array_map(fn (Doc $d) => $d->slug, $docs) + $this->slugsOf($package);

            // 2ª passada: o conteúdo, com os links resolvidos.
            foreach ($chosen as $key => $data) {
                $item = $plan['items'][$key];

                $doc = $this->writer->save($docs[$key], $data + [
                    'format' => DocVersion::FORMAT_MARKDOWN,
                    'source' => $this->parser->resolveLinks($item['source'], $slugs),
                    'note' => ($item['doc'] ? 'Atualizada' : 'Importada') . ' pelo pacote ' . $package . ' (' . $item['path'] . ')',
                    'minor' => false,
                ], $user)['doc'];

                $doc->forceFill(['package_version_id' => $doc->current_version_id, 'package_hash' => $item['hash']])->save();
                $docs[$key] = $doc;
            }

            // Escolheu manter a edição da tela: não pergunta de novo até o
            // arquivo mudar outra vez.
            foreach ($plan['items'] as $key => $item) {
                if ($item['state'] === self::CONFLICT && ! isset($chosen[$key])) {
                    $item['doc']->forceFill(['package_hash' => $item['hash']])->saveQuietly();
                }
            }

            return [
                'created' => $created,
                'updated' => count($chosen) - $created,
                'collection' => $input['collection']['make'] ? $this->saveCollection($plan, $docs, $input['collection'], $user) : null,
                'docs' => array_values(array_intersect_key($docs, $chosen)),
            ];
        });
    }

    // --- conferência ---

    private function plan(array $entries, User $user, ?string $name): array
    {
        $parsed = $this->parser->parse($entries['docs']);
        $package = $parsed['package'];
        $collection = null;

        if ($package === null && filled($name)) {
            // Pacote sem identificação: vale o nome digitado. Se já existe um
            // conjunto importado com esse título, é o reenvio dele.
            $package = DocCollection::where('title', trim($name))->whereNotNull('package_key')->value('package_key')
                ?? DocPackageParser::packageKey($name);
        }
        if ($package === null) {
            return ['package' => null];
        }

        $collection = DocCollection::where('package_key', $package)->first();

        /** @var Collection<string, Doc> $existing chave do arquivo => documentação */
        $existing = Doc::with('sectors', 'tags', 'currentVersion')
            ->where('package_key', 'like', $package . '/%')->get()
            ->keyBy(fn (Doc $d) => Str::after($d->package_key, '/'));

        $deleted = Doc::onlyTrashed()->where('package_key', 'like', $package . '/%')->pluck('package_key')
            ->map(fn ($k) => Str::after($k, '/'))->all();

        $known = array_values(array_unique(array_merge(array_keys($parsed['files']), $existing->keys()->all())));
        $images = array_filter($entries['images'], fn ($c) => $this->isImage($c));

        $items = [];
        foreach ($parsed['files'] as $key => $file) {
            $items[$key] = $this->item($file, $existing->get($key), $known, $images, $user, in_array($key, $deleted, true));
        }

        $this->checkLinks($items, $existing, $parsed['files']);

        $notices = $this->notices($entries, $images, $items, $existing, $user);

        return [
            'package' => $package,
            'fingerprint' => sha1(json_encode([
                $package,
                array_map(fn ($i) => [$i['hash'], $i['state'], $i['doc']?->id, $i['doc']?->current_version_id, $i['doc']?->status], $items),
            ])),
            'collection' => [
                'exists' => $collection !== null,
                'make' => $collection !== null || count($items) > 1,
                // Já existe: vale o que está na tela, que alguém pode ter ajustado.
                'title' => $collection->title ?? $parsed['collection'] ?? (filled($name) ? trim($name) : Str::ucfirst(str_replace('-', ' ', $package))),
                'description' => $collection->description ?? $parsed['description'],
            ],
            'items' => $items,
            'notices' => $notices,
            'model' => $collection,
        ];
    }

    private function item(array $file, ?Doc $doc, array $known, array $images, User $user, bool $deleted): array
    {
        $rewritten = $this->parser->rewrite($file['body'], $file['path'], $known, $images);
        $hash = sha1(json_encode([$file['title'], $file['summary'], $file['who'], $file['tags'], $rewritten['source']]));
        $audience = $this->audience($file['who'], $user);
        $warnings = [];

        $state = match (true) {
            $doc === null => self::NEW,
            ! $doc->isEditableBy($user) => self::BLOCKED,
            $doc->package_hash === $hash && ! $this->hasNewTarget($doc, $known) => self::UNCHANGED,
            $doc->current_version_id !== $doc->package_version_id => self::CONFLICT,
            default => self::CHANGED,
        };

        $empty = trim($file['body']) === '';
        $secrets = $this->secrets->scan($file['content']);
        $kept = [];

        if ($doc !== null) {
            // Quem lê já foi decidido (e pode ter sido restrito pela tela): o
            // arquivo não abre a documentação sozinho.
            $current = $doc->sectors->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $wanted = collect($audience['sector_ids'])->sort()->values()->all();
            if ($file['who'] !== null && $audience['visibility'] !== '' && [$audience['visibility'], $wanted] !== [$doc->visibility, $current] && $state !== self::BLOCKED) {
                $warnings[] = 'O arquivo diz "' . $file['who'] . '" em quem lê; mantido o que já está no Lara (' . $doc->audienceLabel() . ').';
            }
            $allowed = $this->allowedSectors($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $kept = $doc->sectors->reject(fn ($s) => in_array((int) $s->id, $allowed, true))->pluck('name')->values()->all();
            $audience = ['visibility' => $doc->visibility, 'sector_ids' => array_values(array_intersect($current, $allowed)), 'warnings' => []];
        }

        if ($state === self::BLOCKED) {
            // Nem o título: a documentação pode ser de outro setor.
            $warnings = ['Já existe no Lara e você não pode editá-la. Fica como está.'];
        } elseif ($empty) {
            $warnings[] = 'O arquivo está sem texto: não será importado.';
        } else {
            array_push($warnings, ...$audience['warnings']);
            if ($state === self::CONFLICT) {
                $warnings[] = 'Alguém editou esta documentação pela tela depois da última importação. A edição será mantida, a não ser que você escolha substituir (a versão atual continua no histórico).';
            }
            if ($doc?->status === Doc::STATUS_ARCHIVED) {
                $warnings[] = 'Está arquivada. Importar a põe de volta na lista.';
            }
            if ($deleted) {
                $warnings[] = 'Foi excluída do Lara antes. Importar cria uma nova.';
            }
            foreach ($secrets as $secret) {
                $warnings[] = 'Parece haver ' . $secret['kind'] . ' na linha ' . $secret['line'] . ' do arquivo. Senha de verdade fica no cofre de senhas.';
            }
            foreach ($rewritten['missing'] as $target) {
                $warnings[] = 'O link para "' . $target . '" fica só como texto: esse arquivo não veio.';
            }
            if ($rewritten['prints'] !== []) {
                $warnings[] = 'Prints pendentes: ' . implode('; ', array_unique($rewritten['prints'])) . '.';
            }
            $confirm = preg_match_all('/a confirmar\s*:/iu', $file['body']);
            if ($confirm > 0) {
                $warnings[] = $confirm === 1 ? 'Tem 1 ponto "A confirmar".' : 'Tem ' . $confirm . ' pontos "A confirmar".';
            }
        }

        $locked = $empty || $state === self::BLOCKED;

        return [
            'key' => $file['key'],
            'path' => $file['path'],
            'state' => $state,
            'locked' => $locked,
            'action' => ! $locked && in_array($state, [self::NEW, self::CHANGED], true) && $doc?->status !== Doc::STATUS_ARCHIVED ? 'import' : 'skip',
            'title' => $file['title'],
            'summary' => $file['summary'],
            'visibility' => $state === self::BLOCKED ? '' : $audience['visibility'],
            'sector_ids' => $state === self::BLOCKED ? [] : $audience['sector_ids'],
            'kept_sectors' => $state === self::BLOCKED ? [] : $kept,
            'tags' => $file['tags'] ?? ($state === self::BLOCKED ? [] : ($doc?->tags->pluck('name')->values()->all() ?? [])),
            'status' => $secrets !== [] || $doc?->status === Doc::STATUS_DRAFT ? Doc::STATUS_DRAFT : Doc::STATUS_PUBLISHED,
            'links' => $rewritten['links'],
            'warnings' => $warnings,
            'url' => $doc && $state !== self::BLOCKED ? route('club-docs.show', $doc) : null,
            'source' => $rewritten['source'],
            'images' => $rewritten['images'],
            'hash' => $hash,
            'doc' => $doc,
        ];
    }

    /** Um link que ficou só texto na importação passada agora tem destino? */
    private function hasNewTarget(Doc $doc, array $known): bool
    {
        return $doc->current_version_id === $doc->package_version_id
            && array_intersect(DocPackageParser::unresolved((string) $doc->currentVersion?->source), $known) !== [];
    }

    /**
     * Quem lê, a partir do que está escrito na ficha. Não entendeu → fica sem
     * escolha, e a tela exige uma. Nunca cai em Geral sozinho.
     *
     * @return array{visibility: string, sector_ids: list<int>, warnings: list<string>}
     */
    private function audience(?string $who, User $user): array
    {
        $text = trim(preg_replace('/\([^)]*\)/', '', str_replace(['`', '*'], '', (string) $who)), " \t[]");
        if ($text === '') {
            return ['visibility' => '', 'sector_ids' => [], 'warnings' => ['A ficha não diz quem lê: escolha.']];
        }

        $plain = fn (string $s) => Str::ascii(mb_strtolower(trim($s, " \t\"'")));

        if (in_array($plain($text), ['geral', 'todos', 'todos os setores', 'todos os funcionarios'], true)) {
            return ['visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'warnings' => []];
        }

        $sectors = Sector::get(['id', 'name'])->keyBy(fn (Sector $s) => $plain($s->name));
        $found = collect();
        $unknown = [];

        // O nome do setor pode ter vírgula, barra ou "e": tenta inteiro antes de dividir.
        $split = function (string $part, array $separators) use (&$split, $sectors, $plain, $found, &$unknown) {
            if ($sectors->has($plain($part))) {
                $found->push($sectors->get($plain($part)));
            } elseif ($separators === []) {
                $unknown[] = trim($part);
            } else {
                foreach (preg_split(array_shift($separators), $part, -1, PREG_SPLIT_NO_EMPTY) as $piece) {
                    if (trim($piece) !== '') {
                        $split($piece, $separators);
                    }
                }
            }
        };
        $split($text, ['/[,;]/', '#/#', '/\s+e\s+/iu']);

        $warnings = [];
        if ($unknown !== []) {
            $warnings[] = 'Setor não encontrado no Lara: ' . implode(', ', $unknown) . '. Confira quem lê.';
        }

        $allowed = $this->allowedSectors($user)->pluck('id')->all();
        [$mine, $others] = $found->unique('id')->partition(fn (Sector $s) => in_array($s->id, $allowed));
        if ($others->isNotEmpty()) {
            $warnings[] = 'Você não faz parte de: ' . $others->pluck('name')->implode(', ') . '. Só quem gerencia as documentações põe outros setores.';
        }

        return [
            'visibility' => $mine->isEmpty() ? '' : Doc::VISIBILITY_SECTORS,
            'sector_ids' => $mine->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'warnings' => $warnings,
        ];
    }

    /** Os setores que a pessoa pode escolher (os mesmos do formulário). */
    public function allowedSectors(User $user): Collection
    {
        return Sector::orderBy('name')
            ->when(! Doc::canManageAll($user), fn ($q) => $q->whereIn('id', Doc::sectorIdsOf($user) ?: [0]))
            ->get(['id', 'name']);
    }

    /**
     * Avisa de seção que não existe e de link que parte dos leitores verá
     * como "Documentação indisponível"; troca a chave pelo título, para a tela.
     */
    private function checkLinks(array &$items, Collection $existing, array $files): void
    {
        $anchors = [];
        $anchorsOf = function (string $key) use (&$anchors, $items, $existing): array {
            return $anchors[$key] ??= (function () use ($key, $items, $existing) {
                $html = isset($items[$key])
                    ? $this->content->compile(DocVersion::FORMAT_MARKDOWN, $items[$key]['source'])['html']
                    : (string) $existing->get($key)?->currentVersion?->html;
                preg_match_all('/<h[1-4] id="([^"]+)"/', $html, $m);

                return $m[1];
            })();
        };

        foreach ($items as $key => &$item) {
            $titles = [];

            foreach ($item['links'] as $link) {
                $target = $link['key'];
                $title = $files[$target]['title'] ?? null;
                $titles[$target] = $title ?? $target;

                if ($item['locked']) {
                    continue;
                }
                if ($link['anchor'] !== null && ! in_array($link['anchor'], $anchorsOf($target), true)) {
                    $item['warnings'][] = 'O link para "' . $titles[$target] . '" aponta para a seção "#' . $link['anchor'] . '", que não existe: vai abrir no começo.';
                }

                $to = $items[$target] ?? null;
                $visibility = $to['visibility'] ?? $existing->get($target)?->visibility;
                $sectors = $to['sector_ids'] ?? $existing->get($target)?->sectors->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [];
                $restricted = $visibility === Doc::VISIBILITY_SECTORS
                    && ($item['visibility'] === Doc::VISIBILITY_GENERAL || array_diff($item['sector_ids'], $sectors) !== []);
                if ($restricted && $target !== $key) {
                    $item['warnings'][] = 'Cita "' . $titles[$target] . '", que nem todos os leitores desta podem ler: para eles o link aparece como indisponível.';
                }
            }

            $item['links'] = array_values($titles);
            $item['warnings'] = array_values(array_unique($item['warnings']));
        }
    }

    /** @return list<string> */
    private function notices(array $entries, array $images, array $items, Collection $existing, User $user): array
    {
        $notices = [];

        $absent = $existing->reject(fn (Doc $d, $key) => isset($items[$key]))->filter(fn (Doc $d) => $d->isReadableBy($user));
        if ($absent->isNotEmpty()) {
            $notices[] = 'Já fazem parte deste pacote e não vieram neste envio (continuam como estão): ' . $absent->pluck('title')->implode('; ') . '.';
        }

        $broken = array_diff(array_keys($entries['images']), array_keys($images));
        if ($broken !== []) {
            $notices[] = 'Não são imagens válidas: ' . implode(', ', $broken) . '.';
        }

        $used = array_merge(...array_values(array_map(fn ($i) => array_values($i['images']), $items)));
        $unused = array_diff(array_keys($images), $used);
        if ($unused !== []) {
            $notices[] = 'Imagens que nenhum texto usa (não serão enviadas): ' . implode(', ', $unused) . '.';
        }

        if ($entries['ignored'] !== []) {
            $notices[] = 'Arquivos ignorados (só entram .md e imagens): ' . Str::limit(implode(', ', $entries['ignored']), 400) . '.';
        }

        return $notices;
    }

    private function isImage(string $content): bool
    {
        $info = @getimagesizefromstring($content);

        return $info !== false && in_array($info['mime'], DocFiles::IMAGE_TYPES, true);
    }

    /** @return list<string> */
    public function packageTitles(): array
    {
        return DocCollection::whereNotNull('package_key')->orderBy('title')->pluck('title')->all();
    }

    // --- gravação ---

    /**
     * As documentações marcadas, com o que a pessoa ajustou na conferência.
     *
     * @return array<string, array>
     */
    private function chosen(array $items, array $input, User $user): array
    {
        $out = [];

        foreach ($items as $key => $item) {
            $data = $input[$key] ?? null;
            if ($data === null || ($data['action'] ?? '') !== 'import') {
                continue;
            }
            if ($item['locked']) {
                throw new DocPackageException('"' . $item['path'] . '" não pode ser importado.');
            }

            $data = [
                'title' => trim((string) ($data['title'] ?? '')),
                'summary' => trim((string) ($data['summary'] ?? '')) ?: null,
                'status' => $data['status'],
                'visibility' => (string) ($data['visibility'] ?? ''),
                'sector_ids' => array_map('intval', $data['sector_ids'] ?? []),
                'tags' => array_values($data['tags'] ?? []),
            ];

            if ($data['title'] === '') {
                throw new DocPackageException('Dê um título a "' . $item['path'] . '".');
            }
            if (! in_array($data['visibility'], [Doc::VISIBILITY_GENERAL, Doc::VISIBILITY_SECTORS], true)
                || ($data['visibility'] === Doc::VISIBILITY_SECTORS && $this->writer->resolveSectors($item['doc'] ?? new Doc(), $data['sector_ids'], $user) === [])) {
                throw new DocPackageException('Escolha quem lê "' . $data['title'] . '".');
            }

            $out[$key] = $data;
        }

        return $out;
    }

    /** @return array<string, string> chave do arquivo => slug, do que já foi importado */
    private function slugsOf(string $package): array
    {
        return Doc::where('package_key', 'like', $package . '/%')->pluck('slug', 'package_key')
            ->mapWithKeys(fn ($slug, $key) => [Str::after($key, '/') => $slug])->all();
    }

    /**
     * O conjunto do pacote. Envio completo: a ordem é a do pacote, e o que foi
     * posto pela tela fica no fim. Envio parcial (só os arquivos que mudaram):
     * a ordem fica, e os novos vão para o fim. O que alguém tirou do conjunto
     * não volta (`source_seen` guarda o que o pacote já ofereceu).
     *
     * @param array<string, Doc> $docs
     */
    private function saveCollection(array $plan, array $docs, array $input, User $user): DocCollection
    {
        $title = trim((string) $input['title']);
        if ($title === '') {
            throw new DocPackageException('Dê um nome ao conjunto.');
        }

        $collection = $plan['model'];
        if ($collection === null) {
            DocCollection::onlyTrashed()->where('package_key', $plan['package'])->update(['package_key' => null]);
            $collection = new DocCollection([
                'slug' => DocCollection::uniqueSlug($title),
                'package_key' => $plan['package'],
                'source_seen' => [],
                'created_by' => $user->id,
            ]);
        }

        $seen = (array) ($collection->source_seen ?? []);
        $current = $collection->exists ? $collection->docs()->pluck('docs.id')->map(fn ($id) => (int) $id)->all() : [];

        $ordered = [];
        foreach ($plan['items'] as $key => $item) {
            $doc = $docs[$key] ?? null;
            if ($doc === null) {
                continue;
            }
            if (in_array((int) $doc->id, $current, true) || ($item['state'] !== self::BLOCKED && ! in_array($key, $seen, true))) {
                $ordered[] = (int) $doc->id;
            }
            if ($item['state'] !== self::BLOCKED) {
                $seen[] = $key;
            }
        }

        $fromPackage = Doc::whereIn('id', $current ?: [0])->where('package_key', 'like', $plan['package'] . '/%')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $complete = array_diff($fromPackage, $ordered) === [];

        $final = $complete ? array_merge($ordered, array_diff($current, $ordered)) : array_merge($current, array_diff($ordered, $current));

        $collection->fill([
            'title' => mb_substr($title, 0, 200),
            'description' => filled($input['description'] ?? null) ? trim($input['description']) : null,
            'source_seen' => array_values(array_unique($seen)),
        ])->save();

        $sync = [];
        foreach (array_values($final) as $position => $id) {
            $sync[$id] = ['position' => $position + 1];
        }
        $collection->docs()->sync($sync);

        return $collection;
    }
}

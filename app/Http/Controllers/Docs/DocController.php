<?php

namespace App\Http\Controllers\Docs;

use App\Http\Controllers\Controller;
use App\Http\Requests\Docs\DocRequest;
use App\Models\Docs\Doc;
use App\Models\Docs\DocCollection;
use App\Models\Docs\DocRead;
use App\Models\Docs\DocVersion;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\User;
use App\Services\Docs\DocContent;
use App\Services\Docs\DocFiles;
use App\Services\Docs\DocLinkResolver;
use App\Services\Docs\DocWriter;
use App\Services\Docs\SecretScanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Módulo Docs: lista, leitura, criar e editar documentação, prévia do editor,
 * imagens, arquivar e excluir. Ler não pede permissão (a régua é o setor da
 * documentação); escrever passa por `can:escrever-documentacoes` na rota e
 * por Doc::isEditableBy aqui. Ver docs/funcionalidades/docs.md.
 */
class DocController extends Controller
{
    private const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
    private const IMAGE_MAX_KB = 5120;

    public const READING_FILTERS = [
        DocRead::STATE_NEW => 'Não lidas',
        DocRead::STATE_READING => 'Lendo',
        DocRead::STATE_DONE => 'Concluídas',
        DocRead::STATE_UPDATED => 'Atualizadas desde a leitura',
    ];

    public const STATUS_FILTERS = [
        '' => 'Publicadas e rascunhos',
        'rascunhos' => 'Só rascunhos',
        'arquivadas' => 'Arquivadas',
    ];

    public function __construct(
        private DocContent $content,
        private DocLinkResolver $links,
        private DocWriter $writer,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = array_map(fn ($v) => is_string($v) ? trim($v) : '', $request->only(['q', 'setor', 'tag', 'conjunto', 'leitura', 'situacao']));

        $query = Doc::readableBy($user)
            ->with(['sectors:id,name', 'tags:id,name', 'reads' => fn ($q) => $q->where('user_id', $user->id)]);

        match ($filters['situacao'] ?? '') {
            'rascunhos' => $query->where('status', Doc::STATUS_DRAFT),
            'arquivadas' => $query->where('status', Doc::STATUS_ARCHIVED),
            default => $query->where('status', '!=', Doc::STATUS_ARCHIVED),
        };

        $q = $filters['q'] ?? '';
        if ($q !== '') {
            foreach (array_slice(preg_split('/\s+/', $q), 0, 8) as $term) {
                $like = '%' . $term . '%';
                $query->where(fn (Builder $w) => $w->where('title', 'like', $like)
                    ->orWhere('summary', 'like', $like)
                    ->orWhere('search_text', 'like', $like));
            }
            $query->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', ['%' . $q . '%']);
        }

        if (($filters['setor'] ?? '') !== '' && ctype_digit($filters['setor'])) {
            $query->whereHas('sectors', fn (Builder $s) => $s->where('sectors.id', (int) $filters['setor']));
        }

        if (($filters['tag'] ?? '') !== '') {
            $query->whereHas('tags', fn (Builder $t) => $t->where('name', Tag::normalize($filters['tag'])));
        }

        if (($filters['conjunto'] ?? '') !== '') {
            $query->whereHas('collections', fn (Builder $c) => $c->where('slug', $filters['conjunto']));
        }

        $this->filterByReading($query, $filters['leitura'] ?? '', $user);

        $docs = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(24)->withQueryString();

        return view('docs.index', [
            'docs' => $docs,
            'filters' => $filters,
            'stats' => $this->stats($user),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'popularTags' => $this->popularTags($user),
            'collections' => DocCollection::orderBy('title')->get(['id', 'slug', 'title']),
            'canWrite' => Doc::canWrite($user),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new Doc([
            'visibility' => Doc::VISIBILITY_GENERAL,
            'status' => Doc::STATUS_PUBLISHED,
        ]), null, $request->user());
    }

    public function store(DocRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->docData();

        if ($data['visibility'] === Doc::VISIBILITY_SECTORS && $this->writer->resolveSectors(new Doc(), $data['sector_ids'], $user) === []) {
            return back()->withInput()->withErrors(['sector_ids' => 'Escolha ao menos um dos seus setores.']);
        }

        ['doc' => $doc, 'warnings' => $warnings] = $this->writer->save(null, $data, $user);

        return redirect()->route('club-docs.show', $doc)
            ->with('success', $doc->status === Doc::STATUS_DRAFT ? 'Rascunho salvo: só quem pode editar esta documentação o vê na lista.' : 'Documentação publicada.')
            ->with('doc_warnings', $warnings);
    }

    public function show(Request $request, Doc $doc): View
    {
        $user = $request->user();
        abort_unless($doc->isReadableBy($user), 404);

        $doc->load(['currentVersion.creator:id,name', 'sectors:id,name', 'tags:id,name', 'creator:id,name', 'collections']);
        $version = $doc->currentVersion;
        abort_if($version === null, 404);

        $read = DocRead::firstOrCreate(
            ['doc_id' => $doc->id, 'user_id' => $user->id],
            ['opened_at' => now(), 'percent' => 0],
        );

        $html = $this->links->forViewer($version->html, $user);

        return view('docs.show', [
            'doc' => $doc,
            'version' => $version,
            'html' => $html,
            'toc' => $this->content->toc($version->html),
            'minutes' => $this->content->readingMinutes((string) $doc->search_text),
            'read' => $read,
            'state' => DocRead::stateFor($doc, $read),
            // A versão que a pessoa concluiu: o "Ver o que mudou" compara com ela.
            'readNumber' => $read->completed_version_id ? DocVersion::whereKey($read->completed_version_id)->value('number') : null,
            'citedBy' => $doc->citedBy()->with('sectors:id,name')->get()->filter(fn (Doc $d) => $d->isReadableBy($user))->values(),
            'collections' => $doc->collections,
            'trail' => $this->trail($request->query('conjunto'), $doc, $user),
            'canEdit' => $doc->isEditableBy($user),
            'canManage' => Doc::canManageAll($user),
            'attachments' => $doc->attachments()->with('uploader:id,name')->get(),
            'canAttach' => $doc->isEditableBy($user),
        ]);
    }

    public function edit(Request $request, Doc $doc): View
    {
        // Quem nem lê a documentação recebe 404, como na leitura.
        abort_unless($doc->isReadableBy($request->user()), 404);
        abort_unless($doc->isEditableBy($request->user()), 403);

        return $this->form($doc, $doc->currentVersion, $request->user());
    }

    public function update(DocRequest $request, Doc $doc): RedirectResponse
    {
        $user = $request->user();
        abort_unless($doc->isReadableBy($user), 404);
        abort_unless($doc->isEditableBy($user), 403);

        // Outra pessoa salvou enquanto esta editava: não passa por cima sem
        // ela ver (o texto dela continua no formulário).
        if ((int) $request->input('base_version_id') !== (int) $doc->current_version_id && ! $request->boolean('force')) {
            $current = $doc->currentVersion()->with('creator:id,name')->first();

            return back()->withInput()->with('doc_conflict', [
                'number' => $current?->number,
                'by' => $current?->creator?->name ?? 'outra pessoa',
                'at' => $current?->created_at?->format('d/m/Y H:i'),
            ]);
        }

        $data = $request->docData();

        if ($doc->status === Doc::STATUS_ARCHIVED) {
            $data['status'] = Doc::STATUS_ARCHIVED;
        }

        if ($data['visibility'] === Doc::VISIBILITY_SECTORS && $this->writer->resolveSectors($doc, $data['sector_ids'], $user) === []) {
            return back()->withInput()->withErrors(['sector_ids' => 'Escolha ao menos um dos seus setores.']);
        }

        ['doc' => $doc, 'warnings' => $warnings] = $this->writer->save($doc, $data, $user);

        return redirect()->route('club-docs.show', $doc)
            ->with('success', 'Versão ' . $doc->versions_count . ' salva.')
            ->with('doc_warnings', $warnings);
    }

    public function archive(Request $request, Doc $doc): RedirectResponse
    {
        // A do repositório segue o arquivo: o deploy a reabriria.
        abort_if($doc->isFromRepository(), 403);

        $archived = $doc->status === Doc::STATUS_ARCHIVED;

        $doc->update([
            'status' => $archived ? Doc::STATUS_PUBLISHED : Doc::STATUS_ARCHIVED,
            'updated_by' => $request->user()->id,
            'published_at' => $doc->published_at ?? now(),
        ]);

        return redirect()->route('club-docs.show', $doc)
            ->with('success', $archived ? 'Documentação de volta à lista.' : 'Documentação arquivada: sai da lista, mas o endereço e os links continuam abrindo.');
    }

    public function destroy(Request $request, Doc $doc): RedirectResponse
    {
        abort_if($doc->isFromRepository(), 403);

        $doc->update(['updated_by' => $request->user()->id]);
        $doc->delete();

        return redirect()->route('club-docs.index')
            ->with('success', 'Documentação "' . $doc->title . '" excluída. O histórico fica guardado no banco; os links para ela passam a aparecer como indisponíveis.');
    }

    /** Prévia do editor: o mesmo DocContent da gravação, para quem está escrevendo. */
    public function preview(Request $request, SecretScanner $secrets): JsonResponse
    {
        $data = $request->validate([
            'format' => ['required', Rule::in(array_keys(DocVersion::FORMATS))],
            'source' => ['nullable', 'string', 'max:' . DocRequest::MAX_SOURCE],
        ]);

        $compiled = $this->content->compile($data['format'], (string) ($data['source'] ?? ''));

        return response()->json([
            'html' => $this->links->forViewer($compiled['html'], $request->user()),
            // O HTML limpo, com os links ainda por id: é o que a aba Markdown
            // entrega ao editor visual/HTML quando a pessoa converte.
            'source_html' => $compiled['html'],
            'toc' => $this->content->toc($compiled['html']),
            'missing' => $compiled['missing'],
            'warnings' => $secrets->scan((string) ($data['source'] ?? '')),
        ]);
    }

    /**
     * Busca do "Link para documentação" do editor: só o que a pessoa lê, com
     * os títulos de cada uma (para apontar um trecho).
     */
    public function linkSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $docs = Doc::readableBy($request->user())
            ->with('currentVersion:id,html', 'sectors:id,name')
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('title', 'like', '%' . $q . '%')->orWhere('slug', 'like', '%' . Str::slug($q) . '%')))
            ->orderBy('title')
            ->limit(15)
            ->get();

        return response()->json(['data' => $docs->map(fn (Doc $doc) => [
            'id' => $doc->id,
            'title' => $doc->title,
            'slug' => $doc->slug,
            'audience' => $doc->audienceLabel(),
            'status' => $doc->status,
            'sections' => array_slice($this->content->toc((string) $doc->currentVersion?->html), 0, 40),
        ])->values()]);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'mimes:' . implode(',', self::IMAGE_EXTENSIONS), 'max:' . self::IMAGE_MAX_KB],
        ], [
            'image.mimes' => 'A imagem precisa ser PNG, JPG, GIF ou WEBP.',
            'image.max' => 'A imagem pode ter no máximo 5 MB.',
        ], ['image' => 'imagem']);

        $file = $request->file('image');
        $extension = strtolower($file->extension() ?: $file->getClientOriginalExtension());

        // No FTP (DocFiles), nunca no servidor do Lara.
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            $name = DocFiles::storeImage($stream, $extension);
        } catch (Throwable $e) {
            Log::warning('Docs: imagem não foi para o FTP', ['erro' => $e->getMessage()]);

            return response()->json(['message' => DocFiles::FTP_DOWN], 503);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return response()->json(['url' => DocFiles::imageUrl($name)]);
    }

    /**
     * Imagens só para quem está logado: documentação de setor pode ter print
     * de servidor. Por isso não vão para public/images. Ficam no FTP; a
     * enviada antes de 03/12/2026 que o `docs:images-to-ftp` ainda não levou
     * é achada no disco local.
     */
    public function showImage(string $file): Response
    {
        abort_unless(preg_match(DocFiles::IMAGE_NAME, $file), 404);

        $headers = [
            'Content-Type' => DocFiles::IMAGE_TYPES[strtolower(pathinfo($file, PATHINFO_EXTENSION))],
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $ftpDown = false;
        try {
            $disk = DocFiles::disk();
            if ($disk->exists(DocFiles::imagePath($file))) {
                return $disk->response(DocFiles::imagePath($file), $file, $headers, 'inline');
            }
        } catch (Throwable $e) {
            $ftpDown = true;
            Log::warning('Docs: imagem não veio do FTP', ['imagem' => $file, 'erro' => $e->getMessage()]);
        }

        $legacy = DocFiles::LEGACY_IMAGE_DIR . '/' . $file;
        if (Storage::disk('local')->exists($legacy)) {
            return response()->file(Storage::disk('local')->path($legacy), $headers);
        }

        abort($ftpDown ? 503 : 404);
    }

    // --- apoio ---

    private function form(Doc $doc, ?DocVersion $version, User $user): View
    {
        $manageAll = Doc::canManageAll($user);
        $own = Doc::sectorIdsOf($user);

        $sectors = Sector::orderBy('name')->get(['id', 'name'])
            ->map(fn (Sector $s) => [
                'id' => $s->id,
                'name' => $s->name,
                // Quem só edita mexe nos próprios setores; os outros aparecem
                // marcados e travados (DocWriter::resolveSectors mantém).
                'locked' => ! $manageAll && ! in_array((int) $s->id, $own, true),
            ]);

        $selected = $doc->exists ? $doc->sectors()->pluck('sectors.id')->map(fn ($id) => (int) $id)->all() : [];

        return view('docs.form', [
            'doc' => $doc,
            'version' => $version,
            'sectors' => $manageAll ? $sectors : $sectors->filter(fn ($s) => ! $s['locked'] || in_array($s['id'], $selected, true))->values(),
            'selectedSectors' => $selected,
            'tags' => $doc->exists ? $doc->tags()->pluck('name')->values()->all() : [],
            'knownTags' => DB::table('doc_tag')->join('tags', 'tags.id', '=', 'doc_tag.tag_id')->distinct()->orderBy('tags.name')->limit(200)->pluck('tags.name'),
        ]);
    }

    private function filterByReading(Builder $query, string $state, User $user): void
    {
        $mine = fn (Builder $r) => $r->where('user_id', $user->id);

        match ($state) {
            DocRead::STATE_NEW => $query->whereDoesntHave('reads', $mine),
            DocRead::STATE_READING => $query->whereHas('reads', fn (Builder $r) => $mine($r)->whereNull('completed_at')),
            DocRead::STATE_DONE => $query->whereHas('reads', fn (Builder $r) => $mine($r)->whereNotNull('completed_at')
                ->where(fn (Builder $c) => $c->whereNull('docs.major_version_id')->orWhereColumn('doc_reads.completed_version_id', '>=', 'docs.major_version_id'))),
            DocRead::STATE_UPDATED => $query->whereHas('reads', fn (Builder $r) => $mine($r)->whereNotNull('completed_at')
                ->whereColumn('doc_reads.completed_version_id', '<', 'docs.major_version_id')),
            default => null,
        };
    }

    /** @return array{total: int, unread: int, updated: int, collections: int} */
    private function stats(User $user): array
    {
        $base = fn () => Doc::readableBy($user)->where('status', Doc::STATUS_PUBLISHED);

        $unread = $base();
        $this->filterByReading($unread, DocRead::STATE_NEW, $user);
        $updated = $base();
        $this->filterByReading($updated, DocRead::STATE_UPDATED, $user);

        return [
            'total' => $base()->count(),
            'unread' => $unread->count(),
            'updated' => $updated->count(),
            'collections' => DocCollection::count(),
        ];
    }

    /** As tags mais usadas nas documentações que a pessoa lê (atalhos da lista). */
    private function popularTags(User $user): Collection
    {
        $ids = Doc::readableBy($user)->where('status', '!=', Doc::STATUS_ARCHIVED)->pluck('id');

        return DB::table('doc_tag')
            ->join('tags', 'tags.id', '=', 'doc_tag.tag_id')
            ->whereIn('doc_tag.doc_id', $ids->all() ?: [0])
            ->select('tags.name', DB::raw('COUNT(*) as total'))
            ->groupBy('tags.name')
            ->orderByDesc('total')
            ->orderBy('tags.name')
            ->limit(12)
            ->pluck('name');
    }

    /**
     * Anterior/Próxima quando a leitura veio de um conjunto (?conjunto=slug):
     * só entre as documentações do conjunto que a pessoa lê.
     *
     * @return array{collection: DocCollection, position: int, total: int, prev: ?Doc, next: ?Doc}|null
     */
    private function trail(mixed $slug, Doc $doc, User $user): ?array
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $collection = DocCollection::where('slug', $slug)->first();
        if (! $collection) {
            return null;
        }

        $docs = $collection->docs()->with('sectors:id,name')->get()
            ->filter(fn (Doc $d) => $d->isReadableBy($user) && $d->status !== Doc::STATUS_DRAFT)->values();

        $index = $docs->search(fn (Doc $d) => $d->id === $doc->id);
        if ($index === false) {
            return null;
        }

        return [
            'collection' => $collection,
            'position' => $index + 1,
            'total' => $docs->count(),
            'prev' => $docs->get($index - 1),
            'next' => $docs->get($index + 1),
        ];
    }
}

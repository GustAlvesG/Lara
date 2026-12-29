<?php

namespace App\Http\Controllers\Docs;

use App\Http\Controllers\Controller;
use App\Models\Docs\Doc;
use App\Models\Docs\DocCollection;
use App\Models\Docs\DocRead;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Conjuntos: documentações sobre um assunto, em ordem, com o progresso da
 * pessoa no conjunto. O conjunto não tem setor: cada um vê dele só as
 * documentações que lê (rascunho não conta: fica no conjunto, no lugar dele,
 * e aparece quando for publicado), e o conjunto sem nenhuma some
 * da lista de quem não escreve. Montar é de quem escreve documentações;
 * excluir, de quem gerencia.
 */
class DocCollectionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $canWrite = Doc::canWrite($user);

        $collections = DocCollection::with(['docs' => fn ($r) => $r->with('sectors:id,name')])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('title', 'like', '%' . $q . '%')->orWhere('description', 'like', '%' . $q . '%')))
            ->orderBy('title')
            ->get()
            ->map(fn (DocCollection $c) => $this->summary($c, $user))
            ->filter(fn (array $s) => $s['total'] > 0 || $canWrite)
            ->values();

        return view('docs.collections.index', [
            'collections' => $collections,
            'q' => $q,
            'canWrite' => $canWrite,
        ]);
    }

    public function show(Request $request, DocCollection $collection): View
    {
        $user = $request->user();
        $collection->load(['docs' => fn ($r) => $r->with(['sectors:id,name', 'tags:id,name'])]);
        $summary = $this->summary($collection, $user);

        abort_if($summary['total'] === 0 && ! Doc::canWrite($user), 404);

        return view('docs.collections.show', $summary + [
            'drafts' => $this->editableDrafts($collection, $user),
            'canWrite' => Doc::canWrite($user),
            'canManage' => Doc::canManageAll($user),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new DocCollection(), $request->user());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = $request->user();

        $collection = DB::transaction(function () use ($data, $user) {
            $collection = DocCollection::create([
                'slug' => DocCollection::uniqueSlug($data['title']),
                'title' => $data['title'],
                'description' => $data['description'],
                'created_by' => $user->id,
            ]);
            $this->syncDocs($collection, $data['doc_ids'], $user, false);

            return $collection;
        });

        return redirect()->route('club-docs.collections.show', $collection)->with('success', 'Conjunto criado.');
    }

    public function edit(Request $request, DocCollection $collection): View
    {
        return $this->form($collection, $request->user());
    }

    public function update(Request $request, DocCollection $collection): RedirectResponse
    {
        $data = $this->validated($request);
        $user = $request->user();

        DB::transaction(function () use ($collection, $data, $user) {
            $collection->update(['title' => $data['title'], 'description' => $data['description']]);
            $this->syncDocs($collection, $data['doc_ids'], $user, true);
        });

        return redirect()->route('club-docs.collections.show', $collection)->with('success', 'Conjunto salvo.');
    }

    /** Publica de uma vez os rascunhos do conjunto que a pessoa pode editar. */
    public function publishDrafts(Request $request, DocCollection $collection): RedirectResponse
    {
        $user = $request->user();
        $drafts = $this->editableDrafts($collection->load('docs.sectors:id,name'), $user);

        DB::transaction(fn () => $drafts->each(fn (Doc $d) => $d->update([
            'status' => Doc::STATUS_PUBLISHED,
            'published_at' => $d->published_at ?? now(),
            'updated_by' => $user->id,
        ])));

        return redirect()->route('club-docs.collections.show', $collection)->with('success', match ($drafts->count()) {
            0 => 'Nenhum rascunho para publicar.',
            1 => '1 documentação publicada.',
            default => $drafts->count() . ' documentações publicadas.',
        });
    }

    public function destroy(DocCollection $collection): RedirectResponse
    {
        $collection->delete();

        return redirect()->route('club-docs.collections.index')->with('success', 'Conjunto excluído. As documentações continuam lá.');
    }

    // --- apoio ---

    /** @return Collection<int, Doc> */
    private function editableDrafts(DocCollection $collection, User $user): Collection
    {
        return $collection->docs->filter(fn (Doc $d) => $d->status === Doc::STATUS_DRAFT && $d->isEditableBy($user))->values();
    }

    /**
     * As documentações do conjunto que a pessoa lê, com o estado de leitura
     * de cada uma, e onde continuar.
     *
     * @return array{collection: DocCollection, docs: Collection, total: int, done: int, states: array<int, string>, next: ?Doc}
     */
    private function summary(DocCollection $collection, User $user): array
    {
        $docs = $collection->docs
            ->filter(fn (Doc $d) => $d->isReadableBy($user) && $d->status !== Doc::STATUS_DRAFT)
            ->values();

        $reads = DocRead::where('user_id', $user->id)->whereIn('doc_id', $docs->pluck('id')->all() ?: [0])->get()->keyBy('doc_id');
        $states = $docs->mapWithKeys(fn (Doc $d) => [$d->id => DocRead::stateFor($d, $reads->get($d->id))])->all();

        return [
            'collection' => $collection,
            'docs' => $docs,
            'total' => $docs->count(),
            'done' => count(array_filter($states, fn ($s) => $s === DocRead::STATE_DONE)),
            'states' => $states,
            'next' => $docs->first(fn (Doc $d) => $states[$d->id] !== DocRead::STATE_DONE),
        ];
    }

    private function form(DocCollection $collection, User $user): View
    {
        $available = Doc::readableBy($user)->orderBy('title')->get(['id', 'title', 'slug', 'status']);
        $selected = $collection->exists ? $collection->docs()->pluck('docs.id')->map(fn ($id) => (int) $id)->all() : [];
        $visibleIds = $available->pluck('id')->map(fn ($id) => (int) $id)->all();

        return view('docs.collections.form', [
            'collection' => $collection,
            'available' => $available->map(fn (Doc $d) => ['id' => $d->id, 'title' => $d->title, 'archived' => $d->status === Doc::STATUS_ARCHIVED, 'draft' => $d->status === Doc::STATUS_DRAFT])->values(),
            // A ordem atual, só com o que esta pessoa enxerga.
            'selected' => array_values(array_filter($selected, fn ($id) => in_array($id, $visibleIds, true))),
            'hiddenCount' => count(array_filter($selected, fn ($id) => ! in_array($id, $visibleIds, true))),
        ]);
    }

    /** @return array{title: string, description: ?string, doc_ids: list<int>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'doc_ids' => ['array'],
            'doc_ids.*' => ['integer'],
        ], [], ['title' => 'título', 'description' => 'descrição']);

        return [
            'title' => trim($data['title']),
            'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            'doc_ids' => array_values(array_unique(array_map('intval', $data['doc_ids'] ?? []))),
        ];
    }

    /**
     * Grava a ordem escolhida. Documentações que a pessoa não enxerga (de
     * outro setor) e que já estavam no conjunto ficam, no fim,
     * na ordem de antes: quem monta não tira o que não vê.
     *
     * @param list<int> $chosen
     */
    private function syncDocs(DocCollection $collection, array $chosen, User $user, bool $existing): void
    {
        $visible = Doc::readableBy($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ordered = array_values(array_filter($chosen, fn ($id) => in_array($id, $visible, true)));

        $hidden = $existing
            ? $collection->docs()->pluck('docs.id')->map(fn ($id) => (int) $id)->reject(fn ($id) => in_array($id, $visible, true))->values()->all()
            : [];

        $sync = [];
        foreach (array_merge($ordered, $hidden) as $position => $id) {
            $sync[$id] = ['position' => $position + 1];
        }

        $collection->docs()->sync($sync);
    }
}

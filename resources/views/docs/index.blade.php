{{--
    Docs › Documentações: as documentações que a pessoa lê (gerais e as dos
    setores dela), em cartões, com busca, filtros (setor, tag, conjunto,
    leitura, situação) e o selo de leitura de cada uma.
--}}
@php
    use App\Models\Docs\Doc;
    use App\Models\Docs\DocRead;

    $selectClass = 'h-11 w-full rounded-full border border-line-strong bg-surface px-4 text-sm text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint sm:w-auto';
    $leitura = $filters['leitura'] ?? '';
    $heroStats = [
        ['label' => 'Documentações publicadas para você', 'value' => $stats['total']],
        ['label' => 'Ainda não lidas', 'value' => $stats['unread'], 'href' => route('club-docs.index', ['leitura' => DocRead::STATE_NEW]), 'current' => $leitura === DocRead::STATE_NEW],
        ['label' => 'Atualizadas desde a sua leitura', 'value' => $stats['updated'], 'tone' => $stats['updated'] ? 'warn' : null, 'href' => route('club-docs.index', ['leitura' => DocRead::STATE_UPDATED]), 'current' => $leitura === DocRead::STATE_UPDATED],
        ['label' => 'Conjuntos', 'value' => null, 'href' => route('club-docs.collections.index')],
    ];
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Documentações">
            Os processos do clube, escritos por quem faz. Você vê as gerais e as dos seus setores.
            @if ($canWrite)
                <x-slot:actions>
                    <x-secondary-button-a href="{{ route('club-docs.collections.index') }}"><x-icon name="list" /> Conjuntos</x-secondary-button-a>
                    <x-secondary-button-a href="{{ route('club-docs.import.create') }}"><x-icon name="download" class="h-4 w-4 rotate-180" /> Importar pacote</x-secondary-button-a>
                    <x-primary-button-a href="{{ route('club-docs.create') }}"><x-icon name="plus" /> Nova documentação</x-primary-button-a>
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')

        <x-mod-hero variant="docs" eyebrow="Docs" title="Como o clube faz as coisas" :stats="$heroStats" label="Resumo das documentações">
            Passo a passo, configurações e decisões, com histórico de cada alteração. Marque como concluída o que já leu.
        </x-mod-hero>

        <x-search-bar placeholder="Buscar no título, no texto ou nas tags" :filters="['setor', 'tag', 'conjunto', 'leitura', 'situacao']">
            <x-slot:controls>
                <select name="setor" class="{{ $selectClass }}" aria-label="Setor">
                    <option value="">Todos os setores</option>
                    @foreach ($sectors as $sector)
                        <option value="{{ $sector->id }}" @selected(($filters['setor'] ?? '') === (string) $sector->id)>{{ $sector->name }}</option>
                    @endforeach
                </select>
                @if ($collections->isNotEmpty())
                    <select name="conjunto" class="{{ $selectClass }}" aria-label="Conjunto">
                        <option value="">Todos os conjuntos</option>
                        @foreach ($collections as $collection)
                            <option value="{{ $collection->slug }}" @selected(($filters['conjunto'] ?? '') === $collection->slug)>{{ $collection->title }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="leitura" class="{{ $selectClass }}" aria-label="Leitura">
                    <option value="">Qualquer leitura</option>
                    @foreach (\App\Http\Controllers\Docs\DocController::READING_FILTERS as $value => $label)
                        <option value="{{ $value }}" @selected($leitura === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="situacao" class="{{ $selectClass }}" aria-label="Situação">
                    @foreach (\App\Http\Controllers\Docs\DocController::STATUS_FILTERS as $value => $label)
                        @continue($value === 'rascunhos' && ! $canWrite)
                        <option value="{{ $value }}" @selected(($filters['situacao'] ?? '') === $value)>{{ $value === '' && ! $canWrite ? 'Publicadas' : $label }}</option>
                    @endforeach
                </select>
                @if (($filters['tag'] ?? '') !== '')
                    <input type="hidden" name="tag" value="{{ $filters['tag'] }}">
                @endif
            </x-slot:controls>
        </x-search-bar>

        @if ($popularTags->isNotEmpty())
            <div class="flex flex-wrap items-center gap-1.5" aria-label="Tags mais usadas">
                <span class="text-xs font-bold text-ink-3">Tags:</span>
                @foreach ($popularTags as $tag)
                    @php $active = ($filters['tag'] ?? '') === $tag; @endphp
                    <a href="{{ route('club-docs.index', array_filter(array_merge($filters, ['tag' => $active ? null : $tag]))) }}"
                       class="rounded-full px-3 py-1 text-xs font-bold transition {{ $active ? 'bg-grena text-white' : 'bg-subtle text-ink-2 hover:bg-grena-tint hover:text-grena-ink' }}"
                       @if ($active) aria-current="true" @endif>#{{ $tag }}</a>
                @endforeach
            </div>
        @endif

        @if ($docs->isEmpty())
            <x-empty-state icon="doc">
                @if (array_filter($filters))
                    Nenhuma documentação com esses filtros.
                    <a href="{{ route('club-docs.index') }}" class="font-bold text-grena-ink hover:underline">Limpar a busca</a>.
                @elseif ($canWrite)
                    Nenhuma documentação ainda.
                    <a href="{{ route('club-docs.create') }}" class="font-bold text-grena-ink hover:underline">Escrever a primeira</a>.
                @else
                    Nenhuma documentação para você ainda.
                @endif
            </x-empty-state>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($docs as $doc)
                    @php
                        $state = DocRead::stateFor($doc, $doc->reads->first());
                        $percent = $doc->reads->first()?->percent ?? 0;
                    @endphp
                    <article class="relative flex flex-col gap-3 rounded-card bg-surface p-5 shadow-card ring-1 ring-transparent transition hover:ring-line-strong">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <x-pill :kind="DocRead::pill($state)" :icon="false">{{ DocRead::STATES[$state] }}</x-pill>
                            @if ($doc->status !== Doc::STATUS_PUBLISHED)
                                <x-pill :kind="$doc->statusPill()">{{ $doc->statusLabel() }}</x-pill>
                            @endif
                            <span class="inline-flex items-center gap-1 text-xs text-ink-3">
                                <x-icon :name="$doc->visibility === Doc::VISIBILITY_GENERAL ? 'globe' : 'lock'" class="h-3.5 w-3.5" />
                                {{ $doc->audienceLabel() }}
                            </span>
                        </div>
                        <h3 class="font-display text-lg font-semibold leading-snug text-ink">
                            <a href="{{ route('club-docs.show', $doc) }}" class="after:absolute after:inset-0 hover:text-grena-ink">{{ $doc->title }}</a>
                        </h3>
                        @if ($doc->summary)
                            <p class="line-clamp-3 text-sm leading-relaxed text-ink-2">{{ $doc->summary }}</p>
                        @endif
                        <div class="mt-auto flex flex-col gap-2">
                            @if ($doc->tags->isNotEmpty())
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($doc->tags->take(5) as $tag)
                                        <span class="rounded-full bg-subtle px-2 py-0.5 text-[11px] font-bold text-ink-3">#{{ $tag->name }}</span>
                                    @endforeach
                                </div>
                            @endif
                            @if ($state === DocRead::STATE_READING && $percent > 0)
                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-subtle" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Lido">
                                    <div class="h-full rounded-full bg-grena" style="width: {{ $percent }}%"></div>
                                </div>
                            @endif
                            <p class="text-xs text-ink-3">Atualizada em {{ $doc->updated_at?->format('d/m/Y') }} · versão {{ $doc->versions_count }}</p>
                        </div>
                    </article>
                @endforeach
            </div>

            {{ $docs->links() }}
        @endif
    </x-page>
</x-app-layout>

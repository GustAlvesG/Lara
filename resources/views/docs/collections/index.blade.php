{{--
    Docs › Conjuntos: documentações agrupadas por assunto, com o progresso da
    pessoa em cada conjunto (só conta o que ela lê).
--}}
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Conjuntos">
            Documentações sobre o mesmo assunto, na ordem de leitura.
            @if ($canWrite)
                <x-slot:actions>
                    <x-primary-button-a href="{{ route('club-docs.collections.create') }}"><x-icon name="plus" /> Novo conjunto</x-primary-button-a>
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')

        <x-search-bar placeholder="Buscar conjunto" />

        @if ($collections->isEmpty())
            <x-empty-state icon="list">
                @if ($q !== '')
                    Nenhum conjunto com essa busca. <a href="{{ route('club-docs.collections.index') }}" class="font-bold text-grena-ink hover:underline">Limpar</a>.
                @elseif ($canWrite)
                    Nenhum conjunto ainda. <a href="{{ route('club-docs.collections.create') }}" class="font-bold text-grena-ink hover:underline">Montar o primeiro</a>.
                @else
                    Nenhum conjunto para você ainda.
                @endif
            </x-empty-state>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($collections as $item)
                    @php
                        $percent = $item['total'] ? (int) floor($item['done'] * 100 / $item['total']) : 0;
                    @endphp
                    <article class="relative flex flex-col gap-3 rounded-card bg-surface p-5 shadow-card ring-1 ring-transparent transition hover:ring-line-strong">
                        <h3 class="font-display text-lg font-semibold leading-snug text-ink">
                            <a href="{{ route('club-docs.collections.show', $item['collection']) }}" class="after:absolute after:inset-0 hover:text-grena-ink">{{ $item['collection']->title }}</a>
                        </h3>
                        @if ($item['collection']->description)
                            <p class="line-clamp-3 text-sm leading-relaxed text-ink-2">{{ $item['collection']->description }}</p>
                        @endif
                        <div class="mt-auto flex flex-col gap-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs text-ink-3">{{ $item['done'] }} de {{ $item['total'] }} {{ $item['total'] === 1 ? 'documentação concluída' : 'documentações concluídas' }}</p>
                                @if ($canWrite)
                                    {{-- Por cima do link do cartão (z-10): não aninhe link dentro de link. --}}
                                    <a href="{{ route('club-docs.collections.edit', $item['collection']) }}" class="relative z-10 inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-bold text-grena-ink hover:bg-grena-tint">
                                        <x-icon name="pencil" class="h-3.5 w-3.5" /> Editar
                                    </a>
                                @endif
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-subtle" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progresso no conjunto">
                                <div class="h-full rounded-full bg-grena" style="width: {{ $percent }}%"></div>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </x-page>
</x-app-layout>

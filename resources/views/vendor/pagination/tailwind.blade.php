{{--
    Paginação padrão do sistema ($paginator->links()), na identidade do
    rebrand. Substitui a do framework para todas as telas de uma vez.
--}}
@if ($paginator->hasPages())
    @php
        $item = 'inline-flex h-9 min-w-9 items-center justify-center rounded-full px-3 text-sm font-bold no-underline transition';
        $link = $item . ' text-ink-2 hover:bg-subtle hover:text-ink';
        $off = $item . ' cursor-default text-ink-3 opacity-50';
    @endphp

    <nav role="navigation" aria-label="Paginação" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-ink-3">
            @if ($paginator->firstItem())
                <span class="font-mono font-semibold text-ink-2">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</span>
                de <span class="font-mono font-semibold text-ink-2">{{ $paginator->total() }}</span>
            @else
                {{ $paginator->count() }} itens
            @endif
        </p>

        <div class="flex flex-wrap items-center gap-1 rounded-full bg-surface p-1 shadow-card">
            @if ($paginator->onFirstPage())
                <span class="{{ $off }}" aria-disabled="true" aria-label="Anterior"><x-icon name="arrow-right" class="h-4 w-4 rotate-180" /></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }}" aria-label="Anterior"><x-icon name="arrow-right" class="h-4 w-4 rotate-180" /></a>
            @endif

            {{-- No celular só as setas e a página atual. --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="{{ $off }} hidden sm:inline-flex" aria-disabled="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="{{ $item }} bg-grena font-mono text-white" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="{{ $link }} hidden font-mono sm:inline-flex" aria-label="Ir para a página {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }}" aria-label="Próxima"><x-icon name="arrow-right" class="h-4 w-4" /></a>
            @else
                <span class="{{ $off }}" aria-disabled="true" aria-label="Próxima"><x-icon name="arrow-right" class="h-4 w-4" /></span>
            @endif
        </div>
    </nav>
@endif

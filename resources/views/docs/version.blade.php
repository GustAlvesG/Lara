{{-- Leitura de uma versão antiga, com a faixa avisando que não é a atual. --}}
<x-app-layout :bootstrap-grid="false">
    @vite('resources/js/docs.js')

    <x-page>
        <x-page-title :title="$version->title" :back="route('club-docs.history', $doc)">
            Versão {{ $version->number }} de {{ $doc->versions_count }}, salva em {{ $version->created_at?->format('d/m/Y H:i') }}@if ($version->creator) por {{ $version->creator->name }}@endif.
            <x-slot:actions>
                @if ($canEdit && $version->id !== $doc->current_version_id)
                    <form method="POST" action="{{ route('club-docs.history.restore', [$doc, $version->number]) }}"
                          onsubmit="return confirm('Tornar esta versão a atual? Ela é copiada para uma versão nova; a atual continua no histórico.')">
                        @csrf
                        <x-primary-button><x-icon name="history" /> Tornar versão atual</x-primary-button>
                    </form>
                @endif
            </x-slot:actions>
        </x-page-title>

        @if ($version->id !== $doc->current_version_id)
            <div class="rounded-2xl bg-warn-soft px-5 py-3 text-sm text-warn">
                <span class="font-bold">Esta não é a versão atual.</span>
                <a href="{{ route('club-docs.show', $doc) }}" class="underline">Abrir a atual</a> ·
                <a href="{{ route('club-docs.compare', [$doc, 'de' => $version->number, 'para' => $doc->versions_count]) }}" class="underline">Comparar com a atual</a>
            </div>
        @endif

        <article class="rounded-card bg-surface p-6 shadow-card sm:p-10">
            @if ($version->summary)
                <p class="mb-6 border-b border-line pb-5 text-ink-2">{{ $version->summary }}</p>
            @endif
            <div class="doc-prose" data-doc-content>{!! $html !!}</div>
        </article>
    </x-page>
</x-app-layout>

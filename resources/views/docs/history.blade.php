{{--
    Histórico de uma documentação: todas as versões, quem salvou, quando e a
    nota. Ler uma versão, comparar duas e "Tornar versão atual" (que cria uma
    versão nova com o texto da antiga — nada é apagado).
--}}
@php
    $th = 'px-4 py-3 text-left text-xs font-bold text-ink-3';
    $td = 'px-4 py-3 align-top';
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Histórico" :back="route('club-docs.show', $doc)">
            {{ $doc->title }} — {{ $doc->versions_count }} {{ $doc->versions_count === 1 ? 'versão' : 'versões' }}. Cada salvamento é uma versão; nenhuma é apagada.
        </x-page-title>

        @include('partials.alerts')

        @if ($doc->versions_count > 1)
            <form method="GET" action="{{ route('club-docs.compare', $doc) }}" class="flex flex-wrap items-end gap-3 rounded-card bg-surface p-5 shadow-card">
                <div>
                    <x-input-label for="de" value="Comparar a versão" class="mb-1.5" />
                    <x-select-input name="de" id="de">
                        @foreach ($versions as $v)
                            <option value="{{ $v->number }}" @selected($loop->index === 1)>{{ $v->number }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div>
                    <x-input-label for="para" value="com a versão" class="mb-1.5" />
                    <x-select-input name="para" id="para">
                        @foreach ($versions as $v)
                            <option value="{{ $v->number }}" @selected($loop->first)>{{ $v->number }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <x-primary-button><x-icon name="eye" /> Comparar</x-primary-button>
            </form>
        @endif

        <div class="overflow-hidden rounded-card bg-surface shadow-card">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-line">
                            <th class="{{ $th }}">Versão</th>
                            <th class="{{ $th }}">Salva em</th>
                            <th class="{{ $th }}">Por</th>
                            <th class="{{ $th }}">O que mudou</th>
                            <th class="{{ $th }}">Formato</th>
                            <th class="{{ $th }}"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($versions as $v)
                            @php $current = $v->id === $doc->current_version_id; @endphp
                            <tr class="border-b border-line last:border-0 {{ $current ? 'bg-grena-tint/40' : '' }}">
                                <td class="{{ $td }} whitespace-nowrap font-mono font-bold text-ink">
                                    {{ $v->number }}
                                    @if ($current)<x-pill kind="ok" class="ml-1">Atual</x-pill>@endif
                                </td>
                                <td class="{{ $td }} whitespace-nowrap text-ink-2">{{ $v->created_at?->format('d/m/Y H:i') }}</td>
                                <td class="{{ $td }} text-ink-2">{{ $v->creator?->name ?? '—' }}</td>
                                <td class="{{ $td }} text-ink-2">
                                    {{ $v->note ?? '—' }}
                                    @if ($v->minor)<span class="ml-1 text-xs text-ink-3">(correção pequena)</span>@endif
                                    @if ($v->title !== $doc->title)<p class="text-xs text-ink-3">Título: {{ $v->title }}</p>@endif
                                </td>
                                <td class="{{ $td }} text-ink-2">{{ $v->formatLabel() }}</td>
                                <td class="{{ $td }} whitespace-nowrap text-right">
                                    <a href="{{ route('club-docs.history.show', [$doc, $v->number]) }}" class="font-bold text-grena-ink hover:underline">Ler</a>
                                    @if ($v->number > 1)
                                        · <a href="{{ route('club-docs.compare', [$doc, 'de' => $v->number - 1, 'para' => $v->number]) }}" class="font-bold text-grena-ink hover:underline">O que mudou</a>
                                    @endif
                                    @if ($canEdit && ! $current)
                                        <form method="POST" action="{{ route('club-docs.history.restore', [$doc, $v->number]) }}" class="inline"
                                              onsubmit="return confirm('Tornar a versão {{ $v->number }} a versão atual? Ela é copiada para uma versão nova; a atual continua no histórico.')">
                                            @csrf
                                            · <button class="font-bold text-ink-2 hover:text-ink">Tornar atual</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{ $versions->links() }}
    </x-page>
</x-app-layout>

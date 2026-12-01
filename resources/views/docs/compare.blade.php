{{--
    Comparação linha a linha entre duas versões (DocDiff, sobre o texto que a
    pessoa escreveu). Linhas iguais longas viram "… N linhas iguais".
--}}
<x-app-layout :bootstrap-grid="false">
    <x-page wide>
        <x-page-title title="O que mudou" :back="route('club-docs.history', $doc)">
            {{ $doc->title }}: versão {{ $old->number }} ({{ $old->created_at?->format('d/m/Y H:i') }}@if ($old->creator), {{ $old->creator->name }}@endif)
            → versão {{ $new->number }} ({{ $new->created_at?->format('d/m/Y H:i') }}@if ($new->creator), {{ $new->creator->name }}@endif)
        </x-page-title>

        <form method="GET" class="flex flex-wrap items-end gap-3">
            <x-select-input name="de" aria-label="Versão antiga" class="w-auto">
                @foreach ($numbers as $n)<option value="{{ $n }}" @selected($n === $old->number)>Versão {{ $n }}</option>@endforeach
            </x-select-input>
            <x-select-input name="para" aria-label="Versão nova" class="w-auto">
                @foreach ($numbers as $n)<option value="{{ $n }}" @selected($n === $new->number)>Versão {{ $n }}</option>@endforeach
            </x-select-input>
            <x-secondary-button type="submit">Comparar</x-secondary-button>
        </form>

        @if ($old->title !== $new->title)
            <p class="rounded-2xl bg-surface px-5 py-3 text-sm shadow-card">Título: <del class="text-danger">{{ $old->title }}</del> → <ins class="text-ok no-underline">{{ $new->title }}</ins></p>
        @endif
        @if ($old->format !== $new->format)
            <p class="rounded-2xl bg-warn-soft px-5 py-3 text-sm text-warn">As versões estão em formatos diferentes ({{ $old->formatLabel() }} → {{ $new->formatLabel() }}): a comparação é do texto como foi escrito, e muda quase tudo.</p>
        @endif

        @if ($lines === null)
            <p class="rounded-2xl bg-warn-soft px-5 py-3 text-sm text-warn">A diferença é grande demais para mostrar linha a linha. Abra as duas versões:
                <a class="underline" href="{{ route('club-docs.history.show', [$doc, $old->number]) }}">versão {{ $old->number }}</a> e
                <a class="underline" href="{{ route('club-docs.history.show', [$doc, $new->number]) }}">versão {{ $new->number }}</a>.</p>
        @elseif ($changes->isEmpty())
            <x-empty-state icon="check">O texto das duas versões é igual.</x-empty-state>
        @else
            <p class="text-sm text-ink-2"><span class="font-bold text-ok">+{{ $changes['add'] ?? 0 }}</span> linhas novas · <span class="font-bold text-danger">−{{ $changes['del'] ?? 0 }}</span> linhas tiradas</p>
            <div class="overflow-hidden rounded-card bg-surface shadow-card">
                <div class="overflow-x-auto">
                    <table class="min-w-full font-mono text-[12.5px] leading-relaxed">
                        <tbody>
                            @foreach ($lines as $line)
                                @if ($line['op'] === 'skip')
                                    <tr class="bg-subtle"><td colspan="3" class="px-4 py-1 text-center text-xs text-ink-3">… {{ $line['text'] }} {{ (int) $line['text'] === 1 ? 'linha igual' : 'linhas iguais' }}</td></tr>
                                @else
                                    @php
                                        $tone = ['add' => 'bg-ok-soft', 'del' => 'bg-danger-soft', 'same' => ''][$line['op']];
                                        $sign = ['add' => '+', 'del' => '−', 'same' => ' '][$line['op']];
                                    @endphp
                                    <tr class="{{ $tone }}">
                                        <td class="w-12 select-none px-2 text-right text-ink-3">{{ $line['old'] }}</td>
                                        <td class="w-12 select-none px-2 text-right text-ink-3">{{ $line['new'] }}</td>
                                        <td class="whitespace-pre-wrap break-all px-3 text-ink"><span class="select-none text-ink-3">{{ $sign }}</span> {{ $line['text'] }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </x-page>
</x-app-layout>

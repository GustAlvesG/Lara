{{--
    Grade de uma versão publicada (snapshot congelado). Usada na tela da
    versão; o PDF tem a sua, com CSS próprio. Cada dia mostra entrada e
    saída (uma sobre a outra), não a letra do turno (22/12/2026); o turno
    fica no title.

    Por semana × Mês inteiro (28/12/2026): o mês inteiro em colunas ficava
    largo demais, então o padrão é uma tabela por semana, de segunda a
    domingo (as mesmas semanas do PDF, $weeks), com o total da semana; o mês
    inteiro continua num botão. A escolha fica guardada neste navegador.

    Horas por pessoa (colunas Semana e Mês): só com $seesTotals, o
    coordenador do setor e o RH (30/12/2026).
--}}
@php
    $weekdays = ['', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
    $weeks = $weeks ?? [];
    // Dia sem trabalho: folga, férias, afastado ou fora do contrato (30/12/2026).
    $restLabel = fn ($status) => \App\Services\WorkSchedule\ScheduleSheet::restLabel($status);
    $cellTitle = fn ($entry, $status) => $entry ? $entry['start'] . ' a ' . $entry['end'] . ($entry['code'] ? ' (turno ' . $entry['code'] . ')' : ' (digitado)') : $restLabel($status);
    // Domingo com a ordem no mês ("1º Dom"), desde 28/12/2026.
    $dayName = fn ($day) => ($day->dayOfWeekIso === 7 ? (intdiv($day->day - 1, 7) + 1) . 'º ' : '') . $weekdays[$day->dayOfWeekIso];
    $dayClass = fn ($day) => isset($holidays[$day->toDateString()]) ? 'bg-warn-soft' : ($day->isWeekend() ? 'bg-subtle' : '');
@endphp

<div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3 sm:px-5">
    <span class="text-xs font-bold uppercase tracking-wide text-ink-3">Ver</span>
    <div class="inline-flex overflow-hidden rounded-full border border-line-strong bg-surface text-[13px] font-bold" role="group" aria-label="Como mostrar a escala" id="ws-ro-mode">
        <button type="button" data-ro-mode="weeks" aria-pressed="true" class="px-3 py-1 text-ink-2 aria-pressed:bg-grena aria-pressed:text-white">Por semana</button>
        <button type="button" data-ro-mode="month" aria-pressed="false" class="border-l border-line-strong px-3 py-1 text-ink-2 aria-pressed:bg-grena aria-pressed:text-white">Mês inteiro</button>
    </div>
</div>

{{-- Por semana: uma tabela por semana, 7 colunas. --}}
<div data-ro-view="weeks" class="divide-y divide-line">
    @foreach ($weeks as $week)
        @php $inMonth = array_values(array_filter($week)); @endphp
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-line">
                        <th class="w-56 px-4 py-2 text-left text-xs font-bold text-ink-3">
                            Semana {{ $inMonth[0]->format('d/m') }} a {{ end($inMonth)->format('d/m') }}
                        </th>
                        @foreach ($week as $day)
                            @if ($day)
                                <th class="px-2 py-2 text-center text-xs font-bold text-ink-3 {{ $dayClass($day) }}" @isset($holidays[$day->toDateString()]) title="{{ $holidays[$day->toDateString()] }}" @endisset>
                                    {{ $dayName($day) }} <span class="text-ink">{{ $day->format('d') }}</span>
                                </th>
                            @else
                                <th class="px-2 py-2"></th>
                            @endif
                        @endforeach
                        @if ($seesTotals)<th class="px-4 py-2 text-right text-xs font-bold text-ink-3">Semana</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($employees as $employee)
                        @php $minutes = 0; @endphp
                        <tr class="border-b border-line last:border-0">
                            <td class="whitespace-nowrap px-4 py-1.5">
                                <div class="font-semibold text-ink">{{ $employee['name'] }}</div>
                                <div class="text-xs text-ink-3">{{ $employee['code'] }} · {{ $employee['work_model'] ?? '—' }}</div>
                            </td>
                            @foreach ($week as $day)
                                @if (!$day)
                                    <td></td>
                                    @continue
                                @endif
                                @php
                                    $entry = $entries[$employee['id']][$day->toDateString()] ?? null;
                                    $status = $statuses[$employee['id']][$day->toDateString()] ?? null;
                                    $minutes += $entry['work_minutes'] ?? 0;
                                @endphp
                                <td class="whitespace-nowrap px-2 py-1.5 text-center text-xs {{ $entry ? 'font-bold text-ink' : 'text-ink-3' }} {{ $dayClass($day) }}" title="{{ $cellTitle($entry, $status) }}">
                                    @if ($entry)
                                        {{ $entry['start'] }} a {{ $entry['end'] }}
                                    @else
                                        <span class="text-[11px] font-semibold lowercase {{ $status ? 'text-warn' : '' }}">{{ $restLabel($status) }}</span>
                                    @endif
                                </td>
                            @endforeach
                            @if ($seesTotals)<td class="whitespace-nowrap px-4 py-1.5 text-right text-xs font-bold text-ink">{{ $minutes ? \App\Services\WorkSchedule\Fmt::hours($minutes) : '—' }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
</div>

{{-- Mês inteiro: todos os dias em colunas. --}}
<div data-ro-view="month" class="overflow-x-auto" hidden>
    <table class="min-w-full text-sm">
        <thead>
            <tr class="border-b border-line">
                <th class="px-4 py-2 text-left text-xs font-bold text-ink-3">Funcionário</th>
                @foreach ($days as $day)
                    <th class="px-1 py-2 text-center text-xs font-bold text-ink-3 {{ $dayClass($day) }}">
                        {{ $day->format('d') }}<br><span class="font-normal">{{ $dayName($day) }}</span>
                    </th>
                @endforeach
                @if ($seesTotals)<th class="px-4 py-2 text-right text-xs font-bold text-ink-3">Mês</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($employees as $employee)
                @php $minutes = 0; @endphp
                <tr class="border-b border-line last:border-0">
                    <td class="whitespace-nowrap px-4 py-2">
                        <div class="font-semibold text-ink">{{ $employee['name'] }}</div>
                        <div class="text-xs text-ink-3">{{ $employee['code'] }} · {{ $employee['work_model'] ?? '—' }}</div>
                    </td>
                    @foreach ($days as $day)
                        @php
                            $entry = $entries[$employee['id']][$day->toDateString()] ?? null;
                            $status = $statuses[$employee['id']][$day->toDateString()] ?? null;
                            $minutes += $entry['work_minutes'] ?? 0;
                        @endphp
                        <td class="whitespace-nowrap px-1 py-2 text-center text-xs leading-tight {{ $entry ? 'font-bold text-ink' : 'text-ink-3' }}" title="{{ $cellTitle($entry, $status) }}">
                            @if ($entry)
                                {{ $entry['start'] }}<br>{{ $entry['end'] }}
                            @else
                                <span class="text-[10px] font-semibold lowercase {{ $status ? 'text-warn' : '' }}">{{ $restLabel($status) }}</span>
                            @endif
                        </td>
                    @endforeach
                    @if ($seesTotals)<td class="whitespace-nowrap px-4 py-2 text-right text-xs font-bold text-ink">{{ \App\Services\WorkSchedule\Fmt::hours($minutes) }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<script>
(function () {
    const buttons = Array.from(document.querySelectorAll('#ws-ro-mode [data-ro-mode]'));
    const views = Array.from(document.querySelectorAll('[data-ro-view]'));
    const set = (mode, save = true) => {
        buttons.forEach((b) => b.setAttribute('aria-pressed', b.dataset.roMode === mode ? 'true' : 'false'));
        views.forEach((v) => { v.hidden = v.dataset.roView !== mode; });
        if (save) { try { localStorage.setItem('ws-version-mode', mode); } catch (e) { /* segue sem guardar */ } }
    };
    buttons.forEach((b) => b.addEventListener('click', () => set(b.dataset.roMode)));
    let saved = 'weeks';
    try { saved = localStorage.getItem('ws-version-mode') === 'month' ? 'month' : 'weeks'; } catch (e) { /* sem acesso */ }
    set(saved, false);
})();
</script>

{{--
    Grade de uma versão publicada (snapshot congelado). Usada na tela da
    versão; o PDF tem a sua, com CSS próprio. Cada dia mostra entrada e
    saída (uma sobre a outra), não a letra do turno (22/12/2026); o turno
    fica no title.
--}}
@php $weekdays = ['', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom']; @endphp

<div class="overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead>
            <tr class="border-b border-line">
                <th class="px-4 py-2 text-left text-xs font-bold text-ink-3">Funcionário</th>
                @foreach ($days as $day)
                    @php $date = $day->toDateString(); @endphp
                    <th class="px-1 py-2 text-center text-xs font-bold text-ink-3 {{ isset($holidays[$date]) ? 'bg-warn-soft' : ($day->isWeekend() ? 'bg-subtle' : '') }}">
                        {{ $day->format('d') }}<br><span class="font-normal">{{ $weekdays[$day->dayOfWeekIso] }}</span>
                    </th>
                @endforeach
                <th class="px-4 py-2 text-right text-xs font-bold text-ink-3">Mês</th>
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
                            $minutes += $entry['work_minutes'] ?? 0;
                        @endphp
                        <td class="whitespace-nowrap px-1 py-2 text-center text-xs leading-tight {{ $entry ? 'font-bold text-ink' : 'text-ink-3' }}" title="{{ $entry ? $entry['start'] . ' a ' . $entry['end'] . ($entry['code'] ? ' (turno ' . $entry['code'] . ')' : ' (digitado)') : 'Folga' }}">
                            @if ($entry)
                                {{ $entry['start'] }}<br>{{ $entry['end'] }}
                            @else
                                <span class="text-[10px] font-semibold lowercase">folga</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="whitespace-nowrap px-4 py-2 text-right text-xs font-bold text-ink">{{ \App\Services\WorkSchedule\Fmt::hours($minutes) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

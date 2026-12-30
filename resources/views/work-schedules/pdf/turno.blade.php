{{-- Por turno: uma tabela por semana, uma linha por horário, com os nomes de quem está nele em cada dia. --}}
@php use App\Services\WorkSchedule\{Fmt, ScheduleSheet}; @endphp
@php
    $shifts = ScheduleSheet::shifts(array_intersect_key($entries, array_flip(array_column($employees, 'id'))));
    $short = ScheduleSheet::shortNames($employees);
    // O dompdf não parte uma linha entre páginas: lista longa vira várias linhas.
    $chunk = 25;
@endphp
<style>
    .t td { vertical-align: top; font-size: 9pt; line-height: .9; padding: 3pt 1pt; }
    .t td.n { vertical-align: middle; }
    .t td.fo, .t td.ab { font-weight: normal; font-size: 8.5pt; }
    .t .cp { font-size: 7.5pt; }
</style>
@foreach ($weeks as $week)
    @php
        $inMonth = array_values(array_filter($week));
        $rows = [];

        // [linha][dia da semana] => nomes; a linha é o horário, 'fo' (folga) ou 'ab' (férias e afastamento).
        foreach ($inMonth as $day) {
            foreach ($employees as $employee) {
                $entry = $entryOn($employee, $day);
                $row = $entry ? ScheduleSheet::shiftKey($entry) : $restClass($statusOn($employee, $day));
                $rows[$row][$day->dayOfWeekIso - 1][] = [
                    'name' => $short[$employee['id']],
                    'until' => !empty($entry['compensation']) ? $entry['end'] : null,
                ];
            }
        }

        $order = array_values(array_filter([...array_keys($shifts), 'fo', 'ab'], fn ($key) => isset($rows[$key])));
    @endphp
    <div class="week" style="{{ $weekStyle($loop->first) }}">
        <div class="wt">Semana de {{ $inMonth[0]->format('d/m') }} a {{ end($inMonth)->format('d/m') }}</div>
        <table class="g t">
            @include('work-schedules.pdf.week-head', ['first' => 'Turno', 'width' => 17])
            <tbody>
                @foreach ($order as $key)
                    @for ($part = 0; $part < ceil(max(array_map('count', $rows[$key])) / $chunk); $part++)
                        <tr>
                            @if (isset($shifts[$key]))
                                <td class="n" style="background: {{ $shifts[$key]['color'] }}">@if ($shifts[$key]['name'] !== ''){{ $shifts[$key]['name'] }}<br><small>{{ $key }}</small>@else{{ $key }}@endif</td>
                            @else
                                <td class="n">{{ $key === 'fo' ? 'Folga' : 'Férias e afastamento' }}</td>
                            @endif
                            @foreach ($week as $i => $day)
                                @php $names = array_slice($rows[$key][$i] ?? [], $part * $chunk, $chunk); @endphp
                                <td class="{{ $day === null ? 'x' : ($names !== [] && !isset($shifts[$key]) ? $key : '') }}">
                                    @if ($day && $names === [] && $part === 0)—@endif
                                    @foreach ($names as $person){{ $person['name'] }}@if ($person['until'])<br><span class="cp">(até {{ $person['until'] }})</span>@endif @if (!$loop->last)<br>@endif @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endfor
                @endforeach
            </tbody>
        </table>
    </div>
@endforeach
<p class="lg">O intervalo de refeição fica dentro do horário. Semanas de segunda a domingo.
    @if ($hasCompensation) "(até HH:MM)": a saída do dia mudou sobre o turno (acordo de compensação semanal). @endif
</p>

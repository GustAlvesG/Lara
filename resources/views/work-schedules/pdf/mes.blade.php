{{-- Mês em uma página (A4 deitado): um dia por coluna, cor pelo turno e quantos trabalham no dia. --}}
@php use App\Services\WorkSchedule\{Fmt, ScheduleSheet}; @endphp
@php $shifts = ScheduleSheet::shifts(array_intersect_key($entries, array_flip(array_column($employees, 'id')))); @endphp
<style>
    .m th { padding: 2pt 0; }
    .m th .dn { font-size: 6pt; }
    .m th .dd { font-size: 9.5pt; }
    .m td { padding: 4.5pt 0; line-height: .9; font-size: 7pt; }
    .m td.n { font-size: 8.5pt; padding-left: 3pt; }
    .m td.fo, .m td.ab, .m td.x { font-size: 7.5pt; }
    .m .sum td { border-top: 1pt solid #8A1538; font-size: 9.5pt; font-weight: bold; }
</style>
<table class="g m">
    <thead>
        <tr>
            <th class="n" style="width: 15%">Funcionário</th>
            @foreach ($days as $day)
                <th class="{{ $shade($day) }}"><div class="dn">{{ $dayNames[$day->dayOfWeekIso - 1] }}</div><div class="dd">{{ $day->format('d') }}</div></th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($employees as $employee)
            <tr>
                <td class="n">{{ $employee['name'] }}</td>
                @for ($i = 0; $i < count($days); $i++)
                    @php $entry = $entryOn($employee, $days[$i]); $status = $statusOn($employee, $days[$i]); @endphp
                    @if ($entry)
                        <td style="background: {{ $shifts[ScheduleSheet::shiftKey($entry)]['color'] }}"><strong>{{ $entry['start'] }}</strong><br>{{ $entry['end'] }}</td>
                    @elseif ($status === null)
                        <td class="fo">F</td>
                    @else
                        {{-- Férias, afastamento e fora do contrato: uma faixa só nos dias seguidos. --}}
                        @php
                            $span = 1;
                            while (isset($days[$i + $span]) && !$entryOn($employee, $days[$i + $span]) && $statusOn($employee, $days[$i + $span]) === $status) $span++;
                            $label = mb_strtoupper(ScheduleSheet::restLabel($status));
                            $i += $span - 1;
                        @endphp
                        <td class="{{ $restClass($status) }}" colspan="{{ $span }}">{{ $span > 1 ? $label : mb_substr($label, 0, 3) }}</td>
                    @endif
                @endfor
            </tr>
        @endforeach
        <tr class="sum">
            <td class="n">Trabalhando no dia</td>
            @foreach ($days as $day)
                <td>{{ collect($employees)->filter(fn ($e) => $entryOn($e, $day))->count() }}</td>
            @endforeach
        </tr>
    </tbody>
</table>
<p class="lg" style="margin-top: 7pt; line-height: 1.7">
    @foreach ($shifts as $key => $shift)
        <span class="sw" style="background: {{ $shift['color'] }}">{{ $shift['name'] !== '' ? $shift['name'] . ' (' . $key . ')' : $key }}</span>
    @endforeach
    <span class="sw" style="background: #E3E8EE">F = Folga</span>
    @foreach ($holidays as $date => $name) · {{ Fmt::day($date) }}: {{ $name }} @endforeach
</p>
<p class="lg">Entrada em cima e saída embaixo; o intervalo de refeição fica dentro do horário.@if ($hasCompensation) A saída já traz a compensação semanal do dia.@endif</p>

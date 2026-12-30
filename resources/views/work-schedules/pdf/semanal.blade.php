{{-- Semanal, o padrão do mural: uma tabela por semana, entrada em cima e saída embaixo. --}}
@php use App\Services\WorkSchedule\{Fmt, ScheduleSheet}; @endphp
@foreach ($weeks as $week)
    @php $inMonth = array_values(array_filter($week)); @endphp
    <div class="week" style="{{ $weekStyle($loop->first) }}">
        <div class="wt">Semana de {{ $inMonth[0]->format('d/m') }} a {{ end($inMonth)->format('d/m') }}</div>
        <table class="g">
            @include('work-schedules.pdf.week-head', ['first' => 'Funcionário', 'width' => 25])
            <tbody>
                @foreach ($employees as $employee)
                    <tr class="{{ $loop->even ? 'z' : '' }}">
                        <td class="n">{{ $employee['name'] }}<br><small>{{ $employee['code'] }}@if (!empty($employee['work_model'])) · {{ $employee['work_model'] }}@endif</small></td>
                        @foreach ($week as $day)
                            @if ($day === null)
                                <td class="x"></td>
                            @elseif ($entry = $entryOn($employee, $day))
                                <td class="on">{{ $entry['start'] }}<br><span class="out">{{ $entry['end'] }}</span>@if (!empty($entry['compensation']))<div class="cp">comp. {{ $compLabel($entry) }}</div>@endif</td>
                            @else
                                <td class="{{ $restClass($statusOn($employee, $day)) }}">{{ mb_strtoupper(ScheduleSheet::restLabel($statusOn($employee, $day))) }}</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endforeach
<p class="lg">Em cada dia, a entrada em cima e a saída embaixo; o intervalo de refeição fica dentro do horário. Semanas de segunda a domingo.
    @if ($hasCompensation) "Comp.": a saída do dia mudou sobre o turno (acordo de compensação semanal). @endif
</p>

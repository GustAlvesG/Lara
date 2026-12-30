{{-- Folha individual: um calendário do mês por funcionário, com a linha de ciência. Sem totais, como os outros. --}}
@php use App\Services\WorkSchedule\{Fmt, ScheduleSheet}; @endphp
@php $rowHeight = count($weeks) > 5 ? 26 : 30; @endphp
<style>
    .c th { border: .5pt solid #D0C7C9; font-size: 9.5pt; }
    .c td { height: {{ $rowHeight }}mm; vertical-align: top; line-height: 1; border: .5pt solid #D0C7C9; padding: 4pt; }
    .c .num { text-align: left; font-size: 11pt; font-weight: normal; color: #5A4A4E; }
    .c .hn { font-size: 7pt; }
    .c .big { font-size: 15pt; font-weight: bold; margin-top: 7pt; }
    .c .sm { font-size: 12pt; }
    .c .tag { font-size: 12pt; margin-top: 12pt; }
    .sign { margin-top: 30pt; }
    .sign td { padding-top: 3pt; }
    .sign td.l { border-top: .7pt solid #1E1215; }
</style>
@foreach ($employees as $employee)
    <div style="{{ $loop->first ? '' : 'page-break-before: always' }}">
        @include('work-schedules.pdf.top', [
            'title' => $employee['name'],
            'subtitle' => 'Escala de ' . $schedule->monthLabel() . ' · ' . $sectorName,
            'extra' => 'Matrícula ' . $employee['code'] . (!empty($employee['work_model']) ? ' · ' . $employee['work_model'] : ''),
        ])
        <table class="g c">
            <thead>
                <tr>
                    @foreach (['Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'] as $i => $name)
                        <th class="{{ $i > 4 ? 'we' : '' }}">{{ $name }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        @foreach ($week as $day)
                            @if ($day === null)
                                <td class="x"></td>
                                @continue
                            @endif
                            @php $entry = $entryOn($employee, $day); $status = $statusOn($employee, $day); @endphp
                            <td class="{{ $entry ? '' : $restClass($status) }}">
                                <div class="num">{{ $day->day }}@isset($holidays[$day->toDateString()]) <span class="hn">{{ $holidays[$day->toDateString()] }}</span>@endisset</div>
                                @if ($entry)
                                    <div class="big">{{ $entry['start'] }}</div>
                                    <div class="sm">às {{ $entry['end'] }}</div>
                                    @if (!empty($entry['compensation']))<div class="cp">compensação {{ $compLabel($entry) }}</div>@endif
                                @else
                                    <div class="tag">{{ mb_strtoupper(ScheduleSheet::restLabel($status)) }}</div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="lg">O intervalo de refeição fica dentro do horário.</p>
        <table class="sign">
            <tr><td class="l" style="width: 62%">Ciente: {{ $employee['name'] }}</td><td style="width: 8%"></td><td class="l">Data</td></tr>
        </table>
    </div>
@endforeach

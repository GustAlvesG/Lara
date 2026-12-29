{{--
    PDF da versão publicada, para o mural. Desde 21/12/2026: A4 em pé, uma
    tabela por semana de segunda a domingo (desde 23/12/2026; era domingo a
    sábado), "HH:MM a HH:MM" na linha de cada
    funcionário, e dá para tirar só de alguns (funcionarios[] na URL; o
    controller já filtrou $employees).
    Prévia (28/12/2026): $version nulo e $preview com os totais da conferência —
    a grade ainda não publicada, com a tarja no alto. CSS próprio: o dompdf não lê o Tailwind.
--}}
@php
    use App\Services\WorkSchedule\Fmt;

    $dayNames = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
    $hasCompensation = false;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Escala</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #222; }
        h1 { font-size: 13px; margin: 0 0 2px; }
        h2 { font-size: 9.5px; margin: 10px 0 3px; }
        p { margin: 0 0 4px; color: #555; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #bbb; padding: 3px 1px; text-align: center; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { background: #f3f3f3; font-size: 7.5px; }
        th.name, td.name { width: 24%; text-align: left; padding-left: 4px; }
        td.name { font-size: 7.5px; }
        td.name small { color: #777; font-size: 6.5px; }
        td.day { font-size: 7px; white-space: nowrap; }
        td.work { font-weight: bold; }
        td.off { color: #999; }
        td.none, th.none { background: #e9e9e9; color: #e9e9e9; }
        .weekend { background: #f6f6f6; }
        .holiday { background: #fdf0c8; }
        .comp { display: block; font-size: 6px; font-weight: normal; color: #7a1f2b; }
        .totals { width: 60%; }
        .totals td.num { text-align: right; padding-right: 6px; }
        .legend { margin-top: 8px; }
        .preview { border: 1px solid #7a1f2b; color: #7a1f2b; padding: 4px 6px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Escala — {{ $version?->snapshot['sector'] ?? $schedule->sector?->name }} · {{ $schedule->monthLabel() }}</h1>
    @if ($version === null)
        <p class="preview">PRÉVIA — escala ainda não publicada. Gerada em {{ now()->format('d/m/Y H:i') }}.
            @if ($preview['blocks'] || $preview['warnings'])
                Na conferência: {{ $preview['blocks'] }} bloqueio(s) e {{ $preview['warnings'] }} aviso(s).
            @endif
        </p>
    @else
    <p>Versão {{ $version->version }}, publicada em {{ $version->published_at->format('d/m/Y H:i') }} por {{ $version->publisher?->name ?? '—' }}.
        @if ($version->change_reason) Motivo da alteração: {{ $version->change_reason }} @endif
    </p>
    @endif
    @if (count($employees) < $total)
        <p><strong>{{ count($employees) }} de {{ $total }} funcionário(s)</strong> desta escala.</p>
    @endif

    @foreach ($weeks as $week)
        @php $inMonth = array_values(array_filter($week)); @endphp
        <h2>Semana de {{ $inMonth[0]->format('d/m') }} a {{ end($inMonth)->format('d/m') }}</h2>
        <table>
            <thead>
                <tr>
                    <th class="name">Funcionário</th>
                    @foreach ($week as $i => $day)
                        @php $date = $day?->toDateString(); @endphp
                        <th class="{{ $day === null ? '' : (isset($holidays[$date]) ? 'holiday' : ($day->isWeekend() ? 'weekend' : '')) }}">
                            {{-- Domingo com a ordem no mês ("1º Dom"), desde 28/12/2026. --}}
                            @if ($day && $i === 6){{ intdiv($day->day - 1, 7) + 1 }}º @endif{{ $dayNames[$i] }}@if ($day) {{ $day->format('d/m') }}@endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($employees as $employee)
                    <tr>
                        <td class="name">{{ $employee['name'] }}<br><small>{{ $employee['code'] }}@if (!empty($employee['work_model'])) · {{ $employee['work_model'] }}@endif</small></td>
                        @foreach ($week as $day)
                            @if ($day === null)
                                <td class="day none">·</td>
                                @continue
                            @endif
                            @php
                                $date = $day->toDateString();
                                $entry = $entries[$employee['id']][$date] ?? null;
                                $compensation = (int) ($entry['compensation'] ?? 0);
                                $hasCompensation = $hasCompensation || $compensation !== 0;
                                $shade = isset($holidays[$date]) ? 'holiday' : ($day->isWeekend() ? 'weekend' : '');
                            @endphp
                            @if ($entry)
                                <td class="day work {{ $shade }}">{{ $entry['start'] }} a {{ $entry['end'] }}@if ($compensation !== 0)<span class="comp">compensação {{ $compensation > 0 ? '+' : '−' }}{{ Fmt::hours(abs($compensation)) }}</span>@endif</td>
                            @else
                                <td class="day off {{ $shade }}">Folga</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <h2>Total do mês</h2>
    <table class="totals">
        <thead>
            <tr><th class="name" style="width: 60%">Funcionário</th><th>Dias</th><th>Horas de trabalho</th></tr>
        </thead>
        <tbody>
            @foreach ($employees as $employee)
                @php $own = $entries[$employee['id']] ?? []; @endphp
                <tr>
                    <td class="name">{{ $employee['name'] }}</td>
                    <td class="num">{{ count($own) }}</td>
                    <td class="num">{{ Fmt::hours(array_sum(array_column($own, 'work_minutes'))) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="legend">Horário de entrada a saída; o intervalo de refeição fica dentro dele. Semanas de segunda a domingo.
        @if ($hasCompensation) "Compensação": a saída do dia mudou sobre o turno (acordo de compensação semanal). @endif
        @foreach ($holidays as $date => $name) · {{ \Illuminate\Support\Carbon::parse($date)->format('d/m') }}: {{ $name }} @endforeach
    </p>
</body>
</html>

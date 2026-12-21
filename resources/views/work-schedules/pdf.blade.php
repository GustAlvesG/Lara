{{-- PDF da versão publicada, para o mural (A4 deitado). CSS próprio: o dompdf não lê o Tailwind. --}}
@php $weekdays = ['', 'S', 'T', 'Q', 'Q', 'S', 'S', 'D']; @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Escala</title>
    <style>
        @page { margin: 14mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #222; }
        h1 { font-size: 13px; margin: 0 0 2px; }
        p { margin: 0 0 6px; color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bbb; padding: 2px 1px; text-align: center; }
        th.name, td.name { text-align: left; padding-left: 4px; white-space: nowrap; }
        .weekend { background: #eee; }
        .holiday { background: #fdf0c8; }
        .work { font-weight: bold; }
        .legend { margin-top: 8px; }
    </style>
</head>
<body>
    <h1>Escala — {{ $version->snapshot['sector'] ?? $schedule->sector?->name }} · {{ $schedule->monthLabel() }}</h1>
    <p>Versão {{ $version->version }}, publicada em {{ $version->published_at->format('d/m/Y H:i') }} por {{ $version->publisher?->name ?? '—' }}.
        @if ($version->change_reason) Motivo da alteração: {{ $version->change_reason }} @endif
    </p>

    <table>
        <thead>
            <tr>
                <th class="name">Funcionário</th>
                @foreach ($days as $day)
                    @php $date = $day->toDateString(); @endphp
                    <th class="{{ isset($holidays[$date]) ? 'holiday' : ($day->isWeekend() ? 'weekend' : '') }}">{{ $day->format('d') }}<br>{{ $weekdays[$day->dayOfWeekIso] }}</th>
                @endforeach
                <th>Horas</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($employees as $employee)
                @php $minutes = 0; @endphp
                <tr>
                    <td class="name">{{ $employee['name'] }}</td>
                    @foreach ($days as $day)
                        @php
                            $date = $day->toDateString();
                            $entry = $entries[$employee['id']][$date] ?? null;
                            $minutes += $entry['work_minutes'] ?? 0;
                        @endphp
                        <td class="{{ $entry ? 'work' : '' }} {{ isset($holidays[$date]) ? 'holiday' : ($day->isWeekend() ? 'weekend' : '') }}">{{ $entry ? ($entry['code'] ?: $entry['start']) : '-' }}</td>
                    @endforeach
                    <td>{{ \App\Services\WorkSchedule\Fmt::hours($minutes) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $codes = collect($version->snapshot['entries'] ?? [])->filter(fn ($e) => $e['code'] !== '')
            ->unique('code')->sortBy('start')->map(fn ($e) => $e['code'] . ' = ' . $e['start'] . '–' . $e['end']);
    @endphp
    <p class="legend">{{ $codes->implode(' · ') }} · "-" = folga. Intervalo de refeição dentro do turno.
        @foreach ($holidays as $date => $name) · {{ \Illuminate\Support\Carbon::parse($date)->format('d/m') }}: {{ $name }} @endforeach
    </p>
</body>
</html>

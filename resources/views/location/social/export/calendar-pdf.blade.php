{{-- Agenda dos espaços sociais em calendário (dompdf): um mês por página,
     cada dia com as reservas (local, horário e responsável). Dias fora do
     período escolhido ficam apagados. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 20px 22px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #111; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        h1 { background: #C0504D; color: #fff; font-size: 14px; margin: 0 0 6px; padding: 7px 10px; }
        h1 span { font-weight: normal; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th { background: #f2f2f2; border: 1px solid #555; padding: 4px; font-size: 9px; }
        td { border: 1px solid #555; vertical-align: top; height: 88px; padding: 3px; }
        td.out { background: #f4f4f4; color: #aaa; }
        .n { font-weight: bold; font-size: 10px; }
        .b { margin-top: 2px; padding: 2px 3px; border-left: 3px solid #2e7d32; background: #eef6ee; }
        .b.warn { border-color: #b7791f; background: #fbf3e4; }
        .b.info { border-color: #7a1f3d; background: #f6e9ee; }
        .b strong { display: block; }
        .foot { margin-top: 5px; font-size: 8px; color: #555; }
    </style>
</head>
<body>
    @foreach ($months as $m)
        <div class="page">
            <h1>{{ ucfirst($m['month']->translatedFormat('F \d\e Y')) }} <span>— {{ $title }}</span></h1>
            <table>
                <tr>@foreach (['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'] as $wd)<th>{{ $wd }}</th>@endforeach</tr>
                @foreach ($m['weeks'] as $week)
                    <tr>
                        @foreach ($week as $cell)
                            @if (! $cell)
                                <td class="out"></td>
                            @else
                                <td class="{{ $cell['in_range'] ? '' : 'out' }}">
                                    <div class="n">{{ $cell['date']->day }}</div>
                                    @if ($cell['in_range'])
                                        @foreach ($cell['bookings'] as $booking)
                                            <div class="b {{ $booking->stageKind() === 'ok' ? '' : $booking->stageKind() }}">
                                                <strong>{{ optional($booking->place)->name }}</strong>
                                                {{ $booking->timeLabel() ?? 'Dia inteiro' }} · {{ \Illuminate\Support\Str::limit(optional($booking->member)->name ?? 'Sócio não identificado', 28) }}
                                            </div>
                                        @endforeach
                                    @endif
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </table>
            <p class="foot">Verde: confirmada · amarelo: aguardando pagamento · grená: em análise · gerado em {{ now()->format('d/m/Y H:i') }} · O Lara</p>
        </div>
    @endforeach
</body>
</html>

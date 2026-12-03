{{-- Financeiro › Caixa › Fechamento (térmica): a tira de 80 mm do fim do dia
     (FinanceCashController::thermal). Mesma régua da tela do Caixa: o recebido
     por forma de pagamento (Reservas, Torneios e Ingressos), os ingressos por
     evento e tipo (CashReport::ticketBreakdown), cortesias, cancelamentos e as
     linhas de assinatura. Página solta, como o ingresso térmico; abre a
     impressão sozinha. --}}
@php
    use App\Services\Finance\CashReport;
    use App\Services\Finance\FinanceLedger;

    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $from = $report['from'];
    $to = $report['to'];
    $period = $from->isSameDay($to) ? $from->format('d/m/Y') : $from->format('d/m/Y') . ' a ' . $to->format('d/m/Y');
    $totals = $report['totals'];
    $sales = collect($report['entries'])->where('kind', CashReport::KIND_SALE);
    $byOrigin = $sales->groupBy('origin')->map(fn ($g) => ['count' => $g->count(), 'amount' => round($g->sum('amount'), 2)]);
    $who = $person?->name ?? ($all ? 'Todas as pessoas' : $by->name);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fechamento de caixa — {{ $period }}</title>
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; color: #000; }
        body { font-family: "Courier New", Consolas, monospace; font-size: 12px; line-height: 1.3; }
        .slip { width: 72mm; margin: 0 auto; padding: 3mm 2mm 8mm; }
        .center { text-align: center; }
        h1 { font-size: 15px; margin: 0; text-transform: uppercase; }
        h2 { font-size: 12px; margin: 2mm 0 1mm; text-transform: uppercase; }
        hr { border: 0; border-top: 1px dashed #000; margin: 2mm 0; }
        .row { display: flex; justify-content: space-between; gap: 2mm; }
        .row span:last-child { white-space: nowrap; text-align: right; }
        .sub { font-size: 10px; padding-left: 2mm; }
        .big { font-size: 15px; font-weight: bold; }
        .box { border: 2px solid #000; padding: 1.5mm; margin: 2mm 0; }
        .sign { margin-top: 10mm; border-top: 1px solid #000; text-align: center; font-size: 10px; padding-top: 1mm; }
        .foot { font-size: 9px; }
        @media screen {
            body { background: #e5e5e5; padding: 16px 0; }
            .slip { background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.2); }
            .toolbar { width: 72mm; margin: 0 auto 12px; font-family: system-ui, sans-serif; font-size: 13px; text-align: center; }
            .toolbar button { font-size: 14px; padding: 6px 14px; cursor: pointer; }
        }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Imprimir</button>
        <p>Se a impressão não abriu, use o botão.</p>
    </div>

    <section class="slip">
        <div class="center">
            <h1>Fechamento de caixa</h1>
            <div>{{ $period }}</div>
            <div><strong>{{ $who }}</strong></div>
        </div>
        <hr>

        <h2>Recebido no balcão</h2>
        @forelse ($report['methods'] as $method => $label)
            <div class="row"><span>{{ $label }}</span><span>{{ $money($totals['methods'][$method] ?? 0) }}</span></div>
        @empty
            <div>Nenhum recebimento.</div>
        @endforelse
        <div class="row big"><span>TOTAL</span><span>{{ $money($totals['total']) }}</span></div>
        <div class="sub">{{ $totals['sales'] }} recebimento(s) · {{ $totals['tickets'] }} ingresso(s)</div>
        @if (isset($report['methods']['manual_cash']))
            <div class="box">Dinheiro na gaveta: <strong>{{ $money($totals['methods']['manual_cash']) }}</strong></div>
        @endif
        @if ($byOrigin->count() > 1 || ($byOrigin->isNotEmpty() && ! $byOrigin->has(FinanceLedger::ORIGIN_INGRESSOS)))
            @foreach ($byOrigin as $origin => $row)
                <div class="row sub"><span>{{ FinanceLedger::ORIGINS[$origin] ?? $origin }} ({{ $row['count'] }})</span><span>{{ $money($row['amount']) }}</span></div>
            @endforeach
        @endif

        @foreach ($tickets as $event)
            <hr>
            <h2>{{ $event['event'] }}</h2>
            @foreach ($event['rows'] as $row)
                <div class="row"><span>{{ $row['count'] }}× {{ $row['type'] }}</span><span>{{ $money($row['amount']) }}</span></div>
                <div class="sub">{{ $row['lot'] }}@if ($row['discount'] > 0) · face {{ $money($row['face']) }} − cupom {{ $money($row['discount']) }}@endif</div>
            @endforeach
            @if ($event['count'] > 0)
                <div class="row"><strong>{{ $event['count'] }} ingresso(s)</strong><strong>{{ $money($event['amount']) }}</strong></div>
            @endif
            @foreach ($event['courtesies'] as $row)
                <div class="row"><span>{{ $row['count'] }}× {{ $row['type'] }}</span><span>cortesia</span></div>
            @endforeach
        @endforeach

        @if ($totals['courtesies'] > 0 || $totals['cancelled'] > 0)
            <hr>
            @if ($totals['courtesies'] > 0)<div class="row"><span>Cortesias</span><span>{{ $totals['courtesies'] }} ingresso(s)</span></div>@endif
            @if ($totals['cancelled'] > 0)
                <div class="row"><span>Cancelados</span><span>{{ $totals['cancelled'] }} · {{ $money($totals['cancelled_amount']) }}</span></div>
                <div class="sub">devolução, se houve, por fora — não sai do total</div>
            @endif
        @endif

        @if ($report['site'])
            <hr>
            <h2>Site (eRede) — fora do caixa</h2>
            @foreach ($report['site'] as $origin => $row)
                <div class="row"><span>{{ FinanceLedger::ORIGINS[$origin] ?? $origin }} ({{ $row['count'] }})</span><span>{{ $money($row['amount']) }}</span></div>
            @endforeach
        @endif

        <div class="sign">quem entrega o caixa</div>
        <div class="sign">quem confere</div>
        <hr>
        <p class="foot center">Impresso em {{ now()->format('d/m/Y H:i') }} por {{ $by->name }}</p>
    </section>

    <script>
        window.addEventListener('load', () => setTimeout(() => window.print(), 300));
        window.addEventListener('afterprint', () => { if (window.opener) window.close(); });
    </script>
</body>
</html>

{{-- Resumo financeiro do evento (TicketFinanceController::pdf; dompdf, CSS
     simples, sem Tailwind). O que o financeiro arquiva: totais, site ×
     balcão, cortesias e pendentes, por forma, quem recebeu no balcão, por dia,
     por tipo e lote e cupons. Só números e nomes de quem vendeu: nada de CPF. --}}
@php
    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Resumo financeiro — {{ $event->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; margin: 0; }
        h1 { font-size: 16px; margin: 0 0 2px; color: #7f1d1d; }
        h2 { font-size: 12px; margin: 14px 0 6px; }
        .meta { color: #475569; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 8px; text-transform: uppercase; color: #64748b; border-bottom: 1px solid #94a3b8; padding: 4px; }
        td { padding: 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .num { text-align: right; font-family: DejaVu Sans Mono, monospace; }
        .total td { font-weight: bold; border-top: 1px solid #94a3b8; }
        .kpi td { border: 1px solid #e2e8f0; width: 25%; padding: 6px; }
        .kpi .v { font-size: 14px; font-weight: bold; font-family: DejaVu Sans Mono, monospace; }
        .kpi .l { font-size: 8px; text-transform: uppercase; color: #64748b; }
        .note { color: #64748b; font-size: 9px; }
    </style>
</head>
<body>
    <h1>Resumo financeiro — {{ $event->title }}</h1>
    <div class="meta">{{ $event->datesLabel() }}@if ($event->venue) · {{ $event->venue }}@endif · gerado pelo Lara em {{ now()->format('d/m/Y H:i') }} por {{ $by->name }}</div>

    <table class="kpi">
        <tr>
            <td><div class="l">Recebido</div><div class="v">{{ $money($totals['received']) }}</div><div class="note">pago {{ $money($totals['paid']) }} − estornado {{ $money($totals['refunded']) }}</div></td>
            <td><div class="l">Ingressos vendidos</div><div class="v">{{ $totals['sold'] - $totals['courtesies'] }}</div><div class="note">{{ $totals['used'] }} entraram (com cortesias) · {{ $totals['cancelled'] }} cancelado(s)</div></td>
            <td><div class="l">Valor de face</div><div class="v">{{ $money($totals['face']) }}</div><div class="note">cupons − {{ $money($totals['discount']) }} · cobrado {{ $money($totals['net']) }}</div></td>
            <td><div class="l">Cortesias</div><div class="v">{{ $extras['courtesies'] }}</div><div class="note">face {{ $money($extras['courtesy_face']) }} (não entrou)</div></td>
        </tr>
    </table>
    @if ($extras['pending_orders'] > 0)
        <p class="note">Pendentes agora: {{ $extras['pending_orders'] }} pedido(s), {{ $extras['pending_tickets'] }} ingresso(s), {{ $money($extras['pending_total']) }} aguardando pagamento — fora dos totais.</p>
    @endif

    <h2>Site × balcão</h2>
    <table>
        <thead><tr><th>Canal</th><th class="num">Pedidos</th><th class="num">Ingressos</th><th class="num">Cobrado</th><th class="num">Pago</th><th class="num">Estornado</th><th class="num">Recebido</th></tr></thead>
        <tbody>
            @foreach ($channels as $row)
                <tr><td>{{ $row['label'] }}</td><td class="num">{{ $row['orders'] }}</td><td class="num">{{ $row['tickets'] }}</td><td class="num">{{ $money($row['net']) }}</td><td class="num">{{ $money($row['paid']) }}</td><td class="num">{{ $money($row['refunded']) }}</td><td class="num">{{ $money($row['received']) }}</td></tr>
            @endforeach
            <tr class="total"><td>Total</td><td class="num">{{ collect($channels)->sum('orders') }}</td><td class="num">{{ collect($channels)->sum('tickets') }}</td><td class="num">{{ $money(collect($channels)->sum('net')) }}</td><td class="num">{{ $money($totals['paid']) }}</td><td class="num">{{ $money($totals['refunded']) }}</td><td class="num">{{ $money($totals['received']) }}</td></tr>
        </tbody>
    </table>

    <h2>Por forma de pagamento</h2>
    <table>
        <thead><tr><th>Forma</th><th class="num">Pedidos</th><th class="num">Pago</th><th class="num">Estornado</th><th class="num">Recebido</th></tr></thead>
        <tbody>
            @forelse ($byMethod as $row)
                <tr><td>{{ $row['method'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['paid']) }}</td><td class="num">{{ $money($row['refunded']) }}</td><td class="num">{{ $money($row['paid'] - $row['refunded']) }}</td></tr>
            @empty
                <tr><td colspan="5">Nenhum pagamento.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Quem recebeu no balcão</h2>
    <table>
        <thead><tr><th>Pessoa</th><th>Formas</th><th class="num">Vendas</th><th class="num">Ingressos</th><th class="num">Recebido</th></tr></thead>
        <tbody>
            @forelse ($bySeller as $row)
                <tr><td>{{ $row['name'] }}</td><td>{{ collect($row['methods'])->map(fn ($v, $m) => $m . ' ' . $money($v))->implode(' · ') }}</td><td class="num">{{ $row['sales'] }}</td><td class="num">{{ $row['tickets'] }}</td><td class="num">{{ $money($row['paid']) }}</td></tr>
            @empty
                <tr><td colspan="5">Nenhuma venda no balcão.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Por tipo e lote</h2>
    <table>
        <thead><tr><th>Tipo</th><th>Lote</th><th>Público</th><th class="num">Ingressos</th><th class="num">Cortesias</th><th class="num">Descontos</th><th class="num">Cobrado</th></tr></thead>
        <tbody>
            @forelse ($byLot as $row)
                <tr><td>{{ $row['type'] }}</td><td>{{ $row['lot'] }}</td><td>{{ $row['price_kind'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $row['courtesies'] }}</td><td class="num">{{ $money($row['discount']) }}</td><td class="num">{{ $money($row['net']) }}</td></tr>
            @empty
                <tr><td colspan="7">Nenhum ingresso vendido.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Recebido por dia</h2>
    <table>
        <thead><tr><th>Dia</th><th class="num">Pagamentos</th><th class="num">Pago</th><th class="num">Estornado</th></tr></thead>
        <tbody>
            @forelse ($byDay as $row)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['paid']) }}</td><td class="num">{{ $money($row['refunded']) }}</td></tr>
            @empty
                <tr><td colspan="4">Nenhum pagamento.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($byCoupon->isNotEmpty())
        <h2>Cupons</h2>
        <table>
            <thead><tr><th>Cupom</th><th class="num">Ingressos</th><th class="num">Desconto</th></tr></thead>
            <tbody>
                @foreach ($byCoupon as $row)
                    <tr><td>{{ $row['code'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['discount']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="note">Ingressos contados um a um: vendidos = válidos + usados; o cancelado entra só com o estorno. Recebido = pagamentos (eRede e baixa manual) menos estornos. A baixa manual não tem estorno pelo Lara: devolução por fora não aparece aqui.</p>
</body>
</html>

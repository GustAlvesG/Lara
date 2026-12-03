{{-- Financeiro de um evento: totais, site × balcão, cortesias e pendentes, por tipo e lote, por forma de pagamento, por cupom, quem recebeu no balcão e por dia. O mesmo em PDF (Resumo). --}}
@php
    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $th = 'px-4 py-3 text-left text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3';
    $label = 'text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3';
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title :title="'Financeiro — ' . $event->title" :back="route('tickets.finance.index')">
            {{ $event->datesLabel() }}
            <x-slot:actions>
                <x-primary-button-a href="{{ route('tickets.finance.pdf', $event) }}" title="Totais, site × balcão, formas, quem recebeu, por dia, por tipo e lote, cupons e cortesias"><x-icon name="download" /> Resumo (PDF)</x-primary-button-a>
                <x-secondary-button-a href="{{ route('tickets.finance.csv', $event) }}"><x-icon name="download" /> CSV dos ingressos</x-secondary-button-a>
            </x-slot:actions>
        </x-page-title>

        <section class="grid grid-cols-2 gap-4 rounded-card bg-surface p-5 shadow-card sm:grid-cols-4">
            <div><p class="{{ $label }}">Vendidos</p><p class="mt-1 font-mono text-2xl text-ink">{{ $totals['sold'] }}</p><p class="text-xs text-ink-3">{{ $totals['used'] }} entraram · {{ $totals['courtesies'] }} cortesia(s)</p></div>
            <div><p class="{{ $label }}">Valor de face</p><p class="mt-1 font-mono text-2xl text-ink">{{ $money($totals['face']) }}</p><p class="text-xs text-ink-3">sem as cortesias</p></div>
            <div><p class="{{ $label }}">Descontos</p><p class="mt-1 font-mono text-2xl text-ink">{{ $money($totals['discount']) }}</p><p class="text-xs text-ink-3">cupons</p></div>
            <div><p class="{{ $label }}">Recebido</p><p class="mt-1 font-mono text-2xl font-bold text-ink">{{ $money($totals['received']) }}</p><p class="text-xs text-ink-3">pago {{ $money($totals['paid']) }} − estornado {{ $money($totals['refunded']) }} · {{ $totals['cancelled'] }} cancelado(s)</p></div>
        </section>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section class="flex flex-col gap-3">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Site × balcão</h2>
                <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Canal</th><th class="{{ $th }}">Pedidos</th><th class="{{ $th }}">Ingressos</th><th class="{{ $th }}">Cobrado</th><th class="{{ $th }}">Recebido</th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($channels as $row)
                                <tr><td class="px-4 py-3 font-semibold text-ink">{{ $row['label'] }}</td><td class="px-4 py-3 font-mono">{{ $row['orders'] }}</td><td class="px-4 py-3 font-mono">{{ $row['tickets'] }}</td><td class="px-4 py-3 font-mono">{{ $money($row['net']) }}</td><td class="px-4 py-3 font-mono">{{ $money($row['received']) }}@if ($row['refunded'] > 0) <span class="text-xs text-ink-3">(estornado {{ $money($row['refunded']) }})</span>@endif</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="grid grid-cols-2 gap-4 self-start rounded-card bg-surface p-5 shadow-card">
                <div><p class="{{ $label }}">Cortesias</p><p class="mt-1 font-mono text-xl text-ink">{{ $extras['courtesies'] }}</p><p class="text-xs text-ink-3">valor de face {{ $money($extras['courtesy_face']) }} (não entrou)</p></div>
                <div><p class="{{ $label }}">Pendentes agora</p><p class="mt-1 font-mono text-xl text-ink">{{ $extras['pending_orders'] }}</p><p class="text-xs text-ink-3">{{ $extras['pending_tickets'] }} ingresso(s) · {{ $money($extras['pending_total']) }} aguardando pagamento</p></div>
            </section>
        </div>

        <section class="flex flex-col gap-3">
            <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Por tipo e lote</h2>
            @if ($byLot->isEmpty())
                <x-empty-state icon="ticket">Nenhum ingresso vendido.</x-empty-state>
            @else
                <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Tipo</th><th class="{{ $th }}">Lote</th><th class="{{ $th }}">Público</th><th class="{{ $th }}">Ingressos</th><th class="{{ $th }}">Cortesias</th><th class="{{ $th }}">Descontos</th><th class="{{ $th }}">Cobrado</th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($byLot as $row)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-ink">{{ $row['type'] }}</td>
                                    <td class="px-4 py-3 text-ink-2">{{ $row['lot'] }}</td>
                                    <td class="px-4 py-3 text-ink-2">{{ $row['price_kind'] }}</td>
                                    <td class="px-4 py-3 font-mono">{{ $row['count'] }}</td>
                                    <td class="px-4 py-3 font-mono">{{ $row['courtesies'] }}</td>
                                    <td class="px-4 py-3 font-mono">{{ $money($row['discount']) }}</td>
                                    <td class="px-4 py-3 font-mono">{{ $money($row['net']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section class="flex flex-col gap-3">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Por forma de pagamento</h2>
                @if ($byMethod->isEmpty())
                    <x-empty-state icon="money">Nenhum pagamento.</x-empty-state>
                @else
                    <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Forma</th><th class="{{ $th }}">Pedidos</th><th class="{{ $th }}">Pago</th><th class="{{ $th }}">Estornado</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($byMethod as $row)
                                    <tr><td class="px-4 py-3 text-ink">{{ $row['method'] }}</td><td class="px-4 py-3 font-mono">{{ $row['count'] }}</td><td class="px-4 py-3 font-mono">{{ $money($row['paid']) }}</td><td class="px-4 py-3 font-mono">{{ $money($row['refunded']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="flex flex-col gap-3">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Cupons</h2>
                @if ($byCoupon->isEmpty())
                    <x-empty-state icon="tag">Nenhum cupom usado.</x-empty-state>
                @else
                    <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Cupom</th><th class="{{ $th }}">Ingressos</th><th class="{{ $th }}">Desconto</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($byCoupon as $row)
                                    <tr><td class="px-4 py-3 font-mono font-bold text-ink">{{ $row['code'] }}</td><td class="px-4 py-3 font-mono">{{ $row['count'] }}</td><td class="px-4 py-3 font-mono">{{ $money($row['discount']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section class="flex flex-col gap-3">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Quem recebeu no balcão</h2>
                @if ($bySeller->isEmpty())
                    <x-empty-state icon="money">Nenhuma venda no balcão.</x-empty-state>
                @else
                    <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Pessoa</th><th class="{{ $th }}">Vendas</th><th class="{{ $th }}">Ingressos</th><th class="{{ $th }}">Recebido</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($bySeller as $row)
                                    <tr><td class="px-4 py-3 text-ink">{{ $row['name'] }}<p class="text-xs text-ink-3">{{ collect($row['methods'])->map(fn ($v, $m) => $m . ' ' . $money($v))->implode(' · ') }}</p></td><td class="px-4 py-3 font-mono">{{ $row['sales'] }}</td><td class="px-4 py-3 font-mono">{{ $row['tickets'] }}</td><td class="px-4 py-3 font-mono">{{ $money($row['paid']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="flex flex-col gap-3">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Recebido por dia</h2>
                @if ($byDay->isEmpty())
                    <x-empty-state icon="calendar">Nenhum pagamento.</x-empty-state>
                @else
                    <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Dia</th><th class="{{ $th }}">Pagamentos</th><th class="{{ $th }}">Pago</th><th class="{{ $th }}">Estornado</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($byDay as $row)
                                    <tr><td class="px-4 py-3 font-mono">{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') }}</td><td class="px-4 py-3 font-mono">{{ $row['count'] }}</td><td class="px-4 py-3 font-mono">{{ $money($row['paid']) }}</td><td class="px-4 py-3 font-mono">{{ $money($row['refunded']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </x-page>
</x-app-layout>

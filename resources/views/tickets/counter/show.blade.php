{{-- Ingressos › Vender (TicketCounterController): a venda no balcão numa tela
     só. 1) o que vende (quantidade por tipo; mesa no mapa), 2) quem compra (o
     CPF decide se é sócio), 3) o total ao vivo (POST .../calcular, a régua do
     pedido, sem gravar), 4) a forma de pagamento (dinheiro com troco). Vendido,
     o ingresso sai na térmica por um iframe escondido e a tela volta zerada.
     O comportamento está em public/js/tickets/counter.js. --}}
@php
    use App\Models\Ticket\TicketOrder;

    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $field = 'mt-1 h-11 w-full rounded-xl border border-line-strong bg-surface px-3 text-ink';
    $types = $summary->map(fn (array $row) => [
        'id' => $row['type']->id,
        'name' => $row['type']->fullName(),
        'seated' => $row['type']->isSeated(),
        'map_url' => $row['type']->isSeated()
            ? route('tickets.counter.map', [$event, $row['type']->ticket_map_id, 'dia' => $row['type']->ticket_event_day_id])
            : null,
        'lot' => $row['lot']?->name,
        'price_member' => $row['lot'] ? (float) $row['lot']->price_member : null,
        'price_non_member' => $row['lot'] && $row['lot']->price_non_member !== null ? (float) $row['lot']->price_non_member : null,
        'remaining' => $row['remaining'],
        'seats_free' => $row['seats_free'] ?? null,
        'session_closed' => (bool) ($row['session_closed'] ?? false),
    ])->values()->all();
    $config = [
        'types' => $types,
        'methods' => $methods,
        'urls' => [
            'buyer' => route('tickets.counter.buyer', $event),
            'quote' => route('tickets.counter.quote', $event),
        ],
        'member' => TicketOrder::BUYER_MEMBER,
        'guest' => TicketOrder::BUYER_GUEST,
        'old' => $old,
        'captives' => $captives,
    ];
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title :title="'Vender — ' . $event->title" :back="route('tickets.counter.pick')">
            {{ $event->datesLabel() }}@if ($event->venue) · {{ $event->venue }}@endif. O preço é o do lote à venda agora; o total aparece antes de confirmar.
            <x-slot:actions>
                @can('ver-caixa-financeiro')
                    <x-secondary-button-a href="{{ route('finance.cash.thermal') }}" target="_blank" rel="noopener" title="As suas vendas de hoje, por forma de pagamento e por tipo de ingresso, na térmica"><x-icon name="printer" /> Fechamento do dia</x-secondary-button-a>
                    <x-secondary-button-a href="{{ route('finance.cash.index') }}"><x-icon name="money" /> Meu caixa</x-secondary-button-a>
                @endcan
            </x-slot:actions>
        </x-page-title>

        @if ($errors->any())
            <div class="rounded-2xl bg-danger-soft px-5 py-4 text-sm text-danger" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif
        @include('partials.alerts')

        @if (empty($types))
            <x-empty-state icon="ticket">O evento não tem tipo de ingresso ativo.</x-empty-state>
        @else
            <form method="POST" action="{{ route('tickets.counter.store', $event) }}" id="counter-form" class="grid grid-cols-1 gap-6 lg:grid-cols-3" autocomplete="off">
                @csrf
                <input type="hidden" name="buyer_kind" value="" data-buyer-kind>
                <input type="hidden" name="force" value="" data-force>
                {{-- Só campos escondidos (counter.js). Fica fora da grade: como célula vazia, empurrava as seções para a coluna da direita. --}}
                <div class="hidden" data-items-fields></div>

                <div class="flex flex-col gap-6 lg:col-span-2">
                    {{-- 1. Quem compra --}}
                    <section class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card">
                        <h2 class="text-sm font-black uppercase tracking-widest text-ink-3">1 · Quem compra</h2>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:items-end">
                            <div class="sm:col-span-2">
                                <x-input-label for="buyer_cpf" value="CPF de quem compra" />
                                <input id="buyer_cpf" name="buyer_cpf" inputmode="numeric" class="{{ $field }} font-mono text-lg" placeholder="Digite o CPF e tecle Enter" data-buyer-cpf autofocus>
                            </div>
                            <x-secondary-button type="button" class="h-11" data-buyer-search><x-icon name="search" /> Buscar</x-secondary-button>
                        </div>
                        <p class="text-sm" data-buyer-status aria-live="polite"></p>
                        {{-- Mesas cativas de quem compra (pela matrícula ou pelo nome): pôr na venda com um clique. --}}
                        <div class="hidden flex-col gap-2 rounded-xl border border-line bg-subtle px-4 py-3 text-sm text-ink" data-captive-box aria-live="polite"></div>

                        <div class="hidden" data-title-choice>
                            <x-input-label for="member_title" value="Este CPF está em mais de um título: escolha a matrícula" />
                            <select id="member_title" name="member_title" class="{{ $field }}" data-member-title></select>
                        </div>

                        <div class="hidden grid-cols-1 gap-3 sm:grid-cols-3" data-guest-fields>
                            <div class="sm:col-span-3"><x-input-label for="buyer_name" value="Nome" /><input id="buyer_name" name="buyer_name" class="{{ $field }}" data-buyer-name></div>
                            <div><x-input-label for="buyer_phone" value="Telefone" /><input id="buyer_phone" name="buyer_phone" inputmode="tel" class="{{ $field }}"></div>
                            <div class="sm:col-span-2"><x-input-label for="buyer_email" value="E-mail (opcional — o ingresso sai na térmica)" /><input type="email" id="buyer_email" name="buyer_email" class="{{ $field }}"></div>
                        </div>
                    </section>

                    {{-- 2. O que vende --}}
                    <section class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card">
                        <h2 class="text-sm font-black uppercase tracking-widest text-ink-3">2 · Ingressos</h2>
                        <p class="hidden text-sm text-ink-2" data-member-hint>Sócio: escolha, para cada pessoa do título, o ingresso dela. Mesa e outros lugares se escolhem no mapa (o responsável é quem compra).</p>

                        <div class="flex flex-col gap-2 hidden" data-people></div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2" data-type-cards>
                            @foreach ($types as $type)
                                <div class="flex flex-col gap-2 rounded-xl border border-line p-4" data-type-card="{{ $type['id'] }}">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <p class="font-semibold text-ink">{{ $type['name'] }}</p>
                                            <p class="text-xs text-ink-3">
                                                @if ($type['lot'])
                                                    {{ $type['lot'] }} · sócio {{ $money($type['price_member']) }} · não sócio {{ $type['price_non_member'] === null ? 'só sócios' : $money($type['price_non_member']) }}
                                                    @if ($type['seated']) · {{ $type['seats_free'] }} lugar(es) livre(s) @elseif ($type['remaining'] !== null) · {{ $type['remaining'] }} restante(s) @endif
                                                @else
                                                    nenhum lote à venda agora (o Lara avisa e usa o último lote)
                                                @endif
                                                @if ($type['session_closed']) · sessão encerrada @endif
                                            </p>
                                        </div>
                                    </div>
                                    @if ($type['seated'])
                                        <div class="flex flex-wrap items-center gap-2" data-seat-chips></div>
                                        <x-secondary-button type="button" data-pick-seat="{{ $type['id'] }}"><x-icon name="grid" /> Escolher no mapa</x-secondary-button>
                                    @else
                                        <div class="flex items-center gap-3" data-qty-box>
                                            <x-secondary-button type="button" class="h-11 w-11 justify-center text-lg" data-qty="-1" aria-label="Menos um">−</x-secondary-button>
                                            <span class="min-w-[2ch] text-center font-mono text-2xl font-bold text-ink" data-qty-value>0</span>
                                            <x-secondary-button type="button" class="h-11 w-11 justify-center text-lg" data-qty="1" aria-label="Mais um">+</x-secondary-button>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="hidden flex-col gap-3 rounded-xl border border-line p-4" id="seat-picker">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-ink">Escolha o lugar <span class="font-normal text-ink-3" data-picker-title></span></p>
                                <x-secondary-button type="button" size="sm" data-picker-close>Fechar</x-secondary-button>
                            </div>
                            @include('tickets.maps.partials.viewer', ['id' => 'seat-picker-map'])
                        </div>
                    </section>

                    {{-- 3. Titulares (não sócio): nome e CPF de quem entra --}}
                    <section class="hidden flex-col gap-3 rounded-card bg-surface p-5 shadow-card" data-holders-section>
                        <h2 class="text-sm font-black uppercase tracking-widest text-ink-3">3 · Quem entra</h2>
                        <p class="text-xs text-ink-3">O ingresso é nominal: nome e CPF de cada pessoa. O primeiro já vem com quem compra.</p>
                        <div class="flex flex-col gap-3" data-holders></div>
                    </section>
                </div>

                {{-- Resumo e pagamento --}}
                <aside class="flex flex-col gap-4 self-start rounded-card bg-surface p-5 shadow-card lg:sticky lg:top-4">
                    <h2 class="text-sm font-black uppercase tracking-widest text-ink-3">Resumo</h2>
                    <ul class="flex flex-col gap-1 text-sm text-ink-2" data-quote-lines><li class="text-ink-3">Busque o CPF e escolha os ingressos.</li></ul>
                    <div>
                        <x-input-label for="coupon_code" value="Cupom (opcional)" />
                        <input id="coupon_code" name="coupon_code" class="{{ $field }} font-mono uppercase" list="coupon-list" data-coupon>
                        <datalist id="coupon-list">
                            @foreach ($event->coupons as $coupon)
                                <option value="{{ $coupon->code }}">{{ $coupon->valueLabel() }}</option>
                            @endforeach
                        </datalist>
                    </div>
                    <div class="flex items-baseline justify-between border-t border-line pt-3">
                        <span class="text-sm font-semibold text-ink-2">Total</span>
                        <span class="font-mono text-3xl font-bold text-ink" data-total>R$ 0,00</span>
                    </div>
                    <div class="hidden rounded-xl bg-warn-soft px-3 py-2 text-sm text-warn" data-warnings role="status"></div>
                    <div class="hidden rounded-xl bg-danger-soft px-3 py-2 text-sm text-danger" data-quote-error role="alert"></div>

                    <fieldset class="flex flex-col gap-2">
                        <legend class="text-sm font-medium text-ink-2">Forma de pagamento</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($methods as $value => $label)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line-strong px-3 py-3 text-sm text-ink has-[:checked]:border-grena has-[:checked]:bg-grena-tint">
                                    <input type="radio" name="payment_method" value="{{ $value }}" data-method> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="hidden grid-cols-2 gap-3" data-cash>
                        <div><x-input-label for="received" value="Valor recebido" /><input id="received" name="received" type="number" step="0.01" min="0" inputmode="decimal" class="{{ $field }} font-mono" data-received></div>
                        <div><p class="text-sm font-medium text-ink-2">Troco</p><p class="mt-2 font-mono text-2xl font-bold text-ink" data-change>—</p></div>
                    </div>
                    <div>
                        <x-input-label for="manual_notes" value="Observação (opcional)" />
                        <input id="manual_notes" name="manual_notes" maxlength="400" class="{{ $field }}">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="print" value="1" data-print checked> Imprimir na térmica ao vender</label>
                    <x-primary-button class="h-14 justify-center text-lg" data-submit disabled>Vender</x-primary-button>
                    <x-secondary-button type="button" data-reset>Limpar e começar de novo</x-secondary-button>
                </aside>
            </form>

            {{-- Minhas vendas de hoje neste evento --}}
            <section class="flex flex-col gap-3">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Minhas vendas de hoje</h2>
                @if ($recent->isEmpty())
                    <x-empty-state icon="ticket">Nenhuma venda sua hoje neste evento.</x-empty-state>
                @else
                    <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line bg-subtle text-left text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3">
                                <th class="px-4 py-3">Venda</th><th class="px-4 py-3">Hora</th><th class="px-4 py-3">Comprador</th><th class="px-4 py-3">Ingressos</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Forma</th><th class="px-4 py-3"></th>
                            </tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($recent as $order)
                                    <tr>
                                        <td class="px-4 py-3 font-mono">{{ $order->id }}</td>
                                        <td class="px-4 py-3 font-mono">{{ $order->created_at->format('H:i') }}</td>
                                        <td class="px-4 py-3 text-ink">{{ $order->buyer_name }}</td>
                                        <td class="px-4 py-3 text-ink-2">{{ $order->tickets->groupBy(fn ($t) => $t->type?->name)->map(fn ($g, $name) => $g->count() . '× ' . $name)->implode(', ') }}</td>
                                        <td class="px-4 py-3 font-mono">{{ $money($order->total) }}</td>
                                        <td class="px-4 py-3 text-ink-2">{{ \App\Services\Finance\PaymentMethods::label($order->payment?->payment_method) }}</td>
                                        <td class="px-4 py-3">
                                            <div class="flex flex-wrap justify-end gap-2">
                                                @if ($order->status === TicketOrder::STATUS_PAID)
                                                    <form method="POST" action="{{ route('tickets.counter.print', $order) }}" target="counter-print-frame">@csrf<x-secondary-button size="sm"><x-icon name="printer" /> Imprimir de novo</x-secondary-button></form>
                                                    <x-secondary-button-a size="sm" href="{{ route('tickets.counter.pdf', $order) }}"><x-icon name="download" /> PDF</x-secondary-button-a>
                                                    @if ($order->buyer_email)
                                                        <form method="POST" action="{{ route('tickets.counter.resend', $order) }}">@csrf<x-secondary-button size="sm">Reenviar e-mail</x-secondary-button></form>
                                                    @endif
                                                @else
                                                    <span class="text-xs text-ink-3">{{ TicketOrder::STATUS_LABELS[$order->status] ?? $order->status }}</span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- A impressão sai por aqui, sem abrir aba (bloqueador de pop-up). --}}
            <iframe name="counter-print-frame" title="Impressão" class="pointer-events-none fixed -left-[9999px] top-0 h-[600px] w-[320px] border-0" aria-hidden="true" tabindex="-1"></iframe>
            @if ($printOrder)
                <form method="POST" action="{{ route('tickets.counter.print', $printOrder) }}" target="counter-print-frame" id="counter-auto-print">@csrf</form>
                <script>document.getElementById('counter-auto-print').submit();</script>
            @endif

            <script type="application/json" id="counter-config">{!! json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
            <script src="{{ asset('js/tickets/seat-map.js') }}?v={{ filemtime(public_path('js/tickets/seat-map.js')) }}"></script>
            <script src="{{ asset('js/tickets/counter.js') }}?v={{ filemtime(public_path('js/tickets/counter.js')) }}"></script>
        @endif
    </x-page>
</x-app-layout>

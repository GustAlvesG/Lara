{{-- Dashboard do evento (Ingressos › evento › Dashboard, 23/11/2026).
     Pagos e cortesias sempre separados: cada um com a cor dele no gráfico
     (validada para daltonismo e contraste nos dois temas), o nome sempre ao
     lado da cor e a tabela por baixo de cada gráfico. Sem CDN: barras em HTML.
     Recebe $event e $data (TicketEventDashboard::build). --}}
@php
    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $int = fn ($v) => number_format((int) $v, 0, ',', '.');
    $pct = fn ($part, $total) => $total > 0 ? round($part / $total * 100) : 0;
    $th = 'px-4 py-3 text-left text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3';
    $thr = 'px-4 py-3 text-right text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3';
    $td = 'px-4 py-2.5 text-right font-mono tabular-nums text-ink';
    $paid = $data['paid'];
    $courtesy = $data['courtesy'];
    $entries = $data['entries'];
    $series = $data['series'];
    $maxDay = max(1, collect($series)->max(fn ($d) => $d['paid'] + $d['courtesy']) ?? 1);
    $labelEvery = max(1, (int) ceil(count($series) / 14));
@endphp
<x-app-layout :bootstrap-grid="false">
    <style>
        /* Cores das duas séries (validate_palette: claro e escuro). */
        .tk-dash { --paid: #b8325a; --courtesy: #a87300; }
        .dark .tk-dash { --paid: #d65a80; --courtesy: #c08a1f; }
        .tk-dot-paid { background: var(--paid); }
        .tk-dot-courtesy { background: var(--courtesy); }
        .tk-bar { position: relative; }
        .tk-bar .tk-tip { display: none; }
        .tk-bar:hover .tk-tip, .tk-bar:focus .tk-tip { display: block; }
    </style>
    <x-page class="tk-dash">
        <x-page-title :title="'Dashboard · ' . $event->title" :back="route('tickets.show', $event)">
            {{ $event->datesLabel() }}@if ($event->venue) · {{ $event->venue }}@endif · atualizado às {{ $data['generated_at']->format('H:i') }}
        </x-page-title>

        {{-- Pagos × cortesias: dois blocos, nunca somados num "vendidos". --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <section class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card" aria-labelledby="tk-paid-title">
                <div class="flex items-center gap-2">
                    <span class="tk-dot-paid inline-block h-3 w-3 rounded-full" aria-hidden="true"></span>
                    <h2 id="tk-paid-title" class="font-display text-lg font-semibold tracking-tight text-ink">Ingressos pagos</h2>
                </div>
                <div class="grid grid-cols-2 gap-5 sm:grid-cols-4">
                    <x-dashboard.metric label="Pagos" :value="$int($paid['count'])" />
                    <x-dashboard.metric label="Valor líquido" :value="$money($paid['net'])" />
                    <x-dashboard.metric label="Recebido" :value="$money($paid['received'])" />
                    <x-dashboard.metric label="Ticket médio" :value="$money($paid['average'])" />
                </div>
                <dl class="grid grid-cols-2 gap-x-5 gap-y-1 border-t border-line pt-3 text-sm sm:grid-cols-4">
                    <div><dt class="text-ink-3">Sócio</dt><dd class="font-mono text-ink">{{ $int($paid['member']) }}</dd></div>
                    <div><dt class="text-ink-3">Não sócio</dt><dd class="font-mono text-ink">{{ $int($paid['non_member']) }}</dd></div>
                    <div><dt class="text-ink-3">Pelo site</dt><dd class="font-mono text-ink">{{ $int($paid['site']) }}</dd></div>
                    <div><dt class="text-ink-3">Na secretaria</dt><dd class="font-mono text-ink">{{ $int($paid['counter']) }}</dd></div>
                </dl>
                @if ($paid['discount'] > 0)
                    <p class="text-xs text-ink-3">Valor de face {{ $money($paid['face']) }} − cupons {{ $money($paid['discount']) }}.</p>
                @endif
            </section>

            <section class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card" aria-labelledby="tk-courtesy-title">
                <div class="flex items-center gap-2">
                    <span class="tk-dot-courtesy inline-block h-3 w-3 rounded-full" aria-hidden="true"></span>
                    <h2 id="tk-courtesy-title" class="font-display text-lg font-semibold tracking-tight text-ink">Cortesias</h2>
                </div>
                <div class="grid grid-cols-2 gap-5 sm:grid-cols-3">
                    <x-dashboard.metric label="Cortesias" :value="$int($courtesy['count'])" />
                    <x-dashboard.metric label="Valor de face" :value="$money($courtesy['face'])" />
                    <x-dashboard.metric label="Do total emitido" :value="$courtesy['share'] . '%'" />
                </div>
                <dl class="grid grid-cols-2 gap-x-5 gap-y-1 border-t border-line pt-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-3">Pedidos de cortesia</dt><dd class="font-mono text-ink">{{ $int($courtesy['orders']) }}</dd></div>
                    <div><dt class="text-ink-3">Sem CPF</dt><dd class="font-mono text-ink">{{ $int($courtesy['without_cpf']) }}</dd></div>
                </dl>
                <p class="text-xs text-ink-3">Valor de face = o preço do lote em que cada cortesia entrou (o que deixou de ser cobrado). Não entra no recebido.</p>
            </section>
        </div>

        {{-- Entradas: barra de progresso por grupo, com número ao lado. --}}
        <section class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Entradas (check-in)</h2>
                <p class="text-sm text-ink-3">
                    Cancelados: <span class="font-mono text-ink">{{ $int($data['cancelled']['count']) }}</span> · estornado <span class="font-mono text-ink">{{ $money($data['cancelled']['refunded']) }}</span>
                    @if ($data['capacity'])
                        · ocupação <span class="font-mono text-ink">{{ $data['capacity']['occupancy'] }}%</span> de {{ $int($data['capacity']['capacity']) }}{{ $data['capacity']['per_day'] ? ' por dia/sessão' : '' }}
                    @endif
                </p>
            </div>
            @foreach (['paid' => 'Pagos', 'courtesy' => 'Cortesias'] as $key => $label)
                @php $e = $entries[$key]; $p = $pct($e['used'], $e['total']); @endphp
                <div class="grid grid-cols-[7rem_1fr_auto] items-center gap-3">
                    <span class="flex items-center gap-2 text-sm font-semibold text-ink-2"><span class="tk-dot-{{ $key }} inline-block h-2.5 w-2.5 rounded-full" aria-hidden="true"></span>{{ $label }}</span>
                    <div class="h-3 overflow-hidden rounded-full bg-subtle" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $p }}" aria-label="{{ $label }}: entraram {{ $e['used'] }} de {{ $e['total'] }}">
                        <div class="h-full rounded-full" style="width: {{ $p }}%; background: var(--{{ $key }})"></div>
                    </div>
                    <span class="whitespace-nowrap font-mono text-sm text-ink">{{ $int($e['used']) }} de {{ $int($e['total']) }} <span class="text-ink-3">({{ $p }}%)</span></span>
                </div>
            @endforeach
            <p class="text-xs text-ink-3">Entrou = teve check-in pelo Lara ou pelo Monitor de Acesso. Ingresso válido sem entrada depois do evento costuma ser gente que entrou sem registro.</p>
            {{-- Locais de entrada múltipla (24/12/2026): o Parque Aquático conta pessoas e entradas. --}}
            @foreach ($data['area_entries'] ?? [] as $areaRow)
                @foreach ($areaRow['areas'] as $areaCount)
                    <p class="text-sm text-ink-2">{{ $areaCount['name'] }}{{ count($data['area_entries']) > 1 || $event->hasDays() ? ' · ' . $areaRow['label'] : '' }}: <span class="font-mono text-ink">{{ $int($areaCount['tickets']) }}</span> pessoa(s), <span class="font-mono text-ink">{{ $int($areaCount['entries']) }}</span> entrada(s) (entra e sai)</p>
                @endforeach
            @endforeach
        </section>

        {{-- Por dia e sessão. --}}
        <section class="flex flex-col gap-3 rounded-card bg-surface p-5 shadow-card">
            <h2 class="font-display text-lg font-semibold tracking-tight text-ink">{{ $event->hasDays() ? 'Por dia e sessão' : 'Evento' }}</h2>
            <div class="overflow-x-auto rounded-xl border border-line">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-line bg-subtle">
                            <th class="{{ $th }}">{{ $event->hasDays() ? 'Dia / sessão' : 'Horário' }}</th>
                            <th class="{{ $thr }}">Pagos</th>
                            <th class="{{ $thr }}">Cortesias</th>
                            <th class="{{ $thr }}">Entraram (pagos)</th>
                            <th class="{{ $thr }}">Entraram (cortesias)</th>
                            <th class="{{ $thr }}">Líquido</th>
                            <th class="{{ $thr }}">Vagas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($data['sessions'] as $group)
                            @if ($event->hasDays())
                                <tr class="bg-subtle/60"><td colspan="7" class="px-4 py-2 text-xs font-bold uppercase tracking-wide text-ink-3">{{ $group['label'] }}</td></tr>
                            @endif
                            @foreach ($group['rows'] as $row)
                                <tr>
                                    <td class="px-4 py-2.5 text-ink">
                                        {{ $row['label'] }}
                                        @if ($row['hours'] && $row['hours'] !== $row['label'])<span class="font-mono text-xs text-ink-3">{{ $row['hours'] }}</span>@endif
                                        @if ($row['closed'])<x-pill kind="off">encerrada</x-pill>@endif
                                    </td>
                                    <td class="{{ $td }}">{{ $int($row['paid']) }}</td>
                                    <td class="{{ $td }}">{{ $int($row['courtesy']) }}</td>
                                    <td class="{{ $td }}">{{ $int($row['paid_used']) }}</td>
                                    <td class="{{ $td }}">{{ $int($row['courtesy_used']) }}</td>
                                    <td class="{{ $td }}">{{ $money($row['net']) }}</td>
                                    <td class="{{ $td }}">{{ $row['left'] === null ? '—' : $int($row['left']) }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($event->hasDays())
                <p class="text-xs text-ink-3">O passaporte conta em todos os dias e sessões. Vagas = lotação do evento menos o que já está ocupado (vazio = sem lotação).</p>
            @endif
        </section>

        {{-- Emitidos por dia: colunas empilhadas pagos + cortesias. --}}
        <section class="flex flex-col gap-3 rounded-card bg-surface p-5 shadow-card">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Ingressos por dia de venda</h2>
                <ul class="flex gap-4 text-sm text-ink-2" aria-label="Legenda">
                    <li class="flex items-center gap-2"><span class="tk-dot-paid inline-block h-2.5 w-2.5 rounded-sm" aria-hidden="true"></span>Pagos</li>
                    <li class="flex items-center gap-2"><span class="tk-dot-courtesy inline-block h-2.5 w-2.5 rounded-sm" aria-hidden="true"></span>Cortesias</li>
                </ul>
            </div>
            @if ($series === [])
                <p class="text-sm text-ink-3">Nenhum ingresso emitido ainda.</p>
            @else
                <div class="overflow-x-auto">
                    <div class="flex h-48 items-end gap-1 border-b border-line-strong pt-6" style="min-width: {{ count($series) * 22 }}px">
                        @foreach ($series as $d)
                            @php $total = $d['paid'] + $d['courtesy']; @endphp
                            <div class="tk-bar flex h-full min-w-[14px] flex-1 flex-col justify-end" tabindex="0"
                                 aria-label="{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m') }}: {{ $d['paid'] }} pagos, {{ $d['courtesy'] }} cortesias">
                                @if ($total > 0)
                                    @if ($d['courtesy'] > 0)
                                        <div class="{{ 'rounded-t' }}" style="height: {{ $d['courtesy'] / $maxDay * 100 }}%; background: var(--courtesy); {{ $d['paid'] > 0 ? 'margin-bottom: 2px;' : '' }}"></div>
                                    @endif
                                    @if ($d['paid'] > 0)
                                        <div class="{{ $d['courtesy'] > 0 ? '' : 'rounded-t' }}" style="height: {{ $d['paid'] / $maxDay * 100 }}%; background: var(--paid)"></div>
                                    @endif
                                @endif
                                <div class="tk-tip absolute bottom-full left-1/2 z-10 mb-1 -translate-x-1/2 whitespace-nowrap rounded-lg bg-ink px-3 py-2 text-xs text-surface shadow-pop">
                                    <p class="font-semibold">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m/Y') }}</p>
                                    <p>Pagos: {{ $d['paid'] }} · {{ $money($d['amount']) }}</p>
                                    <p>Cortesias: {{ $d['courtesy'] }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex gap-1 pt-1" style="min-width: {{ count($series) * 22 }}px">
                        @foreach ($series as $i => $d)
                            <span class="min-w-[14px] flex-1 text-center font-mono text-[10px] text-ink-3">{{ $i % $labelEvery === 0 || $i === count($series) - 1 ? \Illuminate\Support\Carbon::parse($d['date'])->format('d/m') : '' }}</span>
                        @endforeach
                    </div>
                </div>
                <details>
                    <summary class="cursor-pointer text-sm font-semibold text-ink-2">Ver em tabela</summary>
                    <div class="mt-2 max-h-72 overflow-auto rounded-xl border border-line">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Dia</th><th class="{{ $thr }}">Pagos</th><th class="{{ $thr }}">Valor</th><th class="{{ $thr }}">Cortesias</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($series as $d)
                                    @continue($d['paid'] + $d['courtesy'] === 0)
                                    <tr><td class="px-4 py-2 font-mono text-ink">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m/Y') }}</td><td class="{{ $td }}">{{ $d['paid'] }}</td><td class="{{ $td }}">{{ $money($d['amount']) }}</td><td class="{{ $td }}">{{ $d['courtesy'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
                <p class="text-xs text-ink-3">Pago entra no dia do pagamento; cortesia, no dia da emissão.</p>
            @endif
        </section>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            {{-- Por tipo e lote. --}}
            <section class="flex flex-col gap-3 rounded-card bg-surface p-5 shadow-card lg:col-span-2">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Por tipo e lote</h2>
                <div class="overflow-x-auto rounded-xl border border-line">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-line bg-subtle">
                                <th class="{{ $th }}">Tipo · lote</th>
                                <th class="{{ $thr }}">Sócio</th>
                                <th class="{{ $thr }}">Não sócio</th>
                                <th class="{{ $thr }}">Cortesias</th>
                                <th class="{{ $thr }}">Qtd. do lote</th>
                                <th class="{{ $thr }}">Líquido</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse ($data['types'] as $row)
                                <tr>
                                    <td class="px-4 py-2.5 text-ink">{{ $row['type'] }} <span class="text-ink-3">· {{ $row['lot'] }}</span></td>
                                    <td class="{{ $td }}">{{ $int($row['member']) }}</td>
                                    <td class="{{ $td }}">{{ $int($row['non_member']) }}</td>
                                    <td class="{{ $td }}">{{ $int($row['courtesy']) }}</td>
                                    <td class="{{ $td }}">{{ $row['quantity'] === null ? 'sem limite' : $int($row['quantity']) }}</td>
                                    <td class="{{ $td }}">{{ $money($row['net']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-3 text-ink-3">Nenhum tipo cadastrado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Recebido por forma (só pagos: cortesia não tem pagamento). --}}
            <section class="flex flex-col gap-3 rounded-card bg-surface p-5 shadow-card">
                <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Recebido por forma</h2>
                <div class="overflow-x-auto rounded-xl border border-line">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Forma</th><th class="{{ $thr }}">Pedidos</th><th class="{{ $thr }}">Recebido</th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @forelse ($data['methods'] as $row)
                                <tr><td class="px-4 py-2.5 text-ink">{{ $row['method'] }}</td><td class="{{ $td }}">{{ $int($row['count']) }}</td><td class="{{ $td }}">{{ $money($row['received']) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="px-4 py-3 text-ink-3">Nenhum pagamento.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </x-page>
</x-app-layout>

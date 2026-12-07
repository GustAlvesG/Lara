@php
    $sameDay = $from->isSameDay($to);
    $periodLabel = $from->format('d/m/Y H:i') . ' a ' . ($sameDay ? $to->format('H:i') : $to->format('d/m/Y H:i'));
    $readings = $result['readings'];
    $noPlate = collect($readings)->reject(fn ($r) => \App\Services\Parking\PlateReadings::isPlate($r['plate']))->count();
    $gateNames = ['A' => 'Portaria A', 'B' => 'Portaria B'];
    // Mesmas cores de selo da busca de placa (dataItemAccess), sem o
    // componente: a lista pode ter mil linhas.
    $kindClasses = [
        'associado' => 'bg-subtle text-ink-3',
        'aplicativo' => 'bg-grena-tint text-grena-ink',
    ];
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page x-data="{ showSearch: false }">
        <x-page-title title="Busca por horário" :back="route('parking.search', ['busca' => 'horario'])">
            Leituras da câmera de {{ $periodLabel }} e quem foi ligado a cada carro.

            <x-slot:actions>
                <x-secondary-button x-on:click="showSearch = !showSearch">
                    <x-icon name="search" /> <span x-text="showSearch ? 'Fechar busca' : 'Nova busca'">Nova busca</span>
                </x-secondary-button>
            </x-slot:actions>
        </x-page-title>

        <div x-show="showSearch" x-cloak>
            @include('parking.partials.form')
        </div>

        <section class="siv-night relative isolate overflow-hidden rounded-[28px] shadow-card" aria-label="Período consultado">
            <div class="auth-enter flex flex-wrap items-end justify-between gap-8 p-6 sm:p-10">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">Período consultado</p>
                    <h2 class="mt-2 font-mono text-[24px] font-semibold leading-tight sm:text-[32px]">{{ $periodLabel }}</h2>
                </div>

                <dl class="grid grid-cols-3 gap-x-8 gap-y-4">
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-[0.14em] text-white/60">Leituras</dt>
                        <dd class="mt-2 font-mono text-[32px] font-semibold leading-none">{{ $result['total'] }}{{ $result['truncated'] ? '+' : '' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-[0.14em] text-white/60">Com pessoa</dt>
                        <dd class="mt-2 font-mono text-[32px] font-semibold leading-none">{{ $result['with_people'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-[0.14em] text-white/60">Sem placa</dt>
                        <dd class="mt-2 font-mono text-[32px] font-semibold leading-none {{ $noPlate ? 'text-amber-300' : '' }}">{{ $noPlate }}</dd>
                    </div>
                </dl>
            </div>
        </section>

        @if ($result['members_unavailable'])
            <div class="rounded-2xl bg-warn-soft px-5 py-4 text-sm font-semibold text-warn" role="status">
                O MultiClubes não respondeu: os sócios não aparecem nesta lista, só terceirizados, freelancers e carros de aplicativo. Tente de novo em alguns minutos.
            </div>
        @endif

        @if ($result['truncated'])
            <div class="rounded-2xl bg-warn-soft px-5 py-4 text-sm font-semibold text-warn" role="status">
                O período tem mais de {{ \App\Services\Parking\PeriodSearch::MAX_READINGS }} leituras: a lista mostra as {{ \App\Services\Parking\PeriodSearch::MAX_READINGS }} primeiras. Diminua o período para ver as outras.
            </div>
        @endif

        @if ($result['total'] === 0)
            <x-empty-state icon="car">Nenhuma leitura da câmera de {{ $periodLabel }}.</x-empty-state>
        @else
            <section class="overflow-hidden rounded-card bg-surface shadow-card">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Passagens</h2>
                    <p class="text-sm text-ink-2">
                        Da mais antiga para a mais recente. Sócio: catraca da mesma portaria até 15 segundos antes ou depois. Terceirizado, freelancer e liberação pontual: Monitor de Acesso até 60 segundos. Carro de aplicativo: pedido para a placa.
                    </p>
                </div>

                <div class="flex flex-col gap-4 p-5">
                    @if ($result['total'] > 1)
                        <x-search-bar mode="client" target="#siv-passagens" placeholder="Filtrar por horário, placa, cor, nome, matrícula ou empresa" />
                    @endif

                    <ol id="siv-passagens" class="flex flex-col divide-y divide-line">
                        @foreach ($readings as $reading)
                            @php $isPlate = \App\Services\Parking\PlateReadings::isPlate($reading['plate']); @endphp
                            <li class="grid grid-cols-1 gap-3 py-3 md:grid-cols-[90px_220px_minmax(0,1fr)] md:items-start md:gap-5" data-search="{{ $reading['at']->format('H:i:s') }}">
                                <div>
                                    <p class="font-mono text-base font-semibold text-ink">{{ $reading['at']->format('H:i:s') }}</p>
                                    @unless ($sameDay)
                                        <p class="font-mono text-xs text-ink-3">{{ $reading['at']->format('d/m/Y') }}</p>
                                    @endunless
                                </div>

                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    @if ($isPlate)
                                        <x-plate :plate="$reading['plate']" size="md" />
                                    @else
                                        <span class="text-sm font-bold text-ink-3">Sem placa lida</span>
                                    @endif
                                    <span class="text-xs text-ink-2">
                                        {{ $reading['color'] ? mb_strtoupper($reading['color']) : '—' }}{{ $reading['gate'] ? ' · ' . ($gateNames[$reading['gate']] ?? $reading['gate']) : '' }}
                                    </span>
                                    @if ($isPlate)
                                        @include('parking.partials.plateLink', ['plate' => $reading['plate'], 'date' => $reading['at']->toDateString()])
                                    @endif
                                </div>

                                <div class="min-w-0">
                                    @forelse ($reading['people'] as $person)
                                        <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 py-0.5 text-sm">
                                            <span class="inline-flex h-[22px] items-center rounded-full px-2 text-[11.5px] font-bold {{ $kindClasses[$person['kind']] ?? 'bg-warn-soft text-warn' }}">{{ $person['label'] }}</span>
                                            @unless ($person['allowed'])
                                                <span class="inline-flex h-[22px] items-center rounded-full bg-danger-soft px-2 text-[11.5px] font-bold text-danger">Negado</span>
                                            @endunless
                                            <span class="font-medium text-ink">{{ $person['name'] }}</span>
                                            @if ($person['ident'])
                                                <span class="font-mono text-xs text-ink-2">{{ $person['ident'] }}</span>
                                            @endif
                                            @if ($person['telephone'])
                                                <a href="tel:{{ preg_replace('/\D/', '', $person['telephone']) }}" class="font-mono text-xs text-ink-3 no-underline hover:text-grena-ink">{{ $person['telephone'] }}</a>
                                            @endif
                                            <span class="font-mono text-xs text-ink-3">{{ $person['time'] }}</span>
                                        </p>
                                    @empty
                                        <p class="text-sm text-ink-3">Ninguém ligado a esta passagem.</p>
                                    @endforelse
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>
        @endif
    </x-page>
</x-app-layout>

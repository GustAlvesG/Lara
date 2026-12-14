@php
    $periodLabel = \Illuminate\Support\Carbon::parse($personFrom)->format('d/m/Y')
        . ($personFrom !== $personTo ? ' a ' . \Illuminate\Support\Carbon::parse($personTo)->format('d/m/Y') : '');
    $gateNames = ['A' => 'Portaria A', 'B' => 'Portaria B'];
    $pillKinds = [\App\Services\Parking\PersonSearch::KIND_MEMBER => 'off', 'terceirizado' => 'warn', 'freelancer' => 'info'];

    if ($result) {
        $entries = $result['entries'];
        $entriesWithPlate = collect($entries)->filter(fn ($e) => collect($e['readings'])->contains(fn ($r) => \App\Services\Parking\PlateReadings::isPlate($r['plate'])))->count();
    }
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page x-data="{ showSearch: {{ $person ? 'false' : 'true' }} }">
        <x-page-title title="Busca por pessoa" :back="route('parking.search', ['busca' => 'pessoa'])">
            Entradas pela portaria e placas lidas pela câmera no mesmo instante · {{ $periodLabel }}.

            <x-slot:actions>
                <x-secondary-button x-on:click="showSearch = !showSearch">
                    <x-icon name="search" /> <span x-text="showSearch ? 'Fechar busca' : 'Nova busca'">Nova busca</span>
                </x-secondary-button>
            </x-slot:actions>
        </x-page-title>

        <div x-show="showSearch" @if ($person) x-cloak @endif>
            @include('parking.partials.form')
        </div>

        @if ($membersUnavailable)
            <div class="rounded-2xl bg-warn-soft px-5 py-4 text-sm font-semibold text-warn" role="status">O MultiClubes não respondeu: a lista abaixo não traz sócios. Tente de novo em alguns minutos.</div>
        @endif

        @if (! $person)
            {{-- Etapa 1: quem casou com o texto. --}}
            @if (count($people) === 0)
                <x-empty-state icon="user">
                    Ninguém encontrado para <b class="text-ink">{{ $personTerm }}</b>. Confira a grafia, ou busque pelo CPF ou pela matrícula.
                </x-empty-state>
            @else
                <section class="overflow-hidden rounded-card bg-surface shadow-card">
                    <div class="border-b border-line px-5 py-4">
                        <h2 class="font-display text-lg font-semibold tracking-tight text-ink">{{ count($people) }} pessoas encontradas</h2>
                        <p class="text-sm text-ink-2">Escolha quem você procura para ver as entradas de {{ $periodLabel }}.</p>
                    </div>

                    <ul class="divide-y divide-line" id="siv-pessoas">
                        @foreach ($people as $candidate)
                            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3" data-search="{{ $candidate['name'] }}">
                                <x-pill :kind="$pillKinds[$candidate['kind']] ?? 'off'" :icon="false">{{ $candidate['label'] }}</x-pill>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-bold text-ink">{{ $candidate['name'] }}</p>
                                    <p class="text-sm text-ink-2">
                                        {{ collect([$candidate['ident'], $candidate['detail']])->filter()->implode(' · ') ?: '—' }}
                                    </p>
                                </div>
                                <form action="{{ route('parking.person') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="mode" value="pessoa">
                                    <input type="hidden" name="person" value="{{ $candidate['key'] }}">
                                    <input type="hidden" name="term" value="{{ $personTerm }}">
                                    <input type="hidden" name="from" value="{{ $personFrom }}">
                                    <input type="hidden" name="to" value="{{ $personTo }}">
                                    <x-secondary-button type="submit">Ver entradas <x-icon name="arrow-right" class="h-4 w-4" /></x-secondary-button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @else
            {{-- Etapa 2: a pessoa escolhida. --}}
            <section class="siv-night relative isolate overflow-hidden rounded-[28px] shadow-card" aria-label="Pessoa consultada">
                <div class="auth-enter flex flex-wrap items-end justify-between gap-8 p-6 sm:p-10">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">Pessoa consultada · {{ $periodLabel }}</p>
                        <h2 class="mt-2 font-display text-[28px] font-semibold leading-tight tracking-tight sm:text-[36px]">{{ $person['name'] }}</h2>
                        <p class="mt-2 text-sm text-white/75">
                            {{ $person['label'] }}{{ $person['ident'] ? ' · ' . $person['ident'] : '' }}{{ $person['detail'] ? ' · ' . $person['detail'] : '' }}
                            @if ($person['telephone'])
                                · <a href="tel:{{ preg_replace('/\D/', '', $person['telephone']) }}" class="font-mono text-white no-underline hover:underline">{{ $person['telephone'] }}</a>
                            @endif
                        </p>
                    </div>

                    <dl class="grid grid-cols-3 gap-x-8 gap-y-4">
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-[0.14em] text-white/60">Entradas</dt>
                            <dd class="mt-2 font-mono text-[32px] font-semibold leading-none">{{ $result['total'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-[0.14em] text-white/60">Com placa</dt>
                            <dd class="mt-2 font-mono text-[32px] font-semibold leading-none">{{ $entriesWithPlate }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-[0.14em] text-white/60">Placas</dt>
                            <dd class="mt-2 font-mono text-[32px] font-semibold leading-none">{{ count($result['plates']) }}</dd>
                        </div>
                    </dl>
                </div>
            </section>

            @if ($result['truncated'])
                <div class="rounded-2xl bg-warn-soft px-5 py-4 text-sm font-semibold text-warn" role="status">
                    São {{ $result['total'] }} entradas no período; a tela mostra as {{ \App\Services\Parking\PersonSearch::MAX_ENTRIES }} mais recentes. Diminua o período para ver as outras.
                </div>
            @endif

            @if ($result['total'] === 0)
                <x-empty-state icon="clock">
                    Nenhuma entrada de <b class="text-ink">{{ $person['name'] }}</b> pelas Portarias A e B em {{ $periodLabel }}.
                </x-empty-state>
            @endif

            {{-- Motos elétricas do título: sem placa, a câmera não as mostra. --}}
            @if ($electricVehicles->isNotEmpty())
                <section aria-labelledby="siv-motos-eletricas">
                    <h2 id="siv-motos-eletricas" class="font-display text-lg font-semibold tracking-tight text-ink">Motos elétricas</h2>
                    <p class="text-sm text-ink-2">Cadastradas na matrícula, em nome desta pessoa ou da família. Não têm placa, por isso não aparecem nas leituras da câmera.</p>
                    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($electricVehicles as $vehicle)
                            @include('parking.electric.partials.card', ['vehicle' => $vehicle])
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Placas mais vistas com a pessoa. --}}
            @if (count($result['plates']))
                <section class="overflow-hidden rounded-card bg-surface shadow-card">
                    <div class="border-b border-line px-5 py-4">
                        <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Placas mais prováveis</h2>
                        <p class="text-sm text-ink-2">
                            Placas lidas pela câmera no instante das entradas. O percentual é em quantas das {{ $entriesWithPlate }} {{ $entriesWithPlate === 1 ? 'entrada com placa' : 'entradas com placa' }} cada uma apareceu.
                        </p>
                    </div>

                    <ul class="grid grid-cols-1 gap-4 p-5 md:grid-cols-2 xl:grid-cols-3" aria-label="Placas mais prováveis">
                        @foreach ($result['plates'] as $rank)
                            <li class="rounded-2xl border p-4 {{ $loop->first ? 'border-grena/40 bg-grena-tint' : 'border-line bg-subtle' }}">
                                <div class="flex items-center justify-between gap-3">
                                    <x-plate :plate="$rank['plate']" size="lg" />
                                    <span class="font-mono text-sm font-semibold {{ $loop->first ? 'text-grena-ink' : 'text-ink-2' }}">{{ number_format($rank['share'], 1, ',', '.') }}%</span>
                                </div>
                                <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-line" role="presentation">
                                    <div class="h-full rounded-full {{ $loop->first ? 'bg-grena' : 'bg-ink-3' }}" style="width: {{ $rank['share'] }}%"></div>
                                </div>
                                <p class="mt-2 text-xs text-ink-3">
                                    Em {{ $rank['entries'] }} de {{ $entriesWithPlate }} · {{ $rank['color'] ? mb_strtoupper($rank['color']) . ' · ' : '' }}última vez {{ $rank['last_at']->format('d/m H:i') }}
                                </p>
                                <div class="mt-2">
                                    @include('parking.partials.plateLink', ['plate' => $rank['plate'], 'date' => $rank['last_at']->toDateString()])
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Cada entrada, da mais recente para a mais antiga. --}}
            @if (count($entries))
                <section class="overflow-hidden rounded-card bg-surface shadow-card">
                    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line px-5 py-4">
                        <div>
                            <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Entradas</h2>
                            <p class="text-sm text-ink-2">
                                {{ $person['kind'] === \App\Services\Parking\PersonSearch::KIND_MEMBER
                                    ? 'Catraca da portaria; placas lidas na mesma portaria até 15 segundos antes ou depois.'
                                    : 'Registro no Monitor de Acesso; placas lidas até 60 segundos antes ou depois.' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-col gap-4 p-5">
                        @if (count($entries) > 1)
                            <x-search-bar mode="client" target="#siv-entradas" placeholder="Filtrar por data, horário, placa ou cor" />
                        @endif

                        <ol id="siv-entradas" class="flex flex-col divide-y divide-line">
                            @foreach ($entries as $entry)
                                @php
                                    $plateText = collect($entry['readings'])->pluck('plate')->implode(' ');
                                @endphp
                                <li class="grid grid-cols-1 gap-3 py-4 sm:grid-cols-[150px_minmax(0,1fr)] sm:gap-5"
                                    data-search="{{ $entry['at']->format('d/m/Y H:i:s') }} {{ $plateText }}">
                                    <div>
                                        <p class="font-mono text-lg font-semibold leading-tight text-ink">{{ $entry['at']->format('H:i:s') }}</p>
                                        <p class="font-mono text-xs text-ink-3">{{ $entry['at']->format('d/m/Y') }}</p>
                                        <p class="mt-1 flex flex-wrap gap-1 text-xs text-ink-2">
                                            @if ($entry['gate'])
                                                <span>{{ $gateNames[$entry['gate']] ?? $entry['gate'] }}</span>
                                            @endif
                                            @unless ($entry['allowed'])
                                                <x-pill kind="danger">Negado</x-pill>
                                            @endunless
                                        </p>
                                    </div>

                                    <div class="min-w-0">
                                        @if (count($entry['readings']))
                                            <ul class="flex flex-col gap-2">
                                                @foreach ($entry['readings'] as $reading)
                                                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border border-line px-3 py-2">
                                                        @if (\App\Services\Parking\PlateReadings::isPlate($reading['plate']))
                                                            <x-plate :plate="$reading['plate']" size="md" />
                                                        @else
                                                            <span class="text-sm font-bold text-ink-3">Sem placa lida</span>
                                                        @endif
                                                        <span class="text-sm text-ink-2">{{ $reading['color'] ? mb_strtoupper($reading['color']) : '—' }}</span>
                                                        <span class="font-mono text-sm text-ink">
                                                            {{ $reading['at']->format('H:i:s') }}
                                                            <span class="text-ink-3">({{ $reading['offset'] >= 0 ? '+' : '−' }}{{ abs($reading['offset']) }} s)</span>
                                                        </span>
                                                        @if ($reading['gate'])
                                                            <span class="text-xs text-ink-3">{{ $gateNames[$reading['gate']] ?? $reading['gate'] }}</span>
                                                        @endif
                                                        @if (\App\Services\Parking\PlateReadings::isPlate($reading['plate']))
                                                            <span class="ml-auto">
                                                                @include('parking.partials.plateLink', ['plate' => $reading['plate'], 'date' => $reading['at']->toDateString()])
                                                            </span>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <p class="text-sm text-ink-3">Nenhuma leitura da câmera nesse instante — a pessoa pode ter entrado a pé.</p>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </section>
            @endif
        @endif
    </x-page>
</x-app-layout>

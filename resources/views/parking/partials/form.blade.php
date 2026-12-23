@php
    // Qual busca abre: a da tela de resultado, a do ?busca= (volta com erro) ou a placa.
    $searchMode = $searchMode ?? old('mode', request('busca', 'placa'));
    if (! in_array($searchMode, ['placa', 'pessoa', 'horario'], true)) {
        $searchMode = 'placa';
    }
    // O old() só vale para o formulário que voltou com erro: pessoa e horário
    // têm campos com o mesmo nome (from/to).
    $oldMode = old('mode');

    $plateValue = $plate ?? old('plate');
    $dateValue = $datetime ?? old('datetime', date('Y-m-d'));

    $personTerm = $personTerm ?? ($oldMode === 'pessoa' ? old('term') : null);
    $personFrom = $personFrom ?? ($oldMode === 'pessoa' ? old('from') : null) ?? now()->subDays(6)->toDateString();
    $personTo = $personTo ?? ($oldMode === 'pessoa' ? old('to') : null) ?? now()->toDateString();

    $periodFrom = $periodFrom ?? ($oldMode === 'horario' ? old('from') : null) ?? now()->subHour()->startOfHour()->format('Y-m-d\TH:i');
    $periodTo = $periodTo ?? ($oldMode === 'horario' ? old('to') : null) ?? now()->format('Y-m-d\TH:i');

    $personErrors = $errors->getBag('person');
    $periodErrors = $errors->getBag('period');

    // Na Busca, os números do dia vêm ao lado; no resultado ("Nova busca"), não.
    $withTotals = isset($todayParkingCount);

    $fieldClass = 'h-12 w-full rounded-xl border-white/20 bg-white/10 px-4 font-mono text-white shadow-none transition [color-scheme:dark] focus:border-white focus:bg-white/15 focus:ring-4 focus:ring-white/20';
    $labelClass = 'mb-1.5 block text-xs font-bold text-white/70';
    $submitClass = 'inline-flex h-12 flex-1 items-center justify-center gap-2 rounded-full bg-white px-6 font-bold text-[rgb(var(--siv-night))] transition hover:-translate-y-px hover:bg-white/90 active:translate-y-0 active:scale-[.98] disabled:cursor-wait disabled:opacity-60 motion-reduce:transform-none';
    $tabs = ['placa' => ['Placa', 'car'], 'pessoa' => ['Pessoa', 'user'], 'horario' => ['Horário', 'clock']];
@endphp

{{--
    Busca do SIV (identidade desde 11/11/2026): faixa escura de câmera. Desde
    07/12/2026 com três buscas na mesma faixa: placa (a placa Mercosul é o
    campo, dentro do visor), pessoa e horário.
--}}
<section class="siv-night relative isolate overflow-hidden rounded-[28px] shadow-card" aria-label="Busca do SIV"
         x-data="{ tab: @js($searchMode) }">
    <div class="auth-enter grid grid-cols-1 gap-8 p-6 sm:p-10 {{ $withTotals ? 'lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:items-center lg:gap-12' : '' }}">

        <div class="flex min-w-0 flex-col gap-6">
            <div role="tablist" aria-label="Tipo de busca" class="inline-flex w-fit gap-1 rounded-full bg-white/10 p-1 ring-1 ring-white/15">
                @foreach ($tabs as $key => [$tabLabel, $tabIcon])
                    <button type="button" role="tab" id="siv-aba-{{ $key }}" aria-controls="siv-busca-{{ $key }}"
                            x-on:click="tab = @js($key)"
                            x-bind:aria-selected="tab === @js($key) ? 'true' : 'false'"
                            aria-selected="{{ $searchMode === $key ? 'true' : 'false' }}"
                            {{-- Estado só pelo aria-selected: classe repetida no Blade e no :class
                                 não sai ao trocar de aba (o Alpine só remove o que ele pôs) e deixava
                                 as duas abas brancas com texto branco. --}}
                            class="inline-flex h-9 items-center gap-1.5 rounded-full px-4 text-sm font-bold text-white/80 transition hover:bg-white/10 hover:text-white aria-selected:bg-white aria-selected:text-[rgb(var(--siv-night))] aria-selected:shadow-sm aria-selected:hover:bg-white aria-selected:hover:text-[rgb(var(--siv-night))]">
                        <x-icon :name="$tabIcon" class="h-4 w-4" /> {{ $tabLabel }}
                    </button>
                @endforeach
            </div>

            {{-- Placa. POST de propósito (a rota é parking.show): a placa não
                 fica na URL nem no histórico do navegador da portaria. --}}
            <form id="siv-busca-placa" role="tabpanel" aria-labelledby="siv-aba-placa"
                  action="{{ route('parking.show') }}" method="POST" class="flex min-w-0 flex-col gap-6"
                  x-show="tab === 'placa'" @if ($searchMode !== 'placa') x-cloak @endif
                  x-data="{ loading: false }" @submit="loading = true">
                @csrf

                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">Leitura de placas</p>
                    <h2 class="mt-2 font-display text-[26px] font-semibold leading-tight tracking-tight sm:text-[34px]">Qual placa você procura?</h2>
                </div>

                <div class="siv-viewfinder w-full max-w-[460px]">
                    <label for="plate" class="siv-plate-input relative block overflow-hidden rounded-2xl border-[3px] border-[#1a1a1a] bg-white text-[#111]">
                        <span class="block bg-plate-band py-1 text-center font-sans text-[11px] font-bold tracking-[0.42em] text-white" aria-hidden="true">BRASIL</span>
                        <span class="sr-only">Placa do veículo</span>
                        <input id="plate" name="plate" required @if ($searchMode === 'placa') autofocus @endif autocomplete="off" spellcheck="false"
                               value="{{ $plateValue }}"
                               placeholder="ABC1D23"
                               maxlength="8"
                               oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '')"
                               class="block w-full border-0 bg-transparent px-4 pb-3 pt-2 text-center font-mono text-[40px] font-semibold uppercase leading-none tracking-[0.12em] text-[#111] placeholder:text-[#111]/20 focus:ring-0 sm:text-[54px]">
                        <span class="siv-scan" aria-hidden="true"></span>
                    </label>
                </div>

                <div class="flex w-full max-w-[460px] flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="sm:w-48">
                        <label for="datetime" class="{{ $labelClass }}">Data do acesso</label>
                        <input type="date" id="datetime" name="datetime" value="{{ $dateValue }}" class="{{ $fieldClass }}">
                    </div>

                    <button type="submit" x-bind:disabled="loading" class="{{ $submitClass }}">
                        <x-icon name="search" class="h-5 w-5" x-show="!loading" />
                        <svg x-show="loading" x-cloak class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/>
                        </svg>
                        <span x-text="loading ? 'Buscando...' : 'Buscar acessos'">Buscar acessos</span>
                    </button>
                </div>
            </form>

            {{-- Pessoa. POST: CPF e nome não ficam na URL. --}}
            <form id="siv-busca-pessoa" role="tabpanel" aria-labelledby="siv-aba-pessoa"
                  action="{{ route('parking.person') }}" method="POST" class="flex min-w-0 flex-col gap-6"
                  x-show="tab === 'pessoa'" @if ($searchMode !== 'pessoa') x-cloak @endif
                  x-data="{ loading: false }" @submit="loading = true">
                @csrf
                <input type="hidden" name="mode" value="pessoa">

                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">Entradas de uma pessoa</p>
                    <h2 class="mt-2 font-display text-[26px] font-semibold leading-tight tracking-tight sm:text-[34px]">Quem você procura?</h2>
                    <p class="mt-2 max-w-[460px] text-sm text-white/70">Sócio, terceirizado ou freelancer. O Lara mostra quando a pessoa entrou e as placas lidas pela câmera no mesmo instante.</p>
                </div>

                <div class="w-full max-w-[460px]">
                    <label for="siv-term" class="{{ $labelClass }}">Nome, CPF ou matrícula</label>
                    <input type="text" id="siv-term" name="term" value="{{ $personTerm }}" maxlength="100" autocomplete="off" spellcheck="false"
                           @if ($searchMode === 'pessoa') autofocus @endif
                           placeholder="Ex.: Maria Souza, 123.456.789-00 ou 12345"
                           class="{{ $fieldClass }} font-sans text-lg placeholder:text-white/35">
                    @if ($personErrors->has('term'))
                        <p class="mt-1.5 text-sm font-bold text-amber-300" role="alert">{{ $personErrors->first('term') }}</p>
                    @endif
                </div>

                <div class="flex w-full max-w-[460px] flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="sm:w-40">
                        <label for="siv-person-from" class="{{ $labelClass }}">De</label>
                        <input type="date" id="siv-person-from" name="from" value="{{ $personFrom }}" required class="{{ $fieldClass }}">
                    </div>
                    <div class="sm:w-40">
                        <label for="siv-person-to" class="{{ $labelClass }}">Até</label>
                        <input type="date" id="siv-person-to" name="to" value="{{ $personTo }}" required class="{{ $fieldClass }}">
                    </div>
                    <button type="submit" x-bind:disabled="loading" class="{{ $submitClass }}">
                        <x-icon name="search" class="h-5 w-5" />
                        <span x-text="loading ? 'Buscando...' : 'Buscar'">Buscar</span>
                    </button>
                </div>
                @foreach (['from', 'to'] as $field)
                    @if ($personErrors->has($field))
                        <p class="-mt-3 text-sm font-bold text-amber-300" role="alert">{{ $personErrors->first($field) }}</p>
                    @endif
                @endforeach
                <p class="-mt-3 text-xs text-white/50">Até {{ \App\Services\Parking\PersonSearch::MAX_DAYS }} dias.</p>
            </form>

            {{-- Horário. GET: só o período vai na URL, e o resultado pode ser
                 recarregado ou enviado a alguém. --}}
            <form id="siv-busca-horario" role="tabpanel" aria-labelledby="siv-aba-horario"
                  action="{{ route('parking.period') }}" method="GET" class="flex min-w-0 flex-col gap-6"
                  x-show="tab === 'horario'" @if ($searchMode !== 'horario') x-cloak @endif
                  x-data="{ loading: false }" @submit="loading = true">
                <input type="hidden" name="mode" value="horario">

                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">Passagens num período</p>
                    <h2 class="mt-2 font-display text-[26px] font-semibold leading-tight tracking-tight sm:text-[34px]">Quem passou e quando?</h2>
                    <p class="mt-2 max-w-[460px] text-sm text-white/70">Todas as leituras da câmera no período, com as pessoas ligadas a cada carro.</p>
                </div>

                <div class="flex w-full max-w-[520px] flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="sm:flex-1">
                        <label for="siv-period-from" class="{{ $labelClass }}">De</label>
                        <input type="datetime-local" id="siv-period-from" name="from" value="{{ $periodFrom }}" required class="{{ $fieldClass }} px-3 text-sm">
                    </div>
                    <div class="sm:flex-1">
                        <label for="siv-period-to" class="{{ $labelClass }}">Até</label>
                        <input type="datetime-local" id="siv-period-to" name="to" value="{{ $periodTo }}" required class="{{ $fieldClass }} px-3 text-sm">
                    </div>
                </div>
                @foreach (['from', 'to'] as $field)
                    @if ($periodErrors->has($field))
                        <p class="-mt-3 text-sm font-bold text-amber-300" role="alert">{{ $periodErrors->first($field) }}</p>
                    @endif
                @endforeach

                <div class="flex w-full max-w-[520px] flex-col gap-3 sm:flex-row sm:items-center">
                    <button type="submit" x-bind:disabled="loading" class="{{ $submitClass }} sm:flex-none">
                        <x-icon name="search" class="h-5 w-5" />
                        <span x-text="loading ? 'Buscando...' : 'Buscar passagens'">Buscar passagens</span>
                    </button>
                    <p class="text-xs text-white/50">Até {{ \App\Services\Parking\PeriodSearch::MAX_HOURS }} horas.</p>
                </div>
            </form>
        </div>

        @if ($withTotals)
            @include('parking.partials.dashTotals')
        @endif
    </div>
</section>

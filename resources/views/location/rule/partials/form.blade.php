{{--
    Regra de locação (criação e edição), 23/12/2026. Alpine `ruleForm` envia
    por fetch (JSON) e mostra o erro no campo, sem recarregar nem perder o que
    foi marcado. O resumo ao lado é a frase que a regra vira na lista.

    Bloqueio (exclusão) pergunta se as luzes das quadras acendem durante o
    evento: vira um agendamento "Por horário" do Home Assistant amarrado à
    regra (ScheduleRuleWriter). Só pergunta a quem pode mexer na luz
    (`home-assistant` ou `reservas.luz`) e quando alguma quadra marcada tem luz.

    Recebe: $group, $rule (null no cadastro), $places, $contactors, $canLights.
--}}
@php
    $override = $rule?->lightingOverride;
    $window = $override?->windows->first();
    $hm = fn ($time) => $time ? substr((string) $time, 0, 5) : '';
    $ruleWeekdays = $rule ? $rule->weekdayIds() : [1, 2, 3, 4, 5, 6, 7];
    $config = [
        'url' => $rule ? route('place-group.updateScheduleRule', $rule->id) : route('schedule-rules.store'),
        'method' => $rule ? 'PUT' : 'POST',
        'groupId' => $group->id,
        'isNew' => $rule === null,
        'canLights' => $canLights,
        'today' => now()->format('Y-m-d'),
        'rule' => [
            'name' => $rule?->name ?? '',
            'type' => $rule?->type ?? 'exclude',
            'start_date' => $rule?->start_date ? \Carbon\Carbon::parse($rule->start_date)->format('Y-m-d') : now()->format('Y-m-d'),
            'end_date' => $rule?->end_date ? \Carbon\Carbon::parse($rule->end_date)->format('Y-m-d') : '',
            'weekdays' => $ruleWeekdays,
            'all_day' => $rule ? $rule->isAllDay() : false,
            'start_time' => $hm($rule?->start_time),
            'end_time' => $hm($rule?->end_time),
            'places' => $rule ? $rule->places->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [],
            // Bloqueio já salvo: a resposta da luz é a que está gravada. Novo: ainda sem resposta.
            'lights' => $rule ? ($override !== null) : null,
            'lights_on' => $hm($window?->turn_on_at),
            'lights_off' => $hm($window?->turn_off_at),
        ],
        'places' => $places->map(fn ($place) => [
            'id' => (int) $place->id,
            'name' => $place->name,
            'active' => (int) $place->status_id === 1,
            'contactor' => $place->contactor_id ? ($contactors[$place->contactor_id] ?? 'Luz') : null,
        ])->values()->all(),
        'existingLights' => $override ? [
            'name' => $override->name,
            'active' => (bool) $override->is_active,
            'window' => $window ? $hm($window->turn_on_at) . ' às ' . $hm($window->turn_off_at) : '',
        ] : null,
    ];
    $days = \App\Models\ScheduleRules::WEEKDAY_SHORT;
    $weekOrder = [2, 3, 4, 5, 6, 7, 1];
    $section = 'rounded-card bg-surface p-5 shadow-card sm:p-6';
    $h = 'font-display text-lg font-semibold tracking-tight text-ink';
    $hint = 'mt-1.5 text-xs text-ink-3';
    $err = 'mt-1.5 text-sm font-medium text-danger';
    $chip = 'inline-flex h-9 items-center gap-1.5 rounded-full border px-3.5 text-sm font-semibold transition focus:outline-none focus-visible:ring-4 focus-visible:ring-grena-tint';
    $chipSm = 'inline-flex h-8 items-center rounded-full border px-3 text-xs font-semibold transition focus:outline-none focus-visible:ring-4 focus-visible:ring-grena-tint';
    $chipOn = 'border-grena bg-grena text-white';
    $chipOff = 'border-line-strong bg-surface text-ink-2 hover:border-ink-3 hover:text-ink';
    $ghost = 'inline-flex h-8 items-center rounded-full px-3 text-xs font-bold text-grena-ink transition hover:bg-grena-tint';
@endphp

<script>
    // No corpo da página, antes do Alpine iniciar (ele vem como módulo).
    window.ruleForm = window.ruleForm || function (config) {
        const DAYS = {1: 'dom', 2: 'seg', 3: 'ter', 4: 'qua', 5: 'qui', 6: 'sex', 7: 'sáb'};
        const ORDER = [2, 3, 4, 5, 6, 7, 1];
        const sameSet = (a, b) => a.length === b.length && a.every(v => b.includes(v));
        const br = d => d ? d.split('-').reverse().join('/') : '';
        // Horas "HH:MM" em minutos e de volta, dando a volta na meia-noite.
        const toMin = t => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };
        const shift = (t, m) => { const v = ((toMin(t) + m) % 1440 + 1440) % 1440; return String(Math.floor(v / 60)).padStart(2, '0') + ':' + String(v % 60).padStart(2, '0'); };
        // Diferença a − b em minutos, entre -12h e +12h (17:00 − 18:00 = -60; 00:30 − 23:30 = 60).
        const diff = (a, b) => { let d = (toMin(a) - toMin(b)) % 1440; if (d > 720) d -= 1440; if (d <= -720) d += 1440; return d; };
        const dur = m => m < 60 ? m + ' min' : Math.floor(m / 60) + 'h' + (m % 60 ? String(m % 60).padStart(2, '0') : '');

        return {
            ...config.rule,
            places: [...config.rule.places],
            weekdays: [...config.rule.weekdays],
            allPlaces: config.places,
            canLights: config.canLights,
            existingLights: config.existingLights,
            lightsMode: 'same',
            lightSteps: [0, 15, 30, 60],
            saving: false,
            errors: {},

            init() {
                if (!this.lights_on) this.lights_on = this.start_time;
                if (!this.lights_off) this.lights_off = this.end_time;
                // Luz salva fora do horário do bloqueio: abre já em "Estender".
                if (this.lights_on !== this.start_time || this.lights_off !== this.end_time) this.lightsMode = 'extend';
                // Mudou o horário do bloqueio: a luz vai junto e mantém a folga (1h antes continua 1h antes).
                this.$watch('start_time', (v, old) => { this.lights_on = this.follow(this.lights_on, old, v); });
                this.$watch('end_time', (v, old) => { this.lights_off = this.follow(this.lights_off, old, v); });
            },

            follow(light, oldBase, newBase) {
                if (!newBase) return light;
                if (!light || !oldBase) return newBase;
                return shift(newBase, diff(light, oldBase));
            },
            get lightsFollowBlock() { return !this.all_day && this.start_time && this.end_time; },
            // Folga da luz: minutos acesa antes do início e depois do fim do bloqueio.
            get lightsBefore() { return this.lightsFollowBlock && this.lights_on ? diff(this.start_time, this.lights_on) : 0; },
            get lightsAfter() { return this.lightsFollowBlock && this.lights_off ? diff(this.lights_off, this.end_time) : 0; },
            setLightsMode(mode) {
                this.lightsMode = mode;
                if (mode === 'same' && this.lightsFollowBlock) {
                    this.lights_on = this.start_time;
                    this.lights_off = this.end_time;
                }
            },
            setBefore(m) { this.lights_on = shift(this.start_time, -m); },
            setAfter(m) { this.lights_off = shift(this.end_time, m); },
            stepLabel(m) { return m === 0 ? 'Na hora' : dur(m); },
            get lightsExtraText() {
                if (!this.lightsFollowBlock) return '';
                const parts = [];
                const b = this.lightsBefore, a = this.lightsAfter;
                if (b > 0) parts.push(dur(b) + ' antes do início');
                if (b < 0) parts.push('acende ' + dur(-b) + ' depois do início');
                if (a > 0) parts.push(dur(a) + ' depois do fim');
                if (a < 0) parts.push('apaga ' + dur(-a) + ' antes do fim');
                return parts.join(', ');
            },

            get isExclude() { return this.type === 'exclude'; },
            get selectedPlaces() { return this.allPlaces.filter(p => this.places.includes(p.id)); },
            get litPlaces() { return this.selectedPlaces.filter(p => p.contactor); },
            get darkPlaces() { return this.selectedPlaces.filter(p => !p.contactor); },
            get lightNames() { return [...new Set(this.litPlaces.map(p => p.contactor))]; },
            // A pergunta só aparece quando há o que acender e quem pode acender.
            get asksLights() { return this.isExclude && this.canLights && this.litPlaces.length > 0; },
            get errorList() { return Object.values(this.errors).flat(); },

            error(field) {
                const key = Object.keys(this.errors).find(k => k === field || k.startsWith(field + '.'));
                return key ? [].concat(this.errors[key])[0] : '';
            },

            toggle(list, id) {
                const i = this[list].indexOf(id);
                i === -1 ? this[list].push(id) : this[list].splice(i, 1);
            },
            setDays(ids) { this.weekdays = [...ids]; },
            daysAre(ids) { return sameSet(this.weekdays, ids); },
            get allPlacesOn() { return this.places.length === this.allPlaces.length; },
            toggleAllPlaces() { this.places = this.allPlacesOn ? [] : this.allPlaces.map(p => p.id); },
            oneDay() { this.end_date = this.start_date; },

            get daysText() {
                const d = [...this.weekdays].sort((a, b) => ORDER.indexOf(a) - ORDER.indexOf(b));
                if (!d.length) return 'nenhum dia';
                if (d.length === 7) return 'todos os dias';
                if (sameSet(d, [2, 3, 4, 5, 6])) return 'de segunda a sexta';
                if (sameSet(d, [1, 7])) return 'aos sábados e domingos';
                const names = d.map(i => DAYS[i]);
                const last = names.pop();
                return 'às ' + (names.length ? names.join(', ') + ' e ' + last : last);
            },
            get periodText() {
                if (!this.start_date) return 'sem data de início';
                if (this.end_date && this.end_date === this.start_date) return 'em ' + br(this.start_date);
                if (this.end_date) return 'de ' + br(this.start_date) + ' a ' + br(this.end_date);
                return 'a partir de ' + br(this.start_date) + ', sem data para acabar';
            },
            get timeText() {
                if (this.all_day) return 'o dia inteiro';
                if (!this.start_time || !this.end_time) return 'em horário a definir';
                return 'das ' + this.start_time + ' às ' + this.end_time;
            },
            get placesText() {
                const n = this.selectedPlaces.map(p => p.name);
                if (!n.length) return 'nenhuma quadra';
                if (this.allPlacesOn && n.length > 1) return 'todas as quadras';
                const last = n.pop();
                return n.length ? n.join(', ') + ' e ' + last : last;
            },
            get summary() {
                const verb = this.isExclude ? 'Bloqueia' : 'Abre horários extras em';
                return `${verb} ${this.placesText}, ${this.timeText}, ${this.daysText}, ${this.periodText}.`;
            },
            get lightsText() {
                if (!this.isExclude) return '';
                if (this.asksLights && this.lights === true) {
                    if (!this.lights_on || !this.lights_off) return 'As luzes acendem: falta o horário.';
                    const extra = this.lightsExtraText ? ` (${this.lightsExtraText})` : '';
                    return `As luzes acendem às ${this.lights_on} e apagam às ${this.lights_off}${extra}, nos mesmos dias.`;
                }
                if (this.asksLights && this.lights === false) return 'As luzes seguem só as reservas e os agendamentos.';
                if (!this.canLights && this.existingLights) return `As luzes acendem pelo agendamento "${this.existingLights.name}".`;
                return '';
            },

            validateLocally() {
                const e = {};
                if (!this.name.trim()) e.name = ['Dê um nome à regra.'];
                if (!this.weekdays.length) e.weekdays = ['Marque pelo menos um dia da semana.'];
                if (!this.places.length) e.places = ['Marque pelo menos uma quadra.'];
                if (this.asksLights && this.lights === null) e.lights = ['Responda se as luzes devem acender durante o bloqueio.'];
                this.errors = e;
                return !Object.keys(e).length;
            },

            async submit() {
                if (this.saving || !this.validateLocally()) {
                    this.$nextTick(() => this.$refs.errors?.scrollIntoView({behavior: 'smooth', block: 'center'}));
                    return;
                }
                this.saving = true;
                const body = {
                    place_group_id: config.groupId,
                    name: this.name, type: this.type,
                    start_date: this.start_date, end_date: this.end_date || null,
                    weekdays: this.weekdays, all_day: this.all_day,
                    start_time: this.all_day ? null : this.start_time,
                    end_time: this.all_day ? null : this.end_time,
                    places: this.places,
                    lights: this.asksLights && this.lights === true,
                    lights_on: this.lights_on, lights_off: this.lights_off,
                };
                try {
                    const response = await fetch(config.url, {
                        method: config.method,
                        headers: {
                            'Content-Type': 'application/json', 'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify(body),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (response.ok && data.redirect) {
                        window.location.href = data.redirect;
                        return;
                    }
                    this.errors = data.errors || {general: [data.message || 'Não foi possível salvar. Tente de novo.']};
                } catch (e) {
                    this.errors = {general: ['Sem conexão com o Lara. Confira a rede e tente de novo.']};
                }
                this.saving = false;
                this.$nextTick(() => this.$refs.errors?.scrollIntoView({behavior: 'smooth', block: 'center'}));
            },
        };
    };
</script>

<form x-data="ruleForm({{ \Illuminate\Support\Js::from($config) }})" x-on:submit.prevent="submit" novalidate
      class="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">

    <div class="flex min-w-0 flex-col gap-5">

        {{-- 1. O que a regra faz --}}
        <section class="{{ $section }}" aria-labelledby="regra-tipo">
            <h2 id="regra-tipo" class="{{ $h }}">O que a regra faz</h2>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Tipo de regra">
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4 transition"
                       :class="type === 'exclude' ? 'border-danger bg-danger-soft' : 'border-line hover:border-line-strong'">
                    <input type="radio" name="type" value="exclude" x-model="type" class="mt-1 border-line-strong text-danger focus:ring-grena-tint">
                    <span>
                        <span class="flex items-center gap-1.5 font-bold text-ink"><x-icon name="ban" class="h-4 w-4 text-danger" /> Bloquear horários</span>
                        <span class="mt-0.5 block text-sm text-ink-2">Evento, manutenção, torneio: ninguém reserva nesse período.</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4 transition"
                       :class="type === 'include' ? 'border-grena bg-grena-tint' : 'border-line hover:border-line-strong'">
                    <input type="radio" name="type" value="include" x-model="type" class="mt-1 border-line-strong text-grena focus:ring-grena-tint">
                    <span>
                        <span class="flex items-center gap-1.5 font-bold text-ink"><x-icon name="plus" class="h-4 w-4 text-grena-ink" /> Abrir horários extras</span>
                        <span class="mt-0.5 block text-sm text-ink-2">Libera horários fora da grade normal da modalidade.</span>
                    </span>
                </label>
            </div>

            <div class="mt-5">
                <x-input-label for="rule_name" class="mb-1.5">Nome <span class="text-danger">*</span></x-input-label>
                <x-text-input id="rule_name" type="text" maxlength="255" x-model="name" class="w-full"
                              x-bind:placeholder="isExclude ? 'Ex.: Torneio de Natal' : 'Ex.: Horário extra de férias'" />
                <p class="{{ $hint }}">Aparece na agenda, no horário bloqueado, e no Home Assistant se as luzes acenderem.</p>
                <p x-show="error('name')" x-cloak class="{{ $err }}" x-text="error('name')" role="alert"></p>
            </div>
        </section>

        {{-- 2. Quando --}}
        <section class="{{ $section }}" aria-labelledby="regra-quando">
            <h2 id="regra-quando" class="{{ $h }}">Quando</h2>

            <div class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="start_date" class="mb-1.5">De <span class="text-danger">*</span></x-input-label>
                    <x-text-input id="start_date" type="date" x-model="start_date" class="w-full" />
                    <p x-show="error('start_date')" x-cloak class="{{ $err }}" x-text="error('start_date')" role="alert"></p>
                </div>
                <div>
                    <x-input-label for="end_date" class="mb-1.5">Até</x-input-label>
                    <x-text-input id="end_date" type="date" x-model="end_date" x-bind:min="start_date" class="w-full" />
                    <div class="mt-1.5 flex flex-wrap gap-1">
                        <button type="button" class="{{ $ghost }}" x-on:click="oneDay()">Só neste dia</button>
                        <button type="button" class="{{ $ghost }}" x-on:click="end_date = ''">Sem data final</button>
                    </div>
                    <p x-show="error('end_date')" x-cloak class="{{ $err }}" x-text="error('end_date')" role="alert"></p>
                </div>
            </div>

            <fieldset class="mt-6">
                <legend class="mb-2 flex w-full flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-ink">Dias da semana <span class="text-danger">*</span></span>
                    <span class="flex flex-wrap gap-1">
                        <button type="button" class="{{ $ghost }}" x-on:click="setDays([1,2,3,4,5,6,7])" :aria-pressed="daysAre([1,2,3,4,5,6,7])">Todos</button>
                        <button type="button" class="{{ $ghost }}" x-on:click="setDays([2,3,4,5,6])" :aria-pressed="daysAre([2,3,4,5,6])">Seg a sex</button>
                        <button type="button" class="{{ $ghost }}" x-on:click="setDays([1,7])" :aria-pressed="daysAre([1,7])">Fim de semana</button>
                    </span>
                </legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($weekOrder as $id)
                        <button type="button" class="{{ $chip }} min-w-[3.5rem] justify-center"
                                x-on:click="toggle('weekdays', {{ $id }})"
                                :aria-pressed="weekdays.includes({{ $id }}) ? 'true' : 'false'"
                                :class="weekdays.includes({{ $id }}) ? @js($chipOn) : @js($chipOff)">{{ $days[$id] }}</button>
                    @endforeach
                </div>
                <p x-show="error('weekdays')" x-cloak class="{{ $err }}" x-text="error('weekdays')" role="alert"></p>
            </fieldset>

            <div class="mt-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-ink">Horário</span>
                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-semibold text-ink">
                        <input type="checkbox" x-model="all_day" class="rounded border-line-strong text-grena focus:ring-grena-tint">
                        O dia inteiro
                    </label>
                </div>
                <div x-show="!all_day" class="mt-2 grid grid-cols-2 gap-5">
                    <div>
                        <x-input-label for="start_time" value="Das" class="mb-1.5" />
                        <x-text-input id="start_time" type="time" x-model="start_time" class="w-full" />
                        <p x-show="error('start_time')" x-cloak class="{{ $err }}" x-text="error('start_time')" role="alert"></p>
                    </div>
                    <div>
                        <x-input-label for="end_time" value="Às" class="mb-1.5" />
                        <x-text-input id="end_time" type="time" x-model="end_time" class="w-full" />
                        <p x-show="error('end_time')" x-cloak class="{{ $err }}" x-text="error('end_time')" role="alert"></p>
                    </div>
                </div>
                <p x-show="all_day" x-cloak class="{{ $hint }}">Vale de 00:00 a 23:59 de cada dia marcado.</p>
            </div>
        </section>

        {{-- 3. Quadras --}}
        <section class="{{ $section }}" aria-labelledby="regra-quadras">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="regra-quadras" class="{{ $h }}">Quadras <span class="text-danger">*</span></h2>
                <button type="button" class="{{ $ghost }}" x-on:click="toggleAllPlaces()" x-text="allPlacesOn ? 'Desmarcar todas' : 'Marcar todas'"></button>
            </div>
            @if ($places->isEmpty())
                <p class="mt-3 text-sm text-ink-2">Esta modalidade ainda não tem quadras. Cadastre uma antes de criar regras.</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2">
                <template x-for="place in allPlaces" :key="place.id">
                    <button type="button" class="{{ $chip }}"
                            x-on:click="toggle('places', place.id)"
                            :aria-pressed="places.includes(place.id) ? 'true' : 'false'"
                            :class="places.includes(place.id) ? @js($chipOn) : @js($chipOff)">
                        <span x-text="place.name"></span>
                        <span x-show="!place.active" class="text-xs font-medium opacity-80">(inativa)</span>
                        <span x-show="place.contactor" :title="'Luz: ' + place.contactor" aria-hidden="true"><x-icon name="bulb" class="h-3.5 w-3.5" /></span>
                    </button>
                </template>
            </div>
            <p class="{{ $hint }}"><x-icon name="bulb" class="inline h-3.5 w-3.5 align-[-2px]" /> = quadra com luz no Home Assistant.</p>
            <p x-show="error('places')" x-cloak class="{{ $err }}" x-text="error('places')" role="alert"></p>
        </section>

        {{-- 4. Luzes (só no bloqueio) --}}
        <section x-show="isExclude" x-cloak class="{{ $section }}" aria-labelledby="regra-luz">
            <h2 id="regra-luz" class="{{ $h }} flex items-center gap-2"><x-icon name="bulb" class="h-5 w-5 text-warn" /> Luzes das quadras</h2>

            {{-- Pode mexer na luz e há quadra com luz: a pergunta. --}}
            <div x-show="asksLights">
                <p class="mt-1 text-sm text-ink-2">Bloqueio costuma ser evento, e evento precisa de luz. Acender as luzes durante o bloqueio?</p>
                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Acender as luzes">
                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4 transition"
                           :class="lights === true ? 'border-ok bg-ok-soft' : 'border-line hover:border-line-strong'">
                        <input type="radio" name="lights" :checked="lights === true" x-on:change="lights = true" class="mt-1 border-line-strong text-ok focus:ring-grena-tint">
                        <span>
                            <span class="font-bold text-ink">Sim, acender</span>
                            <span class="mt-0.5 block text-sm text-ink-2">O Lara cria um agendamento no Home Assistant com as mesmas datas e dias.</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4 transition"
                           :class="lights === false ? 'border-ink-3 bg-subtle' : 'border-line hover:border-line-strong'">
                        <input type="radio" name="lights" :checked="lights === false" x-on:change="lights = false" class="mt-1 border-line-strong text-ink focus:ring-grena-tint">
                        <span>
                            <span class="font-bold text-ink">Não</span>
                            <span class="mt-0.5 block text-sm text-ink-2">A luz continua seguindo só as reservas e os agendamentos.</span>
                        </span>
                    </label>
                </div>
                <p x-show="error('lights')" x-cloak class="{{ $err }}" x-text="error('lights')" role="alert"></p>

                <div x-show="lights === true" x-cloak class="mt-5 rounded-2xl bg-subtle p-4">
                    {{-- Bloqueio com horário: igual a ele ou estendida (acende antes / apaga depois). Estado só por aria-pressed. --}}
                    <div x-show="lightsFollowBlock">
                        <p class="text-sm font-semibold text-ink">Horário da luz</p>
                        <div class="mt-2 inline-flex flex-wrap gap-1 rounded-full bg-surface p-1 shadow-sm" role="group" aria-label="Horário da luz">
                            @foreach (['same' => 'Mesmo horário do bloqueio', 'extend' => 'Estender a luz'] as $mode => $label)
                                <button type="button" x-on:click="setLightsMode('{{ $mode }}')"
                                        :aria-pressed="lightsMode === '{{ $mode }}' ? 'true' : 'false'"
                                        class="inline-flex h-9 items-center rounded-full px-4 text-sm font-bold text-ink-2 transition hover:text-ink aria-pressed:bg-grena aria-pressed:text-white aria-pressed:hover:text-white">{{ $label }}</button>
                            @endforeach
                        </div>
                        <p x-show="lightsMode === 'same'" class="mt-3 text-sm text-ink-2">
                            Acende às <b class="text-ink" x-text="lights_on"></b> e apaga às <b class="text-ink" x-text="lights_off"></b>, junto com o bloqueio.
                        </p>
                    </div>

                    <div x-show="!lightsFollowBlock || lightsMode === 'extend'" :class="lightsFollowBlock ? 'mt-4' : ''">
                        <div x-show="lightsFollowBlock" class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <p class="mb-1.5 text-sm font-semibold text-ink">Acender antes do início</p>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="m in lightSteps" :key="'b' + m">
                                        <button type="button" class="{{ $chipSm }}" x-on:click="setBefore(m)"
                                                :aria-pressed="lightsBefore === m ? 'true' : 'false'"
                                                :class="lightsBefore === m ? @js($chipOn) : @js($chipOff)" x-text="stepLabel(m)"></button>
                                    </template>
                                </div>
                            </div>
                            <div>
                                <p class="mb-1.5 text-sm font-semibold text-ink">Apagar depois do fim</p>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="m in lightSteps" :key="'a' + m">
                                        <button type="button" class="{{ $chipSm }}" x-on:click="setAfter(m)"
                                                :aria-pressed="lightsAfter === m ? 'true' : 'false'"
                                                :class="lightsAfter === m ? @js($chipOn) : @js($chipOff)" x-text="stepLabel(m)"></button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    <div class="grid grid-cols-2 gap-5">
                        <div>
                            <x-input-label for="lights_on" value="Acender às" class="mb-1.5" />
                            <x-text-input id="lights_on" type="time" x-model="lights_on" class="w-full" />
                            <p x-show="error('lights_on')" x-cloak class="{{ $err }}" x-text="error('lights_on')" role="alert"></p>
                        </div>
                        <div>
                            <x-input-label for="lights_off" value="Apagar às" class="mb-1.5" />
                            <x-text-input id="lights_off" type="time" x-model="lights_off" class="w-full" />
                            <p x-show="error('lights_off')" x-cloak class="{{ $err }}" x-text="error('lights_off')" role="alert"></p>
                        </div>
                    </div>
                    <p class="{{ $hint }}">
                        <span x-show="lightsFollowBlock">Use os atalhos ou escolha a hora exata, por exemplo: bloqueio das 18:00 às 20:00, luz das 17:00 às 20:15.</span>
                        <span x-show="!lightsFollowBlock">Bloqueio do dia inteiro: diga em que hora a luz acende e apaga.</span>
                        Apagar depois da meia-noite vale para a madrugada seguinte.
                    </p>
                    <p x-show="lightsMode === 'extend' && lightsExtraText" class="mt-2 text-sm text-ink-2">Luz <span x-text="lightsExtraText"></span>.</p>
                    </div>
                    <p class="mt-3 text-sm text-ink-2">
                        Acende: <b class="text-ink" x-text="lightNames.join(', ')"></b>.
                        <span x-show="darkPlaces.length">Sem luz no Home Assistant: <span x-text="darkPlaces.map(p => p.name).join(', ')"></span>.</span>
                    </p>
                </div>
            </div>

            {{-- Pode mexer na luz, mas nenhuma quadra marcada tem luz. --}}
            <p x-show="canLights && !litPlaces.length" class="mt-2 text-sm text-ink-2">
                Nenhuma das quadras marcadas tem luz cadastrada no Home Assistant, então não há o que acender.
            </p>

            {{-- Sem permissão de luz. --}}
            <div x-show="!canLights" class="mt-2 text-sm text-ink-2">
                <p x-show="existingLights">
                    Este bloqueio acende as luzes pelo agendamento <b class="text-ink" x-text="existingLights?.name"></b>
                    (<span x-text="existingLights?.window"></span>). Ele acompanha as datas, os dias e as quadras desta regra.
                    Para mudar o horário da luz ou desligar, peça a quem tem a permissão de luz.
                </p>
                <p x-show="!existingLights">
                    Para acender as luzes junto com o bloqueio, peça a quem tem a permissão do Home Assistant ou de luz da agenda.
                </p>
            </div>
        </section>
    </div>

    {{-- Resumo e salvar --}}
    <aside class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card lg:sticky lg:top-6">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-ink-3">Resumo</p>
            <p class="mt-2 text-[15px] leading-relaxed text-ink" x-text="summary"></p>
            <p x-show="lightsText" x-cloak class="mt-2 flex gap-1.5 text-sm text-ink-2">
                <x-icon name="bulb" class="mt-0.5 h-4 w-4 shrink-0 text-warn" /><span x-text="lightsText"></span>
            </p>
        </div>

        <div x-ref="errors" x-show="errorList.length" x-cloak class="rounded-2xl bg-danger-soft px-4 py-3 text-sm font-medium text-danger" role="alert">
            <p x-show="error('general')" x-text="error('general')"></p>
            <p x-show="!error('general')">Confira os campos marcados.</p>
            <p x-show="error('lights') && !asksLights" x-text="error('lights')"></p>
        </div>

        <x-primary-button type="submit" class="w-full justify-center" x-bind:disabled="saving">
            <span x-text="saving ? 'Salvando…' : @js($rule ? 'Salvar alterações' : 'Criar regra')"></span>
        </x-primary-button>
        <a href="{{ route('place-group.show', $group->id) }}#regras" class="text-center text-sm font-semibold text-ink-2 hover:text-ink">Cancelar</a>
    </aside>
</form>

{{--
    Liberação rápida de funcionário (23/12/2026). Uma janela só por tela:
    qualquer botão abre com

        window.dispatchEvent(new CustomEvent('quick-release', {detail: {companyId, workerId, name, companyName}}))

    e, ao salvar, a tela recebe o evento `quick-release:done`
    ({companyId, workerId, allowed, message}) para trocar o selo de acesso sem
    recarregar. Cria uma regra individual de inclusão
    (CompanyAccessRulesController::quickRelease).
--}}
@php
    $quickUrl = route('company.worker.rules.quick', ['company' => '__C__', 'worker' => '__W__']);
    $fieldCls = 'block w-full rounded-xl border border-line-strong bg-surface px-3 py-2 text-ink transition focus:border-grena focus:ring-4 focus:ring-grena-tint';
    $opt = 'flex cursor-pointer items-center justify-center rounded-xl border-2 px-3 py-2.5 text-sm font-bold transition';
    // Locais de acesso (24/12/2026): um botão por local; o servidor fecha
    // pela inclusão (Parque → Clube) e a mensagem diz onde ficou liberado.
    $quickAreas = app(\App\Services\Access\AccessAreas::class)->options();
@endphp

<script>
    window.quickRelease = window.quickRelease || function (urlTemplate) {
        const iso = d => d.toISOString().slice(0, 10);
        return {
            open: false, saving: false, errors: {}, toast: '', toastOk: true,
            worker: {}, period: 'today', start_date: '', end_date: '',
            withHours: false, start_time: '', end_time: '', description: '', area: 'clube',
            get today() { return iso(new Date(Date.now() - new Date().getTimezoneOffset() * 60000)); },

            show(detail) {
                this.worker = detail || {};
                this.period = 'today';
                this.start_date = this.today; this.end_date = this.today;
                this.withHours = false; this.start_time = ''; this.end_time = '';
                this.description = ''; this.errors = {}; this.saving = false; this.area = 'clube';
                this.open = true;
                this.$nextTick(() => this.$refs.first?.focus());
            },
            close() { if (!this.saving) this.open = false; },
            error(f) { const v = this.errors[f]; return v ? [].concat(v)[0] : ''; },

            async submit() {
                if (this.saving) return;
                this.saving = true; this.errors = {};
                const url = urlTemplate.replace('__C__', this.worker.companyId).replace('__W__', this.worker.workerId);
                const body = {
                    period: this.period, start_date: this.start_date, end_date: this.end_date,
                    start_time: this.withHours ? this.start_time : null,
                    end_time: this.withHours ? this.end_time : null,
                    description: this.description || null,
                    access_areas: [this.area],
                };
                try {
                    const r = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json', 'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify(body),
                    });
                    const data = await r.json().catch(() => ({}));
                    if (r.ok && data.ok) {
                        this.saving = false;
                        this.open = false;
                        this.flash(data.message, !data.message.includes('Atenção'));
                        window.dispatchEvent(new CustomEvent('quick-release:done', {detail: {
                            companyId: data.company_id, workerId: data.worker_id, allowed: data.allowed, message: data.message,
                        }}));
                        return;
                    }
                    this.errors = data.errors || {general: [data.message || 'Não foi possível liberar. Tente de novo.']};
                } catch (e) {
                    this.errors = {general: ['Sem conexão com o Lara. Tente de novo.']};
                }
                this.saving = false;
            },
            flash(message, ok) {
                this.toast = message; this.toastOk = ok;
                clearTimeout(this._t);
                this._t = setTimeout(() => this.toast = '', ok ? 5000 : 9000);
            },
        };
    };
</script>

<div x-data="quickRelease(@js($quickUrl))" x-on:quick-release.window="show($event.detail)" x-on:keydown.escape.window="close()">
    {{-- Janela --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="qr-title">
        <div class="absolute inset-0 bg-black/40" x-on:click="close()" aria-hidden="true"></div>

        <form x-on:submit.prevent="submit" novalidate
              x-show="open" x-transition.opacity.duration.150ms
              class="relative w-full max-w-md rounded-card bg-surface p-5 shadow-pop sm:p-6">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-wider text-ink-3">Liberação rápida</p>
                    <h2 id="qr-title" class="mt-1 truncate font-display text-lg font-semibold text-ink" x-text="worker.name"></h2>
                    <p class="truncate text-sm text-ink-2" x-text="worker.companyName"></p>
                </div>
                <button type="button" x-on:click="close()" class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-ink-3 hover:bg-subtle hover:text-ink" aria-label="Fechar">
                    <x-icon name="x" class="h-4 w-4" />
                </button>
            </div>

            <fieldset class="mt-5">
                <legend class="mb-2 text-sm font-semibold text-ink">Quando</legend>
                <div class="grid grid-cols-3 gap-2" role="radiogroup">
                    <label class="{{ $opt }}" :class="period === 'today' ? 'border-grena bg-grena-tint text-grena-ink' : 'border-line text-ink-2 hover:border-line-strong'">
                        <input type="radio" class="sr-only" value="today" x-model="period" x-ref="first"> Hoje
                    </label>
                    <label class="{{ $opt }}" :class="period === 'tomorrow' ? 'border-grena bg-grena-tint text-grena-ink' : 'border-line text-ink-2 hover:border-line-strong'">
                        <input type="radio" class="sr-only" value="tomorrow" x-model="period"> Amanhã
                    </label>
                    <label class="{{ $opt }}" :class="period === 'range' ? 'border-grena bg-grena-tint text-grena-ink' : 'border-line text-ink-2 hover:border-line-strong'">
                        <input type="radio" class="sr-only" value="range" x-model="period"> Período
                    </label>
                </div>
                <p class="mt-1.5 text-sm font-medium text-danger" x-show="error('period')" x-text="error('period')"></p>
            </fieldset>

            <div x-show="period === 'range'" x-cloak class="mt-4 grid grid-cols-2 gap-3">
                <div>
                    <label for="qr-start" class="mb-1 block text-sm font-semibold text-ink">De</label>
                    <input id="qr-start" type="date" x-model="start_date" :min="today" class="{{ $fieldCls }}">
                    <p class="mt-1 text-xs font-medium text-danger" x-show="error('start_date')" x-text="error('start_date')"></p>
                </div>
                <div>
                    <label for="qr-end" class="mb-1 block text-sm font-semibold text-ink">Até</label>
                    <input id="qr-end" type="date" x-model="end_date" :min="start_date" class="{{ $fieldCls }}">
                    <p class="mt-1 text-xs font-medium text-danger" x-show="error('end_date')" x-text="error('end_date')"></p>
                </div>
            </div>

            @if(count($quickAreas) > 1)
            <fieldset class="mt-4">
                <legend class="mb-2 text-sm font-semibold text-ink">Onde</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach($quickAreas as $qa)
                        <button type="button" x-on:click="area = @js($qa['code'])" :aria-pressed="area === @js($qa['code']) ? 'true' : 'false'"
                                class="{{ $opt }} border-line text-ink-2 hover:border-line-strong aria-pressed:border-grena aria-pressed:bg-grena-tint aria-pressed:text-grena">
                            {{ $qa['includes'] === [] ? $qa['name'] : collect($quickAreas)->whereIn('code', $qa['includes'])->pluck('name')->push($qa['name'])->implode(' + ') }}
                        </button>
                    @endforeach
                </div>
                <p class="mt-1 text-xs font-medium text-danger" x-show="error('access_areas') || error('access_areas.0')" x-text="error('access_areas') || error('access_areas.0')"></p>
            </fieldset>
            @endif

            <label class="mt-4 flex cursor-pointer items-center gap-2 text-sm font-semibold text-ink">
                <input type="checkbox" x-model="withHours" class="rounded border-line-strong text-grena focus:ring-grena-tint">
                Só em um horário
            </label>
            <div x-show="withHours" x-cloak class="mt-2">
                <div class="grid grid-cols-2 gap-3">
                    <input type="time" x-model="start_time" aria-label="Das" class="{{ $fieldCls }}">
                    <input type="time" x-model="end_time" aria-label="Às" class="{{ $fieldCls }}">
                </div>
                <p class="mt-1 text-xs font-medium text-danger" x-show="error('start_time') || error('end_time')" x-text="error('start_time') || error('end_time')"></p>
                <p class="mt-1.5 text-xs text-ink-3">Enquanto a liberação vale, as regras da empresa não contam para este funcionário: fora desse horário, ele fica bloqueado naquele dia.</p>
            </div>
            <p x-show="!withHours" class="mt-1.5 text-xs text-ink-3">O dia inteiro, de 00:00 a 23:59.</p>

            <div class="mt-4">
                <label for="qr-desc" class="mb-1 block text-sm font-semibold text-ink">Observação <span class="font-normal text-ink-3">(opcional)</span></label>
                <input id="qr-desc" type="text" maxlength="500" x-model="description" placeholder="Ex.: conserto do portão" class="{{ $fieldCls }}">
                <p class="mt-1 text-xs font-medium text-danger" x-show="error('description')" x-text="error('description')"></p>
            </div>

            <p x-show="error('general')" x-cloak class="mt-4 rounded-xl bg-danger-soft px-3 py-2 text-sm font-medium text-danger" x-text="error('general')" role="alert"></p>

            <div class="mt-5 flex items-center justify-end gap-2">
                <x-secondary-button type="button" x-on:click="close()">Cancelar</x-secondary-button>
                <x-primary-button type="submit" x-bind:disabled="saving">
                    <x-icon name="check" class="h-4 w-4" /> <span x-text="saving ? 'Liberando…' : 'Liberar'"></span>
                </x-primary-button>
            </div>
        </form>
    </div>

    {{-- Aviso depois de salvar --}}
    <div x-show="toast" x-cloak x-transition.opacity role="status" aria-live="polite"
         class="fixed bottom-5 left-1/2 z-50 w-[min(92vw,32rem)] -translate-x-1/2 rounded-2xl px-4 py-3 text-sm font-semibold shadow-pop"
         :class="toastOk ? 'bg-ok text-white dark:text-canvas' : 'bg-warn-soft text-warn ring-1 ring-warn/40'">
        <span x-text="toast"></span>
    </div>
</div>

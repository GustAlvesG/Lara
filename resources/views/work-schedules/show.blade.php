{{--
    A escala de um setor num mês: grade funcionário × dia. Cada célula é o
    turno do dia (vazio = folga). A cada mudança, a grade vai ao servidor
    (work-schedules.validate) e volta com os bloqueios e avisos — a mesma
    conferência da publicação (ScheduleValidator). Salvar grava o rascunho;
    publicar congela uma versão.
--}}
@php
    use App\Models\Employee;
    use App\Services\WorkSchedule\Fmt;

    $weekdays = ['', 'S', 'T', 'Q', 'Q', 'S', 'S', 'D'];
    $statusKind = ['draft' => 'off', 'published' => 'ok', 'changed' => 'warn'];
    $flags = $result->cellFlags();
    $names = $employees->mapWithKeys(fn ($e) => [$e->id => $e->name])->all();
    $issuesByEmployee = collect($result->issues)->groupBy(fn ($i) => $i->employeeId);
    $editable = $canEdit && $shifts->isNotEmpty();
    $validateUrl = route('work-schedules.validate', $schedule);
@endphp

<x-app-layout :bootstrap-grid="false">
    <style>
        .ws-grid th, .ws-grid td { white-space: nowrap; }
        .ws-grid .ws-sticky { position: sticky; left: 0; z-index: 1; background: rgb(var(--surface)); }
        .ws-grid .ws-off { background: rgb(var(--subtle)); }
        .ws-grid .ws-holiday { background: rgb(var(--warn-soft)); }
        .ws-cell { width: 3.4rem; height: 2rem; padding: 0 .25rem; border-radius: .5rem; border: 1px solid rgb(var(--line)); background: rgb(var(--surface)); color: rgb(var(--ink)); font-size: .75rem; text-align: center; }
        .ws-cell.ws-work { font-weight: 700; }
        .ws-flag-block { outline: 2px solid rgb(var(--danger)); outline-offset: 1px; }
        .ws-flag-warn { outline: 2px solid rgb(var(--warn)); outline-offset: 1px; }
        .ws-absence { box-shadow: inset 0 -3px 0 rgb(var(--warn)); }
    </style>

    <x-page wide>
        <x-page-title :title="'Escala — ' . $schedule->sector->name" :back="route('work-schedules.index', ['mes' => $schedule->monthStart()->format('Y-m')])">
            {{ $schedule->monthLabel() }} ·
            <x-pill :kind="$statusKind[$schedule->status] ?? 'off'">{{ $schedule->statusLabel() }}</x-pill>
            @if ($schedule->current_version > 0)
                <span class="text-sm text-ink-3">· versão publicada: {{ $schedule->current_version }}</span>
            @endif
            @if ($canEdit)
                <x-slot:actions>
                    <x-secondary-button-a href="{{ route('work-schedules.shifts.index', ['sector_id' => $schedule->sector_id, 'voltar' => route('work-schedules.show', $schedule, false)]) }}"><x-icon name="clock" /> Turnos do setor</x-secondary-button-a>
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')

        <section class="rounded-card bg-surface p-5 text-sm text-ink-2 shadow-card sm:px-6">
            <p>
                <strong class="text-ink">5x2:</strong> até {{ Fmt::hours($limits->dailyMinutes) }} de trabalho por dia (mais {{ Fmt::hours($limits->breakMinutes) }} de intervalo, descontado sozinho),
                até {{ Fmt::hours($limits->weeklyMinutes) }} de segunda a domingo e {{ $limits->restDaysPerWeek }} folgas na semana.
                <strong class="text-ink">12x36:</strong> plantão de até 12h e 36h de descanso depois dele.
                <strong class="text-ink">Todos:</strong> 11h de descanso entre um dia e outro, no máximo 6 dias seguidos e, para funcionárias, 2 domingos de folga no mês.
            </p>
            @if ($shifts->isNotEmpty())
                <p class="mt-2">
                    <strong class="text-ink">Turnos:</strong>
                    @foreach ($shifts as $shift)
                        <span class="mr-3"><span class="font-mono font-bold text-ink">{{ $shift->code }}</span> {{ $shift->name }} {{ $shift->describe($limits->breakMinutes) }}@unless ($shift->active) (inativo)@endunless</span>
                    @endforeach
                </p>
            @endif
            <p class="mt-2 text-xs text-ink-3">
                Célula vazia = folga. Contorno vermelho = bloqueio (não publica); amarelo = aviso (publica com justificativa). Traço amarelo embaixo = férias ou afastamento registrado pelo RH. Fundo cinza = fim de semana; amarelo claro = feriado.
            </p>
        </section>

        @if ($shifts->isEmpty())
            <x-empty-state icon="clock">
                Este setor ainda não tem turnos. Cadastre a entrada e a saída de cada turno antes de montar a escala.
                @if ($canEdit)
                    <a href="{{ route('work-schedules.shifts.index', ['sector_id' => $schedule->sector_id, 'voltar' => route('work-schedules.show', $schedule, false)]) }}" class="font-bold text-grena-ink hover:underline">Cadastrar turnos</a>.
                @endif
            </x-empty-state>
        @endif

        @if ($employees->isEmpty())
            <x-empty-state icon="users">Nenhum funcionário deste setor está empregado neste mês.</x-empty-state>
        @else
            <form method="POST" action="{{ route('work-schedules.save', $schedule) }}" id="ws-form" class="overflow-hidden rounded-card bg-surface shadow-card">
                @csrf
                @method('PUT')

                <div class="overflow-x-auto">
                    <table class="ws-grid min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-line">
                                <th class="ws-sticky px-4 py-2 text-left text-xs font-bold text-ink-3">Funcionário</th>
                                @foreach ($days as $day)
                                    @php $date = $day->toDateString(); @endphp
                                    <th class="px-1 py-2 text-center text-xs font-bold text-ink-3 {{ isset($holidays[$date]) ? 'ws-holiday' : ($day->isWeekend() ? 'ws-off' : '') }}"
                                        @isset($holidays[$date]) title="{{ $holidays[$date] }}" @endisset>
                                        {{ $day->format('d') }}<br><span class="font-normal">{{ $weekdays[$day->dayOfWeekIso] }}</span>
                                    </th>
                                @endforeach
                                <th class="px-4 py-2 text-right text-xs font-bold text-ink-3">Mês</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($employees as $employee)
                                @php $profile = \App\Services\WorkSchedule\EmployeeProfile::fromEmployee($employee); @endphp
                                <tr class="border-b border-line last:border-0">
                                    <td class="ws-sticky px-4 py-2 align-top">
                                        <div class="font-semibold text-ink">{{ $employee->name }}</div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1 text-xs text-ink-3">
                                            <span class="font-mono">{{ $employee->employee_code }}</span> ·
                                            {{ Employee::WORK_MODELS[$employee->work_model] ?? 'sem modelo' }} ·
                                            {{ Employee::SEXES[$employee->sex] ?? 'sem sexo' }}
                                        </div>
                                        @if ($editable)
                                            <details class="mt-1 text-xs">
                                                <summary class="cursor-pointer font-bold text-grena-ink">Aplicar padrão</summary>
                                                <div class="mt-2 grid gap-2 rounded-xl border border-line p-3" data-pattern-form>
                                                    <input type="hidden" name="employee_id" value="{{ $employee->id }}" form="ws-pattern-{{ $employee->id }}">
                                                    <label class="grid gap-1">Padrão
                                                        <select name="pattern" class="ws-cell" style="width:auto" form="ws-pattern-{{ $employee->id }}" data-pattern-select>
                                                            @foreach (Employee::WORK_MODELS as $value => $label)
                                                                <option value="{{ $value }}" @selected(($employee->work_model ?? Employee::MODEL_5X2) === $value)>{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <label class="grid gap-1">Turno
                                                        <select name="work_shift_id" class="ws-cell" style="width:auto" form="ws-pattern-{{ $employee->id }}">
                                                            @foreach ($shifts->where('active', true) as $shift)
                                                                <option value="{{ $shift->id }}">{{ $shift->code }} — {{ $shift->name }} ({{ $shift->start_time }}–{{ $shift->end_time }})</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <fieldset data-pattern-part="5x2">
                                                        <legend>Folgas na semana (marque 2)</legend>
                                                        @foreach ([1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'] as $iso => $label)
                                                            <label class="mr-2 inline-flex items-center gap-1">
                                                                <input type="checkbox" name="off_weekdays[]" value="{{ $iso }}" form="ws-pattern-{{ $employee->id }}" @checked(in_array($iso, [6, 7], true))> {{ $label }}
                                                            </label>
                                                        @endforeach
                                                    </fieldset>
                                                    <label class="grid gap-1" data-pattern-part="12x36">Primeiro plantão
                                                        <input type="date" name="first_day" class="ws-cell" style="width:auto" form="ws-pattern-{{ $employee->id }}"
                                                            min="{{ $schedule->monthStart()->toDateString() }}" max="{{ $schedule->monthEnd()->toDateString() }}"
                                                            value="{{ $schedule->monthStart()->toDateString() }}">
                                                    </label>
                                                    <p class="text-ink-3">Troca todos os dias dele no mês. Férias, afastamento e dias fora do contrato ficam de folga.</p>
                                                    <button type="submit" form="ws-pattern-{{ $employee->id }}" class="justify-self-start rounded-full bg-grena px-3 py-1 font-bold text-white">Aplicar</button>
                                                </div>
                                            </details>
                                        @endif
                                    </td>
                                    @foreach ($days as $day)
                                        @php
                                            $date = $day->toDateString();
                                            $entry = $entries[$employee->id][$date] ?? null;
                                            $flag = $flags[$employee->id][$date] ?? null;
                                            $absence = $profile->absenceOn($date);
                                            $classes = trim(($flag ? "ws-flag-{$flag} " : '') . ($absence ? 'ws-absence ' : '') . ($entry ? 'ws-work' : ''));
                                            $title = $absence ? $absence['label'] . ' (RH)' : '';
                                        @endphp
                                        <td class="px-0.5 py-1 text-center {{ isset($holidays[$date]) ? 'ws-holiday' : ($day->isWeekend() ? 'ws-off' : '') }}">
                                            @if ($editable)
                                                <select name="cells[{{ $employee->id }}][{{ $date }}]" class="ws-cell {{ $classes }}"
                                                        data-employee="{{ $employee->id }}" data-date="{{ $date }}" data-absence="{{ $absence ? 1 : 0 }}"
                                                        title="{{ $title }}" aria-label="{{ $employee->name }}, {{ $day->format('d/m') }}">
                                                    <option value="">—</option>
                                                    @foreach ($shifts as $shift)
                                                        <option value="{{ $shift->id }}" @selected($entry && (int) $entry->work_shift_id === $shift->id)>{{ $shift->code }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <span class="ws-cell inline-grid place-items-center {{ $classes }}" title="{{ $entry ? $entry->start_time . '–' . $entry->end_time : 'Folga' }}{{ $title ? ' · ' . $title : '' }}">
                                                    {{ $entry ? ($shifts->firstWhere('id', $entry->work_shift_id)?->code ?? $entry->start_time) : '—' }}
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="px-4 py-2 text-right text-xs text-ink-2">
                                        <span class="font-bold text-ink">{{ Fmt::hours($totals[$employee->id]['minutes']) }}</span><br>
                                        {{ $totals[$employee->id]['days'] }} dia(s)
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($editable)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line p-5 sm:px-6">
                        <p class="text-sm text-ink-2" id="ws-dirty-note">A conferência acontece enquanto você monta. <strong>Salvar</strong> grava o rascunho; os funcionários só veem a escala publicada.</p>
                        <x-primary-button><x-icon name="check" /> Salvar</x-primary-button>
                    </div>
                @endif
            </form>

            {{-- Formulários do "Aplicar padrão", fora da grade (form não aninha). --}}
            @if ($editable)
                @foreach ($employees as $employee)
                    <form method="POST" action="{{ route('work-schedules.pattern', $schedule) }}" id="ws-pattern-{{ $employee->id }}" data-pattern-submit>@csrf</form>
                @endforeach
            @endif
        @endif

        <section class="rounded-card bg-surface p-5 shadow-card sm:px-6" id="ws-issues" aria-live="polite">
            @include('work-schedules.partials.issues', ['result' => $result, 'names' => $names])
        </section>

        @if ($canPublish && $employees->isNotEmpty())
            <form method="POST" action="{{ route('work-schedules.publish', $schedule) }}" class="rounded-card bg-surface p-5 shadow-card sm:px-6" id="ws-publish">
                @csrf
                <h3 class="font-display text-base font-semibold text-ink">Publicar</h3>
                <p class="mt-1 text-sm text-ink-2">
                    Publicar congela esta escala numa versão (com PDF) e avisa os funcionários que têm usuário no Lara. Com bloqueio, não publica.
                </p>

                @if ($result->warnings() !== [])
                    <div class="mt-4">
                        <x-input-label for="justification" class="mb-1.5">Justificativa dos avisos <span class="text-danger">*</span></x-input-label>
                        <textarea name="justification" id="justification" rows="2" maxlength="2000" class="w-full rounded-xl border border-line-strong bg-surface p-3 text-ink"
                                  placeholder="Por que a escala segue assim (ex.: férias remarcadas com o RH; feriado será pago em dobro).">{{ old('justification') }}</textarea>
                    </div>
                @endif

                @if ($schedule->current_version > 0)
                    <div class="mt-4">
                        <x-input-label for="change_reason" class="mb-1.5">Motivo da alteração <span class="text-danger">*</span></x-input-label>
                        <textarea name="change_reason" id="change_reason" rows="2" maxlength="2000" class="w-full rounded-xl border border-line-strong bg-surface p-3 text-ink"
                                  placeholder="O que mudou desde a versão {{ $schedule->current_version }} e por quê.">{{ old('change_reason') }}</textarea>
                    </div>
                @endif

                <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                    <span class="text-sm text-ink-3" id="ws-publish-note">
                        @if (!$result->canPublish())
                            Corrija os bloqueios para publicar.
                        @elseif ($schedule->status === \App\Models\WorkSchedule\WorkSchedule::STATUS_PUBLISHED)
                            Nada mudou desde a última publicação.
                        @endif
                    </span>
                    <x-primary-button id="ws-publish-button" :disabled="!$result->canPublish() || $schedule->status === \App\Models\WorkSchedule\WorkSchedule::STATUS_PUBLISHED">
                        <x-icon name="check" /> Publicar
                    </x-primary-button>
                </div>
            </form>
        @endif

        @if ($versions->isNotEmpty())
            <section class="overflow-hidden rounded-card bg-surface shadow-card">
                <h3 class="border-b border-line p-5 font-display text-base font-semibold text-ink sm:px-6">Versões publicadas</h3>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($versions as $version)
                        <li class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-6">
                            <div>
                                <span class="font-bold text-ink">Versão {{ $version->version }}</span>
                                <span class="text-ink-2">· {{ $version->published_at->format('d/m/Y H:i') }} por {{ $version->publisher?->name ?? '—' }}</span>
                                @if ($version->change_reason)
                                    <p class="text-ink-2">Motivo: {{ $version->change_reason }}</p>
                                @endif
                                @if ($version->justification)
                                    <p class="text-ink-3">Justificativa dos avisos: {{ $version->justification }}</p>
                                @endif
                            </div>
                            <div class="flex gap-2">
                                <x-secondary-button-a size="sm" href="{{ route('work-schedules.versions.show', [$schedule, $version]) }}"><x-icon name="eye" /> Ver</x-secondary-button-a>
                                <x-secondary-button-a size="sm" href="{{ route('work-schedules.versions.pdf', [$schedule, $version]) }}"><x-icon name="download" /> PDF</x-secondary-button-a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </x-page>

    @if ($editable && $employees->isNotEmpty())
        <script>
            (function () {
                const form = document.getElementById('ws-form');
                const issues = document.getElementById('ws-issues');
                const publishButton = document.getElementById('ws-publish-button');
                const publishNote = document.getElementById('ws-publish-note');
                const names = {{ \Illuminate\Support\Js::from((object) $names) }};
                const validateUrl = {{ \Illuminate\Support\Js::from($validateUrl) }};
                const csrf = document.querySelector('meta[name="csrf-token"]').content;
                let dirty = false;
                let timer = null;

                const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

                function render(data) {
                    form.querySelectorAll('select[data-employee]').forEach((select) => {
                        select.classList.remove('ws-flag-block', 'ws-flag-warn');
                        select.classList.toggle('ws-work', select.value !== '');
                        const flag = (data.cells[select.dataset.employee] || {})[select.dataset.date];
                        if (flag) select.classList.add('ws-flag-' + flag);
                    });

                    const blocks = data.issues.filter((i) => i.severity === 'block');
                    const warns = data.issues.filter((i) => i.severity === 'warn');
                    const list = (items, tone) => items.map((i) =>
                        `<li class="py-1"><strong class="text-ink">${escapeHtml(names[i.employee_id] || '')}</strong>: ${escapeHtml(i.message)}</li>`).join('');

                    let html = '<h3 class="font-display text-base font-semibold text-ink">Conferência</h3>';
                    if (!data.issues.length) {
                        html += '<p class="mt-2 text-sm text-ok">Nenhum bloqueio nem aviso. A escala pode ser publicada.</p>';
                    }
                    if (blocks.length) {
                        html += `<p class="mt-3 text-sm font-bold text-danger">${blocks.length} bloqueio(s) — não publica</p><ul class="mt-1 text-sm text-ink-2">${list(blocks)}</ul>`;
                    }
                    if (warns.length) {
                        html += `<p class="mt-3 text-sm font-bold text-warn">${warns.length} aviso(s) — publica com justificativa</p><ul class="mt-1 text-sm text-ink-2">${list(warns)}</ul>`;
                    }
                    issues.innerHTML = html;
                }

                function markDirty() {
                    dirty = true;
                    if (publishButton) publishButton.disabled = true;
                    if (publishNote) publishNote.textContent = 'Salve a escala antes de publicar.';
                }

                async function validate() {
                    try {
                        const response = await fetch(validateUrl, {
                            method: 'POST',
                            body: new FormData(form),
                            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        });
                        const data = await response.json();
                        if (!response.ok) {
                            issues.innerHTML = `<p class="text-sm text-danger">${escapeHtml(data.message || 'Não foi possível conferir agora.')}</p>`;
                            return;
                        }
                        render(data);
                    } catch (e) {
                        issues.innerHTML = '<p class="text-sm text-danger">Não foi possível conferir agora. Salve para conferir.</p>';
                    }
                }

                form.addEventListener('change', (event) => {
                    if (!event.target.matches('select[data-employee]')) return;
                    markDirty();
                    clearTimeout(timer);
                    timer = setTimeout(validate, 350);
                });

                form.addEventListener('submit', () => { dirty = false; });

                window.addEventListener('beforeunload', (event) => {
                    if (dirty) { event.preventDefault(); event.returnValue = ''; }
                });

                document.querySelectorAll('form[data-pattern-submit]').forEach((patternForm) => {
                    patternForm.addEventListener('submit', (event) => {
                        if (dirty && !confirm('Há mudanças não salvas na grade. Aplicar o padrão descarta essas mudanças. Continuar?')) {
                            event.preventDefault();
                            return;
                        }
                        dirty = false;
                    });
                });

                // Mostra só a parte do padrão escolhido (folgas no 5x2, primeiro plantão no 12x36).
                document.querySelectorAll('[data-pattern-form]').forEach((box) => {
                    const select = box.querySelector('[data-pattern-select]');
                    const sync = () => box.querySelectorAll('[data-pattern-part]').forEach((part) => {
                        part.hidden = part.dataset.patternPart !== select.value;
                        part.querySelectorAll('input').forEach((input) => { input.disabled = part.hidden; });
                    });
                    select.addEventListener('change', sync);
                    sync();
                });
            })();
        </script>
    @endif
</x-app-layout>

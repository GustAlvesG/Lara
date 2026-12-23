{{--
    Cartão de uma regra de locação (23/12/2026). Na modalidade, com Editar e
    Excluir; no formulário do local (`$checkbox`), com a caixa "Vale para este
    local". A regra vale pelas datas (Vigente / Agendada / Encerrada): o
    status_id da tabela não é lido pela grade de horários.
--}}
@php
    $isExclude = $rule->isExclude();
    $phase = $rule->phase();
    $phaseKind = [
        \App\Models\ScheduleRules::PHASE_ACTIVE => ['ok', 'Vigente'],
        \App\Models\ScheduleRules::PHASE_UPCOMING => ['warn', 'Agendada'],
        \App\Models\ScheduleRules::PHASE_ENDED => ['off', 'Encerrada'],
    ][$phase];
    $lights = $rule->relationLoaded('lightingOverride') ? $rule->lightingOverride : null;
    // No formulário do local (PlaceGroupController::filterRules) `places` chega como array de arrays.
    $placeList = collect($rule->places ?? []);
    $placeNames = $placeList->map(fn ($p) => is_array($p) ? ($p['name'] ?? '') : $p->name)->filter();
    $lightWindow = $lights?->windows->first();
@endphp

<article class="relative flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-surface p-5 pl-6 transition hover:border-line-strong {{ $phase === \App\Models\ScheduleRules::PHASE_ENDED ? 'opacity-70' : '' }}">
    <span class="absolute inset-y-0 left-0 w-1.5 {{ $isExclude ? 'bg-danger' : 'bg-grena' }}" aria-hidden="true"></span>

    <div class="flex flex-wrap items-center gap-1.5">
        <x-pill :kind="$isExclude ? 'danger' : 'info'" :icon="false">{{ $isExclude ? 'Bloqueio' : 'Horário extra' }}</x-pill>
        <x-pill :kind="$phaseKind[0]">{{ $phaseKind[1] }}</x-pill>
        @if ($lights)
            <span class="inline-flex h-[26px] items-center gap-1 rounded-full bg-warn-soft px-2.5 text-[12.5px] font-bold text-warn"
                  title="Agendamento do Home Assistant: {{ $lights->name }}{{ $lights->is_active ? '' : ' (pausado)' }}">
                <x-icon name="bulb" class="h-3.5 w-3.5" />
                Luz {{ $lightWindow ? substr($lightWindow->turn_on_at, 0, 5) . '–' . substr($lightWindow->turn_off_at, 0, 5) : '' }}{{ $lights->is_active ? '' : ' · pausada' }}
            </span>
        @endif
    </div>

    <h3 class="mt-2.5 text-base font-bold leading-snug text-ink">{{ $rule->name ?: 'Regra sem nome' }}</h3>

    <dl class="mt-3 flex flex-col gap-1.5 text-sm text-ink-2">
        <div class="flex items-start gap-2">
            <dt class="sr-only">Período</dt>
            <x-icon name="calendar" class="mt-0.5 h-4 w-4 shrink-0 text-ink-3" />
            <dd>{{ $rule->periodLabel() }}</dd>
        </div>
        <div class="flex items-start gap-2">
            <dt class="sr-only">Dias e horário</dt>
            <x-icon name="clock" class="mt-0.5 h-4 w-4 shrink-0 text-ink-3" />
            <dd><span class="font-semibold text-ink">{{ $rule->timeLabel() }}</span> · {{ $rule->weekdaysLabel() }}</dd>
        </div>
        @if ($placeNames->isNotEmpty())
            <div class="flex items-start gap-2">
                <dt class="sr-only">Quadras</dt>
                <x-icon name="grid" class="mt-0.5 h-4 w-4 shrink-0 text-ink-3" />
                <dd>{{ $placeNames->join(', ', ' e ') }}</dd>
            </div>
        @endif
    </dl>

    <div class="mt-auto pt-4">
        @isset($checkbox)
            <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-ink-2 hover:text-ink">
                <input type="checkbox" name="rules[]" value="{{ $rule->id }}"
                    @if (isset($place) && $placeList->contains(fn ($p) => (int) (is_array($p) ? ($p['id'] ?? 0) : $p->id) === (int) $place->id)) checked @endif
                    class="h-5 w-5 rounded border-line-strong text-grena focus:ring-grena-tint">
                Vale para este local
            </label>
        @else
            <div class="flex items-center gap-2">
                <x-secondary-button-a href="{{ route('place-group.editScheduleRule', $rule->id) }}" class="flex-1 justify-center">
                    <x-icon name="pencil" class="h-4 w-4" /> Editar
                </x-secondary-button-a>
                <form action="{{ route('place-group.destroyScheduleRule', $rule->id) }}" method="POST"
                      onsubmit="return confirm(@js($lights ? 'Excluir a regra "' . $rule->name . '"? O agendamento de luz dela no Home Assistant também sai.' : 'Excluir a regra "' . $rule->name . '"?'))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" aria-label="Excluir a regra {{ $rule->name }}" title="Excluir"
                            class="grid h-10 w-10 place-items-center rounded-full text-ink-3 transition hover:bg-danger-soft hover:text-danger focus:outline-none focus-visible:ring-4 focus-visible:ring-grena-tint">
                        <x-icon name="trash" class="h-4 w-4" />
                    </button>
                </form>
            </div>
        @endisset
    </div>
</article>

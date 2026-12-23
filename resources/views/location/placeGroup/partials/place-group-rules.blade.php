{{--
    Regras de locação da modalidade (23/12/2026): as que valem hoje ou vão
    valer em cima, por data de início; as encerradas ficam recolhidas.
--}}
@php
    $rules = collect($rules ?? []);
    $ended = \App\Models\ScheduleRules::PHASE_ENDED;
    [$past, $current] = $rules->partition(fn ($rule) => $rule->phase() === $ended);
    $current = $current->sortBy(fn ($rule) => [$rule->start_date ?? '0000-00-00', $rule->name])->values();
    $past = $past->sortByDesc(fn ($rule) => $rule->end_date)->values();
    $searchText = fn ($rule) => $rule->name . ' ' . $rule->places->pluck('name')->join(' ') . ' ' . ($rule->isExclude() ? 'bloqueio' : 'horario extra');
@endphp

<div id="regras" class="flex flex-wrap items-center justify-between gap-3 scroll-mt-6">
    <div>
        <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Regras de locação</h2>
        <p class="mt-0.5 text-sm text-ink-2">Bloqueios (eventos, manutenção) e horários extras fora da grade. Bloqueio pode acender as luzes das quadras.</p>
    </div>
    <x-primary-button-a size="sm" href="{{ route('place-group.createScheduleRule', $item->id) }}"><x-icon name="plus" /> Nova regra</x-primary-button-a>
</div>

@if ($rules->isEmpty())
    <x-empty-state icon="clock">Nenhuma regra de locação nesta modalidade.</x-empty-state>
@else
    @if ($rules->count() > 2)
        <x-search-bar mode="client" target="#lista-regras" id="busca-regras" placeholder="Buscar regra ou quadra" />
    @endif

    <div id="lista-regras" class="flex flex-col gap-4">
        @if ($current->isEmpty())
            <p class="text-sm text-ink-2">Nenhuma regra vigente ou agendada.</p>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($current as $rule)
                    <div data-search="{{ $searchText($rule) }}">
                        @include('location.placeGroup.partials.rule-card', ['rule' => $rule])
                    </div>
                @endforeach
            </div>
        @endif

        @if ($past->isNotEmpty())
            <details class="group rounded-2xl bg-subtle px-4 py-3">
                <summary class="flex cursor-pointer list-none items-center gap-2 text-sm font-bold text-ink-2 hover:text-ink">
                    <x-icon name="chevron-down" class="h-4 w-4 transition group-open:rotate-180" />
                    Encerradas ({{ $past->count() }})
                </summary>
                <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($past as $rule)
                        <div data-search="{{ $searchText($rule) }}">
                            @include('location.placeGroup.partials.rule-card', ['rule' => $rule])
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
    </div>
@endif

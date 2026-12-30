{{--
    Minha escala: os dias do próprio funcionário na última versão publicada
    (nunca o rascunho), achado pela matrícula do usuário.
--}}
@php $weekdayNames = ['', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo']; @endphp

<x-app-layout :bootstrap-grid="false">
    <x-page narrow>
        <x-page-title title="Minha escala">
            {{ ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y')) }}
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('work-schedules.mine', ['mes' => $month->subMonth()->format('Y-m')]) }}">Mês anterior</x-secondary-button-a>
                <x-secondary-button-a href="{{ route('work-schedules.mine', ['mes' => $month->addMonth()->format('Y-m')]) }}">Próximo mês</x-secondary-button-a>
            </x-slot:actions>
        </x-page-title>

        @if (!$employee)
            <x-empty-state icon="calendar">
                Seu usuário não está ligado a um funcionário. A ligação é pela matrícula: peça ao RH para conferir se a matrícula do seu usuário é igual à do cadastro de funcionários.
            </x-empty-state>
        @elseif ($published === [])
            <x-empty-state icon="calendar">Nenhuma escala publicada para você neste mês.</x-empty-state>
        @else
            @foreach ($published as $item)
                <section class="overflow-hidden rounded-card bg-surface shadow-card">
                    <div class="border-b border-line p-5 sm:px-6">
                        <h3 class="font-display text-base font-semibold text-ink">{{ $item['schedule']->sector?->name }}</h3>
                        <p class="text-sm text-ink-2">Versão {{ $item['version']->version }}, publicada em {{ $item['version']->published_at->format('d/m/Y H:i') }}.
                            @if ($item['version']->change_reason) Motivo da alteração: {{ $item['version']->change_reason }} @endif
                        </p>
                    </div>
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($days as $day)
                            @php $entry = $item['entries'][$day->toDateString()] ?? null; @endphp
                            <li class="flex justify-between px-5 py-2 sm:px-6 {{ $day->isWeekend() ? 'bg-subtle' : '' }}">
                                <span class="text-ink">{{ $day->format('d/m') }} · {{ $weekdayNames[$day->dayOfWeekIso] }}</span>
                                @if ($entry)
                                    <span class="font-bold text-ink">{{ $entry['start'] }} às {{ $entry['end'] }}</span>
                                @else
                                    <span class="text-ink-3">{{ \App\Services\WorkSchedule\ScheduleSheet::restLabel($item['statuses'][$day->toDateString()] ?? null) }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </x-page>
</x-app-layout>

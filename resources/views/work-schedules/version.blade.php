{{-- Uma versão publicada da escala, congelada. --}}
<x-app-layout :bootstrap-grid="false">
    <x-page wide>
        <x-page-title :title="'Escala — ' . ($version->snapshot['sector'] ?? $schedule->sector?->name) . ' · versão ' . $version->version" :back="route('work-schedules.show', $schedule)">
            {{ $schedule->monthLabel() }} ·
            @if ($version->submitter)
                enviada por {{ $version->submitter->name }} · aprovada pelo RH em {{ $version->published_at->format('d/m/Y H:i') }} por {{ $version->publisher?->name ?? '—' }}
            @else
                publicada em {{ $version->published_at->format('d/m/Y H:i') }} por {{ $version->publisher?->name ?? '—' }}
            @endif
            <x-slot:actions>
                @include('work-schedules.partials.pdf-picker', ['size' => 'md'])
            </x-slot:actions>
        </x-page-title>

        @if ($version->change_reason || $version->justification || !empty($version->snapshot['warnings']))
            <section class="rounded-card bg-surface p-5 text-sm text-ink-2 shadow-card sm:px-6">
                @if ($version->change_reason)
                    <p><strong class="text-ink">Motivo da alteração:</strong> {{ $version->change_reason }}</p>
                @endif
                @if (!empty($version->snapshot['warnings']))
                    <p class="mt-2 font-bold text-warn">Avisos aceitos na publicação</p>
                    @php $names = collect($employees)->pluck('name', 'id'); @endphp
                    <ul class="mt-1">
                        @foreach ($version->snapshot['warnings'] as $warning)
                            <li><strong class="text-ink">{{ $names[$warning['employee_id']] ?? '' }}</strong>: {{ $warning['message'] }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($version->justification)
                    <p class="mt-2"><strong class="text-ink">Justificativa:</strong> {{ $version->justification }}</p>
                @endif
            </section>
        @endif

        <section class="overflow-hidden rounded-card bg-surface shadow-card">
            @include('work-schedules.partials.readonly-grid')
        </section>

        @if ($seesTotals)
            @include('work-schedules.partials.month-totals')
        @endif
    </x-page>
</x-app-layout>

{{-- Ingressos › Vender: os eventos à venda (com um só, a tela vai direto para ele). --}}
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Vender ingressos">
            Escolha o evento. A venda é paga na hora (dinheiro, Pix ou maquininha) e o ingresso sai na impressora térmica.
        </x-page-title>

        @include('partials.alerts')

        @if ($events->isEmpty())
            <x-empty-state icon="ticket">Nenhum evento à venda agora.</x-empty-state>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($events as $event)
                    <a href="{{ route('tickets.counter.show', $event) }}" class="flex flex-col gap-1 rounded-card bg-surface p-5 text-ink no-underline shadow-card transition hover:shadow-lg">
                        <span class="font-display text-lg font-semibold">{{ $event->title }}</span>
                        <span class="font-mono text-sm text-ink-2">{{ $event->datesLabel() }}</span>
                        <span class="text-xs text-ink-3">{{ $event->venue ?: 'Local não informado' }}@if (! $event->salesOpen()) · vendas do site fechadas @endif</span>
                    </a>
                @endforeach
            </div>
        @endif
    </x-page>
</x-app-layout>

{{--
    Cartão de uma moto elétrica: lista, "outras do título" e busca por pessoa.
    Uso: @include('parking.electric.partials.card', ['vehicle' => $vehicle])
--}}
@php
    $href = route('electric-vehicles.show', $vehicle);
    $cover = $vehicle->photos->first();
@endphp

<x-card :href="$href" class="group">
    <x-slot:media>
        <x-media ratio="sq" area="portaria" icon="bolt" zoom
                 :src="$cover ? route('electric-vehicles.photo', [$vehicle, $cover, 'size' => 'thumb']) : null"
                 :alt="'Foto: ' . $vehicle->label()" />
    </x-slot:media>

    <a href="{{ $href }}" class="truncate font-bold text-ink hover:underline">{{ $vehicle->member_name }}</a>
    <p class="text-sm text-ink-2">Mat. <span class="font-mono">{{ $vehicle->title_code }}</span> · {{ $vehicle->member_titular ? 'Titular' : 'Dependente' }}</p>
    <p class="truncate text-sm text-ink-2">{{ $vehicle->label() }}</p>

    <x-slot:footer>
        @if ($vehicle->chassis)
            <span class="min-w-0 break-all font-mono text-[13px] text-ink">{{ $vehicle->chassis }}</span>
        @else
            <x-pill kind="warn" :icon="false">Sem identificação</x-pill>
        @endif
        @unless ($vehicle->isActive())
            <x-pill kind="off">Baixa</x-pill>
        @endunless
    </x-slot:footer>
</x-card>

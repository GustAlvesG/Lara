{{--
    SIV › Motos Elétricas: busca e lista em cartões, porque a portaria
    reconhece o veículo pela foto.
--}}
@php
    $canManage = auth()->user()?->can(\App\Authorization\Permissions::SIV_MOTOS_ELETRICAS_CADASTRAR);
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Motos elétricas">
            Motos e scooters elétricas dos sócios, que não têm placa para a câmera ler.

            @if ($canManage)
                <x-slot:actions>
                    <x-primary-button-a href="{{ route('electric-vehicles.create') }}"><x-icon name="plus" /> Nova moto elétrica</x-primary-button-a>
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')

        <x-search-bar placeholder="Matrícula, nome, identificação, modelo ou cor" :filters="['status']">
            <x-slot:controls>
                <x-select-input name="status" aria-label="Situação" class="!h-12 !w-auto !rounded-full" onchange="this.form.submit()">
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </x-slot:controls>
        </x-search-bar>

        @if ($vehicles->isEmpty())
            <x-empty-state icon="bolt">
                @if ($term !== '')
                    Nada encontrado para <b class="text-ink">{{ $term }}</b>. A matrícula precisa estar inteira; da identificação, basta um pedaço.
                @elseif ($status === 'baixados')
                    Nenhum cadastro com baixa.
                @else
                    Nenhuma moto elétrica cadastrada.
                    @if ($canManage)
                        <a href="{{ route('electric-vehicles.create') }}" class="font-bold text-grena-ink hover:underline">Cadastrar a primeira</a>.
                    @endif
                @endif
            </x-empty-state>
        @else
            <p class="text-sm text-ink-3" role="status">{{ $vehicles->total() }} {{ $vehicles->total() === 1 ? 'veículo' : 'veículos' }}</p>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($vehicles as $vehicle)
                    @include('parking.electric.partials.card', ['vehicle' => $vehicle])
                @endforeach
            </div>

            <div>{{ $vehicles->links() }}</div>
        @endif
    </x-page>
</x-app-layout>

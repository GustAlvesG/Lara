<x-app-layout :bootstrap-grid="false">
    <x-page narrow>
        <x-page-title title="Nova moto elétrica" :back="route('electric-vehicles.index')">
            Motos e scooters elétricas não têm placa: a portaria as reconhece pela identificação e pelas fotos.
        </x-page-title>

        @include('parking.electric.partials.form')
    </x-page>
</x-app-layout>

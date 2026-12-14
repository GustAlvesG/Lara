<x-app-layout :bootstrap-grid="false">
    <x-page narrow>
        <x-page-title title="Editar moto elétrica" :back="route('electric-vehicles.show', $vehicle)">
            Para corrigir o cadastro. Se a moto foi vendida, volte e use <b>Dar baixa</b>.
        </x-page-title>

        @include('parking.electric.partials.form')
    </x-page>
</x-app-layout>

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Nova regra de locação" :back="route('place-group.show', $group->id) . '#regras'">
            {{ $group->name }}: bloqueie horários (eventos, manutenção) ou abra horários extras.
        </x-page-title>

        @include('location.rule.partials.form')
    </x-page>
</x-app-layout>

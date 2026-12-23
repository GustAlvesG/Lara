<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title :title="$rule->name" :back="route('place-group.show', $group->id) . '#regras'">
            Regra de locação de {{ $group->name }}.
        </x-page-title>

        @include('location.rule.partials.form')
    </x-page>
</x-app-layout>

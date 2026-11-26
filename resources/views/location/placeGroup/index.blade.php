{{-- Grupos de espaços em cartões, de uma categoria só: Quadras › Locais e
     Grupos (esportivos) ou Espaços Sociais › Locais e Grupos (sociais), desde
     26/11/2026. A lista vem inteira: a busca filtra na página. --}}
@php
    $social = ($category ?? null) === \App\Models\PlaceGroup::CATEGORY_SOCIAL;
    $createUrl = route('place-group.create', ['category' => $category ?? \App\Models\PlaceGroup::CATEGORY_SPORT]);
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Locais e grupos">
            @if ($social)
                Grupos de espaços sociais (churrasqueiras, salões) com seus espaços, regras e preços.
            @else
                Modalidades esportivas (grupos de quadras) com seus locais, regras e preços. Os espaços sociais ficam em Espaços Sociais › Locais e Grupos.
            @endif
            <x-slot:actions>
                <x-primary-button-a href="{{ $createUrl }}"><x-icon name="plus" /> Novo grupo</x-primary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')

        @if ($groups->isEmpty())
            <x-empty-state icon="calendar">
                {{ $social ? 'Nenhum grupo de espaços sociais cadastrado.' : 'Nenhuma modalidade cadastrada.' }}
                <a href="{{ $createUrl }}" class="font-bold text-grena-ink hover:underline">Cadastrar o primeiro</a>.
            </x-empty-state>
        @else
            <x-search-bar mode="client" target="#modalidades" placeholder="Buscar modalidade ou categoria" />

            <div id="modalidades" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($groups as $item)
                    @include('location.placeGroup.partials.element', ['item' => $item])
                @endforeach
            </div>
        @endif
    </x-page>
</x-app-layout>

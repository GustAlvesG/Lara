@php
    $editing = $area->exists;
    $isClube = $area->code === \App\Models\Access\AccessArea::CLUBE;
    $singleEntry = (bool) old('single_entry', $area->single_entry ? '1' : '0');
    $active = $editing ? (bool) old('active', $area->active) : true;
    $input = 'w-full px-4 py-3 border border-line rounded-xl focus:ring-2 focus:ring-grena-tint focus:border-grena outline-none transition shadow-card bg-surface text-ink placeholder-ink-3';
    $card = 'flex items-start gap-3 px-4 py-3 border border-line rounded-xl cursor-pointer bg-surface has-[:checked]:border-grena has-[:checked]:bg-grena-tint transition';
@endphp
<x-app-layout>

    <div class="max-w-3xl mx-auto py-8 px-4">

        <div class="mb-6 flex items-center gap-4">
            <a href="{{ route('company.access-areas.index') }}"
               class="p-2 bg-surface rounded-xl shadow-card text-ink-3 hover:text-grena-ink border border-line transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
            </a>
            <div>
                <h1 class="text-3xl font-extrabold text-ink leading-tight">{{ $editing ? 'Editar Local' : 'Novo Local de Acesso' }}</h1>
                <p class="text-ink-2 font-medium">
                    @if($editing)
                        Código <span class="font-mono">{{ $area->code }}</span> (não muda: é o que vai para o app da guarita).
                    @else
                        Aparece no Monitor de Acesso, na guarita e nos campos "Onde pode entrar" das liberações.
                    @endif
                </p>
            </div>
        </div>

        @include('partials.alerts')

        <form method="POST"
              action="{{ $editing ? route('company.access-areas.update', $area) : route('company.access-areas.store') }}"
              class="bg-surface rounded-2xl shadow-pop border border-line p-8 space-y-6">
            @csrf
            @if($editing) @method('PUT') @endif

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label for="name" class="block text-sm font-bold text-ink mb-1">Nome</label>
                    <input type="text" id="name" name="name" required maxlength="80" placeholder="Ex: Academia"
                           value="{{ old('name', $area->name) }}" class="{{ $input }}">
                    @error('name')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="sort_order" class="block text-sm font-bold text-ink mb-1">Ordem</label>
                    <input type="number" id="sort_order" name="sort_order" min="0" max="65000"
                           value="{{ old('sort_order', $area->sort_order) }}" placeholder="Fim da lista" class="{{ $input }}">
                    @error('sort_order')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                </div>
            </div>

            @if($isClube)
                <div class="bg-subtle border border-line rounded-2xl px-5 py-4 text-sm text-ink-2">
                    O Clube é a base de todos os locais: está sempre ativo, o ingresso entra uma vez por dia e ele
                    não inclui outro local. Aqui só se muda o nome e a ordem.
                </div>
            @else
                <div>
                    <p class="block text-sm font-bold text-ink mb-2">Quem é liberado para este local também entra em</p>
                    @if($others->isEmpty())
                        <p class="text-sm text-ink-3">Nenhum outro local cadastrado.</p>
                    @else
                        <div class="flex flex-wrap gap-3">
                            @foreach($others as $other)
                                <label class="inline-flex items-center gap-2 px-4 py-2.5 border border-line rounded-xl cursor-pointer bg-surface has-[:checked]:border-grena has-[:checked]:bg-grena-tint transition">
                                    <input type="checkbox" name="includes[]" value="{{ $other->code }}"
                                           class="w-4 h-4 rounded text-grena border-line-strong focus:ring-grena-tint"
                                           {{ in_array($other->code, $selected, true) ? 'checked' : '' }}>
                                    <span class="text-sm font-bold text-ink">{{ $other->name }}</span>
                                    @unless($other->active)<span class="text-[11px] text-ink-3">(inativo)</span>@endunless
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <p class="mt-1.5 text-[11px] text-ink-3">
                        Como o Parque Aquático, que inclui o Clube: quem chega lá passou pela portaria do Clube.
                        Vale também o que os locais marcados incluem.
                    </p>
                    @error('includes')<p class="mt-1 text-xs text-danger font-semibold">{{ $message }}</p>@enderror
                </div>

                <div>
                    <p class="block text-sm font-bold text-ink mb-2">Ingresso de evento neste local</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="{{ $card }}">
                            <input type="radio" name="single_entry" value="0" class="mt-0.5 text-grena focus:ring-grena-tint" {{ $singleEntry ? '' : 'checked' }}>
                            <span>
                                <span class="block text-sm font-bold text-ink">Entra e sai</span>
                                <span class="block text-xs text-ink-2">Quantas vezes quiser, dentro do horário de entrada (como o Parque Aquático).</span>
                            </span>
                        </label>
                        <label class="{{ $card }}">
                            <input type="radio" name="single_entry" value="1" class="mt-0.5 text-grena focus:ring-grena-tint" {{ $singleEntry ? 'checked' : '' }}>
                            <span>
                                <span class="block text-sm font-bold text-ink">Uma entrada por dia</span>
                                <span class="block text-xs text-ink-2">Entrou, não entra de novo no mesmo dia por este local.</span>
                            </span>
                        </label>
                    </div>
                    <p class="mt-1.5 text-[11px] text-ink-3">Terceirizado, freelancer e liberação pontual sempre entram e saem.</p>
                </div>

                @if($editing)
                    <label class="flex items-start gap-3">
                        <input type="hidden" name="active" value="0">
                        <input type="checkbox" name="active" value="1" class="mt-0.5 w-4 h-4 rounded text-grena border-line-strong focus:ring-grena-tint" {{ $active ? 'checked' : '' }}>
                        <span>
                            <span class="block text-sm font-bold text-ink">Ativo</span>
                            <span class="block text-xs text-ink-2">Desativado, some do Monitor, da guarita e dos campos "Onde pode entrar".
                                Ao editar uma liberação que o marcava, ele sai dela.</span>
                        </span>
                    </label>
                @else
                    <input type="hidden" name="active" value="1">
                @endif
            @endif

            <div class="pt-6 border-t border-line flex justify-end gap-3">
                <a href="{{ route('company.access-areas.index') }}"
                   class="px-6 py-3 bg-surface text-ink rounded-xl font-bold shadow-card hover:bg-subtle border border-line transition">
                    Cancelar
                </a>
                <button type="submit" class="px-6 py-3 bg-grena text-white rounded-xl font-bold shadow-card hover:bg-grena-hover transition">
                    Salvar
                </button>
            </div>
        </form>
    </div>

</x-app-layout>

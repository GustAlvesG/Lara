{{--
    O setor de um documento novo ou de um termo de menores (29/12/2026).
    Com uma opção só não há o que perguntar: mostra o nome, e o servidor a usa
    (SignatureSectors::pick). Variáveis: $setores (id, name), $setorAtual (id
    ou null), $ajuda (texto).
--}}
@php
    $setorEscolhido = (int) old('sector_id', $setorAtual ?? null);
@endphp
<div data-sector-field>
    @if($setores->count() > 1)
        <label for="sector_id" class="mb-1 block text-sm font-bold text-ink">Setor</label>
        <select name="sector_id" id="sector_id" required
                class="w-full rounded-xl border-line-strong shadow-card focus:border-grena focus:ring-grena-tint">
            <option value="">Escolha o setor…</option>
            @foreach($setores as $opcao)
                <option value="{{ $opcao->id }}" @selected($setorEscolhido === (int) $opcao->id)>{{ $opcao->name }}</option>
            @endforeach
        </select>
    @else
        <span class="mb-1 block text-sm font-bold text-ink">Setor</span>
        <p class="text-sm text-ink">{{ $setores->first()?->name ?? 'Nenhum setor disponível para você' }}</p>
    @endif
    <p class="mt-1 text-xs text-ink-2">{{ $ajuda }}</p>
    @error('sector_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
</div>

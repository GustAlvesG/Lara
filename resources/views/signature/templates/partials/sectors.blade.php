{{--
    Os setores que usam o modelo (29/12/2026) — no cadastro e no cartão
    "Setores" da tela do modelo. Variáveis: $setores (todos), $setoresMarcados
    (ids).
--}}
@php
    $marcados = array_map('intval', (array) old('sectors', $setoresMarcados ?? []));
@endphp
<fieldset data-template-sectors>
    <legend class="mb-1 text-sm font-bold text-ink">Setores que usam este modelo</legend>
    <p class="mb-3 text-xs text-ink-2">
        Só esses setores veem o modelo e geram documento dele. Cada documento fica com o setor de quem o gerou.
    </p>
    <div class="flex flex-wrap gap-x-5 gap-y-2">
        @foreach($setores as $opcao)
            <label class="inline-flex items-center gap-2 text-sm text-ink">
                <input type="checkbox" name="sectors[]" value="{{ $opcao->id }}" @checked(in_array((int) $opcao->id, $marcados, true))
                       class="rounded border-line-strong text-grena-ink focus:ring-grena-tint">
                {{ $opcao->name }}
            </label>
        @endforeach
    </div>
    @error('sectors')<p class="mt-2 text-xs text-danger">{{ $message }}</p>@enderror
    @error('sectors.*')<p class="mt-2 text-xs text-danger">{{ $message }}</p>@enderror
</fieldset>

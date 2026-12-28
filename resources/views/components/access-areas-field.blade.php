{{--
    Locais de acesso de uma liberação (24/12/2026) — ver
    docs/funcionalidades/locais-de-acesso.md. Caixas `access_areas[]`; marcar
    um local marca o que ele inclui (Parque → Clube) e desmarcar um local
    desmarca quem o inclui. Gravar sempre por `syncAccessAreas` (fecha de novo
    no servidor). Com um local só no catálogo, não aparece.

    - selected: códigos marcados (já fechados ou não)
    - inherit:  texto de quando nada marcado herda de outro lugar (tipo de
                ingresso → evento); sem ele, nada marcado = Clube
--}}
@props([
    'selected' => [],
    'name' => 'access_areas',
    'label' => 'Locais de acesso',
    'hint' => null,
    'inherit' => null,
    // Liga as caixas (marcar o Parque marca o Clube). Desligado na regra de
    // acesso: na exclusão, marcar só o Parque bloqueia só o Parque.
    'linked' => true,
])

@php
    $areaService = app(\App\Services\Access\AccessAreas::class);
    $options = $areaService->options();
    $selected = old($name, $selected) ?? [];
    $selected = $selected === [] ? ($inherit ? [] : $areaService->closure([])) : ($linked ? $areaService->closure($selected) : $selected);
    $fieldId = 'aa-' . \Illuminate\Support\Str::random(6);
    // A ajuda sai do catálogo (locais cadastrados na tela Locais de Acesso).
    $defaultHint = collect($options)->filter(fn ($o) => $o['includes'] !== [])
        ->map(fn ($o) => $o['name'] . ' inclui ' . $areaService->names($o['includes']) . '.')
        ->implode(' ');
    $defaultHint = $defaultHint === '' ? '' : $defaultHint . ' Quem é liberado para um local também entra nos que ele inclui.';
@endphp

@if(count($options) > 1)
<div {{ $attributes }} id="{{ $fieldId }}" data-access-areas='@json($options)'>
    <p class="block text-sm font-bold text-ink mb-2">{{ $label }}</p>
    <div class="flex flex-wrap gap-3">
        @foreach($options as $option)
            <label class="inline-flex items-center gap-2 px-4 py-2.5 border border-line rounded-xl cursor-pointer bg-surface has-[:checked]:border-grena has-[:checked]:bg-grena-tint transition">
                <input type="checkbox" name="{{ $name }}[]" value="{{ $option['code'] }}"
                       class="w-4 h-4 rounded text-grena border-line-strong focus:ring-grena-tint"
                       {{ in_array($option['code'], $selected, true) ? 'checked' : '' }}>
                <span class="text-sm font-bold text-ink">{{ $option['name'] }}</span>
            </label>
        @endforeach
    </div>
    <p class="mt-1.5 text-[11px] text-ink-3">
        {{ $hint ?? $defaultHint }}
        @if($inherit) {{ $inherit }} @endif
    </p>
    @error($name)<p class="mt-1 text-xs text-danger font-semibold">{{ $message }}</p>@enderror
    @error($name . '.*')<p class="mt-1 text-xs text-danger font-semibold">{{ $message }}</p>@enderror
</div>
@if($linked)
<script>
    (() => {
        const root = document.getElementById(@json($fieldId));
        const options = JSON.parse(root.dataset.accessAreas);
        const box = code => root.querySelector(`input[value="${code}"]`);

        root.addEventListener('change', e => {
            const code = e.target.value;
            if (e.target.checked) {
                (options.find(o => o.code === code)?.includes ?? []).forEach(c => { if (box(c)) box(c).checked = true; });
            } else {
                options.filter(o => o.includes.includes(code)).forEach(o => { if (box(o.code)) box(o.code).checked = false; });
            }
        });
    })();
</script>
@endif
@endif

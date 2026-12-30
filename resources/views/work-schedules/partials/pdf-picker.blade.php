{{--
    Botão "PDF" de uma versão publicada (21/12/2026): baixa de todos ou só de
    quem for marcado na lista (funcionarios[] na URL). Na tela da escala, se
    houver gente marcada na grade (window.wsCheckedIds), a lista abre com ela.

    Formato (30/12/2026): Semanal (padrão, o do mural), Mês em uma página, Folha
    individual e Por turno — ScheduleSheet::FORMATS, em ?formato=. Vale para
    "Todos" e para "Só alguns".

    Recebe: $schedule, $version, $size ('sm' ou 'md').
--}}
@php
    $pdfEmployees = collect($version->snapshot['employees'] ?? [])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    $pickerId = 'ws-pdf-' . $version->id;
@endphp

<details class="relative" id="{{ $pickerId }}" data-pdf-picker>
    <summary class="inline-flex cursor-pointer list-none items-center justify-center gap-2 whitespace-nowrap rounded-full border border-line-strong bg-surface font-bold text-ink transition hover:border-ink-3 hover:bg-subtle {{ ($size ?? 'md') === 'sm' ? 'h-8 px-3 text-[13px]' : 'h-10 px-4 text-sm' }} [&::-webkit-details-marker]:hidden">
        <x-icon name="download" /> PDF <x-icon name="chevron-down" class="h-3.5 w-3.5" />
    </summary>

    <form method="GET" action="{{ route('work-schedules.versions.pdf', [$schedule, $version]) }}"
          class="absolute right-0 z-40 mt-2 w-80 rounded-2xl border border-line bg-surface p-3 text-sm shadow-pop">
        <fieldset class="mb-1 border-b border-line pb-2">
            <legend class="px-2 text-xs font-bold uppercase tracking-wide text-ink-3">Formato</legend>
            @foreach (\App\Services\WorkSchedule\ScheduleSheet::FORMATS as $value => [$formatLabel, $formatHint])
                <label class="flex cursor-pointer items-start gap-2 rounded-lg px-2 py-1.5 text-ink hover:bg-subtle">
                    <input type="radio" name="formato" value="{{ $value }}" @checked($loop->first) class="mt-0.5 h-4 w-4 border-line-strong text-grena-ink">
                    <span class="min-w-0 flex-1"><span class="font-bold">{{ $formatLabel }}</span><span class="block text-xs text-ink-3">{{ $formatHint }}</span></span>
                </label>
            @endforeach
        </fieldset>
        <a href="{{ route('work-schedules.versions.pdf', [$schedule, $version]) }}" data-pdf-all class="flex items-center gap-2 rounded-xl px-2 py-2 font-bold text-ink hover:bg-subtle">
            <x-icon name="download" /> Todos ({{ $pdfEmployees->count() }})
        </a>

        <div class="mt-1 border-t border-line pt-2">
            <p class="px-2 text-xs font-bold uppercase tracking-wide text-ink-3">Só alguns</p>
            @if ($pdfEmployees->count() > 8)
                <input type="search" data-pdf-search placeholder="Buscar funcionário…" aria-label="Buscar funcionário"
                       class="mt-2 h-9 w-full rounded-full border border-line-strong bg-surface px-3 text-sm text-ink">
            @endif
            <div class="mt-1 max-h-60 overflow-auto">
                @foreach ($pdfEmployees as $employee)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-ink hover:bg-subtle" data-pdf-item="{{ mb_strtolower($employee['name'] . ' ' . $employee['code']) }}">
                        <input type="checkbox" name="funcionarios[]" value="{{ $employee['id'] }}" class="h-4 w-4 rounded border-line-strong text-grena-ink">
                        <span class="min-w-0 flex-1 truncate">{{ $employee['name'] }}</span>
                        <span class="font-mono text-xs text-ink-3">{{ $employee['code'] }}</span>
                    </label>
                @endforeach
            </div>
            <div class="mt-2 flex items-center justify-between gap-2 border-t border-line px-1 pt-2">
                <button type="button" class="text-xs font-bold text-grena-ink hover:underline" data-pdf-none>Desmarcar</button>
                <x-primary-button size="sm" data-pdf-submit disabled>Baixar PDF</x-primary-button>
            </div>
        </div>
    </form>
</details>

<script>
(function () {
    const box = document.getElementById(@js($pickerId));
    if (!box) return;
    const checks = Array.from(box.querySelectorAll('input[name="funcionarios[]"]'));
    const submit = box.querySelector('[data-pdf-submit]');
    const draw = () => {
        const n = checks.filter((c) => c.checked).length;
        submit.disabled = n === 0;
        submit.textContent = n ? 'Baixar PDF de ' + (n === 1 ? '1 funcionário' : n + ' funcionários') : 'Baixar PDF';
    };
    checks.forEach((c) => c.addEventListener('change', draw));
    // "Todos" é um link: leva o formato escolhido.
    const all = box.querySelector('[data-pdf-all]');
    const allUrl = all.href;
    const formats = Array.from(box.querySelectorAll('input[name="formato"]'));
    const drawAll = () => { all.href = allUrl + '?formato=' + formats.find((f) => f.checked).value; };
    formats.forEach((f) => f.addEventListener('change', drawAll));
    drawAll();
    box.querySelector('[data-pdf-none]').addEventListener('click', () => { checks.forEach((c) => { c.checked = false; }); draw(); });
    const search = box.querySelector('[data-pdf-search]');
    if (search) search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        box.querySelectorAll('[data-pdf-item]').forEach((l) => { l.hidden = q !== '' && !l.dataset.pdfItem.includes(q); });
    });
    // Abriu na tela da escala com gente marcada na grade: já vem marcada aqui.
    box.addEventListener('toggle', () => {
        if (!box.open || typeof window.wsCheckedIds !== 'function') return;
        const marked = new Set(window.wsCheckedIds());
        if (!marked.size) return;
        checks.forEach((c) => { c.checked = marked.has(c.value); });
        draw();
    });
    document.addEventListener('click', (ev) => { if (box.open && !box.contains(ev.target)) box.open = false; });
    // Baixar não sai da tela: fecha o menu depois de pedir o arquivo.
    box.querySelector('form').addEventListener('submit', () => setTimeout(() => { box.open = false; }, 100));
    draw();
})();
</script>

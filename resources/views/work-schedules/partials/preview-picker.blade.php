{{--
    "Prévia em PDF" com a escolha do formato (30/12/2026): os mesmos da versão
    publicada (ScheduleSheet::FORMATS). São links, e não um formulário, porque
    o do quadro "Enviar ao RH" fica dentro do form de envio. data-ws-preview
    espera o salvamento da grade terminar (show.blade.php).

    Recebe: $schedule, $place ('top' = botão no alto; 'submit' = link no quadro
    de envio, que abre para cima).
--}}
<details class="relative" id="ws-preview-{{ $place }}">
    <summary title="Abre a escala como está agora, sem publicar" class="inline-flex cursor-pointer list-none items-center gap-2 whitespace-nowrap font-bold [&::-webkit-details-marker]:hidden {{ $place === 'top' ? 'h-10 justify-center rounded-full border border-line-strong bg-surface px-4 text-sm text-ink transition hover:border-ink-3 hover:bg-subtle' : 'text-sm text-grena-ink hover:underline' }}">
        @if ($place === 'top')<x-icon name="eye" /> Prévia em PDF @else Ver a prévia em PDF @endif <x-icon name="chevron-down" class="h-3.5 w-3.5" />
    </summary>
    <div class="absolute right-0 z-40 w-80 max-w-[85vw] rounded-2xl border border-line bg-surface p-3 text-left text-sm shadow-pop {{ $place === 'top' ? 'mt-2' : 'bottom-full mb-2' }}">
        <p class="px-2 text-xs font-bold uppercase tracking-wide text-ink-3">Formato</p>
        @foreach (\App\Services\WorkSchedule\ScheduleSheet::FORMATS as $value => [$formatLabel, $formatHint])
            <a href="{{ route('work-schedules.preview', [$schedule, 'formato' => $value]) }}" target="_blank" rel="noopener" data-ws-preview
               class="block rounded-lg px-2 py-1.5 text-ink hover:bg-subtle">
                <span class="font-bold">{{ $formatLabel }}</span>@if ($loop->first)<span class="text-xs text-ink-3"> · padrão</span>@endif
                <span class="block text-xs text-ink-3">{{ $formatHint }}</span>
            </a>
        @endforeach
    </div>
</details>
<script>
(function () {
    const box = document.getElementById(@js('ws-preview-' . $place));
    document.addEventListener('click', (ev) => { if (box.open && (!box.contains(ev.target) || ev.target.closest('a'))) box.open = false; });
})();
</script>

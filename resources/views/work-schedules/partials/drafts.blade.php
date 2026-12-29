{{--
    Rascunhos da escala (28/12/2026): cópias da grade, com nome, para montar
    mais de uma opção. A grade em uso é sempre a do salvamento automático; abrir
    um rascunho a troca, e a que estava fica na cópia automática. O script da
    grade espera o salvamento antes de enviar (form[data-ws-draft]).

    Recebe: $schedule, $drafts.
--}}
<details class="relative" id="ws-drafts" @if ($errors->has('draft_name')) open @endif>
    <summary class="inline-flex h-10 cursor-pointer list-none items-center justify-center gap-2 whitespace-nowrap rounded-full border border-line-strong bg-surface px-4 text-sm font-bold text-ink transition hover:border-ink-3 hover:bg-subtle [&::-webkit-details-marker]:hidden">
        Rascunhos @if ($drafts->isNotEmpty())({{ $drafts->count() }})@endif <x-icon name="chevron-down" class="h-3.5 w-3.5" />
    </summary>

    <div class="absolute right-0 z-40 mt-2 w-[min(26rem,calc(100vw-2rem))] whitespace-normal rounded-2xl border border-line bg-surface p-4 text-left text-sm shadow-pop">
        <form method="POST" action="{{ route('work-schedules.drafts.store', $schedule) }}" data-ws-draft>
            @csrf
            <label for="draft_name" class="text-xs font-bold text-ink-3">Guardar a grade de agora como rascunho</label>
            <div class="mt-1.5 flex gap-2">
                <input name="draft_name" id="draft_name" required maxlength="80" value="{{ old('draft_name') }}" placeholder="Ex.: opção com a Ana à noite"
                       class="h-9 min-w-0 flex-1 rounded-full border border-line-strong bg-surface px-3 text-sm text-ink">
                <x-primary-button size="sm" class="!h-9">Guardar</x-primary-button>
            </div>
            <x-input-error :messages="$errors->get('draft_name')" class="mt-1" />
        </form>

        @if ($drafts->isEmpty())
            <p class="mt-3 text-xs text-ink-3">Nenhum rascunho guardado. A grade continua salvando sozinha; o rascunho é uma cópia para comparar ou voltar atrás.</p>
        @else
            <ul class="mt-3 max-h-80 divide-y divide-line overflow-auto border-t border-line">
                @foreach ($drafts as $draft)
                    <li class="py-2.5">
                        <p class="break-words font-bold text-ink">{{ $draft->name }}</p>
                        <p class="text-xs text-ink-3">{{ $draft->updated_at->format('d/m/Y H:i') }} · {{ $draft->updater?->name ?? '—' }} · {{ count($draft->entries) }} dia(s) de trabalho</p>
                        <div class="mt-1.5 flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('work-schedules.drafts.load', [$schedule, $draft]) }}" data-ws-draft
                                  data-confirm="Trocar a grade de agora por este rascunho? A grade atual fica guardada em Rascunhos.">
                                @csrf
                                <x-secondary-button type="submit" size="sm">Abrir na grade</x-secondary-button>
                            </form>
                            @unless ($draft->is_backup)
                                <form method="POST" action="{{ route('work-schedules.drafts.update', [$schedule, $draft]) }}" data-ws-draft
                                      data-confirm="Trocar o conteúdo deste rascunho pela grade de agora?">
                                    @csrf
                                    @method('PUT')
                                    <x-secondary-button type="submit" size="sm">Atualizar</x-secondary-button>
                                </form>
                            @endunless
                            <form method="POST" action="{{ route('work-schedules.drafts.destroy', [$schedule, $draft]) }}" data-ws-draft
                                  data-confirm="Excluir este rascunho? A grade não muda.">
                                @csrf
                                @method('DELETE')
                                <x-secondary-button type="submit" size="sm" class="!text-danger">Excluir</x-secondary-button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</details>

{{--
    Leitura de uma documentação: cabeçalho (setores, tags, autor, versão), o
    texto (HTML já limpo pelo DocContent; os links para outras documentações
    resolvidos para quem lê pelo DocLinkResolver), índice lateral, conjunto
    (Anterior/Próxima), "Citada em" e o progresso de leitura.

    O progresso: ao abrir, a leitura vira "Lendo"; o percentual rolado vai ao
    servidor de tempos em tempos (só sobe); "Concluída" só pelo botão.
--}}
@php
    use App\Models\Docs\Doc;
    use App\Models\Docs\DocRead;
@endphp

<x-app-layout :bootstrap-grid="false">
    @vite('resources/js/docs.js')

    <div class="fixed inset-x-0 top-0 z-40 h-1 bg-transparent" aria-hidden="true">
        <div id="doc-progress-bar" class="h-full bg-grena transition-[width] duration-150" style="width: {{ $read->percent }}%"></div>
    </div>

    <x-page wide>
        <x-page-title :title="$doc->title" :back="$trail ? route('club-docs.collections.show', $trail['collection']) : route('club-docs.index')">
            {{ $doc->summary }}
            <x-slot:actions>
                @if ($canEdit)
                    <x-primary-button-a href="{{ route('club-docs.edit', $doc) }}"><x-icon name="pencil" /> Editar</x-primary-button-a>
                @endif
                <x-secondary-button-a href="{{ route('club-docs.history', $doc) }}"><x-icon name="history" /> Histórico</x-secondary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')
        @include('docs.partials.warnings')

        @if ($doc->isFromRepository())
            <div class="rounded-2xl bg-subtle px-5 py-3 text-sm text-ink-2">
                <span class="font-bold text-ink">Vem do repositório do Lara</span> (<span class="font-mono">{{ $doc->source_path }}</span>) e é atualizada a cada deploy. Não se edita por aqui: a TI muda o arquivo.
            </div>
        @endif

        @if ($doc->status === Doc::STATUS_DRAFT)
            <div class="rounded-2xl bg-warn-soft px-5 py-3 text-sm text-warn">
                <span class="font-bold">Rascunho.</span> Só quem pode editar esta documentação a vê; publique pela tela de edição.
            </div>
        @elseif ($doc->status === Doc::STATUS_ARCHIVED)
            <div class="rounded-2xl bg-subtle px-5 py-3 text-sm text-ink-2">
                <span class="font-bold text-ink">Arquivada.</span> Saiu da lista de documentações, mas continua abrindo pelo endereço e pelos links. Pode estar desatualizada.
            </div>
        @endif

        @if ($state === DocRead::STATE_UPDATED)
            <div class="rounded-2xl bg-warn-soft px-5 py-3 text-sm text-warn">
                <span class="font-bold">Atualizada desde a sua leitura.</span>
                <a class="underline" href="{{ route('club-docs.compare', [$doc, 'de' => $readNumber, 'para' => $version->number]) }}">Ver o que mudou</a>
                e marque como concluída de novo no fim da página.
            </div>
        @endif

        @if ($trail)
            <nav class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface px-5 py-3 shadow-card" aria-label="Conjunto">
                <p class="text-sm text-ink-2">
                    <a href="{{ route('club-docs.collections.show', $trail['collection']) }}" class="font-bold text-grena-ink hover:underline">{{ $trail['collection']->title }}</a>
                    · {{ $trail['position'] }} de {{ $trail['total'] }}
                </p>
                <div class="flex gap-2">
                    @if ($trail['prev'])
                        <x-secondary-button-a href="{{ route('club-docs.show', [$trail['prev'], 'conjunto' => $trail['collection']->slug]) }}"><x-icon name="arrow-right" class="rotate-180" /> Anterior</x-secondary-button-a>
                    @endif
                    @if ($trail['next'])
                        <x-secondary-button-a href="{{ route('club-docs.show', [$trail['next'], 'conjunto' => $trail['collection']->slug]) }}">Próxima <x-icon name="arrow-right" /></x-secondary-button-a>
                    @endif
                </div>
            </nav>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div class="flex min-w-0 flex-col gap-5">
                <article class="rounded-card bg-surface p-6 shadow-card sm:p-10">
                    <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line pb-5 text-sm text-ink-3">
                        <span class="inline-flex items-center gap-1.5">
                            <x-icon :name="$doc->visibility === Doc::VISIBILITY_GENERAL ? 'globe' : 'lock'" class="h-4 w-4" />
                            {{ $doc->audienceLabel() }}
                        </span>
                        <span>Criada por <span class="font-bold text-ink-2">{{ $doc->creator?->name ?? ($doc->isFromRepository() ? 'O Lara (repositório)' : '—') }}</span></span>
                        <span><x-icon name="clock" class="inline h-4 w-4" /> {{ $minutes }} min de leitura</span>
                        <span>Versão {{ $version->number }}, de {{ $version->created_at?->format('d/m/Y H:i') }}@if ($version->creator), por {{ $version->creator->name }}@endif</span>
                        @foreach ($doc->tags as $tag)
                            <a href="{{ route('club-docs.index', ['tag' => $tag->name]) }}" class="rounded-full bg-subtle px-2.5 py-0.5 text-xs font-bold text-ink-2 hover:bg-grena-tint hover:text-grena-ink">#{{ $tag->name }}</a>
                        @endforeach
                    </div>

                    <div class="doc-prose" data-doc-content id="doc-content">{!! $html !!}</div>

                    <div class="mt-10 flex flex-col items-center gap-3 border-t border-line pt-8 text-center">
                        @if ($state === DocRead::STATE_DONE)
                            <x-pill kind="ok">Concluída em {{ $read->completed_at->format('d/m/Y') }}</x-pill>
                            <form method="POST" action="{{ route('club-docs.reopen', $doc) }}">
                                @csrf @method('DELETE')
                                <button class="text-sm text-ink-3 underline hover:text-ink">Desmarcar</button>
                            </form>
                        @else
                            <p class="font-display text-lg font-semibold text-ink">Fim da documentação</p>
                            <p class="text-sm text-ink-2">Terminou de ler? Marque como concluída para acompanhar seu progresso.</p>
                            <form method="POST" action="{{ route('club-docs.complete', $doc) }}">
                                @csrf
                                <x-primary-button><x-icon name="check" /> Marcar como concluída</x-primary-button>
                            </form>
                        @endif
                        @if ($trail && $trail['next'])
                            <a href="{{ route('club-docs.show', [$trail['next'], 'conjunto' => $trail['collection']->slug]) }}" class="text-sm font-bold text-grena-ink hover:underline">Próxima do conjunto: {{ $trail['next']->title }} →</a>
                        @endif
                    </div>
                </article>

                @if ($attachments->isNotEmpty() || $canAttach)
                    {{-- Anexos: quem lê baixa; quem edita põe e tira (tirado fica no histórico). --}}
                    <section id="anexos" class="scroll-mt-6 rounded-card bg-surface p-5 shadow-card">
                        <h3 class="mb-3 flex items-center gap-2 text-base font-bold text-ink"><x-icon name="paperclip" class="h-4 w-4" /> Anexos @if ($attachments->isNotEmpty())<span class="text-sm font-normal text-ink-3">({{ $attachments->count() }})</span>@endif</h3>

                        @if ($attachments->isNotEmpty())
                            <ul class="flex flex-col divide-y divide-line">
                                @foreach ($attachments as $file)
                                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5">
                                        <a href="{{ route('club-docs.attachments.download', [$doc, $file->id]) }}" class="min-w-0 flex-1 break-all font-semibold text-grena-ink hover:underline" @if ($file->inlineMime()) target="_blank" rel="noopener" @endif>
                                            <x-icon :name="$file->inlineMime() ? 'eye' : 'download'" class="mr-1 inline h-4 w-4" />{{ $file->name }}
                                        </a>
                                        <span class="text-xs text-ink-3">{{ strtoupper($file->extension()) ?: 'ARQUIVO' }} · {{ $file->humanSize() }} · {{ $file->created_at?->format('d/m/Y') }}@if ($file->uploader), {{ $file->uploader->name }}@endif</span>
                                        @if ($canAttach)
                                            <form method="POST" action="{{ route('club-docs.attachments.destroy', [$doc, $file->id]) }}" onsubmit="return confirm('Tirar o anexo {{ addslashes($file->name) }}? Ele continua no histórico da documentação.')">
                                                @csrf @method('DELETE')
                                                <button class="text-xs font-bold text-danger hover:underline">Tirar</button>
                                            </form>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="text-sm text-ink-3">Nenhum anexo ainda.</p>
                        @endif

                        @if ($canAttach)
                            <form method="POST" action="{{ route('club-docs.attachments.store', $doc) }}" enctype="multipart/form-data" class="mt-4 flex flex-col gap-2 border-t border-line pt-4" x-data="{ count: 0 }">
                                @csrf
                                <label class="flex cursor-pointer flex-wrap items-center gap-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-subtle px-3 py-1.5 text-sm font-bold text-ink-2 hover:bg-grena-tint hover:text-grena-ink"><x-icon name="plus" class="h-4 w-4" /> Escolher arquivos</span>
                                    <span class="text-sm text-ink-3" x-text="count ? count + (count === 1 ? ' arquivo escolhido' : ' arquivos escolhidos') : 'PDF, planilha, documento, imagem, script ou .zip — até 20 MB cada'"></span>
                                    <input type="file" name="files[]" multiple class="sr-only" accept="{{ collect(\App\Models\Docs\DocAttachment::EXTENSIONS)->map(fn ($e) => '.' . $e)->implode(',') }}" @change="count = $event.target.files.length">
                                </label>
                                <x-input-error :messages="array_merge($errors->get('files'), $errors->get('files.*') ? array_merge(...array_values($errors->get('files.*'))) : [])" />
                                <div x-show="count" x-cloak>
                                    <x-primary-button><x-icon name="paperclip" /> Anexar</x-primary-button>
                                </div>
                            </form>
                        @endif
                    </section>
                @endif

                @if ($citedBy->isNotEmpty())
                    <section class="rounded-card bg-surface p-5 shadow-card">
                        <h3 class="mb-3 text-base font-bold text-ink">Citada em</h3>
                        <ul class="flex flex-col gap-2">
                            @foreach ($citedBy as $other)
                                <li><a href="{{ route('club-docs.show', $other) }}" class="font-semibold text-grena-ink hover:underline">{{ $other->title }}</a> <span class="text-xs text-ink-3">· {{ $other->audienceLabel() }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            <aside class="flex flex-col gap-4 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:self-start lg:overflow-y-auto">
                @if (count($toc) > 1)
                    <nav class="doc-toc rounded-card bg-surface p-5 shadow-card" data-doc-toc aria-label="Nesta documentação">
                        <p class="mb-2 text-xs font-bold uppercase tracking-[0.14em] text-ink-3">Nesta documentação</p>
                        <ul class="flex flex-col text-sm">
                            @foreach ($toc as $item)
                                <li style="padding-left: {{ ($item['level'] - 1) * 12 }}px">
                                    <a href="#{{ $item['id'] }}" class="block border-l-2 border-transparent py-1 pl-3 text-ink-2 hover:text-ink">{{ $item['text'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif

                <section class="rounded-card bg-surface p-5 shadow-card">
                    <p class="mb-2 text-xs font-bold uppercase tracking-[0.14em] text-ink-3">Sua leitura</p>
                    <x-pill :kind="DocRead::pill($state)" :icon="false">{{ DocRead::STATES[$state] }}</x-pill>
                    <p class="mt-2 text-sm text-ink-2"><span id="doc-progress-label">{{ $read->percent }}</span>% lido</p>
                </section>

                @if ($collections->isNotEmpty())
                    <section class="rounded-card bg-surface p-5 shadow-card">
                        <p class="mb-2 text-xs font-bold uppercase tracking-[0.14em] text-ink-3">Faz parte de</p>
                        <ul class="flex flex-col gap-1.5 text-sm">
                            @foreach ($collections as $collection)
                                <li><a href="{{ route('club-docs.show', [$doc, 'conjunto' => $collection->slug]) }}" class="font-semibold text-grena-ink hover:underline">{{ $collection->title }}</a></li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($canManage)
                    <section class="flex flex-col gap-2 rounded-card bg-surface p-5 shadow-card">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-ink-3">Gerenciar</p>
                        <a href="{{ route('club-docs.readers', $doc) }}" class="text-sm font-bold text-grena-ink hover:underline">Quem leu</a>
                        @unless ($doc->isFromRepository())
                        <form method="POST" action="{{ route('club-docs.archive', $doc) }}">
                            @csrf
                            <button class="text-sm font-bold text-ink-2 hover:text-ink">{{ $doc->status === Doc::STATUS_ARCHIVED ? 'Desarquivar' : 'Arquivar' }}</button>
                        </form>
                        <form method="POST" action="{{ route('club-docs.destroy', $doc) }}" onsubmit="return confirm('Excluir esta documentação? Ela sai da lista e os links para ela ficam indisponíveis. O histórico fica guardado no banco.')">
                            @csrf @method('DELETE')
                            <button class="text-sm font-bold text-danger hover:underline">Excluir</button>
                        </form>
                        @endunless
                    </section>
                @endif
            </aside>
        </div>
    </x-page>

    <script>
        (function () {
            const article = document.getElementById('doc-content');
            const bar = document.getElementById('doc-progress-bar');
            const label = document.getElementById('doc-progress-label');
            const url = @js(route('club-docs.progress', $doc));
            const token = document.querySelector('meta[name="csrf-token"]').content;
            let best = {{ (int) $read->percent }};
            let sent = best;

            function measure() {
                const rect = article.getBoundingClientRect();
                const total = rect.height - window.innerHeight * 0.6;
                const seen = -rect.top + window.innerHeight * 0.4;
                // Texto curto, que cabe na tela: abrir já é ler tudo.
                const percent = total <= 0 ? 100 : Math.round(Math.max(0, Math.min(1, seen / total)) * 100);
                if (percent > best) {
                    best = percent;
                    bar.style.width = best + '%';
                    label.textContent = best;
                }
            }

            function send(beacon) {
                if (best < sent + 5 && !(beacon && best > sent)) return;
                sent = best;
                const body = new FormData();
                body.append('_token', token);
                body.append('percent', best);
                if (beacon && navigator.sendBeacon) {
                    navigator.sendBeacon(url, body);
                } else {
                    fetch(url, { method: 'POST', body, headers: { 'Accept': 'application/json' } }).catch(() => {});
                }
            }

            window.addEventListener('scroll', measure, { passive: true });
            setInterval(() => send(false), 4000);
            document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') send(true); });
            measure();
        })();
    </script>
</x-app-layout>

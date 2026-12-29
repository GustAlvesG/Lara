{{--
    Um conjunto: as documentações em ordem, o estado de leitura de cada uma e
    o "Continuar" (a primeira ainda não concluída). A leitura aberta daqui
    leva ?conjunto= para ter Anterior/Próxima.
--}}
@php
    use App\Models\Docs\Doc;
    use App\Models\Docs\DocRead;
    $percent = $total ? (int) floor($done * 100 / $total) : 0;
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title :title="$collection->title" :back="route('club-docs.collections.index')">
            {{ $collection->description }}
            <x-slot:actions>
                @if ($canWrite)
                    <x-secondary-button-a href="{{ route('club-docs.collections.edit', $collection) }}"><x-icon name="pencil" /> Editar conjunto</x-secondary-button-a>
                @endif
                @if ($next)
                    <x-primary-button-a href="{{ route('club-docs.show', [$next, 'conjunto' => $collection->slug]) }}"><x-icon name="arrow-right" /> {{ $done ? 'Continuar' : 'Começar' }}</x-primary-button-a>
                @endif
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')

        <section class="rounded-card bg-surface p-5 shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-ink-2"><span class="font-bold text-ink">{{ $done }} de {{ $total }}</span> concluídas</p>
                @if ($total && $done === $total)
                    <x-pill kind="ok">Conjunto concluído</x-pill>
                @endif
            </div>
            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-subtle" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progresso no conjunto">
                <div class="h-full rounded-full bg-grena" style="width: {{ $percent }}%"></div>
            </div>
        </section>

        @if ($drafts->isNotEmpty())
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-card bg-warn-soft px-5 py-4">
                <div class="min-w-0 flex-1 text-sm text-ink-2">
                    <p class="font-bold text-warn">{{ $drafts->count() === 1 ? '1 rascunho neste conjunto' : $drafts->count() . ' rascunhos neste conjunto' }}</p>
                    <p class="mt-1">
                        @foreach ($drafts as $draft)<a href="{{ route('club-docs.show', $draft) }}" class="font-bold text-grena-ink hover:underline">{{ $draft->title }}</a>@if (! $loop->last), @endif @endforeach
                    </p>
                    <p class="mt-1 text-xs text-ink-3">Só quem edita vê. Publicados, aparecem aqui para quem lê, no lugar deles na ordem.</p>
                </div>
                <form method="POST" action="{{ route('club-docs.collections.publish', $collection) }}" onsubmit="return confirm('Publicar os rascunhos deste conjunto?')">
                    @csrf
                    <x-primary-button><x-icon name="check" /> {{ $drafts->count() === 1 ? 'Publicar rascunho' : 'Publicar todos' }}</x-primary-button>
                </form>
            </section>
        @endif

        @if ($docs->isEmpty())
            <x-empty-state icon="doc">
                Nenhuma documentação deste conjunto está publicada para você.
                @if ($canWrite) <a href="{{ route('club-docs.collections.edit', $collection) }}" class="font-bold text-grena-ink hover:underline">Escolher as documentações</a>. @endif
            </x-empty-state>
        @else
            <ol class="flex flex-col gap-3">
                @foreach ($docs as $doc)
                    @php $state = $states[$doc->id]; @endphp
                    <li class="relative flex items-start gap-4 rounded-card bg-surface p-5 shadow-card ring-1 ring-transparent transition hover:ring-line-strong">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full font-mono text-sm font-bold {{ $state === DocRead::STATE_DONE ? 'bg-ok-soft text-ok' : 'bg-subtle text-ink-2' }}">
                            @if ($state === DocRead::STATE_DONE)<x-icon name="check" class="h-4 w-4" />@else{{ $loop->iteration }}@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('club-docs.show', [$doc, 'conjunto' => $collection->slug]) }}" class="font-display text-base font-semibold text-ink after:absolute after:inset-0 hover:text-grena-ink">{{ $doc->title }}</a>
                                <x-pill :kind="DocRead::pill($state)" :icon="false">{{ DocRead::STATES[$state] }}</x-pill>
                                @if ($doc->status === Doc::STATUS_ARCHIVED)<x-pill kind="off">Arquivada</x-pill>@endif
                            </div>
                            @if ($doc->summary)
                                <p class="mt-1 line-clamp-2 text-sm text-ink-2">{{ $doc->summary }}</p>
                            @endif
                            <p class="mt-1 text-xs text-ink-3">{{ $doc->audienceLabel() }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($collection->isFromRepository())
            <p class="text-xs text-ink-3">Conjunto criado pelo Lara a partir de uma pasta do repositório. Pode mudar o nome, a ordem e o que entra; a cada versão nova do Lara, só os arquivos novos são acrescentados no fim.</p>
        @endif
        @if ($canManage)
            <form method="POST" action="{{ route('club-docs.collections.destroy', $collection) }}" class="self-end"
                  onsubmit="return confirm('Excluir o conjunto? As documentações continuam lá.')">
                @csrf @method('DELETE')
                <button class="text-sm font-bold text-danger hover:underline">Excluir conjunto</button>
            </form>
        @endif
    </x-page>
</x-app-layout>

{{--
    Tela do contrato: a leitura (prévia), a validação da Gerência (aprovar ou
    devolver com observações por cláusula), o que mudou desde a última
    devolução, anexos, versões, histórico e o documento de assinatura.

    05/11/2026: as duas colunas rolam cada uma por si (split-xl); o andamento da
    assinatura aparece aqui (quem assinou e quem falta); o presidente, com o contrato
    aguardando a assinatura dele, pode recusar e devolver para revisão (contracts.refuse-signature).
    Cartão "Cancelar ou arquivar" (05/11/2026): cancelar até a assinatura terminar (cancela o documento
    junto), arquivar qualquer um; os dois com motivo obrigatório.
    11/12/2026: o texto aparece no leitor (partials/reader), no jeito do editor
    em tela cheia; a validação da Gerência e a recusa do presidente foram para
    o painel da direita, e a observação por cláusula é escrita na própria
    cláusula (o campo pertence ao formulário #ctDecide).
--}}
@php
    use App\Models\SignatureContract as C;
    use App\Models\SignatureContractVersion as V;

    $f = 'w-full rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-ink focus:border-grena focus:ring-2 focus:ring-grena-tint';
    $card = 'space-y-3 rounded-card bg-surface p-5 shadow-card';
    $h = 'font-display text-base font-semibold text-ink';
    $btn = 'inline-flex h-10 items-center rounded-full px-4 text-sm font-bold transition';
    $kind = match ($contract->status) {
        C::STATUS_IN_REVIEW => 'warn',
        C::STATUS_RETURNED => 'info',
        C::STATUS_APPROVED => 'ok',
        C::STATUS_CANCELED => 'danger',
        default => 'off',
    };
    $podeDecidir = auth()->user()->can('decide', $contract);
    $podeEditar = auth()->user()->can('update', $contract);
    $podeEnviar = auth()->user()->can('submit', $contract);
    $podeGerir = auth()->user()->can('manage', $contract);
    $anexosAbertos = in_array($contract->status, [C::STATUS_DRAFT, C::STATUS_RETURNED, C::STATUS_IN_REVIEW], true);
    $erros = collect($problems)->where('level', 'error');
    $abertas = $contract->comments->whereNull('resolved_at');
    $documento = $contract->document;
    $podeRecusar = auth()->user()->can('refuseSignature', $contract);
    $docEncerrado = $documento && in_array($documento->status, [\App\Models\SignatureDocument::STATUS_CANCELED, \App\Models\SignatureDocument::STATUS_REFUSED], true);
@endphp
<x-app-layout :bootstrap-grid="false">
    @include('signature.contracts.partials.styles')

    <x-page wide>
        <x-page-title :title="($contract->number ? $contract->number . ' — ' : '') . $contract->title" :back="route('contracts.index')">
            <x-pill :kind="$kind">{{ $contract->statusLabel() }}</x-pill>
            <span class="ml-1">setor {{ $contract->sector_name ?? '—' }} · redigido por {{ $contract->created_by_name ?? '—' }}</span>
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('contracts.docx', $contract) }}"><x-icon name="download" /> Word</x-secondary-button-a>
                @if($podeEditar)
                    <x-secondary-button-a href="{{ route('contracts.edit', $contract) }}"><x-icon name="pencil" /> {{ $contract->status === C::STATUS_IN_REVIEW ? 'Ajustar o texto' : 'Editar' }}</x-secondary-button-a>
                @endif
                @if($podeEnviar)
                    <form method="POST" action="{{ route('contracts.submit', $contract) }}" onsubmit="return confirm('Enviar à Gerência para validação?')">
                        @csrf
                        <x-primary-button>Enviar à Gerência</x-primary-button>
                    </form>
                @endif
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')

        {{--
            Andamento do contrato (exibição, 11/11/2026): a fase de agora no
            caminho rascunho → Gerência → aprovado → assinaturas → assinado, e
            quem ainda falta assinar, antes de qualquer detalhe.
        --}}
        @php
            $progresso = $contract->signingProgress();
            $fasesCt = ['Rascunho', 'Validação da Gerência', 'Aprovado', 'Em assinatura', 'Assinado'];
            $faseCt = match (true) {
                $contract->status === C::STATUS_APPROVED && $contract->isSigned() => 4,
                $contract->status === C::STATUS_APPROVED && $progresso && $progresso['signed'] > 0 => 3,
                $contract->status === C::STATUS_APPROVED && $documento => 3,
                $contract->status === C::STATUS_APPROVED => 2,
                $contract->status === C::STATUS_IN_REVIEW => 1,
                default => 0,
            };
            $cancelado = $contract->status === C::STATUS_CANCELED;
        @endphp
        <section class="mod-band mod-band--pen rounded-[28px] shadow-card" aria-label="Andamento do contrato">
            <div class="auth-enter flex flex-col gap-7 p-6 sm:p-8">
                <div class="flex flex-wrap items-end justify-between gap-6">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">
                            {{ $contract->isAddendum() ? 'Aditivo' : 'Contrato' }}{{ $contract->counterpartyName() ? ' · ' . $contract->counterpartyName() : '' }}{{ $contract->clubIsContracted() ? ' · clube contratado' : '' }}
                        </p>
                        <p class="mt-2 font-display text-[26px] font-semibold leading-tight tracking-tight sm:text-[32px]">
                            {{ $progresso && $contract->status === C::STATUS_APPROVED ? $progresso['label'] : $contract->statusLabel() }}
                        </p>
                        @if($contract->status === C::STATUS_RETURNED)
                            <p class="mt-1 text-sm text-white/75">Devolvido pela Gerência: veja as observações e ajuste o texto.</p>
                        @endif
                    </div>
                    @if($progresso && $progresso['total'] > 0)
                        <div class="w-full max-w-xs">
                            <p class="font-mono text-[34px] font-semibold leading-none">{{ $progresso['signed'] }}<span class="text-white/50">/{{ $progresso['total'] }}</span></p>
                            <p class="mt-1 text-sm text-white/70">assinaturas</p>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-white/15" role="meter" aria-label="Assinaturas colhidas" aria-valuemin="0" aria-valuemax="{{ $progresso['total'] }}" aria-valuenow="{{ $progresso['signed'] }}">
                                <div class="h-full rounded-full bg-[rgb(var(--pen-glow))]" style="width: {{ $progresso['signed'] / $progresso['total'] * 100 }}%"></div>
                            </div>
                            @if($progresso['refused'])
                                <p class="mt-2 text-xs font-bold text-[rgb(252_165_165)]">Recusado por {{ $progresso['refused'] }}</p>
                            @elseif($progresso['pending'])
                                <p class="mt-2 text-xs text-white/70">Falta: {{ implode(', ', $progresso['pending']) }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                <ol class="grid grid-cols-2 gap-3 sm:grid-cols-5" aria-label="Fases do contrato">
                    @foreach($fasesCt as $i => $nomeFase)
                        @php
                            $est = $cancelado && $i === $faseCt ? 'parou' : ($i < $faseCt || ($i === $faseCt && $i === 4) ? 'feito' : ($i === $faseCt ? 'atual' : 'depois'));
                        @endphp
                        <li class="flex items-center gap-2.5" @if($i === $faseCt) aria-current="step" @endif>
                            <span @class([
                                'grid h-8 w-8 shrink-0 place-items-center rounded-full font-mono text-xs font-bold',
                                'bg-[rgb(134_239_172)] text-[rgb(var(--pen-ink))]' => $est === 'feito',
                                'bg-white text-[rgb(var(--pen-ink))] ring-4 ring-white/25' => $est === 'atual',
                                'bg-[rgb(252_165_165)] text-[rgb(var(--pen-ink))]' => $est === 'parou',
                                'bg-white/10 text-white/60' => $est === 'depois',
                            ]) aria-hidden="true">{{ $est === 'feito' ? '✓' : ($est === 'parou' ? '✕' : $i + 1) }}</span>
                            <span class="text-sm font-semibold {{ $est === 'depois' ? 'text-white/55' : 'text-white' }}">{{ $nomeFase }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        @if($contract->isArchived())
            <div class="rounded-card bg-subtle px-5 py-3 text-sm text-ink-2">
                <b class="text-ink">Arquivado</b> em {{ $contract->archived_at->format('d/m/Y H:i') }} por {{ $contract->archived_by_name ?? '—' }}:
                ele só aparece na aba Arquivados da lista. Nada mudou no contrato.
            </div>
        @endif

        @if(session('contractProblems'))
            <div class="{{ $card }}">
                <p class="{{ $h }}">O que falta</p>
                @include('signature.contracts.partials.problems', ['problems' => session('contractProblems')])
            </div>
        @endif

        <div class="split-xl grid grid-cols-1 gap-6 xl:grid-cols-5">
            <div class="split-pane space-y-6 xl:col-span-3">

                {{-- Revisão automática pelo Claude --}}
                @if($aiEnabled && ($aiReview || auth()->user()->can('aiReview', $contract)))
                    @include('signature.contracts.partials.ai-review', ['podeDecidir' => $podeDecidir])
                @endif

                {{-- O que mudou desde a última devolução --}}
                @if($diff && $diff['changed'])
                    <div class="{{ $card }} ct-diff" id="ct-diff">
                        <p class="{{ $h }}">O que mudou desde a versão {{ $diffVersion->version }} (devolvida)</p>
                        @if($diff['fields'] !== [])
                            <ul class="list-disc space-y-1 pl-5 text-sm text-ink">
                                @foreach($diff['fields'] as $linha)
                                    <li>{{ $linha }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @foreach($diff['removed'] as $titulo)
                            <p class="text-sm"><del>Cláusula removida: {{ $titulo }}</del></p>
                        @endforeach
                        @foreach($diff['clauses'] as $c)
                            @continue($c['status'] === 'same')
                            <div class="rounded-xl border border-line p-3 text-sm">
                                <p class="font-bold text-ink">
                                    <a href="#ct-{{ $c['uid'] }}" class="hover:underline">Cláusula {{ $c['number'] }} – {{ $c['title'] }}</a>
                                    @if($c['status'] === 'added') <span class="ml-1 rounded-full bg-ok-soft px-2 text-xs text-ok">nova</span> @endif
                                </p>
                                @if($c['title_diff'])
                                    <p class="text-xs text-ink-2">Título: {!! $c['title_diff'] !!}</p>
                                @endif
                                @foreach($c['items'] as $item)
                                    <p class="mt-1 text-ink">{!! $item['html'] !!}</p>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- O texto, no jeito do editor em tela cheia (11/12/2026): folha A4, sumário, zoom, tela cheia, observações na cláusula. --}}
                @include('signature.contracts.partials.reader')
            </div>

            <aside class="split-pane space-y-4 xl:col-span-2">
                {{-- O presidente recusa a assinatura e devolve para revisão (05/11/2026). --}}
                @if($podeRecusar)
                    <form method="POST" action="{{ route('contracts.refuse-signature', $contract) }}" class="{{ $card }} border-2 border-warn"
                          onsubmit="return confirm('Recusar a assinatura? O contrato volta para quem redigiu, com o seu motivo, e as assinaturas recomeçam do zero quando ele for aprovado de novo.')">
                        @csrf
                        <p class="{{ $h }}">Aguardando a sua assinatura</p>
                        <p class="text-sm text-ink-2">
                            Você assina este contrato pelo clube no tablet da Diretoria. Se não concorda com o texto, recuse aqui
                            dizendo o que precisa mudar: o contrato volta para quem redigiu, passa de novo pela Gerência e, aprovado,
                            gera um documento novo — quem já assinou assina de novo.
                        </p>
                        <div>
                            <label class="mb-1 block text-xs font-bold text-ink-2" for="refuse_reason">Motivo da recusa</label>
                            <textarea id="refuse_reason" name="reason" rows="3" maxlength="2000" required class="{{ $f }}"
                                      placeholder="Ex.: a cláusula 4 precisa prever a multa por atraso; o prazo de vigência é de 6 meses, não 12.">{{ old('reason') }}</textarea>
                            @error('reason')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="{{ $btn }} bg-danger text-white hover:opacity-90">Recusar e devolver para revisão</button>
                        </div>
                    </form>
                @endif

                {{-- Validação da Gerência --}}
                @if($podeDecidir)
                    <form method="POST" action="{{ route('contracts.decide', $contract) }}" id="ctDecide" class="{{ $card }} border-2 border-warn">
                        @csrf
                        <p class="{{ $h }}">Validação da Gerência</p>
                        <p class="text-sm text-ink-2">
                            Leia o contrato. Para pedir mudanças, escreva as observações (a geral aqui, as de cada cláusula no próprio texto) e devolva.
                            Se preferir ajustar você mesmo, use "Ajustar o texto" e depois aprove.
                        </p>
                        @if($erros->isNotEmpty())
                            <p class="rounded-xl bg-danger-soft px-3 py-2 text-sm text-ink">
                                Há {{ $erros->count() }} {{ $erros->count() === 1 ? 'problema' : 'problemas' }} que impedem a aprovação (ver "Conferência").
                            </p>
                        @endif
                        <div>
                            <label class="mb-1 block text-xs font-bold text-ink-2" for="note">Observação geral</label>
                            <textarea id="note" name="note" rows="3" maxlength="3000" class="{{ $f }}">{{ old('note') }}</textarea>
                        </div>
                        {{-- Observação por cláusula (11/12/2026): escrita na própria cláusula, no texto (botão "+ Observação"); o campo pertence a este formulário. --}}
                        <div class="rounded-xl bg-subtle px-3 py-2 text-sm text-ink-2">
                            <b class="text-ink">Observações por cláusula:</b> use <b>+ Observação nesta cláusula</b> no texto do contrato.
                            <span data-decide-notes>Nenhuma ainda.</span>
                        </div>
                        {{-- Visto da Gerência: o PNG que o gerente enviou em "Meu visto" (11/12/2026), não mais desenhado. --}}
                        @php
                            $temVisto = app(\App\Services\Signature\Contracts\ContractApprovalInitials::class)->has(auth()->id());
                        @endphp
                        <div class="rounded-xl border border-line p-3 text-ink">
                            @if($temVisto)
                                <p class="mb-2 text-xs font-bold text-ink-2">Seu visto, em todas as páginas</p>
                                <img src="{{ route('contracts.initials.image') }}" alt="Seu visto" class="mx-auto max-h-20 max-w-full">
                                <p class="mt-2 text-xs text-ink-2">Ao aprovar, o documento é congelado e enviado: primeiro à diretoria e às testemunhas; a contratada recebe depois da assinatura do presidente. <a href="{{ route('contracts.initials.edit') }}" class="font-bold text-grena-ink hover:underline">Trocar o visto</a></p>
                            @else
                                <p class="text-sm"><b>Você ainda não enviou o seu visto.</b> Ele vai em todas as páginas do contrato e é obrigatório para aprovar.</p>
                                <a href="{{ route('contracts.initials.edit') }}" class="mt-2 inline-block text-sm font-bold text-grena-ink hover:underline">Enviar meu visto (PNG)</a>
                            @endif
                        </div>
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="submit" name="decision" value="return" class="{{ $btn }} bg-subtle text-ink hover:bg-line">Devolver com observações</button>
                            <button type="submit" name="decision" value="approve" class="{{ $btn }} bg-ok text-white hover:bg-ok/90 dark:text-canvas" @disabled($erros->isNotEmpty() || !$temVisto)
                                    data-approve-confirm>
                                Aprovar
                            </button>
                        </div>
                    </form>
                    <script>
                        document.querySelector('[data-approve-confirm]')?.addEventListener('click', function (e) {
                            if (!confirm('Aprovar? O contrato ganha número, o seu visto vai em todas as páginas, e o documento é congelado e enviado para assinatura (a contratada recebe depois do presidente).')) {
                                e.preventDefault();
                            }
                        });
                    </script>
                @endif

                {{-- Documento de assinatura e o andamento (05/11/2026: acompanhar dentro de Contratos) --}}
                @if($contract->status === C::STATUS_APPROVED)
                    <div class="{{ $card }}">
                        <p class="{{ $h }}">Assinatura</p>
                        @if($documento)
                            <p class="text-sm text-ink">
                                @if(auth()->user()->can('view', $documento))
                                    <a href="{{ route('contract-signatures.show', $documento) }}" class="font-bold text-grena-ink hover:underline">{{ $documento->title }}</a>
                                @else
                                    <b>{{ $documento->title }}</b>
                                @endif
                            </p>
                            @include('signature.contracts.partials.signing-progress', ['contract' => $contract])
                            @if($documento->status === \App\Models\SignatureDocument::STATUS_DRAFT)
                                <p class="text-xs text-ink-2">Em rascunho: confira os signatários e os anexos e congele para colher as assinaturas.</p>
                            @elseif($documento->status === \App\Models\SignatureDocument::STATUS_REFUSED)
                                <p class="text-xs text-ink-2">Recusado por uma testemunha ou um fiador: gere um documento novo para colher as assinaturas de novo, ou reabra o contrato para alterar.</p>
                            @endif
                        @else
                            <p class="text-sm text-ink-2">Sem documento de assinatura.</p>
                        @endif
                        @if($podeGerir && (!$documento || $docEncerrado))
                            <form method="POST" action="{{ route('contracts.document', $contract) }}">
                                @csrf
                                <x-primary-button size="sm">Gerar documento de assinatura</x-primary-button>
                            </form>
                        @endif
                        <div class="flex flex-wrap gap-2 border-t border-line pt-3">
                            @can('addendum', $contract)
                                <form method="POST" action="{{ route('contracts.addendum', $contract) }}" onsubmit="return confirm('Criar um aditivo deste contrato?')">
                                    @csrf
                                    <x-secondary-button type="submit" size="sm">Criar aditivo</x-secondary-button>
                                </form>
                            @endcan
                            @if($podeGerir && (!$documento || !$documento->isFrozen() || $docEncerrado))
                                <form method="POST" action="{{ route('contracts.reopen', $contract) }}"
                                      onsubmit="return confirm('Reabrir para alteração? O rascunho do documento de assinatura é cancelado e o contrato precisa ser validado de novo.')">
                                    @csrf
                                    <x-secondary-button type="submit" size="sm">Reabrir para alteração</x-secondary-button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Conferência --}}
                @if(in_array($contract->status, [C::STATUS_DRAFT, C::STATUS_RETURNED, C::STATUS_IN_REVIEW], true))
                    <div class="{{ $card }}">
                        <p class="{{ $h }}">Conferência</p>
                        @include('signature.contracts.partials.problems', ['problems' => $problems, 'links' => true])
                    </div>
                @endif

                {{-- Observações --}}
                @if($contract->comments->isNotEmpty())
                    <div class="{{ $card }}">
                        <p class="{{ $h }}">Observações da Gerência
                            @if($abertas->isNotEmpty()) <span class="text-xs font-normal text-warn">({{ $abertas->count() }} em aberto)</span> @endif
                        </p>
                        @foreach($contract->comments->sortByDesc('id') as $comment)
                            <div @class(['rounded-xl px-3 py-2 text-sm', 'bg-warn-soft' => !$comment->isResolved(), 'bg-subtle text-ink-2' => $comment->isResolved()])>
                                <p class="text-xs font-bold">
                                    @if($comment->clause_uid && isset($outline[$comment->clause_uid]))<a href="#ct-{{ $comment->clause_uid }}" class="hover:underline">{{ $outline[$comment->clause_uid]['label'] }}</a>@else{{ $comment->clause_uid ? 'Cláusula removida' : 'Geral' }}@endif
                                    · {{ $comment->author_name }} · {{ $comment->created_at?->format('d/m H:i') }}
                                </p>
                                <p class="whitespace-pre-line">{{ $comment->body }}</p>
                                @if($podeGerir)
                                <form method="POST" action="{{ route('contracts.comments.resolve', [$contract, $comment]) }}" class="mt-1">
                                    @csrf
                                    <input type="hidden" name="resolved" value="{{ $comment->isResolved() ? 0 : 1 }}">
                                    <button type="submit" class="text-xs font-bold text-grena-ink hover:underline">
                                        {{ $comment->isResolved() ? 'Resolvida por ' . $comment->resolved_by_name . ' — reabrir' : 'Marcar como resolvida' }}
                                    </button>
                                </form>
                                @elseif($comment->isResolved())
                                    <p class="mt-1 text-xs">Resolvida por {{ $comment->resolved_by_name }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Anexos --}}
                <div class="{{ $card }}">
                    <p class="{{ $h }}">Anexos</p>
                    <p class="text-xs text-ink-3">Propostas, projetos: fazem parte do documento. Aparecem depois do texto, na leitura e na validação, e entram nas páginas do documento de assinatura.</p>
                    @forelse($contract->attachments as $anexo)
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <div class="min-w-0">
                                <a href="{{ route('contracts.attachments.show', [$contract, $anexo]) }}" target="_blank" class="block truncate font-bold text-grena-ink hover:underline">{{ $anexo->label }}</a>
                                @if($anexosAbertos && $podeGerir)
                                    <form method="POST" action="{{ route('contracts.attachments.update', [$contract, $anexo]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <label class="inline-flex items-center gap-1.5 text-xs text-ink-2">
                                            <input type="checkbox" name="with_initials" value="1" @checked($anexo->with_initials) onchange="this.form.submit()" class="rounded border-line-strong text-grena focus:ring-grena-tint">
                                            Visto em todas as páginas
                                        </label>
                                    </form>
                                @else
                                    <span class="text-xs text-ink-3">{{ $anexo->with_initials ? 'Com visto em todas as páginas' : 'Sem visto de página' }}</span>
                                @endif
                            </div>
                            @if($anexosAbertos && $podeGerir)
                                <form method="POST" action="{{ route('contracts.attachments.destroy', [$contract, $anexo]) }}" onsubmit="return confirm('Remover o anexo?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-bold text-danger hover:underline">Remover</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-ink-2">Nenhum anexo.</p>
                    @endforelse
                    @if($anexosAbertos && $podeGerir)
                        <form method="POST" action="{{ route('contracts.attachments.store', $contract) }}" enctype="multipart/form-data" class="space-y-2 border-t border-line pt-3">
                            @csrf
                            <input type="text" name="label" maxlength="120" class="{{ $f }}" placeholder="Anexo I — Proposta nº 3653498" required>
                            <input type="file" name="file" accept="application/pdf,image/jpeg,image/png" class="block w-full text-sm" required>
                            <label class="flex items-center gap-1.5 text-xs text-ink-2">
                                <input type="checkbox" name="with_initials" value="1" checked class="rounded border-line-strong text-grena focus:ring-grena-tint">
                                Visto em todas as páginas do anexo
                            </label>
                            <x-secondary-button type="submit" size="sm">Incluir anexo</x-secondary-button>
                        </form>
                    @endif
                </div>

                {{-- Vigência (05/11/2026): prazo a partir da assinatura ou data fixa; aviso a 60, 30 e 15 dias. --}}
                @php
                    $vigenciaRotulo = $contract->validityLabel();
                    $estadoVigencia = $contract->expiryState();
                    $diasVigencia = $contract->daysToExpiry();
                    $vig = \App\Services\Signature\Contracts\ContractContent::validity($contract->content['validity'] ?? null);
                @endphp
                @if($vigenciaRotulo || $contract->expires_on || ($podeGerir && $contract->isSigned()))
                    <div class="{{ $card }}">
                        <div class="flex items-center justify-between gap-2">
                            <p class="{{ $h }}">Vigência</p>
                            @if($estadoVigencia === 'expired')
                                <x-pill kind="danger">Vencido</x-pill>
                            @elseif($estadoVigencia === 'expiring')
                                <x-pill kind="warn">Vence em {{ $diasVigencia }} {{ $diasVigencia === 1 ? 'dia' : 'dias' }}</x-pill>
                            @endif
                        </div>
                        @if($contract->expires_on)
                            <p class="text-sm">
                                Até <b>{{ $contract->expires_on->format('d/m/Y') }}</b>
                                <span class="text-ink-2">· assinado em {{ $contract->signed_at?->format('d/m/Y') }} · {{ $vigenciaRotulo }}</span>
                            </p>
                        @elseif($vigenciaRotulo)
                            <p class="text-sm">{{ ucfirst($vigenciaRotulo) }}. <span class="text-ink-2">O término é calculado quando todos assinarem.</span></p>
                        @else
                            <p class="text-sm text-ink-2">Sem vigência informada: não há aviso de término.</p>
                        @endif

                        @if($podeGerir && $contract->isSigned())
                            <details @if($errors->has('validity.*')) open @endif>
                                <summary class="cursor-pointer text-xs font-bold text-grena-ink">{{ $vigenciaRotulo ? 'Mudar a vigência' : 'Informar a vigência' }}</summary>
                                <form method="POST" action="{{ route('contracts.validity', $contract) }}" class="mt-2 space-y-2">
                                    @csrf
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label for="v_months" class="block text-xs font-bold text-ink-2">Meses a partir da assinatura</label>
                                            <input type="number" id="v_months" name="validity[months]" min="1" max="{{ \App\Services\Signature\Contracts\ContractContent::MAX_VALIDITY_MONTHS }}" value="{{ old('validity.months', $vig['months']) }}" class="{{ $f }}">
                                        </div>
                                        <div>
                                            <label for="v_until" class="block text-xs font-bold text-ink-2">ou termina em</label>
                                            <input type="date" id="v_until" name="validity[until]" value="{{ old('validity.until', $vig['until']) }}" class="{{ $f }}">
                                        </div>
                                    </div>
                                    @error('validity.months')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                                    @error('validity.until')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                                    <p class="text-xs text-ink-3">Só a vigência muda: o texto e o documento assinado ficam como estão. Os avisos de término recomeçam.</p>
                                    <x-secondary-button type="submit" size="sm">Salvar vigência</x-secondary-button>
                                </form>
                            </details>
                        @endif
                    </div>
                @endif

                {{-- Aditivos. Marcar/desmarcar como aditivo antes da aprovação (05/11/2026): só completa. --}}
                @php $podeMudarTipo = auth()->user()->can('changeKind', $contract); @endphp
                @if($contract->parent || $contract->addenda->isNotEmpty() || ($podeMudarTipo && $addendumTargets->isNotEmpty()))
                    <div class="{{ $card }}">
                        <p class="{{ $h }}">Contrato e aditivos</p>
                        @if($contract->parent)
                            <p class="text-sm">Aditivo de
                                @can('view', $contract->parent)
                                    <a href="{{ route('contracts.show', $contract->parent) }}" class="font-bold text-grena-ink hover:underline">{{ $contract->parent->number }} — {{ $contract->parent->title }}</a>
                                @else
                                    <b>{{ $contract->parent->number }} — {{ $contract->parent->title }}</b>
                                @endcan
                            </p>
                            @if(!empty($contract->content['addendum']['base_number']) && $contract->content['addendum']['base_number'] !== $contract->parent->number)
                                <p class="text-xs text-ink-2">As variáveis do original vêm do último aditivo assinado: {{ $contract->content['addendum']['base_number'] }}.</p>
                            @endif
                            @if($podeMudarTipo)
                                <form method="POST" action="{{ route('contracts.unlink-addendum', $contract) }}"
                                      onsubmit="return confirm('Deixar de ser aditivo? O que veio do contrato original continua no texto.')">
                                    @csrf
                                    <button type="submit" class="text-xs font-bold text-danger hover:underline">Desmarcar como aditivo</button>
                                </form>
                            @endif
                        @elseif($podeMudarTipo && $addendumTargets->isNotEmpty())
                            <form method="POST" action="{{ route('contracts.link-addendum', $contract) }}" class="space-y-2"
                                  onsubmit="return confirm('Marcar como aditivo? Entram as partes, as variáveis e quem assina pela contratada que faltam; o que já está aqui fica.')">
                                @csrf
                                <label for="link_parent" class="block text-xs font-bold text-ink-2">É aditivo de um contrato assinado?</label>
                                <select id="link_parent" name="parent_id" class="{{ $f }}" required>
                                    <option value="">Escolha o contrato…</option>
                                    @foreach($addendumTargets as $alvo)
                                        <option value="{{ $alvo->id }}">{{ $alvo->number }} — {{ $alvo->title }}</option>
                                    @endforeach
                                </select>
                                <x-secondary-button type="submit" size="sm">Marcar como aditivo</x-secondary-button>
                            </form>
                        @endif
                        @foreach($contract->addenda as $aditivo)
                            <p class="text-sm"><a href="{{ route('contracts.show', $aditivo) }}" class="font-bold text-grena-ink hover:underline">{{ $aditivo->number ?? 'Aditivo sem número' }}</a> — {{ $aditivo->statusLabel() }}</p>
                        @endforeach
                    </div>
                @endif

                {{-- Versões --}}
                @if($contract->versions->isNotEmpty())
                    <div class="{{ $card }}">
                        <p class="{{ $h }}">Versões enviadas à Gerência</p>
                        @foreach($contract->versions as $versao)
                            <div class="text-sm">
                                <p><b>v{{ $versao->version }}</b> · {{ $versao->decisionLabel() }}</p>
                                <p class="text-xs text-ink-2">
                                    {{ $versao->by_reviewer ? 'Ajuste da Gerência' : 'Enviada' }} por {{ $versao->submitted_by_name ?? '—' }} em {{ $versao->submitted_at?->format('d/m/Y H:i') }}
                                    @if($versao->decided_at) · decidida por {{ $versao->decided_by_name }} em {{ $versao->decided_at->format('d/m/Y H:i') }} @endif
                                </p>
                                @if($versao->note && !$versao->by_reviewer)
                                    <p class="text-xs text-ink-2">Recado: {{ $versao->note }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Modelo --}}
                @can('manageLibrary', C::class)
                    <form method="POST" action="{{ route('contracts.save-model', $contract) }}" class="{{ $card }}">
                        @csrf
                        <p class="{{ $h }}">Salvar como modelo do setor</p>
                        <p class="text-xs text-ink-3">Leva título, termos, partes (papel, tipo e texto da qualificação), variáveis (sem valor), considerandos e cláusulas. Não leva os dados das pessoas nem quem assina.</p>
                        {{-- Substituir (11/12/2026): o texto vai para um modelo que já existe, em vez de criar outro. --}}
                        @if($sectorModels->isNotEmpty())
                            <div>
                                <label for="model_replace" class="mb-1 block text-xs font-bold text-ink-2">Salvar como</label>
                                <select id="model_replace" name="replace_id" class="{{ $f }} pr-10"
                                        onchange="const n=this.form.querySelector('[name=name]');n.required=!this.value;n.placeholder=this.value?'Em branco, mantém o nome':'Prestação de serviços — manutenção';this.form.querySelector('[data-replace-note]').hidden=!this.value">
                                    <option value="">Modelo novo</option>
                                    @foreach($sectorModels as $modeloDoSetor)
                                        <option value="{{ $modeloDoSetor->id }}" @selected((string) old('replace_id') === (string) $modeloDoSetor->id)>Substituir: {{ $modeloDoSetor->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <input type="text" name="name" maxlength="150" class="{{ $f }}" value="{{ old('name') }}" placeholder="{{ old('replace_id') ? 'Em branco, mantém o nome' : 'Prestação de serviços — manutenção' }}" aria-label="Nome do modelo" @required(!old('replace_id'))>
                        <p class="text-xs text-ink-3" data-replace-note @if(!old('replace_id')) hidden @endif>O texto do modelo escolhido é trocado pelo deste contrato. Quem assina e a vigência do modelo continuam; os contratos já feitos com ele não mudam.</p>
                        <x-secondary-button type="submit" size="sm">Salvar modelo</x-secondary-button>
                    </form>
                @endcan

                {{-- Histórico --}}
                <div class="{{ $card }}">
                    <p class="{{ $h }}">Histórico</p>
                    @foreach($contract->events as $evento)
                        <p class="text-sm text-ink">
                            {{ $evento->label() }}
                            <span class="block text-xs text-ink-2">{{ $evento->actor_name ?? 'Sistema' }} · {{ $evento->created_at?->format('d/m/Y H:i') }}</span>
                        </p>
                    @endforeach
                </div>

                {{-- Cancelar (até a assinatura terminar) e arquivar (qualquer um), motivo obrigatório (05/11/2026). --}}
                @php
                    $podeCancelar = auth()->user()->can('cancel', $contract);
                    $podeArquivar = auth()->user()->can('archive', $contract);
                    $podeExcluir = auth()->user()->can('delete', $contract);
                @endphp
                @if($podeCancelar || $podeArquivar || $podeExcluir)
                    <div class="{{ $card }}">
                        <p class="{{ $h }}">{{ $podeExcluir ? 'Excluir ou arquivar' : 'Cancelar ou arquivar' }}</p>

                        {{-- Excluir de vez (11/12/2026): só contrato cancelado. --}}
                        @if($podeExcluir)
                            <details class="group">
                                <summary class="cursor-pointer text-sm font-bold text-danger">Excluir o contrato</summary>
                                <form method="POST" action="{{ route('contracts.destroy', $contract) }}" class="mt-2 space-y-2"
                                      onsubmit="return confirm('Excluir este contrato de vez? Some da lista com o texto, as versões, o histórico e os anexos. Não dá para desfazer.')">
                                    @csrf
                                    @method('DELETE')
                                    <p class="text-xs text-ink-2">
                                        O contrato some da lista com o texto, as versões, as observações, o histórico e os anexos. Não dá para desfazer.
                                        @if($contract->signature_document_id)
                                            O documento de assinatura cancelado continua em Assinaturas, como registro.
                                        @endif
                                    </p>
                                    <button type="submit" class="{{ $btn }} bg-danger text-white hover:opacity-90">Excluir de vez</button>
                                </form>
                            </details>
                        @endif

                        @if($podeCancelar)
                            <details class="group" @if(old('_acao') === 'cancelar') open @endif>
                                <summary class="cursor-pointer text-sm font-bold text-danger">Cancelar o contrato</summary>
                                <form method="POST" action="{{ route('contracts.cancel', $contract) }}" class="mt-2 space-y-2"
                                      onsubmit="return confirm('Cancelar este contrato? {{ $contract->status === C::STATUS_APPROVED ? 'O documento de assinatura é cancelado junto: quem ainda não assinou não assina mais. ' : '' }}Não dá para desfazer.')">
                                    @csrf
                                    <input type="hidden" name="_acao" value="cancelar">
                                    <p class="text-xs text-ink-2">
                                        @if($contract->status === C::STATUS_APPROVED)
                                            O documento de assinatura é cancelado junto: quem ainda não assinou não assina mais.
                                        @endif
                                        Quem redigiu recebe o motivo por e-mail. Não dá para desfazer.
                                    </p>
                                    <label for="cancel_reason" class="block text-xs font-bold text-ink-2">Motivo do cancelamento</label>
                                    <textarea id="cancel_reason" name="reason" rows="2" maxlength="255" required class="{{ $f }}"
                                              placeholder="Ex.: o fornecedor desistiu; o serviço não será mais contratado.">{{ old('_acao') === 'cancelar' ? old('reason') : '' }}</textarea>
                                    @if(old('_acao') === 'cancelar') @error('reason')<p class="text-xs text-danger">{{ $message }}</p>@enderror @endif
                                    <button type="submit" class="{{ $btn }} bg-danger text-white hover:opacity-90">Cancelar o contrato</button>
                                </form>
                            </details>
                        @endif

                        @if($podeArquivar)
                            @if($contract->isArchived())
                                <p class="text-sm text-ink-2">Arquivado por {{ $contract->archived_by_name ?? '—' }} em {{ $contract->archived_at->format('d/m/Y H:i') }}.</p>
                                <form method="POST" action="{{ route('contracts.unarchive', $contract) }}">
                                    @csrf
                                    <x-secondary-button type="submit" size="sm">Desarquivar</x-secondary-button>
                                </form>
                            @else
                                <details class="group" @if(old('_acao') === 'arquivar') open @endif>
                                    <summary class="cursor-pointer text-sm font-bold text-ink">Arquivar</summary>
                                    <form method="POST" action="{{ route('contracts.archive', $contract) }}" class="mt-2 space-y-2">
                                        @csrf
                                        <input type="hidden" name="_acao" value="arquivar">
                                        <p class="text-xs text-ink-2">O contrato sai das abas da lista e vai para <b>Arquivados</b>. Nada muda nele, e dá para desarquivar.</p>
                                        <label for="archive_reason" class="block text-xs font-bold text-ink-2">Motivo</label>
                                        <textarea id="archive_reason" name="reason" rows="2" maxlength="255" required class="{{ $f }}"
                                                  placeholder="Ex.: contrato encerrado; rascunho que não vai seguir.">{{ old('_acao') === 'arquivar' ? old('reason') : '' }}</textarea>
                                        @if(old('_acao') === 'arquivar') @error('reason')<p class="text-xs text-danger">{{ $message }}</p>@enderror @endif
                                        <x-secondary-button type="submit" size="sm">Arquivar</x-secondary-button>
                                    </form>
                                </details>
                            @endif
                        @endif
                    </div>
                @endif
            </aside>
        </div>
    </x-page>
</x-app-layout>

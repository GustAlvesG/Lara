{{--
    Leitor do contrato na tela do contrato (11/12/2026), no jeito do editor em
    tela cheia: a folha A4 branca sobre a mesa cinza, com a mesma letra
    (Calibri, 1,5) e as mesmas margens, uma barra com Sumário, zoom e Tela
    cheia, e o que importa marcado na própria cláusula:

      - as observações da Gerência em aberto (as gerais no alto da folha);
      - "nova" / "mudou" desde a última versão devolvida (e os itens mudados);
      - o ponto vermelho/amarelo da Conferência, no sumário e na cláusula;
      - para quem valida, "+ Observação" em cada cláusula: o campo pertence ao
        formulário da validação (atributo form="ctDecide"), que fica no painel.

    Recebe: $contract, $preview (ContractRenderer::html), $problems, $diff,
    $diffVersion, $podeDecidir, $podeGerir. Sem JavaScript continua legível:
    sumário, zoom e tela cheia é que dependem dele.
--}}
@php
    $clausulas = array_values($contract->content['clauses'] ?? []);
    $uids = array_column($clausulas, 'uid');
    $abertasPorClausula = $contract->comments->whereNull('resolved_at')
        ->filter(fn($c) => $c->clause_uid && in_array($c->clause_uid, $uids, true))
        ->groupBy('clause_uid');
    $abertasGerais = $contract->comments->whereNull('resolved_at')
        ->reject(fn($c) => $c->clause_uid && in_array($c->clause_uid, $uids, true));
    $mostrarConferencia = in_array($contract->status, [\App\Models\SignatureContract::STATUS_DRAFT, \App\Models\SignatureContract::STATUS_RETURNED, \App\Models\SignatureContract::STATUS_IN_REVIEW], true);
    $nivelPorClausula = [];
    if ($mostrarConferencia) {
        foreach ($problems as $p) {
            if (!empty($p['clause'])) {
                $nivelPorClausula[$p['clause']] = ($nivelPorClausula[$p['clause']] ?? null) === 'error' || $p['level'] === 'error' ? 'error' : 'warning';
            }
        }
    }
    $problemasPorClausula = $mostrarConferencia ? collect($problems)->filter(fn($p) => !empty($p['clause']))->groupBy('clause') : collect();
    $mudancas = [];
    $itensMudados = [];
    if ($diff && $diff['changed']) {
        foreach ($diff['clauses'] as $c) {
            if ($c['status'] !== 'same') {
                $mudancas[$c['uid']] = $c['status'];
            }
            foreach ($c['items'] as $item) {
                if (in_array($item['status'], ['added', 'changed'], true)) {
                    $itensMudados[$item['uid']] = true;
                }
            }
        }
    }
    $temConsiderandos = !empty($contract->content['considerations']);

    // O que entra logo abaixo do título de cada cláusula. O HTML da prévia vem
    // do ContractRenderer (saneado); aqui só se acrescenta, nada do texto muda.
    $folha = preg_replace_callback(
        '~(<section class="ct-clause" id="ct-([^"]+)" data-clause="[^"]+">)(<h3>.*?</h3>)~s',
        function ($m) use ($abertasPorClausula, $mudancas, $problemasPorClausula, $nivelPorClausula, $diffVersion, $podeDecidir, $podeGerir, $contract) {
            $uid = $m[2];
            $abre = $m[1];
            if (isset($nivelPorClausula[$uid])) {
                $abre = str_replace('class="ct-clause"', 'class="ct-clause has-' . $nivelPorClausula[$uid] . '"', $abre);
            }

            return $abre . view('signature.contracts.partials.reader-clause', [
                'uid' => $uid,
                'heading' => $m[3],
                'comments' => $abertasPorClausula->get($uid, collect()),
                'change' => $mudancas[$uid] ?? null,
                'diffVersion' => $diffVersion,
                'problems' => $problemasPorClausula->get($uid, collect()),
                'podeDecidir' => $podeDecidir,
                'podeGerir' => $podeGerir,
                'contract' => $contract,
            ])->render();
        },
        $preview
    );
    if ($itensMudados !== []) {
        $folha = preg_replace_callback(
            '~class="ct-item" data-item="([^"]+)"~',
            fn($m) => isset($itensMudados[$m[1]]) ? 'class="ct-item is-changed" data-item="' . $m[1] . '" title="Mudou desde a versão devolvida"' : $m[0],
            $folha
        );
    }
@endphp

<div class="ct-reader" data-reader>
    <div class="ct-rbar" role="toolbar" aria-label="Leitura do contrato">
        <div class="ct-rbar-group">
            <div class="ct-toc-wrap">
                <button type="button" class="ct-rb" data-reader-toc aria-expanded="false" aria-controls="ctToc">
                    <x-icon name="list" class="h-4 w-4" /> Sumário
                </button>
                <nav id="ctToc" class="ct-toc" hidden aria-label="Sumário do contrato">
                    <a href="#ct-front" class="ct-toc-item is-fixed"><span class="n">§</span><span class="t">Partes e qualificação</span></a>
                    @if($temConsiderandos)
                        <a href="#ct-cons" class="ct-toc-item is-fixed"><span class="n">i</span><span class="t">Considerandos ({{ count($contract->content['considerations']) }})</span></a>
                    @endif
                    <p class="ct-toc-sep">Cláusulas</p>
                    @forelse($clausulas as $i => $clausula)
                        @php $nObs = $abertasPorClausula->get($clausula['uid'], collect())->count(); @endphp
                        <a href="#ct-{{ $clausula['uid'] }}" class="ct-toc-item">
                            <span class="n">{{ $i + 1 }}</span>
                            <span class="t {{ trim((string) $clausula['title']) === '' ? 'is-empty' : '' }}">{{ $clausula['title'] ?: 'sem título' }}</span>
                            @if(isset($mudancas[$clausula['uid']]))<span class="tag">{{ $mudancas[$clausula['uid']] === 'added' ? 'nova' : 'mudou' }}</span>@endif
                            @if($nObs)<span class="tag is-note" title="Observações em aberto">{{ $nObs }}</span>@endif
                            @if(isset($nivelPorClausula[$clausula['uid']]))<span class="dot {{ $nivelPorClausula[$clausula['uid']] === 'error' ? '' : 'is-warn' }}" title="{{ $nivelPorClausula[$clausula['uid']] === 'error' ? 'Falta corrigir' : 'Vale conferir' }}"></span>@endif
                        </a>
                    @empty
                        <p class="ct-toc-empty">Nenhuma cláusula.</p>
                    @endforelse
                    <a href="#ct-end" class="ct-toc-item is-fixed"><span class="n">✎</span><span class="t">Fecho e assinaturas</span></a>
                    @foreach($contract->attachments as $k => $anexo)
                        <a href="#ct-annex-{{ $k + 1 }}" class="ct-toc-item is-fixed"><span class="n">📎</span><span class="t">{{ $anexo->label }}</span></a>
                    @endforeach
                </nav>
            </div>
            @if($podeDecidir)
                <span class="ct-rbar-hint" data-reader-notes hidden></span>
            @endif
        </div>
        <div class="ct-rbar-group">
            <span class="ct-zoom" aria-label="Zoom">
                <button type="button" class="ct-rb is-icon" data-reader-zoom="-10" title="Diminuir" aria-label="Diminuir">−</button>
                <button type="button" class="ct-rb is-zoom" data-reader-zoom="0" title="Voltar a 100%">100%</button>
                <button type="button" class="ct-rb is-icon" data-reader-zoom="10" title="Aumentar" aria-label="Aumentar">+</button>
            </span>
            <button type="button" class="ct-rb" data-reader-full>
                <x-icon name="monitor" class="h-4 w-4" /> <span data-reader-full-label>Tela cheia</span>
            </button>
        </div>
    </div>

    <div class="ct-desk">
        @if($abertasGerais->isNotEmpty())
            <div class="ct-notes-top">
                @foreach($abertasGerais as $comentario)
                    @include('signature.contracts.partials.reader-note', ['comment' => $comentario, 'podeGerir' => $podeGerir, 'contract' => $contract, 'geral' => true])
                @endforeach
            </div>
        @endif
        <article class="ct-sheet" data-reader-sheet>
            <div class="ct-letterhead"><span>Clube dos Funcionários da CSN</span><span>papel timbrado</span></div>
            {!! $folha !!}
        </article>
        {{-- Os anexos fazem parte do documento (16/12/2026): vêm depois do texto, como no PDF de assinatura. --}}
        @include('signature.contracts.partials.annexes', [
            'annexes' => $contract->attachments->map(fn($a) => [
                'label' => $a->label,
                'mime' => $a->mime,
                'initials' => (bool) $a->with_initials,
                'url' => route('contracts.attachments.show', [$contract, $a]),
            ])->values()->all(),
        ])
    </div>
</div>

<script>
    (function () {
        var reader = document.querySelector('[data-reader]');
        if (!reader) return;
        var sheet = reader.querySelector('[data-reader-sheet]');
        var toc = reader.querySelector('#ctToc');
        var tocBtn = reader.querySelector('[data-reader-toc]');
        var zoomBtn = reader.querySelector('.is-zoom');
        var fullBtn = reader.querySelector('[data-reader-full]');
        var fullLabel = reader.querySelector('[data-reader-full-label]');
        var CHAVE = 'lara.contrato.zoom';
        var zoom = parseInt(localStorage.getItem(CHAVE) || '100', 10) || 100;

        function aplicarZoom() {
            sheet.style.zoom = zoom / 100;
            zoomBtn.textContent = zoom + '%';
        }
        aplicarZoom();
        reader.querySelectorAll('[data-reader-zoom]').forEach(function (b) {
            b.addEventListener('click', function () {
                var passo = parseInt(b.dataset.readerZoom, 10);
                zoom = passo === 0 ? 100 : Math.min(200, Math.max(60, zoom + passo));
                localStorage.setItem(CHAVE, String(zoom));
                aplicarZoom();
            });
        });

        // Sumário: abre e fecha; um clique leva à parte e a marca por um instante.
        function abrirSumario(abrir) {
            toc.hidden = !abrir;
            tocBtn.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        }
        tocBtn.addEventListener('click', function (e) { e.stopPropagation(); abrirSumario(toc.hidden); });
        document.addEventListener('click', function (e) { if (!toc.hidden && !toc.contains(e.target)) abrirSumario(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !toc.hidden) { abrirSumario(false); e.stopImmediatePropagation(); } });

        // Rola só quem rola o texto (a coluna, na tela larga; a folha, na tela cheia;
        // a página, no celular) — scrollIntoView levaria a janela junto, para baixo do cabeçalho.
        function rolarAte(el) {
            var box = el.parentElement;
            while (box && box !== document.body && box !== document.documentElement) {
                var o = getComputedStyle(box).overflowY;
                if ((o === 'auto' || o === 'scroll') && box.scrollHeight > box.clientHeight) break;
                box = box.parentElement;
            }
            var barra = reader.querySelector('.ct-rbar').offsetHeight + 16;
            var topo = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--split-top')) * 16 || 136;
            if (!box || box === document.body || box === document.documentElement) {
                window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - topo - barra, behavior: 'smooth' });
                return;
            }
            box.scrollTo({ top: el.getBoundingClientRect().top - box.getBoundingClientRect().top + box.scrollTop - barra, behavior: 'smooth' });
            // A coluna ainda abaixo do cabeçalho (página no alto): sobe a página até a coluna prender.
            var folga = box.getBoundingClientRect().top - topo;
            if (!emTelaCheia() && folga > 4) window.scrollBy({ top: folga, behavior: 'smooth' });
        }

        function irPara(id) {
            var alvo = document.getElementById(id);
            if (!alvo) return false;
            var marca = alvo.classList.contains('ct-anchor') ? alvo.nextElementSibling : alvo;
            rolarAte(alvo);
            if (marca) {
                marca.classList.remove('ct-flash');
                void marca.offsetWidth;
                marca.classList.add('ct-flash');
                setTimeout(function () { marca.classList.remove('ct-flash'); }, 1400);
            }
            return true;
        }
        // Vale para o sumário e para qualquer "ver" da tela (observações, comparação, conferência).
        document.addEventListener('click', function (e) {
            var a = e.target.closest('a[href^="#ct-"]');
            if (!a) return;
            if (irPara(a.getAttribute('href').slice(1))) {
                e.preventDefault();
                abrirSumario(false);
            }
        });

        // Tela cheia: a barra e a folha, sem o resto da tela. Se o navegador não
        // deixar (sem a API ou recusada), o leitor cobre a janela (classe is-full).
        function emTelaCheia() { return document.fullscreenElement === reader || reader.classList.contains('is-full'); }
        function rotular() { fullLabel.textContent = emTelaCheia() ? 'Sair da tela cheia' : 'Tela cheia'; }
        // Para cobrir de fato (sem cabeçalho ou painel por cima), o leitor vai para o fim do <body>
        // e volta ao lugar ao sair; os campos de observação seguem no formulário pelo atributo form.
        var lugar = document.createComment('leitor do contrato');
        function cobrir(sim) {
            if (sim && !lugar.parentNode) { reader.parentNode.insertBefore(lugar, reader); document.body.appendChild(reader); }
            if (!sim && lugar.parentNode) { lugar.parentNode.replaceChild(reader, lugar); }
            reader.classList.toggle('is-full', sim);
            document.documentElement.style.overflow = sim ? 'hidden' : '';
            rotular();
        }
        fullBtn.addEventListener('click', function () {
            if (document.fullscreenElement === reader) { document.exitFullscreen(); return; }
            if (reader.classList.contains('is-full')) { cobrir(false); return; }
            if (!reader.requestFullscreen) { cobrir(true); return; }
            var pedido = reader.requestFullscreen();
            if (pedido && pedido.catch) pedido.catch(function () { cobrir(true); });
        });
        document.addEventListener('fullscreenchange', rotular);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && reader.classList.contains('is-full')) cobrir(false); });

        // Quem valida: as observações escritas na folha vão com o formulário do painel.
        var aviso = reader.querySelector('[data-reader-notes]');
        if (aviso) {
            var contar = function () {
                var n = Array.prototype.filter.call(reader.querySelectorAll('textarea[form="ctDecide"]'), function (t) { return t.value.trim() !== ''; }).length;
                aviso.hidden = n === 0;
                aviso.textContent = n === 1 ? '1 observação escrita no texto' : n + ' observações escritas no texto';
                var resumo = document.querySelector('[data-decide-notes]');
                if (resumo) resumo.textContent = n === 0 ? 'Nenhuma ainda.' : (n === 1 ? '1 cláusula com observação.' : n + ' cláusulas com observação.');
            };
            reader.addEventListener('input', contar);
            contar();
            reader.querySelectorAll('.ct-cnote-new').forEach(function (d) {
                d.addEventListener('toggle', function () { if (d.open) { var t = d.querySelector('textarea'); if (t) t.focus(); } });
            });
        }
    })();
</script>

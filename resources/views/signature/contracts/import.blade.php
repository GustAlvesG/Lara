{{--
    Marcação manual de um Word importado (10/12/2026, pedido do usuário): a
    pessoa vê o Word em parágrafos e aponta onde começa e onde termina cada
    parte — abertura, considerandos, cada cláusula e o fecho. Parágrafo sem
    marcação fica de fora. Ao lado, "Como vai ficar", da prévia do servidor
    (ContractImporter::preview, as mesmas regras da criação): dentro de cada
    cláusula, o Lara ainda separa título, itens, subitens e continuações.

    Selecionar: clique num parágrafo e Shift+clique em outro (ou arraste).
    Atalhos com a seleção: A abertura, K considerandos, C cláusula, F fecho,
    Delete tira a marcação. "Nova cláusula começa aqui" divide a cláusula no
    parágrafo escolhido (ou marca dele até a próxima marcação).
--}}
@php
    $paragrafos = collect($import->paragraphs ?? [])->map(fn ($p) => [
        'i' => $p['i'],
        'html' => $p['html'],
        'num' => $p['num'] ?? '',
        'kind' => $p['kind'] ?? 'p',
    ])->values();
    $btn = 'inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold transition disabled:opacity-40';
@endphp
<x-app-layout :bootstrap-grid="false">
    <style>
        .mk-row { position: relative; display: grid; grid-template-columns: 3.2rem 1fr; gap: .5rem; padding: .45rem .75rem .45rem .5rem; border-left: 5px solid transparent; cursor: pointer; user-select: none; font-size: 14px; line-height: 1.55; color: rgb(var(--ink-2)); }
        .mk-row:hover { background: rgb(var(--subtle)); }
        .mk-row .mk-n { font: 600 11px/1.9 'JetBrains Mono', monospace; color: rgb(var(--ink-3, 150 140 142)); text-align: right; }
        .mk-row .mk-t { min-width: 0; overflow-wrap: anywhere; }
        .mk-row .mk-t table { border-collapse: collapse; font-size: 12px; }
        .mk-row .mk-t td { border: 1px solid rgb(var(--line)); padding: 2px 6px; }
        .mk-row .mk-auto { color: rgb(var(--ink-3, 150 140 142)); margin-right: .35rem; font-weight: 700; }
        .mk-row.mk-sel { background: rgb(var(--grena-tint)); box-shadow: inset 0 0 0 1px rgb(var(--grena) / .35); }
        .mk-row.t-opening { border-left-color: rgb(var(--a-portaria-ink)); color: rgb(var(--ink)); }
        .mk-row.t-considerations { border-left-color: rgb(var(--a-info-ink)); color: rgb(var(--ink)); }
        .mk-row.t-clause { border-left-color: rgb(var(--grena)); color: rgb(var(--ink)); }
        .mk-row.t-clause.mk-odd { border-left-color: rgb(var(--a-lara-ink)); }
        .mk-row.t-closing { border-left-color: rgb(var(--a-compras-ink)); color: rgb(var(--ink)); }
        .mk-row.mk-start { margin-top: .9rem; }
        .mk-badge { position: absolute; top: -.85rem; left: 3.6rem; font: 700 10.5px/1 Figtree, sans-serif; letter-spacing: .04em; text-transform: uppercase; padding: .25rem .5rem; border-radius: 999px; color: #fff; }
        .mk-badge.b-opening { background: rgb(var(--a-portaria-ink)); }
        .mk-badge.b-considerations { background: rgb(var(--a-info-ink)); }
        .mk-badge.b-clause { background: rgb(var(--grena)); }
        .mk-badge.b-clause.mk-odd { background: rgb(var(--a-lara-ink)); }
        .mk-badge.b-closing { background: rgb(var(--a-compras-ink)); }
        .mk-role { display: inline-block; margin-right: .4rem; font: 700 10px/1.6 Figtree, sans-serif; text-transform: uppercase; letter-spacing: .03em; padding: 0 .4rem; border-radius: 6px; background: rgb(var(--subtle)); color: rgb(var(--ink-2)); vertical-align: 1px; }
        .mk-role.r-heading, .mk-role.r-heading_title { background: rgb(var(--grena)); color: #fff; }
        .mk-role.r-item2 { background: rgb(var(--grena-tint)); color: rgb(var(--grena-ink)); }
        .mk-dim .mk-t { opacity: .55; }
    </style>

    <x-page wide>
        <x-page-title title="Marcar as partes do Word" :back="route('contracts.create')">
            {{ $import->original_name }} · {{ count($import->paragraphs ?? []) }} parágrafos · setor {{ $import->sector_name ?? '—' }}
        </x-page-title>

        @include('partials.alerts')

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <section class="min-w-0 space-y-3 xl:col-span-7">
                <div class="sticky top-2 z-10 space-y-2 rounded-card bg-surface p-4 shadow-card">
                    <p class="text-sm text-ink-2">
                        Clique no primeiro parágrafo de uma parte e <b>Shift+clique</b> no último (ou arraste). Depois diga o que é.
                        O que ficar sem marcação não entra no contrato.
                    </p>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="mr-1 text-xs font-bold text-ink-2" data-sel-info>Nada selecionado</span>
                        <button type="button" data-mark="opening" class="{{ $btn }} bg-[rgb(var(--a-portaria))] text-[rgb(var(--a-portaria-ink))]" title="Atalho: A">Abertura</button>
                        <button type="button" data-mark="considerations" class="{{ $btn }} bg-[rgb(var(--a-info))] text-[rgb(var(--a-info-ink))]" title="Atalho: K">Considerandos</button>
                        <button type="button" data-mark="clause" class="{{ $btn }} bg-grena text-white" title="Atalho: C">Cláusula</button>
                        <button type="button" data-mark="closing" class="{{ $btn }} bg-[rgb(var(--a-compras))] text-[rgb(var(--a-compras-ink))]" title="Atalho: F">Fecho e assinaturas</button>
                        <button type="button" data-mark="none" class="{{ $btn }} bg-subtle text-ink-2 hover:bg-line" title="Atalho: Delete">Tirar a marcação</button>
                        <span class="mx-1 h-5 w-px bg-line"></span>
                        <button type="button" data-split class="{{ $btn }} text-grena-ink hover:bg-grena-tint" title="Divide a cláusula neste parágrafo, ou marca dele até a próxima marcação">Nova cláusula começa aqui</button>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 border-t border-line pt-2">
                        <button type="button" data-suggest class="{{ $btn }} bg-subtle text-ink hover:bg-line">Usar a sugestão do Lara</button>
                        <button type="button" data-clear-all class="{{ $btn }} text-ink-2 hover:bg-subtle">Limpar tudo</button>
                        <span class="ml-auto text-xs text-ink-3">Atalhos: A · K · C · F · Delete · Esc</span>
                    </div>
                </div>

                <div class="rounded-card bg-surface py-3 shadow-card" data-rows></div>
            </section>

            <aside class="min-w-0 xl:col-span-5">
                <div class="sticky top-2 space-y-3">
                    <div class="max-h-[calc(100vh-11rem)] space-y-3 overflow-y-auto rounded-card bg-surface p-5 shadow-card">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-display text-base font-semibold text-ink">Como vai ficar</p>
                            <span class="text-xs text-ink-3" data-prev-state aria-live="polite"></span>
                        </div>
                        <div data-prev-party class="text-sm text-ink-2"></div>
                        <ol data-prev-clauses class="space-y-2 text-sm"></ol>
                        <div data-prev-doubts></div>
                    </div>
                    <form method="POST" action="{{ route('contracts.import.build', $import) }}" class="rounded-card bg-surface p-4 shadow-card" data-build>
                        @csrf
                        <input type="hidden" name="segments" value="[]" data-segments>
                        <p class="mb-3 text-xs text-ink-3">
                            A numeração, a qualificação das partes e as assinaturas passam a ser do Lara. O texto das cláusulas não muda:
                            depois de criar, tudo se ajusta no editor.
                        </p>
                        <button type="submit" class="w-full rounded-full bg-grena px-5 py-2.5 text-sm font-bold text-white hover:bg-grena-hover disabled:opacity-50" data-build-btn>Criar o contrato com esta marcação</button>
                    </form>
                </div>
            </aside>
        </div>
    </x-page>

    <script>
        (function () {
            var PS = @json($paragrafos);
            var SUGESTAO = @json($suggestion);
            var URL_PREVIA = @json(route('contracts.import.preview', $import));
            var CSRF = @json(csrf_token());
            var NOMES = { opening: 'Abertura', considerations: 'Considerandos', clause: 'Cláusula', closing: 'Fecho e assinaturas' };
            var PAPEIS = { title: 'título do contrato', heading: 'título', heading_title: 'título', item: 'item', item2: 'subitem', continuation: 'continua o item', consideration: 'considerando' };

            var lista = document.querySelector('[data-rows]');
            var segs = [];
            var sel = null; // {a, b}
            var ancora = null;
            var arrastando = false;
            var papeis = {};

            function escapa(t) {
                return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }

            // As linhas: montadas uma vez; depois só mudam classes e etiquetas.
            lista.innerHTML = PS.map(function (p) {
                return '<div class="mk-row" data-i="' + p.i + '"><span class="mk-n">' + (p.i + 1) + '</span>'
                    + '<div class="mk-t"><span data-role></span>' + (p.num ? '<span class="mk-auto">' + escapa(p.num) + '</span>' : '') + p.html + '</div></div>';
            }).join('');
            var linhas = Array.prototype.slice.call(lista.querySelectorAll('.mk-row'));

            function segmentoDe(i) {
                for (var k = 0; k < segs.length; k++) {
                    if (i >= segs[k].start && i <= segs[k].end) return k;
                }
                return -1;
            }

            function ordena() { segs.sort(function (x, y) { return x.start - y.start; }); }

            // Marca [a, b] com o tipo, recortando o que já havia ali.
            function marca(a, b, tipo) {
                var novos = [];
                segs.forEach(function (s) {
                    if (s.end < a || s.start > b) { novos.push(s); return; }
                    if (s.start < a) novos.push({ start: s.start, end: a - 1, type: s.type });
                    if (s.end > b) novos.push({ start: b + 1, end: s.end, type: s.type });
                });
                if (tipo !== 'none') novos.push({ start: a, end: b, type: tipo });
                segs = novos;
                ordena();
                desenha();
                previa();
            }

            function divide() {
                if (!sel) return;
                var p = sel.a;
                var k = segmentoDe(p);
                if (k >= 0 && segs[k].type === 'clause') {
                    if (segs[k].start === p) return;
                    var fim = segs[k].end;
                    segs[k].end = p - 1;
                    segs.push({ start: p, end: fim, type: 'clause' });
                } else {
                    // Sem marcação: a cláusula vai dele até antes da próxima marcação.
                    var fimLivre = PS.length - 1;
                    segs.forEach(function (s) { if (s.start > p && s.start - 1 < fimLivre) fimLivre = s.start - 1; });
                    if (k >= 0) { marca(p, segs[k].end, 'clause'); return; }
                    segs.push({ start: p, end: fimLivre, type: 'clause' });
                }
                ordena();
                desenha();
                previa();
            }

            function desenha() {
                var nClausula = 0;
                var inicioDe = {};
                segs.forEach(function (s) {
                    if (s.type === 'clause') nClausula++;
                    inicioDe[s.start] = { type: s.type, n: nClausula };
                });

                var atual = null;
                var impar = false;
                var contador = 0;
                linhas.forEach(function (el, i) {
                    var k = segmentoDe(i);
                    var s = k >= 0 ? segs[k] : null;
                    el.className = 'mk-row';
                    var velho = el.querySelector('.mk-badge');
                    if (velho) velho.remove();
                    if (s) {
                        if (s !== atual && s.type === 'clause') { contador++; impar = contador % 2 === 0; }
                        atual = s;
                        el.classList.add('t-' + s.type);
                        if (s.type === 'clause' && impar) el.classList.add('mk-odd');
                        if (s.start === i) {
                            el.classList.add('mk-start');
                            var b = document.createElement('span');
                            b.className = 'mk-badge b-' + s.type + (s.type === 'clause' && impar ? ' mk-odd' : '');
                            b.textContent = s.type === 'clause' ? 'Cláusula ' + contador : NOMES[s.type];
                            el.appendChild(b);
                        }
                    } else {
                        el.classList.add('mk-dim');
                    }
                    if (sel && i >= sel.a && i <= sel.b) el.classList.add('mk-sel');
                    var etiqueta = el.querySelector('[data-role]');
                    var papel = s ? papeis[i] : null;
                    etiqueta.innerHTML = papel && PAPEIS[papel] ? '<span class="mk-role r-' + papel + '">' + PAPEIS[papel] + '</span>' : '';
                });

                var info = document.querySelector('[data-sel-info]');
                info.textContent = sel ? (sel.a === sel.b ? 'Parágrafo ' + (sel.a + 1) : 'Parágrafos ' + (sel.a + 1) + ' a ' + (sel.b + 1)) : 'Nada selecionado';
                document.querySelectorAll('[data-mark], [data-split]').forEach(function (b) { b.disabled = !sel; });
                document.querySelector('[data-segments]').value = JSON.stringify(segs);
                document.querySelector('[data-build-btn]').disabled = !segs.some(function (s) { return s.type === 'clause'; });
            }

            function seleciona(i, estende) {
                if (estende && ancora !== null) {
                    sel = { a: Math.min(ancora, i), b: Math.max(ancora, i) };
                } else {
                    ancora = i;
                    sel = { a: i, b: i };
                }
                desenha();
            }

            lista.addEventListener('mousedown', function (e) {
                var row = e.target.closest('.mk-row');
                if (!row || e.button !== 0) return;
                e.preventDefault();
                arrastando = true;
                seleciona(+row.dataset.i, e.shiftKey);
            });
            lista.addEventListener('mouseover', function (e) {
                if (!arrastando) return;
                var row = e.target.closest('.mk-row');
                if (row) seleciona(+row.dataset.i, true);
            });
            document.addEventListener('mouseup', function () { arrastando = false; });

            document.querySelectorAll('[data-mark]').forEach(function (b) {
                b.addEventListener('click', function () { if (sel) marca(sel.a, sel.b, b.dataset.mark); });
            });
            document.querySelector('[data-split]').addEventListener('click', divide);
            document.querySelector('[data-suggest]').addEventListener('click', function () {
                if (segs.length && !confirm('Trocar a sua marcação pela sugestão do Lara?')) return;
                segs = SUGESTAO.map(function (s) { return { start: s.start, end: s.end, type: s.type }; });
                desenha();
                previa();
            });
            document.querySelector('[data-clear-all]').addEventListener('click', function () {
                if (segs.length && !confirm('Tirar todas as marcações?')) return;
                segs = [];
                desenha();
                previa();
            });

            document.addEventListener('keydown', function (e) {
                if (e.target.closest('input, textarea, select') || e.ctrlKey || e.metaKey || e.altKey) return;
                if (e.key === 'Escape') { sel = null; desenha(); return; }
                if (!sel) return;
                var mapa = { a: 'opening', k: 'considerations', c: 'clause', f: 'closing', Delete: 'none', Backspace: 'none' };
                var tipo = mapa[e.key] || mapa[e.key.toLowerCase()];
                if (tipo) { e.preventDefault(); marca(sel.a, sel.b, tipo); }
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    var alvo = Math.max(0, Math.min(PS.length - 1, (e.key === 'ArrowDown' ? sel.b + 1 : sel.a - 1)));
                    seleciona(alvo, e.shiftKey);
                    linhas[alvo].scrollIntoView({ block: 'nearest' });
                }
            });

            // Prévia do servidor: as mesmas regras da criação.
            var espera = null;
            var pedido = 0;
            function previa() {
                clearTimeout(espera);
                document.querySelector('[data-prev-state]').textContent = 'Atualizando…';
                espera = setTimeout(function () {
                    var meu = ++pedido;
                    fetch(URL_PREVIA, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify({ segments: segs })
                    }).then(function (r) { return r.ok ? r.json() : Promise.reject(); }).then(function (j) {
                        if (meu !== pedido) return;
                        papeis = j.roles || {};
                        mostraPrevia(j);
                        desenha();
                        document.querySelector('[data-prev-state]').textContent = '';
                    }).catch(function () {
                        document.querySelector('[data-prev-state]').textContent = 'Sem conexão para a prévia.';
                    });
                }, 450);
            }

            function mostraPrevia(j) {
                var parte = document.querySelector('[data-prev-party]');
                parte.innerHTML = j.party
                    ? '<p><b class="text-ink">Contratada:</b> ' + escapa(j.party.name || '(sem nome)') + ' · ' + escapa(j.party.kind === 'pf' ? 'CPF' : 'CNPJ') + ' ' + escapa(j.party.document || '') + (j.party.rep_name ? ' · representante ' + escapa(j.party.rep_name) : '') + '</p>'
                    : '<p class="text-ink-3">Contratada: marque a abertura (a qualificação das partes) para o Lara achar o CNPJ ou CPF. Senão, preencha depois em Partes.</p>';
                if (j.considerations) parte.innerHTML += '<p><b class="text-ink">Considerandos:</b> ' + j.considerations + '</p>';
                if (j.witnesses) parte.innerHTML += '<p><b class="text-ink">Testemunhas achadas no fecho:</b> ' + j.witnesses + '</p>';

                var ol = document.querySelector('[data-prev-clauses]');
                ol.innerHTML = (j.clauses || []).length
                    ? j.clauses.map(function (c) {
                        return '<li class="rounded-xl border border-line p-3"><p class="font-bold text-ink">' + c.number + '. ' + escapa(c.title || '(sem título — dê um nome no editor)') + '</p>'
                            + '<ul class="mt-1 space-y-0.5 text-xs text-ink-2">' + c.items.slice(0, 6).map(function (it) {
                                return '<li><span class="font-mono text-ink-3">' + it.number + '</span> ' + escapa(it.text) + '</li>';
                            }).join('') + (c.items.length > 6 ? '<li class="text-ink-3">… mais ' + (c.items.length - 6) + '</li>' : '') + '</ul></li>';
                    }).join('')
                    : '<li class="text-sm text-ink-3">Nenhuma cláusula marcada ainda.</li>';

                var duvidas = document.querySelector('[data-prev-doubts]');
                duvidas.innerHTML = (j.doubts || []).length
                    ? '<p class="mb-1 text-xs font-bold uppercase tracking-wider text-warn">Para conferir</p><ul class="space-y-1">' + j.doubts.map(function (d) {
                        return '<li class="rounded-lg bg-warn-soft px-3 py-1.5 text-xs text-ink' + (d.p !== null ? ' cursor-pointer hover:underline" data-goto="' + d.p + '"' : '"') + '>' + escapa(d.message) + '</li>';
                    }).join('') + '</ul>'
                    : '';
            }

            document.querySelector('[data-prev-doubts]').addEventListener('click', function (e) {
                var alvo = e.target.closest('[data-goto]');
                if (!alvo) return;
                var i = +alvo.dataset.goto;
                seleciona(i, false);
                linhas[i].scrollIntoView({ block: 'center', behavior: 'smooth' });
            });

            document.querySelector('[data-build]').addEventListener('submit', function () {
                document.querySelector('[data-segments]').value = JSON.stringify(segs);
                document.querySelector('[data-build-btn]').disabled = true;
            });

            desenha();
            previa();
        })();
    </script>
</x-app-layout>

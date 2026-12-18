/*
 * Editor do contrato em tela cheia — "um Word com as ferramentas do Lara"
 * (10/12/2026). Página: resources/views/signature/contracts/editor.blade.php.
 *
 * O estado (S.doc) é o MESMO conteúdo que o ContractContent normaliza: título,
 * partes, variáveis, considerandos, cláusulas {uid, title, items[{uid, level,
 * html}]} e quem assina. O texto de cada item é HTML com os marcadores do
 * Lara como texto ([[valor_global]], [[ref:uid]]); na tela, cada marcador
 * vira uma "ficha" que não se edita por dentro — a variável mostra o nome e o
 * valor real ao lado, a remissão mostra o número atual.
 *
 * Cada item e cada considerando é um contenteditable próprio: Enter divide o
 * item, Tab/Shift+Tab muda o nível, Backspace no começo junta com o anterior.
 * Mudança de estrutura redesenha a página a partir do estado (e o cursor
 * volta para onde estava); digitar só atualiza o estado do item.
 *
 * O servidor continua sendo quem escreve: o salvar automático com revisão
 * (contracts.autosave) e a prévia (contracts.preview), que devolve o valor de
 * cada variável já com o extenso, os problemas, o cabeçalho, a qualificação e
 * as assinaturas. O navegador só numera (1.1, 1.1.1, CLÁUSULA PRIMEIRA) —
 * pelas mesmas regras do ContractRenderer.
 */

const C = window.CT_EDITOR;
// O mesmo editor abre o modelo do setor (11/12/2026): sem dados de pessoa nem
// preenchimento, sem envio, Word e Claude, e sem salvar automático (botão Salvar).
const MODEL = !!C && C.mode === 'model';

/* ================================================================== */
/*  Utilitários                                                        */
/* ================================================================== */

const esc = (t) => String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const DIAC = new RegExp('[' + String.fromCharCode(0x300) + '-' + String.fromCharCode(0x36f) + ']', 'g');
const norm = (t) => String(t || '').normalize('NFD').replace(DIAC, '').toLowerCase().replace(/\s+/g, ' ').trim();
const keyFor = (t) => norm(t).replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40);
const newUid = () => Math.random().toString(36).slice(2, 12).padEnd(10, '0');
const clone = (o) => JSON.parse(JSON.stringify(o));
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

function debounce(fn, ms) {
    let t = null;
    const f = (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
    f.cancel = () => clearTimeout(t);
    return f;
}

const UNID = ['', 'primeira', 'segunda', 'terceira', 'quarta', 'quinta', 'sexta', 'sétima', 'oitava', 'nona'];
const DEZ = ['', 'décima', 'vigésima', 'trigésima', 'quadragésima', 'quinquagésima', 'sexagésima', 'septuagésima', 'octogésima', 'nonagésima'];
function ordinal(n) {
    if (n < 1 || n > 99) return n + 'ª';
    return (DEZ[Math.floor(n / 10)] + ' ' + UNID[n % 10]).trim();
}
function roman(n) {
    const m = [[1000, 'M'], [900, 'CM'], [500, 'D'], [400, 'CD'], [100, 'C'], [90, 'XC'], [50, 'L'], [40, 'XL'], [10, 'X'], [9, 'IX'], [5, 'V'], [4, 'IV'], [1, 'I']];
    let s = '';
    m.forEach(([v, l]) => { while (n >= v) { s += l; n -= v; } });
    return s;
}

function guessType(label) {
    const n = norm(label);
    for (const [tipo, regra] of Object.entries(C.guess || {})) {
        try { if (new RegExp(regra).test(n)) return tipo; } catch (e) { /* regra inválida: ignora */ }
    }
    return 'text';
}

function headers(json = true) {
    const h = { 'Accept': 'application/json', 'X-CSRF-TOKEN': C.csrf, 'X-Requested-With': 'XMLHttpRequest' };
    if (json) h['Content-Type'] = 'application/json';
    return h;
}

/* ================================================================== */
/*  Estado                                                             */
/* ================================================================== */

const S = {
    doc: normalizeDoc(clone(C.content || {})),
    rev: C.revision || 0,
    frame: C.frame || {},
    values: (C.frame && C.frame.values) || {},
    problems: C.refusedProblems || C.problems || [],
    usage: C.usage || {},
    tokens: C.tokens || [],
    comments: (C.comments || []).slice(),
    focus: null,           // uid da cláusula em foco
    sel: [],               // itens selecionados pelo número, para juntar (11/12/2026)
    selAnchor: null,
    lastCaret: null,       // {kind: 'item'|'cons', id, offset}
    ribbon: 'inicio',
    panel: (C.import && C.import.open) ? 'importacao' : (C.refusedProblems ? 'conferencia' : 'variaveis'),
    vars: MODEL ? 'name' : (localStorage.getItem('ce-vars') || 'both'),
    modelName: MODEL ? (C.model.name || '') : '',
    focusMode: false,
    showNav: true,
    showPanel: true,
    zoom: 100,
    dirty: false,
    saving: false,
    savedAt: C.contract.savedAt,
    saveError: null,
    conflict: null,
    history: [],
    future: [],
    stable: null,
    typing: false,
    navFilter: '',
    library: null,
    libFilter: '',
    hlVar: null,
    origOpen: false,
    leaving: false,
};
S.stable = JSON.stringify(S.doc);

function normalizeDoc(d) {
    d.title = d.title || '';
    d.parties = Array.isArray(d.parties) ? d.parties : [];
    d.parties.forEach((p) => { p.text = p.text || ''; });
    // Texto-base da qualificação (11/12/2026): '' = o padrão do Lara.
    d.qualification = Object.assign({ intro: '', club: '', heading: '' }, d.qualification || {});
    // Papel do clube (18/12/2026): contratante (padrão) ou contratado.
    d.club_role = d.club_role === 'contratada' ? 'contratada' : 'contratante';
    d.variables = Array.isArray(d.variables) ? d.variables : [];
    d.considerations = Array.isArray(d.considerations) ? d.considerations : [];
    d.clauses = Array.isArray(d.clauses) ? d.clauses : [];
    d.signers = Array.isArray(d.signers) ? d.signers : [];
    d.validity = d.validity || { months: null, until: null };
    d.clauses.forEach((c) => {
        c.uid = c.uid || newUid();
        c.title = c.title || '';
        c.items = Array.isArray(c.items) ? c.items : [];
        c.items.forEach((it, k) => {
            it.uid = it.uid || newUid();
            it.level = k === 0 ? 1 : (+it.level === 2 ? 2 : 1);
            it.html = it.html || '';
        });
    });
    return d;
}

/* ---------- Numeração (as mesmas regras do ContractRenderer) ---------- */

function numbering() {
    const nums = {};
    S.doc.clauses.forEach((c, ci) => {
        const n = ci + 1;
        nums[c.uid] = String(n);
        let a = 0;
        let b = 0;
        c.items.forEach((it) => {
            if (it.level === 2 && a > 0) {
                b++;
                nums[it.uid] = n + '.' + a + '.' + b;
            } else {
                a++;
                b = 0;
                nums[it.uid] = n + '.' + a;
            }
        });
    });
    return nums;
}

function findItem(uid) {
    for (let ci = 0; ci < S.doc.clauses.length; ci++) {
        const ii = S.doc.clauses[ci].items.findIndex((it) => it.uid === uid);
        if (ii >= 0) return { ci, ii, clause: S.doc.clauses[ci], item: S.doc.clauses[ci].items[ii] };
    }
    return null;
}
const clauseIndex = (uid) => S.doc.clauses.findIndex((c) => c.uid === uid);

/* ---------- Variáveis conhecidas ---------- */

function varIndex() {
    const idx = {};
    (S.tokens || []).forEach((t) => {
        const m = /^\[\[(.+)\]\]$/.exec(t.token);
        if (!m) return;
        const chave = m[1].startsWith('original:') ? 'original:' + keyFor(m[1].slice(9)) : keyFor(m[1]);
        idx[chave] = { key: chave, label: t.label, builtin: true };
    });
    S.doc.variables.forEach((v) => {
        idx[v.key] = { key: v.key, label: v.label, type: v.type, builtin: false };
    });
    return idx;
}

function tokenKey(raw) {
    const t = raw.trim();
    if (/^ref:/i.test(t)) return { ref: t.slice(4).trim().toLowerCase() };
    if (/^original\s*:/i.test(t)) return { key: 'original:' + keyFor(t.replace(/^original\s*:/i, '')) };
    return { key: keyFor(t), raw: t };
}

function variablesUsedInText() {
    const usadas = new Set();
    const varre = (html) => String(html || '').replace(/\[\[\s*([^\[\]<>]{1,80}?)\s*\]\]/g, (m, t) => {
        const k = tokenKey(t);
        if (k.key) usadas.add(k.key);
        return m;
    });
    S.doc.considerations.forEach(varre);
    S.doc.clauses.forEach((c) => c.items.forEach((it) => varre(it.html)));
    return usadas;
}

/* ================================================================== */
/*  HTML ⇄ página                                                      */
/* ================================================================== */

function chipHtml(raw) {
    const k = tokenKey(raw);
    if (k.ref) {
        const nums = numbering();
        const n = nums[k.ref];
        return '<span class="rc' + (n ? '' : ' is-broken') + '" contenteditable="false" data-ref="' + esc(k.ref) + '" title="Remissão: o número acompanha a ordem">' + esc(n || '??') + '</span>';
    }
    const v = varIndex()[k.key];
    const valor = S.values[k.key] || null;
    const texto = valor && valor.text ? valor.text : '';
    const erro = valor && valor.error ? valor.error : null;
    const rotulo = v ? v.label : (k.raw || k.key);
    const cls = 'vc' + (erro ? ' is-error' : (texto ? '' : ' is-empty'));
    return '<span class="' + cls + '" contenteditable="false" data-var="' + esc(k.key) + '" title="' + esc(rotulo + (erro ? ' — ' + erro : '')) + '">'
        + '<span class="vn">' + esc(shortLabel(rotulo)) + '</span><span class="vv">' + esc(erro ? 'valor inválido' : (texto || 'a preencher')) + '</span></span>';
}

function shortLabel(l) {
    const t = String(l || '');
    return t.length > 38 ? t.slice(0, 36) + '…' : t;
}

/** O HTML guardado → o que se edita (marcadores viram fichas). */
function toEditable(html) {
    return String(html || '')
        .replace(/\[\[\s*([^\[\]<>]{1,80}?)\s*\]\]/g, (m, t) => chipHtml(t))
        // Célula vazia sem <br> não recebe o cursor no navegador.
        .replace(/<(td|th)(\s[^>]*)?>\s*<\/\1>/g, '<$1$2><br></$1>');
}

// HR = quebra de página (16/12/2026): no contrato, <hr> nunca é linha.
const BLOCKS = new Set(['P', 'DIV', 'UL', 'OL', 'LI', 'TABLE', 'TBODY', 'THEAD', 'TR', 'TD', 'TH', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'BLOCKQUOTE', 'HR']);
const isAtom = (n) => n.nodeType === 1 && (n.classList.contains('vc') || n.classList.contains('rc'));

function atomToken(n) {
    return n.classList.contains('rc') ? '[[ref:' + n.dataset.ref + ']]' : '[[' + n.dataset.var + ']]';
}

/* Cor e alinhamento (16/12/2026): o servidor aceita color/background-color
   no span e text-align em p, li, td e th (ContractContent::HTML_STYLES). */
const ALIGNS = new Set(['left', 'center', 'right', 'justify']);
/** Cor que o "Automático" aplica e o serializador descarta. */
const NO_COLOR = '#010203';

function cssHex(v) {
    v = String(v || '').trim().toLowerCase();
    if (!v || v === 'transparent' || v === 'inherit' || v === 'initial') return '';
    let m = /^#([0-9a-f]{3})$/.exec(v);
    if (m) return '#' + m[1].split('').map((c) => c + c).join('');
    if (/^#[0-9a-f]{6}$/.test(v)) return v;
    m = /^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)$/.exec(v);
    if (!m || (m[4] !== undefined && +m[4] === 0)) return '';
    return '#' + [m[1], m[2], m[3]].map((n) => Math.min(255, +n).toString(16).padStart(2, '0')).join('');
}

/** O estilo de cor de um trecho, já no formato guardado ('' = sem cor). */
function colorStyle(el) {
    const st = el.style || {};
    const cor = cssHex(st.color || (el.nodeName === 'FONT' ? el.getAttribute('color') : ''));
    const fundo = cssHex(st.backgroundColor);
    const partes = [];
    if (cor && cor !== NO_COLOR) partes.push('color: ' + cor);
    if (fundo) partes.push('background-color: ' + fundo);
    return partes.join('; ');
}

/** ' style="text-align: …"' do bloco, ou ''. */
function alignAttr(a) {
    return ALIGNS.has(a) ? ' style="text-align: ' + a + '"' : '';
}

/** Alinhamento da célula: o dela ou o do primeiro bloco dentro (o navegador às vezes põe num div). */
function cellAlign(td) {
    if (ALIGNS.has(td.style.textAlign)) return td.style.textAlign;
    const b = td.querySelector('p, div');
    return b && ALIGNS.has(b.style.textAlign) ? b.style.textAlign : '';
}

/** Largura da coluna pedida na célula, em % inteiro (0 = automática). */
function cellWidth(td) {
    const m = /^(\d+(?:\.\d+)?)%$/.exec(td.style.width || '');
    return m ? Math.min(100, Math.max(1, Math.round(+m[1]))) : 0;
}

/**
 * ' style="…"' da célula (16/12/2026): alinhamento, cor de fundo e — só na
 * 1ª linha, que é onde a largura da coluna mora — a largura em %.
 */
function cellAttr(td, primeiraLinha) {
    const p = [];
    const a = cellAlign(td);
    if (ALIGNS.has(a)) p.push('text-align: ' + a);
    const f = cssHex(td.style.backgroundColor);
    if (f) p.push('background-color: ' + f);
    const w = primeiraLinha ? cellWidth(td) : 0;
    if (w) p.push('width: ' + w + '%');
    return p.length ? ' style="' + p.join('; ') + '"' : '';
}

function inlineHtml(node) {
    let out = '';
    node.childNodes.forEach((ch) => {
        if (ch.nodeType === 3) {
            out += esc(ch.nodeValue.replace(/ /g, ' ').replace(/​/g, ''));
        } else if (ch.nodeType === 1) {
            if (isAtom(ch)) { out += atomToken(ch); return; }
            const tag = ch.nodeName;
            if (tag === 'BR') { out += '<br>'; return; }
            let inner = BLOCKS.has(tag) ? inlineHtml(ch) + ' ' : inlineHtml(ch);
            if (inner.trim() === '') { out += inner; return; }
            const st = ch.style || {};
            const negrito = tag === 'B' || tag === 'STRONG' || st.fontWeight === 'bold' || +st.fontWeight >= 600;
            const italico = tag === 'I' || tag === 'EM' || st.fontStyle === 'italic';
            const sublinhado = tag === 'U' || (st.textDecoration || st.textDecorationLine || '').includes('underline');
            const cor = BLOCKS.has(tag) ? '' : colorStyle(ch);
            if (cor) inner = '<span style="' + cor + '">' + inner + '</span>';
            if (sublinhado) inner = '<u>' + inner + '</u>';
            if (italico) inner = '<em>' + inner + '</em>';
            if (negrito) inner = '<strong>' + inner + '</strong>';
            out += inner;
        }
    });
    return out;
}

function blockHtml(el) {
    const tag = el.nodeName;
    if (tag === 'HR') return '<hr>';
    if (tag === 'UL' || tag === 'OL') {
        const lis = Array.from(el.children).filter((c) => c.nodeName === 'LI').map((li) => ({ t: inlineHtml(li).trim(), a: li.style.textAlign })).filter((li) => li.t !== '');
        return lis.length ? '<' + tag.toLowerCase() + '>' + lis.map((li) => '<li' + alignAttr(li.a) + '>' + li.t + '</li>').join('') + '</' + tag.toLowerCase() + '>' : '';
    }
    if (tag === 'TABLE' || tag === 'TBODY' || tag === 'THEAD') {
        // Tabela de grade simples (11/12/2026): o cabeçalho (th) fica; mesclar
        // células não existe — o saneador do servidor tira colspan/rowspan.
        let primeira = true;
        const linhas = $$('tr', el).map((tr) => {
            const cels = Array.from(tr.children).filter((c) => c.nodeName === 'TD' || c.nodeName === 'TH');
            if (!cels.length) return '';
            const html = '<tr>' + cels.map((td) => {
                const t = td.nodeName === 'TH' ? 'th' : 'td';
                return '<' + t + cellAttr(td, primeira) + '>' + inlineHtml(td).replace(/(<br>\s*)+$/, '').trim() + '</' + t + '>';
            }).join('') + '</tr>';
            primeira = false;
            return html;
        }).join('');
        return linhas ? '<table><tbody>' + linhas + '</tbody></table>' : '';
    }
    // P, DIV, H*, BLOCKQUOTE: um div com blocos dentro vira os blocos.
    if (Array.from(el.childNodes).some((c) => c.nodeType === 1 && BLOCKS.has(c.nodeName) && !isAtom(c))) {
        return serialize(el);
    }
    const inner = inlineHtml(el).replace(/(<br>\s*)+$/, '').trim();
    if (inner === '' || inner.replace(/<[^>]+>/g, '').trim() === '' && !inner.includes('[[')) return '';
    return '<p' + alignAttr(el.style.textAlign) + '>' + (/^H[1-6]$/.test(tag) ? '<strong>' + inner + '</strong>' : inner) + '</p>';
}

/** O que se edita → o HTML guardado (blocos <p>, listas e tabelas; fichas voltam a [[marcador]]). */
function serialize(root) {
    const blocos = [];
    let solto = '';
    const fecha = () => {
        const t = solto.replace(/(<br>\s*)+$/, '').replace(/^(\s*<br>)+/, '').trim();
        if (t !== '' && (t.replace(/<[^>]+>/g, '').trim() !== '' || t.includes('[['))) blocos.push('<p>' + t + '</p>');
        solto = '';
    };
    root.childNodes.forEach((ch) => {
        if (ch.nodeType === 1 && BLOCKS.has(ch.nodeName) && !isAtom(ch)) {
            fecha();
            const b = blockHtml(ch);
            if (b) blocos.push(b);
        } else if (ch.nodeType === 3) {
            solto += esc(ch.nodeValue.replace(/ /g, ' ').replace(/​/g, ''));
        } else if (ch.nodeType === 1) {
            const tmp = document.createElement('span');
            tmp.appendChild(ch.cloneNode(true));
            solto += inlineHtml(tmp);
        }
    });
    fecha();
    return blocos.join('');
}

const plain = (html) => String(html || '').replace(/<br\s*\/?>/gi, ' ').replace(/<\/p>/gi, ' ').replace(/<[^>]+>/g, '').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#39;/g, "'");

/* ---------- Cursor (posição em caracteres; ficha e quebra contam 1) ---------- */

function measure(node, st) {
    node.childNodes.forEach((ch) => {
        if (ch.nodeType === 3) st.n += ch.nodeValue.length;
        else if (ch.nodeType === 1) {
            if (isAtom(ch) || ch.nodeName === 'BR') st.n += 1;
            else {
                if (BLOCKS.has(ch.nodeName)) { if (st.first) st.first = false; else st.n += 1; }
                measure(ch, st);
            }
        }
    });
}

function caretOffset(el) {
    const sel = getSelection();
    if (!sel.rangeCount) return 0;
    const r = sel.getRangeAt(0);
    if (!el.contains(r.startContainer)) return 0;
    const pre = document.createRange();
    pre.selectNodeContents(el);
    pre.setEnd(r.startContainer, r.startOffset);
    const st = { n: 0, first: true };
    measure(pre.cloneContents(), st);
    return st.n;
}

function textLength(el) {
    const st = { n: 0, first: true };
    measure(el, st);
    return st.n;
}

function setCaret(el, n) {
    if (!el) return;
    el.focus({ preventScroll: true });
    const r = document.createRange();
    const st = { n: 0, first: true, done: false };
    const go = (node) => {
        for (const ch of Array.from(node.childNodes)) {
            if (st.done) return;
            if (ch.nodeType === 3) {
                const L = ch.nodeValue.length;
                if (st.n + L >= n) { r.setStart(ch, Math.max(0, n - st.n)); st.done = true; return; }
                st.n += L;
            } else if (ch.nodeType === 1) {
                if (isAtom(ch) || ch.nodeName === 'BR') {
                    if (st.n >= n) { r.setStartBefore(ch); st.done = true; return; }
                    st.n += 1;
                    if (st.n === n && isAtom(ch)) { r.setStartAfter(ch); st.done = true; return; }
                } else {
                    if (BLOCKS.has(ch.nodeName)) { if (st.first) st.first = false; else st.n += 1; }
                    if (st.n >= n && !ch.firstChild) { r.setStart(ch, 0); st.done = true; return; }
                    go(ch);
                }
            }
        }
    };
    go(el);
    if (!st.done) { r.selectNodeContents(el); r.collapse(false); } else r.collapse(true);
    const sel = getSelection();
    sel.removeAllRanges();
    sel.addRange(r);
}

function editableOf(node) {
    const el = node && (node.nodeType === 1 ? node : node.parentElement);
    return el ? el.closest('.ce-item, .ce-cons-text') : null;
}

function activeEditable() {
    const sel = getSelection();
    if (!sel.rangeCount) return null;
    return editableOf(sel.getRangeAt(0).startContainer);
}

function caretDescriptor() {
    const el = activeEditable();
    if (el) {
        return el.classList.contains('ce-item')
            ? { kind: 'item', id: el.dataset.uid, offset: caretOffset(el) }
            : { kind: 'cons', id: +el.dataset.cons, offset: caretOffset(el) };
    }
    const t = document.activeElement;
    if (t && t.classList && t.classList.contains('ce-title')) return { kind: 'title', id: t.dataset.uid, offset: t.selectionStart || 0 };
    return S.lastCaret;
}

function restoreCaret(d) {
    if (!d) return;
    if (d.kind === 'title') {
        const t = $('.ce-title[data-uid="' + d.id + '"]');
        if (t) { t.focus({ preventScroll: true }); t.setSelectionRange(d.offset, d.offset); }
        return;
    }
    const el = d.kind === 'item' ? $('.ce-item[data-uid="' + d.id + '"]') : $('.ce-cons-text[data-cons="' + d.id + '"]');
    if (el) {
        setCaret(el, d.offset);
        scrollIntoViewIfNeeded(el);
    }
}

function scrollIntoViewIfNeeded(el) {
    const box = $('#ceScroll');
    if (!box || !el) return;
    const r = el.getBoundingClientRect();
    const b = box.getBoundingClientRect();
    if (r.top < b.top + 40 || r.bottom > b.bottom - 40) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
}

/* ================================================================== */
/*  Histórico (desfazer / refazer)                                     */
/* ================================================================== */

function checkpoint() {
    // Antes de mudar a estrutura: guarda o estado estável anterior.
    endTyping();
    S.history.push({ doc: S.stable, caret: caretDescriptor() });
    if (S.history.length > 200) S.history.shift();
    S.future = [];
}

function settle() {
    S.stable = JSON.stringify(S.doc);
}

const typingIdle = debounce(() => { S.typing = false; settle(); }, 900);

function startTyping() {
    if (!S.typing) {
        S.history.push({ doc: S.stable, caret: caretDescriptor() });
        if (S.history.length > 200) S.history.shift();
        S.future = [];
        S.typing = true;
    }
    typingIdle();
}

function endTyping() {
    if (S.typing) { typingIdle.cancel(); S.typing = false; settle(); }
}

function undo() {
    endTyping();
    const passo = S.history.pop();
    if (!passo) { toast('Nada para desfazer.'); return; }
    S.future.push({ doc: JSON.stringify(S.doc), caret: caretDescriptor() });
    S.doc = normalizeDoc(JSON.parse(passo.doc));
    settle();
    changed({ structure: true });
    refreshPanel();
    restoreCaret(passo.caret);
}

function redo() {
    endTyping();
    const passo = S.future.pop();
    if (!passo) { toast('Nada para refazer.'); return; }
    S.history.push({ doc: JSON.stringify(S.doc), caret: caretDescriptor() });
    S.doc = normalizeDoc(JSON.parse(passo.doc));
    settle();
    changed({ structure: true });
    refreshPanel();
    restoreCaret(passo.caret);
}

/* ================================================================== */
/*  Mudanças, salvar automático e prévia                               */
/* ================================================================== */

function changed(o = {}) {
    S.dirty = true;
    // Fora de uma digitação, o estado novo já é a base do próximo "desfazer".
    if (!S.typing) settle();
    if (o.structure) renderDoc();
    if (o.structure && !o.panel && S.panel === 'considerandos') refreshPanel();
    renderNav();
    renderStatus();
    renderSaveState();
    if (o.panel) renderPanel();
    if (!MODEL) scheduleSave();
    schedulePreview();
}

const scheduleSave = debounce(() => save(false), 2500);
const schedulePreview = debounce(() => preview(), 1500);

function payload() {
    const d = S.doc;
    return {
        title: d.title,
        establishment: d.establishment,
        club_role: d.club_role,
        contractor_term: d.contractor_term,
        qualification: d.qualification,
        parties: d.parties,
        variables: d.variables,
        considerations: d.considerations,
        clauses: d.clauses,
        signers: d.signers,
        validity: d.validity,
    };
}

let salvando = null;

function save(force) {
    if (S.conflict && !force) return Promise.resolve(false);
    if (S.saving) {
        scheduleSave();
        return salvando;
    }
    if (!S.dirty && !force) return Promise.resolve(true);
    S.saving = true;
    S.dirty = false;
    renderSaveState();
    const corpo = Object.assign({ revision: S.rev, force: force ? 1 : 0 }, payload());
    salvando = fetch(C.urls.autosave, { method: 'PUT', headers: headers(), body: JSON.stringify(corpo) })
        .then((r) => r.json().catch(() => ({})).then((j) => ({ status: r.status, j })))
        .then(({ status, j }) => {
            S.saving = false;
            if (status === 200 && j.ok) {
                S.rev = j.revision;
                S.savedAt = j.saved_at;
                S.saveError = null;
                S.conflict = null;
                renderBanners();
                renderSaveState();
                return true;
            }
            S.dirty = true;
            if (status === 409) {
                S.conflict = { message: j.error || 'Alguém salvou o contrato antes de você.', canForce: !!j.conflict, reload: !!j.reload };
                renderBanners();
            } else if (status === 422) {
                S.saveError = 'Não deu para salvar: confira os campos.';
            } else if (status === 419) {
                S.saveError = 'A sessão expirou. Recarregue a página (copie o que digitou por último).';
            } else {
                S.saveError = 'Não salvou. Tentando de novo…';
                setTimeout(() => save(false), 10000);
            }
            renderSaveState();
            return false;
        })
        .catch(() => {
            S.saving = false;
            S.dirty = true;
            S.saveError = 'Sem conexão. Tentando de novo…';
            renderSaveState();
            setTimeout(() => save(false), 10000);
            return false;
        });
    return salvando;
}

/** O primeiro erro de validação (422) do Laravel, para mostrar como está. */
function firstError(j) {
    const e = j && j.errors ? Object.values(j.errors)[0] : null;
    return (Array.isArray(e) ? e[0] : e) || (j && j.message) || 'Confira os campos.';
}

/** Modelo: grava no botão Salvar (ou Ctrl+S), por cima do modelo. */
function saveModel() {
    endTyping();
    if (S.saving) return salvando;
    S.saving = true;
    S.saveError = null;
    renderSaveState();
    const corpo = Object.assign({ name: S.modelName }, payload());
    const enviado = JSON.stringify(corpo);
    salvando = fetch(C.urls.save, { method: 'PUT', headers: headers(), body: enviado })
        .then((r) => r.json().catch(() => ({})).then((j) => ({ status: r.status, j })))
        .then(({ status, j }) => {
            S.saving = false;
            if (status === 200 && j.ok) {
                // O que mudou enquanto gravava continua pendente.
                S.dirty = JSON.stringify(Object.assign({ name: S.modelName }, payload())) !== enviado;
                S.savedAt = j.saved_at;
                renderSaveState();
                toast('Modelo salvo. Os contratos já feitos com ele não mudam; os próximos saem assim.');
                return true;
            }
            S.saveError = status === 422 ? firstError(j)
                : (status === 419 ? 'A sessão expirou. Recarregue a página (copie o que digitou por último).'
                    : (status === 403 ? 'Você não pode mais editar este modelo.' : 'Não salvou (erro ' + status + '). Tente de novo.'));
            renderSaveState();
            toast(S.saveError);
            return false;
        })
        .catch(() => {
            S.saving = false;
            S.saveError = 'Sem conexão. Tente salvar de novo.';
            renderSaveState();
            return false;
        });
    return salvando;
}

/** Grava já o que estiver pendente (antes de Word, enviar, analisar). */
async function flush() {
    endTyping();
    if (MODEL) return S.dirty ? saveModel() : true;
    scheduleSave.cancel();
    if (S.saving && salvando) await salvando;
    if (S.dirty) return save(false);
    return !S.conflict;
}

let pedidoPrevia = 0;

function preview() {
    const meu = ++pedidoPrevia;
    return fetch(C.urls.preview, { method: 'POST', headers: headers(), body: JSON.stringify(payload()) })
        .then((r) => (r.ok ? r.json() : Promise.reject()))
        .then((j) => {
            if (meu !== pedidoPrevia) return;
            S.frame = j.frame || S.frame;
            S.values = (j.frame && j.frame.values) || S.values;
            S.problems = j.problems || [];
            S.usage = j.usage || {};
            S.tokens = j.tokens || S.tokens;
            // [[Marcador]] escrito que ainda não é variável: vira variável sozinho.
            let criou = false;
            (j.unknown || []).forEach((u) => {
                if (!S.doc.variables.some((v) => v.key === u.key)) {
                    S.doc.variables.push({ key: u.key, label: u.label, type: u.type, value: '' });
                    criou = true;
                }
            });
            refreshChips();
            renderFrame();
            renderNav();
            renderStatus();
            renderPanelCounts();
            if (criou) { renderPanel(); changed(); } else refreshPanel();
        })
        .catch(() => { /* sem prévia: tenta na próxima mudança */ });
}

function refreshChips() {
    const nums = numbering();
    $$('#cePage .vc').forEach((el) => {
        const tmp = document.createElement('span');
        tmp.innerHTML = chipHtml(el.dataset.var);
        const novo = tmp.firstChild;
        el.className = novo.className + (el.classList.contains('ce-sel') ? ' ce-sel' : '');
        el.title = novo.title;
        el.innerHTML = novo.innerHTML;
    });
    $$('#cePage .rc').forEach((el) => {
        const n = nums[el.dataset.ref];
        el.textContent = n || '??';
        el.classList.toggle('is-broken', !n);
    });
}

/* ================================================================== */
/*  Moldura da tela                                                    */
/* ================================================================== */

const root = document.getElementById('ce');

function topBar() {
    if (MODEL) {
        return `<header class="ce-top">
            <a class="ce-back" href="${esc(C.urls.show)}" title="Voltar à biblioteca">← Biblioteca</a>
            <span class="ce-num">Modelo</span>
            <input class="ce-doc-title" data-model-name maxlength="150" aria-label="Nome do modelo" placeholder="Nome do modelo">
            <input class="ce-doc-title is-sub" data-doc-title maxlength="200" aria-label="Nome dos contratos feitos com ele" placeholder="Nome dos contratos feitos com ele" title="Nome dos contratos feitos com este modelo (só nas listas)">
            <span class="ce-chip-status">${esc(C.contract.statusLabel)}</span>
            <span class="ce-save" data-save aria-live="polite"></span>
            <div class="ce-top-actions">
                <button class="ce-btn is-primary" data-cmd="save-model" title="Ctrl+S">Salvar modelo</button>
            </div>
        </header>`;
    }
    return `<header class="ce-top">
            <a class="ce-back" href="${esc(C.urls.show)}" title="Voltar ao contrato">← Contratos</a>
            <span class="ce-num">${esc(C.contract.number || 'CT-e - ___')}</span>
            <input class="ce-doc-title" data-doc-title maxlength="200" aria-label="Nome interno do contrato" placeholder="Nome do contrato (só nas listas)">
            <span class="ce-chip-status ${C.contract.status === 'returned' ? 'is-returned' : (C.contract.reviewing ? 'is-review' : '')}">${esc(C.contract.statusLabel)}${C.contract.addendumOf ? ' · aditivo de ' + esc(C.contract.addendumOf) : ''}</span>
            <span class="ce-save" data-save aria-live="polite"></span>
            <div class="ce-top-actions">
                <button class="ce-btn is-ghost" data-cmd="word" title="Baixar em Word (.docx), já salvo">Word</button>
                <a class="ce-btn is-ghost" href="${esc(C.urls.show)}">Ver contrato</a>
                ${C.contract.canSubmit ? '<button class="ce-btn is-primary" data-cmd="submit">Enviar à Gerência <span class="ce-badge" data-submit-badge hidden></span></button>' : ''}
            </div>
        </header>`;
}

function renderShell() {
    root.removeAttribute('data-loading');
    root.innerHTML = `
        ${topBar()}
        <nav class="ce-ribbon" data-ribbon></nav>
        <div class="ce-banners" data-banners></div>
        <div class="ce-main">
            <aside class="ce-nav" aria-label="Navegação pelo documento">
                <div class="ce-nav-head"><h2>Navegação</h2><input class="ce-search" data-nav-search placeholder="Procurar no documento"></div>
                <div class="ce-nav-list" data-nav></div>
            </aside>
            <section class="ce-docscroll" id="ceScroll">
                <div data-comments-top></div>
                <div class="ce-page" id="cePage"></div>
            </section>
            <aside class="ce-panel" aria-label="Ferramentas do Lara">
                <div class="ce-ptabs" data-ptabs role="tablist"></div>
                <div class="ce-pbody" data-pbody></div>
            </aside>
        </div>
        <footer class="ce-status" data-status></footer>
        <div class="ce-ac" data-ac hidden></div>
        <div class="ce-menu" data-menu hidden style="position:fixed"></div>
    `;
    $('[data-doc-title]').value = S.doc.title;
    if (MODEL) $('[data-model-name]').value = S.modelName;
}

/* ---------- Faixa de edição ---------- */

/** Ícone de alinhamento: quatro linhas, como no Word. */
function alignIcon(a) {
    const larg = [14, 9, 14, 9];
    const linhas = larg.map((w, i) => {
        const cheia = a === 'justify' ? 14 : w;
        const x = a === 'center' ? 1 + (14 - cheia) / 2 : (a === 'right' ? 15 - cheia : 1);
        return `<rect x="${x}" y="${2 + i * 3.5}" width="${cheia}" height="1.6" rx=".8"/>`;
    }).join('');
    return `<svg class="ce-ico-align" viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true">${linhas}</svg>`;
}

const RIBBON = {
    inicio: [
        ['Histórico', [['undo', '↶ Desfazer', 'Ctrl+Z'], ['redo', '↷ Refazer', 'Ctrl+Y']]],
        // Cor do texto, realce e alinhamento (16/12/2026).
        ['Fonte', [['bold', '<span class="b">N</span>', 'Ctrl+B'], ['italic', '<span class="i">I</span>', 'Ctrl+I'], ['underline', '<span class="u">S</span>', 'Ctrl+U'],
            ['menu-color', '<span class="ce-ico-a">A</span> ▾', 'Cor do texto'], ['menu-highlight', '<span class="ce-ico-hl">ab</span> ▾', 'Cor de fundo (realce)'], ['removeFormat', 'Limpar', 'Tira negrito, itálico, sublinhado e cores do trecho']]],
        ['Parágrafo', [['ul', '• Lista', ''], ['ol', '1. Lista', ''],
            ['align-left', alignIcon('left'), 'Alinhar à esquerda'], ['align-center', alignIcon('center'), 'Centralizar'], ['align-right', alignIcon('right'), 'Alinhar à direita'], ['align-justify', alignIcon('justify'), 'Justificar']]],
        ['Itens', [['item-below', '+ Item abaixo', 'Enter'], ['indent', 'Subitem →', 'Tab'], ['outdent', '← Item', 'Shift+Tab']]],
        ['Cláusula', [['clause-new', '+ Nova cláusula', 'Ctrl+Enter'], ['clause-up', '↑', ''], ['clause-down', '↓', ''], ['clause-del', 'Excluir', '']]],
    ],
    inserir: [
        ['Do Lara', [['menu-var', 'Variável ▾', ''], ['menu-common', 'Variável comum ▾', ''], ['menu-ref', 'Remissão ▾', '']]],
        ['Texto', [['library', 'Cláusula da biblioteca', ''], ['clause-new', '+ Cláusula em branco', ''], ['cons-new', '+ Considerando', '']]],
        // Tabelas (11/12/2026): os botões agem na célula do cursor.
        ['Tabela', [['menu-table', 'Tabela ▾', ''], ['table-row', '+ Linha', 'Tab na última célula'], ['table-col', '+ Coluna', ''], ['table-row-del', '− Linha', ''], ['table-col-del', '− Coluna', ''], ['table-head', 'Cabeçalho', '1ª linha em negrito'],
            // Cor da célula e largura da coluna (16/12/2026).
            ['menu-cellcolor', 'Cor da célula ▾', 'Cor de fundo das células selecionadas'], ['menu-colwidth', 'Largura ▾', 'Largura da coluna do cursor'], ['table-del', 'Tirar tabela', '']]],
        // Quebra de página (16/12/2026): o que vem depois começa numa folha nova no PDF e no Word.
        ['Página', [['page-break', 'Quebra de página', 'Depois do parágrafo do cursor']]],
    ],
    revisao: MODEL ? [
        ['Conferir', [['tab-conferencia', 'Conferência', '']]],
        ['Modelo', [['save-model', 'Salvar modelo', 'Ctrl+S'], ['show', 'Voltar à biblioteca', '']]],
    ] : [
        ['Conferir', [['tab-conferencia', 'Conferência', ''], ...(C.claude ? [['tab-claude', 'Analisar com o Claude', '']] : []), ...(C.import ? [['tab-importacao', 'Importação do Word', '']] : [])]],
        ['Enviar', C.contract.canSubmit ? [['submit', 'Enviar à Gerência', '']] : [['show', 'Voltar ao contrato', '']]],
    ],
    exibir: [
        ['Variáveis no texto', [['vars-both', 'Nome e valor', ''], ['vars-value', 'Só o valor', ''], ['vars-name', 'Só o nome', '']]],
        ['Mostrar', [['focus-mode', 'Foco na cláusula', ''], ['toggle-nav', 'Navegação', ''], ['toggle-panel', 'Ferramentas do Lara', '']]],
        ['Zoom', [['zoom-out', '−', ''], ['zoom-reset', '100%', ''], ['zoom-in', '+', '']]],
        ['Editor', [['classic', 'Editor anterior (em passos)', '']]],
    ],
};
const RTABS = { inicio: 'Página inicial', inserir: 'Inserir', revisao: 'Revisão', exibir: 'Exibir' };

function renderRibbon() {
    const on = (cmd) => (cmd === 'vars-' + S.vars) || (cmd === 'focus-mode' && S.focusMode) || (cmd === 'toggle-nav' && S.showNav) || (cmd === 'toggle-panel' && S.showPanel);
    $('[data-ribbon]').innerHTML = '<div class="ce-rtabs" role="tablist">'
        + Object.entries(RTABS).map(([k, l]) => `<button class="ce-rtab ${S.ribbon === k ? 'is-on' : ''}" data-rtab="${k}" role="tab">${l}</button>`).join('')
        + '</div><div class="ce-rbody">'
        + RIBBON[S.ribbon].map(([rot, bts]) => '<div class="ce-group"><div class="ce-group-row">'
            + bts.map(([cmd, label, kbd]) => `<button class="ce-rb ${on(cmd) ? 'is-on' : ''}" data-cmd="${cmd}" title="${esc(kbd)}">${cmd === 'zoom-reset' ? S.zoom + '%' : label}</button>`).join('')
            + '</div><div class="ce-group-label">' + rot + '</div></div>').join('')
        + '</div>';
}

/* ---------- Avisos de topo ---------- */

function renderBanners() {
    let h = '';
    if (S.conflict) {
        h += `<div class="ce-banner is-danger" role="alert"><b>${esc(S.conflict.message)}</b>
            <button class="ce-btn is-small" data-cmd="reload">Recarregar e ver o que foi salvo</button>
            ${S.conflict.canForce ? '<button class="ce-btn is-small is-primary" data-cmd="force-save">Gravar o meu texto por cima</button>' : ''}</div>`;
    }
    if (C.contract.reviewing) {
        h += '<div class="ce-banner"><b>Ajuste da Gerência.</b> O contrato está em validação: o que você salvar aqui vira uma versão nova, registrada como ajuste da Gerência, quando aprovar ou devolver na tela do contrato.</div>';
    }
    if (C.flash && !S.flashShown) {
        h += `<div class="ce-banner ${C.flash.kind === 'success' ? 'is-ok' : (C.flash.kind === 'error' ? 'is-danger' : '')}">${esc(C.flash.text)} <button class="ce-btn is-small is-ghost" data-cmd="close-flash">Fechar</button></div>`;
    }
    $('[data-banners]').innerHTML = h;
}

/* ---------- Navegação ---------- */

function problemsByClause() {
    const m = {};
    S.problems.forEach((p) => {
        if (!p.clause) return;
        m[p.clause] = m[p.clause] === 'error' || p.level === 'error' ? 'error' : 'warning';
    });
    return m;
}

function renderNav() {
    const box = $('[data-nav]');
    if (!box) return;
    const f = norm(S.navFilter);
    const probs = problemsByClause();
    const bate = (c) => !f || norm(c.title).includes(f) || c.items.some((it) => norm(plain(it.html)).includes(f));
    let h = '<button class="ce-nav-item is-fixed" data-nav-go="front"><span class="n">§</span><span class="t">Partes e qualificação</span></button>';
    // Considerandos sempre no menu (11/12/2026): abre a aba para escrever, mesmo sem nenhum ainda.
    h += '<button class="ce-nav-item is-fixed" data-nav-go="cons"><span class="n">i</span><span class="t">Considerandos' + (S.doc.considerations.length ? ' (' + S.doc.considerations.length + ')' : '') + '</span></button>';
    h += '<p class="ce-nav-sep">Cláusulas</p>';
    S.doc.clauses.forEach((c, i) => {
        if (!bate(c)) return;
        const p = probs[c.uid];
        h += `<button class="ce-nav-item ${S.focus === c.uid ? 'is-on' : ''}" draggable="true" data-nav-clause="${c.uid}">
            <span class="n">${i + 1}</span><span class="t ${c.title ? '' : 'is-empty'}">${esc(c.title || 'sem título')}</span>${p ? '<span class="dot ' + (p === 'error' ? '' : 'is-warn') + '"></span>' : ''}</button>`;
    });
    if (!S.doc.clauses.length) h += '<p class="ce-help" style="padding:0 8px">Nenhuma cláusula ainda.</p>';
    h += '<button class="ce-nav-item is-fixed" data-nav-go="back" data-nav-drop-end><span class="n">✎</span><span class="t">Fecho e assinaturas</span></button>';
    box.innerHTML = h;
}

/* ---------- Página ---------- */

function renderDoc() {
    const page = $('#cePage');
    const nums = numbering();
    const porClausula = {};
    S.comments.forEach((c) => { if (c.clause && S.doc.clauses.some((x) => x.uid === c.clause)) (porClausula[c.clause] = porClausula[c.clause] || []).push(c); });
    const gerais = S.comments.filter((c) => !c.clause || !S.doc.clauses.some((x) => x.uid === c.clause));

    $('[data-comments-top]').innerHTML = gerais.length
        ? '<div class="ce-comments-top">' + gerais.map(commentHtml).join('') + '</div>'
        : '';

    let h = '<div class="ce-letterhead"><span>Clube dos Funcionários da CSN</span><span>papel timbrado</span></div>';
    h += '<div class="ce-fixed" data-fixed="front" data-hint="Do Lara · editar em Partes">' + (S.frame.front || '') + '</div>';

    // Considerandos
    h += '<div class="ce-cons-block">';
    if (S.doc.considerations.length) {
        h += '<p class="ce-intro">' + esc(S.frame.intro_considerations || '') + '</p>';
        S.doc.considerations.forEach((html, i) => {
            h += `<div class="ce-cons"><div class="ce-cons-row"><span class="lbl">(${roman(i + 1)})</span>
                <div class="ce-cons-text" contenteditable="true" data-cons="${i}" data-ph="Escreva o considerando…">${toEditable(html)}</div></div></div>`;
        });
        h += '<div class="ce-cons-tools"><button class="ce-btn is-small is-ghost" data-cmd="cons-new">+ Considerando</button> <button class="ce-btn is-small is-danger" data-cmd="cons-del">Tirar o último</button></div>';
        h += '<p class="ce-intro">' + esc(S.frame.outro_considerations || '') + '</p>';
    } else {
        h += '<p class="ce-intro">' + esc(S.frame.intro_plain || '') + '</p>';
    }
    h += '</div>';

    S.doc.clauses.forEach((c, ci) => {
        h += `<section class="ce-clause ${S.focus === c.uid ? 'is-focus' : ''}" data-clause="${c.uid}">
            <div class="ce-ctools">
                <button data-cmd="clause-up" title="Subir a cláusula">↑</button>
                <button data-cmd="clause-down" title="Descer a cláusula">↓</button>
                <button data-cmd="library" title="Inserir da biblioteca abaixo desta">Biblioteca</button>
                ${C.contract.canLibrary ? '<button data-cmd="clause-to-library" title="Salvar esta cláusula na biblioteca do setor">Salvar na biblioteca</button>' : ''}
                <button data-cmd="clause-del" class="is-danger">Excluir</button>
            </div>
            <h3 class="ce-ch"><span class="ord">CLÁUSULA ${esc(ordinal(ci + 1).toUpperCase())} –</span>
                <input class="ce-title" data-uid="${c.uid}" value="${esc(c.title)}" maxlength="200" placeholder="TÍTULO DA CLÁUSULA" aria-label="Título da cláusula ${ci + 1}"></h3>
            ${(porClausula[c.uid] || []).map(commentHtml).join('')}
            ${c.items.map((it) => `<div class="ce-row ${it.level === 2 ? 'lvl2' : ''} ${S.sel.includes(it.uid) ? 'is-sel' : ''}"><span class="num" data-num="${it.uid}" title="Clique para selecionar o item (Shift+clique seleciona até aqui) e juntar vários num só">${nums[it.uid]}</span>
                <div class="ce-item" contenteditable="true" spellcheck="true" data-uid="${it.uid}" data-ph="Escreva o texto do item…">${toEditable(it.html)}</div></div>`).join('')}
        </section>`;
    });

    h += '<div class="ce-add"><button class="ce-btn is-small" data-cmd="clause-end">+ Cláusula no fim</button><button class="ce-btn is-small is-ghost" data-cmd="library-end">Da biblioteca…</button>'
        + (S.doc.considerations.length ? '' : '<button class="ce-btn is-small is-ghost" data-cmd="cons-new">+ Considerando</button>') + '</div>';
    h += '<div class="ce-fixed" data-fixed="back" data-hint="Do Lara · quem assina está em Partes">' + (S.frame.back || '') + '</div>';

    page.innerHTML = h;
    applyView();
    renderSelBar();
}

/* ---------- Juntar itens (11/12/2026) ---------- */

/** Seleção de itens pelo número: só de uma cláusula por vez. */
function toggleSelect(uid, faixa) {
    const achado = findItem(uid);
    if (!achado) return;
    const daMesma = S.sel.length && findItem(S.sel[0]) && findItem(S.sel[0]).clause.uid === achado.clause.uid;
    if (!daMesma) S.sel = [];
    if (faixa && S.selAnchor && daMesma) {
        const a = findItem(S.selAnchor);
        if (a && a.clause.uid === achado.clause.uid) {
            const [de, ate] = [Math.min(a.ii, achado.ii), Math.max(a.ii, achado.ii)];
            S.sel = achado.clause.items.slice(de, ate + 1).map((it) => it.uid);
        }
    } else {
        S.sel = S.sel.includes(uid) ? S.sel.filter((x) => x !== uid) : S.sel.concat(uid);
        S.selAnchor = uid;
    }
    $$('.ce-row').forEach((r) => { const n = $('[data-num]', r); r.classList.toggle('is-sel', !!n && S.sel.includes(n.dataset.num)); });
    setFocus(achado.clause.uid);
    renderSelBar();
}

function clearSelection() {
    if (!S.sel.length) return;
    S.sel = [];
    $$('.ce-row.is-sel').forEach((r) => r.classList.remove('is-sel'));
    renderSelBar();
}

function renderSelBar() {
    let bar = $('[data-selbar]');
    if (!bar) {
        bar = document.createElement('div');
        bar.className = 'ce-selbar';
        bar.setAttribute('data-selbar', '');
        root.appendChild(bar);
    }
    S.sel = S.sel.filter((uid) => findItem(uid));
    const nums = numbering();
    const ordem = S.sel.slice().sort((a, b) => findItem(a).ii - findItem(b).ii);
    bar.hidden = !S.sel.length;
    bar.innerHTML = S.sel.length
        ? `<span>${S.sel.length === 1 ? 'Item ' + esc(nums[ordem[0]]) + ' selecionado · selecione mais um para juntar' : esc(ordem.map((u) => nums[u]).join(', ')) + ' selecionados'}</span>
            ${S.sel.length > 1 ? `<button class="ce-btn is-small is-primary" data-cmd="items-join">Juntar em ${esc(nums[ordem[0]])}</button>` : ''}
            <button class="ce-btn is-small is-ghost" data-cmd="items-unselect">Cancelar</button>`
        : '';
}

/**
 * Junta os itens selecionados no primeiro deles: o texto de cada um vira um
 * parágrafo novo (o pulo de linha onde antes havia outro item ou subitem).
 * Remissões aos itens que somem passam a apontar para o que ficou.
 */
function joinSelected() {
    const achados = S.sel.map(findItem).filter(Boolean).sort((a, b) => a.ii - b.ii);
    if (achados.length < 2) return;
    checkpoint();
    $$('.ce-item').forEach(syncFrom);
    const clausula = achados[0].clause;
    const alvo = achados[0].item;
    const somem = achados.slice(1).map((a) => a.item.uid);
    alvo.html = achados.map((a) => a.item.html).filter((h) => plain(h).trim() !== '' || /\[\[/.test(h)).join('');
    clausula.items = clausula.items.filter((it) => !somem.includes(it.uid));
    const troca = (h) => String(h || '').replace(/\[\[\s*ref:([a-z0-9]+)\s*\]\]/gi, (m, u) => (somem.includes(u.toLowerCase()) ? '[[ref:' + alvo.uid + ']]' : m));
    S.doc.clauses.forEach((c) => c.items.forEach((it) => { it.html = troca(it.html); }));
    S.doc.considerations = S.doc.considerations.map(troca);
    const nums = numbering();
    S.sel = [];
    changed({ structure: true });
    restoreCaret({ kind: 'item', id: alvo.uid, offset: 0 });
    toast(achados.length + ' itens juntados em ' + nums[alvo.uid] + '. Ctrl+Z desfaz.', true);
}

function commentHtml(c) {
    return `<div class="ce-comment" data-comment="${c.id}"><div><b>Observação da Gerência · ${esc(c.author || '')}</b>${esc(c.body).replace(/\n/g, '<br>')}</div>
        <button class="ce-btn is-small" data-cmd="resolve-comment" data-id="${c.id}">Marcar como resolvida</button></div>`;
}

function renderFrame() {
    const f = $('[data-fixed="front"]');
    const b = $('[data-fixed="back"]');
    if (f) f.innerHTML = S.frame.front || '';
    if (b) b.innerHTML = S.frame.back || '';
}

function applyView() {
    root.classList.toggle('vars-value', S.vars === 'value');
    root.classList.toggle('vars-name', S.vars === 'name');
    root.classList.toggle('focus-mode', S.focusMode);
    root.classList.toggle('no-nav', !S.showNav);
    root.classList.toggle('no-panel', !S.showPanel);
    const page = $('#cePage');
    if (page) page.style.zoom = S.zoom / 100;
}

function setFocus(uid) {
    if (S.focus === uid) return;
    S.focus = uid;
    $$('.ce-clause').forEach((el) => el.classList.toggle('is-focus', el.dataset.clause === uid));
    $$('[data-nav-clause]').forEach((el) => el.classList.toggle('is-on', el.dataset.navClause === uid));
    renderStatus();
}

function focusClause(uid, scroll = true) {
    const c = S.doc.clauses.find((x) => x.uid === uid);
    if (!c) return;
    setFocus(uid);
    const sec = $('.ce-clause[data-clause="' + uid + '"]');
    if (sec && scroll) sec.scrollIntoView({ block: 'start', behavior: 'smooth' });
    const primeiro = sec && $('.ce-item', sec);
    if (primeiro) setCaret(primeiro, 0);
    else if (sec) $('.ce-title', sec).focus({ preventScroll: true });
}

function focusTarget(uid) {
    if (!uid) return;
    const achado = findItem(uid);
    if (achado) {
        setFocus(achado.clause.uid);
        const el = $('.ce-item[data-uid="' + uid + '"]');
        if (el) { el.scrollIntoView({ block: 'center', behavior: 'smooth' }); setCaret(el, 0); }
        return;
    }
    focusClause(uid);
}

/* ---------- Barra de status ---------- */

function renderStatus() {
    const st = $('[data-status]');
    if (!st) return;
    const ci = clauseIndex(S.focus);
    let palavras = 0;
    S.doc.clauses.forEach((c) => c.items.forEach((it) => { palavras += plain(it.html).split(/\s+/).filter(Boolean).length; }));
    S.doc.considerations.forEach((h) => { palavras += plain(h).split(/\s+/).filter(Boolean).length; });
    const faltam = missingVars().length;
    const modos = { both: 'nome e valor', value: 'só o valor', name: 'só o nome' };
    st.innerHTML = `<span>${ci >= 0 ? 'Cláusula ' + (ci + 1) + ' de ' + S.doc.clauses.length : S.doc.clauses.length + ' cláusulas'}</span>
        <span>${palavras.toLocaleString('pt-BR')} palavras · cerca de ${Math.max(1, Math.ceil((palavras + 350) / 480))} página(s)</span>
        <span>${MODEL ? S.doc.variables.length + ' variável(is) · preenchidas em cada contrato' : (faltam ? faltam + ' variável(is) a preencher' : 'Variáveis preenchidas')}</span>
        <span>Variáveis no texto: ${modos[S.vars]}</span>
        <span class="sp">Zoom <button data-cmd="zoom-out">−</button>${S.zoom}%<button data-cmd="zoom-in">+</button></span>`;
}

function renderSaveState() {
    const el = $('[data-save]');
    if (!el) return;
    el.classList.toggle('is-error', !!S.saveError);
    if (MODEL) {
        el.textContent = S.saveError || (S.saving ? 'Salvando…' : (S.dirty ? 'Alterações não salvas — clique em Salvar modelo' : (S.savedAt ? 'Salvo · ' + S.savedAt : 'Salvo')));
        return;
    }
    el.textContent = S.saveError
        ? S.saveError
        : (S.saving ? 'Salvando…' : (S.dirty ? 'Alterações ainda não salvas' : (S.savedAt ? 'Salvo automaticamente às ' + S.savedAt : 'Salvo')));
    const erros = S.problems.filter((p) => p.level === 'error').length;
    const badge = $('[data-submit-badge]');
    if (badge) { badge.hidden = !erros; badge.textContent = erros; }
}

/* ================================================================== */
/*  Painel das ferramentas                                             */
/* ================================================================== */

function panelTabs() {
    const t = [['variaveis', 'Variáveis'], ['biblioteca', 'Biblioteca'], ['partes', 'Partes'], ['considerandos', 'Considerandos'], ['conferencia', 'Conferência']];
    if (C.claude) t.push(['claude', 'Claude']);
    if (C.import) t.push(['importacao', 'Importação']);
    return t;
}

function renderPanelCounts() {
    const erros = S.problems.filter((p) => p.level === 'error').length;
    const avisos = S.problems.filter((p) => p.level === 'warning').length;
    const faltam = missingVars().length;
    const pend = C.import ? importPending() : 0;
    $('[data-ptabs]').innerHTML = panelTabs().map(([k, l]) => {
        let cnt = '';
        if (k === 'conferencia') cnt = `<span class="cnt ${erros ? 'is-error' : (avisos ? 'is-warn' : 'is-ok')}">${erros || avisos || '✓'}</span>`;
        if (k === 'variaveis' && faltam) cnt = `<span class="cnt is-warn">${faltam}</span>`;
        if (k === 'importacao' && pend) cnt = `<span class="cnt is-warn">${pend}</span>`;
        return `<button class="ce-ptab ${S.panel === k ? 'is-on' : ''}" data-ptab="${k}" role="tab">${l}${cnt}</button>`;
    }).join('');
    renderSaveState();
}

function renderPanel() {
    renderPanelCounts();
    const body = $('[data-pbody]');
    const fn = { variaveis: panelVariables, biblioteca: panelLibrary, partes: panelParties, considerandos: panelConsiderations, conferencia: panelConference, claude: panelClaude, importacao: panelImport }[S.panel] || panelVariables;
    fn(body);
}

/** Atualiza o painel sem tirar o foco de quem está digitando nele. */
function refreshPanel() {
    const body = $('[data-pbody]');
    if (body && body.contains(document.activeElement) && /INPUT|TEXTAREA|SELECT/.test(document.activeElement.nodeName)) {
        if (S.panel === 'variaveis') updateVariableOutputs();
        return;
    }
    if (S.panel === 'claude') return; // o cartão do Claude não se redesenha (tem campos do formulário)
    renderPanel();
}

function openPanel(tab) {
    S.panel = tab;
    if (!S.showPanel) { S.showPanel = true; applyView(); renderRibbon(); }
    renderPanel();
}

/* ---------- Variáveis ---------- */

function inputFor(v) {
    const cfg = (C.inputs || {})[v.type] || (C.inputs || {}).text || { input: 'text', inputmode: 'text', placeholder: '', prefix: '', suffix: '' };
    let valor = String(v.value || '');
    if (cfg.input === 'date') {
        const m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(valor);
        if (m) valor = m[3] + '-' + m[2].padStart(2, '0') + '-' + m[1].padStart(2, '0');
    }
    const campo = v.type === 'text' && valor.length > 60
        ? `<textarea class="ce-input" rows="3" data-var-value="${esc(v.key)}" placeholder="${esc(cfg.placeholder)}">${esc(valor)}</textarea>`
        : `<input class="ce-input" type="${cfg.input}" inputmode="${cfg.inputmode}" data-var-value="${esc(v.key)}" value="${esc(valor)}" placeholder="${esc(cfg.placeholder)}">`;
    return `<div class="ce-affix">${cfg.prefix ? '<span>' + esc(cfg.prefix) + '</span>' : ''}${campo}${cfg.suffix ? '<span>' + esc(cfg.suffix) + '</span>' : ''}</div>`;
}

function outputFor(key) {
    const val = S.values[key];
    if (val && val.error) return `<div class="ce-out is-error" data-var-out="${esc(key)}">${esc(val.error)}</div>`;
    return `<div class="ce-out" data-var-out="${esc(key)}">${val && val.text ? 'Sai assim: <b>' + esc(val.text) + '</b>' : 'Ainda sem preenchimento.'}</div>`;
}

/**
 * Variáveis usadas no texto e sem valor. A que não aparece no texto não sai no
 * documento: não conta como "a preencher" nem trava o envio (11/12/2026). No
 * modelo, nenhuma: quem preenche é o contrato.
 */
function missingVars() {
    if (MODEL) return [];
    const usadas = variablesUsedInText();
    return S.doc.variables.filter((v) => usadas.has(v.key) && !String(v.value || '').trim());
}

function updateMissing() {
    const box = $('.ce-missing');
    const faltam = missingVars();
    if (!box) return;
    box.hidden = !faltam.length;
    box.innerHTML = '<b>Falta preencher:</b> ' + faltam.map((v) => `<button data-var-jump="${esc(v.key)}">${esc(v.label)}</button>`).join(', ');
}

function updateVariableOutputs() {
    $$('[data-var-out]').forEach((el) => {
        const tmp = document.createElement('div');
        tmp.innerHTML = outputFor(el.dataset.varOut);
        el.replaceWith(tmp.firstChild);
    });
}

function panelVariables(body) {
    const usadas = variablesUsedInText();
    const faltam = missingVars();
    const soltas = S.doc.variables.filter((v) => !usadas.has(v.key));
    const prontas = Object.values(varIndex()).filter((v) => v.builtin && !v.key.startsWith('original:'));
    const originais = Object.values(varIndex()).filter((v) => v.key.startsWith('original:'));
    const tipos = C.types || {};
    let h = '<h3>Variáveis</h3><p class="ce-help">' + (MODEL
        ? 'O que muda de um contrato para outro. No modelo, só o nome e o tipo: o valor é preenchido em cada contrato feito com ele. '
        : 'O que muda de um contrato para outro. No texto, cada variável mostra o nome e o valor real ao lado. ')
        + 'Para usar: clique no texto e em <b>Inserir</b>, digite 5 letras do nome (aparece a sugestão) ou escreva <b>[[Nome]]</b>. '
        + 'Variável que não aparece no texto não sai no documento e não trava o envio.</p>';
    h += '<div class="ce-missing" ' + (faltam.length ? '' : 'hidden') + '><b>Falta preencher:</b> ' + faltam.map((v) => `<button data-var-jump="${esc(v.key)}">${esc(v.label)}</button>`).join(', ') + '</div>';
    h += '<div style="display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap"><button class="ce-btn is-small" data-cmd="var-new">+ Nova variável</button><button class="ce-btn is-small is-ghost" data-cmd="menu-common">Variável comum ▾</button>'
        + (soltas.length ? `<button class="ce-btn is-small is-ghost" data-cmd="var-remove-unused" title="Remove as variáveis que não aparecem no texto">Remover as não usadas (${soltas.length})</button>` : '') + '</div>';
    S.doc.variables.forEach((v) => {
        const usos = (S.usage[v.key] || []);
        const usada = usadas.has(v.key);
        const nomeTipo = `<div class="ce-field" style="margin-top:6px"><label>Nome</label><input class="ce-input" data-var-label="${esc(v.key)}" value="${esc(v.label)}" maxlength="120"></div>
                <div class="ce-field"><label>Tipo</label><select class="ce-input" data-var-type="${esc(v.key)}">${Object.entries(tipos).map(([t, l]) => `<option value="${t}" ${v.type === t ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>`;
        h += `<div class="ce-card ${S.hlVar === v.key ? 'is-hl' : ''} ${usada ? '' : 'is-unused'}" data-var-card="${esc(v.key)}">
            <div class="ce-card-head"><b>${esc(v.label)}</b><span style="display:flex;gap:4px"><button class="ce-btn is-small" data-cmd="var-insert" data-key="${esc(v.key)}">Inserir</button><button class="ce-btn is-small is-danger" data-cmd="var-remove" data-key="${esc(v.key)}" title="Remover a variável${usada ? ' (pergunta o que fica no texto)' : ''}">Remover</button></span></div>
            ${MODEL ? nomeTipo : inputFor(v) + outputFor(v.key)}
            <div class="ce-out">${usos.length ? 'Usada em: ' + esc(usos.join(', ')) : (usada ? 'Usada no texto.' : 'Não usada no texto: não sai no documento e não trava o envio.')}</div>
            ${MODEL ? '' : '<details style="margin-top:6px"><summary class="ce-out" style="cursor:pointer">Nome e tipo</summary>' + nomeTipo + '</details>'}</div>`;
    });
    if (!S.doc.variables.length) h += '<p class="ce-help">Nenhuma variável ainda.</p>';
    h += '<details style="margin-top:12px"><summary class="ce-help" style="cursor:pointer;font-weight:700">Dados prontos do contrato (' + prontas.length + ')</summary>'
        + prontas.map((v) => `<button class="ce-list-btn" data-cmd="var-insert" data-key="${esc(v.key)}">${esc(v.label)}<small>${esc((S.values[v.key] || {}).text || (MODEL ? 'vem de cada contrato' : 'a preencher em Partes'))}</small></button>`).join('')
        + '</details>';
    if (originais.length) {
        h += '<details style="margin-top:8px"><summary class="ce-help" style="cursor:pointer;font-weight:700">Do contrato original (' + originais.length + ')</summary>'
            + originais.map((v) => `<button class="ce-list-btn" data-cmd="var-insert" data-key="${esc(v.key)}">${esc(v.label)}<small>${esc((S.values[v.key] || {}).text || '')}</small></button>`).join('')
            + '</details>';
    }
    body.innerHTML = h;
    if (S.hlVar) {
        const card = $('[data-var-card="' + S.hlVar + '"]', body);
        if (card) card.scrollIntoView({ block: 'center' });
    }
}

function addVariable(label, type) {
    const chave = keyFor(label);
    if (!chave) return null;
    let v = S.doc.variables.find((x) => x.key === chave);
    if (!v) {
        if (varIndex()[chave] && varIndex()[chave].builtin) return chave;
        v = { key: chave, label: label.trim().slice(0, 120), type: type || guessType(label), value: '' };
        S.doc.variables.push(v);
    }
    return v.key;
}

/**
 * Remover variável (11/12/2026). Sem uso no texto, sai na hora (Ctrl+Z desfaz).
 * Usada, pergunta o que fica no lugar: o valor de hoje como texto fixo (se tem)
 * ou nada — a variável não pode sumir e deixar o marcador no texto, que a
 * recriaria na próxima prévia.
 */
function removeVariable(key) {
    const v = S.doc.variables.find((x) => x.key === key);
    if (!v) return;
    if (!variablesUsedInText().has(key)) {
        checkpoint();
        S.doc.variables = S.doc.variables.filter((x) => x.key !== key);
        changed({ panel: true });
        toast('Variável "' + v.label + '" removida.', true);
        return;
    }
    const val = S.values[key];
    const valor = !MODEL && val && !val.error && val.text ? val.text : '';
    const onde = (S.usage[key] || []).join(', ');
    const d = dialog(`<h2>Remover "${esc(v.label)}"</h2>
        <p class="ce-help">A variável aparece ${onde ? 'em ' + esc(onde) : 'no texto'}. O que fica no lugar dela?</p>
        ${valor ? `<button class="ce-list-btn" data-rm="value"><b>O valor de hoje, como texto fixo</b><small>${esc(valor)}</small></button>` : ''}
        <button class="ce-list-btn" data-rm="blank"><b>Nada: tirar do texto</b><small>Confira a frase depois: o resto do texto fica como está.</small></button>
        <div class="ce-dialog-actions"><button class="ce-btn" data-dialog-close>Cancelar</button></div>`);
    d.addEventListener('click', (e) => {
        const b = e.target.closest('[data-rm]');
        if (!b) return;
        d.remove();
        checkpoint();
        $$('.ce-item, .ce-cons-text').forEach(syncFrom);
        const troca = (html) => {
            let achou = false;
            const novo = String(html || '').replace(/\[\[\s*([^\[\]<>]{1,80}?)\s*\]\]/g, (m, t) => {
                if (tokenKey(t).key !== key) return m;
                achou = true;
                return b.dataset.rm === 'value' ? esc(valor) : '';
            });
            // Só onde a variável estava: o espaço que sobrou em volta dela.
            return achou ? novo.replace(/[ \u00a0]{2,}/g, ' ').replace(/ ([.,;:])/g, '$1') : novo;
        };
        S.doc.considerations = S.doc.considerations.map(troca);
        S.doc.clauses.forEach((c) => c.items.forEach((it) => { it.html = troca(it.html); }));
        S.doc.variables = S.doc.variables.filter((x) => x.key !== key);
        if (S.hlVar === key) S.hlVar = null;
        changed({ structure: true, panel: true });
        toast('Variável "' + v.label + '" removida' + (b.dataset.rm === 'value' ? ' e trocada pelo valor' : ' do texto') + '. Ctrl+Z desfaz.', true);
    });
}

function removeUnusedVariables() {
    const usadas = variablesUsedInText();
    const soltas = S.doc.variables.filter((v) => !usadas.has(v.key));
    if (!soltas.length) return;
    checkpoint();
    S.doc.variables = S.doc.variables.filter((v) => usadas.has(v.key));
    changed({ panel: true });
    toast(soltas.length === 1 ? 'Variável "' + soltas[0].label + '" removida.' : soltas.length + ' variáveis não usadas removidas. Ctrl+Z desfaz.', true);
}

/* ---------- Biblioteca ---------- */

function panelLibrary(body) {
    if (S.library === null) {
        body.innerHTML = '<h3>Biblioteca</h3><p class="ce-help">Carregando as cláusulas do setor…</p>';
        fetch(C.urls.library, { headers: headers(false) })
            .then((r) => (r.ok ? r.json() : Promise.reject()))
            .then((lista) => { S.library = lista; if (S.panel === 'biblioteca') panelLibrary(body); })
            .catch(() => { body.innerHTML = '<h3>Biblioteca</h3><p class="ce-help">Não deu para carregar a biblioteca. Tente de novo.</p>'; });
        return;
    }
    const f = norm(S.libFilter);
    const lista = S.library.filter((c) => !f || norm(c.title + ' ' + (c.category || '') + ' ' + c.items.map((i) => plain(i.html)).join(' ')).includes(f));
    const ci = clauseIndex(S.focus);
    body.innerHTML = '<h3>Biblioteca do setor</h3>'
        + `<p class="ce-help">A cláusula entra ${ci >= 0 ? '<b>abaixo da cláusula ' + (ci + 1) + '</b> (a que está em foco)' : '<b>no fim</b>'}. As variáveis dela aparecem em Variáveis.</p>`
        + `<input class="ce-search" data-lib-search placeholder="Procurar na biblioteca" value="${esc(S.libFilter)}" style="margin-bottom:10px">`
        + (lista.length ? lista.map((c) => `<button class="ce-list-btn" data-lib-insert="${c.id}"><b>${esc(c.title)}</b>${c.category ? ' · ' + esc(c.category) : ''}<small>${esc(plain(c.items.map((i) => i.html).join(' ')).slice(0, 160))}…</small></button>`).join('')
            : '<p class="ce-help">Nada na biblioteca com isso.</p>');
}

function insertLibrary(id) {
    const c = (S.library || []).find((x) => String(x.id) === String(id));
    if (!c) return;
    checkpoint();
    const mapa = {};
    const novaUid = newUid();
    const itens = c.items.map((it) => { const u = newUid(); mapa[it.uid] = u; return { uid: u, level: it.level, html: it.html }; });
    itens.forEach((it) => { it.html = it.html.replace(/\[\[\s*ref:([a-z0-9]+)\s*\]\]/gi, (m, u) => '[[ref:' + (mapa[u.toLowerCase()] || u) + ']]'); });
    // Marcadores da cláusula que ainda não são variável: viram variável, com o tipo pelo nome.
    itens.forEach((it) => it.html.replace(/\[\[\s*([^\[\]<>]{1,80}?)\s*\]\]/g, (m, t) => {
        const k = tokenKey(t);
        if (k.key && !varIndex()[k.key]) addVariable(k.raw || k.key.replace(/_/g, ' '));
        return m;
    }));
    const ci = clauseIndex(S.focus);
    const pos = ci >= 0 ? ci + 1 : S.doc.clauses.length;
    S.doc.clauses.splice(pos, 0, normalizeDoc({ clauses: [{ uid: novaUid, title: c.title, items: itens }] }).clauses[0]);
    S.focus = novaUid;
    changed({ structure: true, panel: true });
    focusClause(novaUid);
    toast('Cláusula "' + c.title + '" inserida.', true);
}

/* ---------- Partes ---------- */

function partyCard(p, i) {
    const pj = p.kind !== 'pf';
    const f = (campo, rot, extra = '') => `<div class="ce-field"><label>${rot}</label><input class="ce-input" data-bind="parties.${i}.${campo}" value="${esc(p[campo] || '')}" ${extra}></div>`;
    if (MODEL) {
        // Modelo: só papel, tipo, termo e o texto da qualificação (ContractService::modelOnly).
        return `<div class="ce-card">
        <div class="ce-card-head"><b>${esc(partyTitle(p))}</b>
            ${S.doc.parties.length > 1 ? `<button class="ce-btn is-small is-danger" data-cmd="party-remove" data-i="${i}">Tirar</button>` : ''}</div>
        <div class="ce-grid2">
            <div class="ce-field"><label>Papel</label><select class="ce-input" data-bind="parties.${i}.role">${Object.entries(partyRoles()).map(([k, l]) => `<option value="${k}" ${p.role === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>
            <div class="ce-field"><label>Tipo</label><select class="ce-input" data-bind="parties.${i}.kind" data-rerender><option value="pj" ${pj ? 'selected' : ''}>Empresa (CNPJ)</option><option value="pf" ${pj ? '' : 'selected'}>Pessoa física (CPF)</option></select></div>
        </div>
        <div class="ce-grid2">${f('term', 'Termo no texto', 'maxlength="40" style="text-transform:uppercase"')}
            ${pj ? '' : `<div class="ce-field"><label>Concordância</label><select class="ce-input" data-bind="parties.${i}.gender" data-rerender><option value="m" ${p.gender !== 'f' ? 'selected' : ''}>Masculino</option><option value="f" ${p.gender === 'f' ? 'selected' : ''}>Feminino</option></select></div>`}</div>
        <p class="ce-out">Nome, documento, endereço e representante são preenchidos em cada contrato.</p>
        ${qualBox('parties.' + i + '.text', p.text, partyDefault(p), pj ? 'pj' : 'pf')}
    </div>`;
    }
    return `<div class="ce-card">
        <div class="ce-card-head"><b>${esc(partyTitle(p))}</b>
            ${S.doc.parties.length > 1 ? `<button class="ce-btn is-small is-danger" data-cmd="party-remove" data-i="${i}">Tirar</button>` : ''}</div>
        <div class="ce-field"><label>Buscar nos Prestadores</label><input class="ce-input" data-party-search="${i}" placeholder="Nome, CNPJ ou CPF" autocomplete="off"><div data-party-results="${i}"></div></div>
        <div class="ce-grid2">
            <div class="ce-field"><label>Papel</label><select class="ce-input" data-bind="parties.${i}.role">${Object.entries(partyRoles()).map(([k, l]) => `<option value="${k}" ${p.role === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>
            <div class="ce-field"><label>Tipo</label><select class="ce-input" data-bind="parties.${i}.kind" data-rerender><option value="pj" ${pj ? 'selected' : ''}>Empresa (CNPJ)</option><option value="pf" ${pj ? '' : 'selected'}>Pessoa física (CPF)</option></select></div>
        </div>
        ${f('name', 'Nome / razão social', 'maxlength="200"')}
        <div class="ce-grid2">${f('document', pj ? 'CNPJ' : 'CPF', 'maxlength="20"')}${f('term', 'Termo no texto', 'maxlength="40" style="text-transform:uppercase"')}</div>
        ${f('address', 'Endereço', 'maxlength="300"')}
        ${pj ? '<div class="ce-grid2">' + f('rep_name', 'Representante', 'maxlength="200"') + f('rep_cpf', 'CPF do representante', 'maxlength="14"') + '</div>'
        : `<div class="ce-field"><label>Concordância</label><select class="ce-input" data-bind="parties.${i}.gender" data-rerender><option value="m" ${p.gender !== 'f' ? 'selected' : ''}>Masculino</option><option value="f" ${p.gender === 'f' ? 'selected' : ''}>Feminino</option></select></div>`}
        <div class="ce-grid2">${f('email', 'E-mail', 'maxlength="150"')}${f('phone', 'Telefone', 'maxlength="30"')}</div>
        ${f('details', 'Qualificação complementar', 'maxlength="500"')}
        ${qualBox('parties.' + i + '.text', p.text, partyDefault(p), pj ? 'pj' : 'pf')}
    </div>`;
}

/*
 * O clube contratante ou contratado (18/12/2026). Os códigos não mudam (a parte
 * `contratada` é sempre a outra parte); mudam os rótulos, os termos padrão e o
 * cabeçalho padrão. Mesma régua do ContractContent::withClubRole.
 */
const clubContracted = () => S.doc.club_role === 'contratada';
const partyRoles = () => (clubContracted() ? C.partyRolesContracted : C.partyRoles) || {};
const signerParties = () => (clubContracted() ? C.signerPartiesContracted : C.signerParties) || {};
const otherParty = () => (clubContracted() ? 'contratante' : 'contratada');
const partyTitle = (p) => (p.role === 'fiador' ? 'Fiador' : (clubContracted() ? 'Contratante' : 'Contratada'));

function setClubRole(papel) {
    const d = S.doc;
    const novo = papel === 'contratada' ? 'contratada' : 'contratante';
    if (novo === d.club_role) return;
    const padroes = ['CONTRATANTE', 'CONTRATADO', 'CONTRATADA'];
    const termos = C.clubTerms || { contratante: 'CONTRATANTE', contratada: 'CONTRATADO' };
    const termosParte = C.partyTerms || { contratante: 'CONTRATADA', contratada: 'CONTRATANTE' };
    if (!d.contractor_term || padroes.includes(String(d.contractor_term).toUpperCase())) d.contractor_term = termos[novo];
    d.parties.forEach((p) => {
        if (p.role === 'fiador') return;
        if (!p.term || padroes.includes(String(p.term).toUpperCase())) p.term = termosParte[novo];
    });
    d.club_role = novo;
    changed({ panel: true });
}

function headingDefault() {
    const q = Q();
    if (clubContracted()) return S.doc.addendum ? q.heading_addendum_club_contracted : q.heading_club_contracted;
    return S.doc.addendum ? q.heading_addendum : q.heading;
}

/* Texto-base da qualificação (11/12/2026): as palavras em volta dos dados também se editam. */
const Q = () => C.qualification || { intro: '', club: '', pj: '', pf_m: '', pf_f: '', heading: '', heading_addendum: '', fields: {} };

function partyDefault(p) {
    if (p.kind !== 'pf') return Q().pj;
    return p.gender === 'f' ? Q().pf_f : Q().pf_m;
}

function qualBox(path, atual, padrao, tipo, rotulo = 'Texto da qualificação') {
    const editado = !!String(atual || '').trim() && atual !== padrao;
    const campos = (Q().fields || {})[tipo] || [];
    return `<div class="ce-field ce-qual"><label>${rotulo} ${editado ? '<small class="ce-out" style="display:inline">· editado</small>' : ''}</label>
        <textarea class="ce-input" rows="${tipo ? 4 : 2}" maxlength="1500" data-bind="${path}" data-qual-default="${esc(padrao)}">${esc(editado ? atual : padrao)}</textarea>
        ${campos.length ? '<div class="ce-qual-fields">' + campos.map((c) => `<button class="ce-btn is-small is-ghost" data-cmd="qual-field" data-target="${path}" data-field="${esc(c)}" title="Inserir o campo no cursor">{${esc(c)}}</button>`).join('') + '</div>' : ''}
        <p class="ce-out">${tipo ? 'Os campos entre chaves viram os dados acima. ' : ''}${editado ? `<button class="ce-btn is-small is-ghost" data-cmd="qual-reset" data-target="${path}">Voltar ao texto padrão</button>` : 'Este é o texto padrão do Lara.'}</p>
    </div>`;
}

function signerCard(s, i) {
    const diretor = s.source === 'director';
    const escolhido = s.area_id && s.user_id ? s.area_id + ':' + s.user_id : '';
    const f = (campo, rot, extra = '') => `<div class="ce-field"><label>${rot}</label><input class="ce-input" data-bind="signers.${i}.${campo}" value="${esc(s[campo] || '')}" ${extra}></div>`;
    return `<div class="ce-card">
        <div class="ce-card-head"><b>${esc(signerParties()[s.party] || s.party)}</b><button class="ce-btn is-small is-danger" data-cmd="signer-remove" data-i="${i}">Tirar</button></div>
        <div class="ce-grid2">
            <div class="ce-field"><label>Assina como</label><select class="ce-input" data-bind="signers.${i}.party" data-rerender>${Object.entries(signerParties()).map(([k, l]) => `<option value="${k}" ${s.party === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>
            <div class="ce-field"><label>Quem</label><select class="ce-input" data-bind="signers.${i}.source" data-rerender><option value="person" ${diretor ? '' : 'selected'}>Pessoa</option><option value="director" ${diretor ? 'selected' : ''}>Diretor do clube</option></select></div>
        </div>
        ${MODEL && !diretor ? f('caption', 'Cargo (sai sob o nome)', 'maxlength="120"') + '<p class="ce-out">Nome, CPF e contato: em cada contrato.</p>' : diretor
            ? `<div class="ce-field"><label>Diretor</label><select class="ce-input" data-director="${i}"><option value="">Escolha…</option>${(C.directors || []).map((a) => a.holders.map((hd) => `<option value="${a.area_id}:${hd.user_id}" ${escolhido === a.area_id + ':' + hd.user_id ? 'selected' : ''} ${hd.blocked ? 'disabled' : ''}>${esc(a.area + ' — ' + hd.name + (hd.blocked ? ' (' + hd.blocked + ')' : ''))}</option>`).join('')).join('')}</select></div>`
            : f('name', 'Nome', 'maxlength="200"') + '<div class="ce-grid2">' + f('cpf', 'CPF', 'maxlength="14"') + f('caption', 'Cargo (sai sob o nome)', 'maxlength="120"') + '</div><div class="ce-grid2">' + f('email', 'E-mail', 'maxlength="150"') + f('phone', 'Telefone', 'maxlength="30"') + '</div>'}
    </div>`;
}

function panelParties(body) {
    const d = S.doc;
    const val = d.validity || {};
    body.innerHTML = `<h3>Partes e quem assina</h3>
        <p class="ce-help">${MODEL ? 'No modelo, cada parte tem o papel, o tipo, o termo e o texto da qualificação; os dados das pessoas são preenchidos em cada contrato. ' : 'O Lara escreve a qualificação no alto e as assinaturas no fim com estes dados. '}O texto em volta dos dados também se edita, em cada cartão. O presidente${C.president ? ' (' + esc(C.president) + ')' : ''} assina pelo clube sem precisar ser incluído.</p>
        <div class="ce-card"><div class="ce-card-head"><b>Cabeçalho do contrato</b></div>
            ${qualBox('qualification.heading', d.qualification.heading, headingDefault(), 'heading', 'Texto no alto, à direita')}
        </div>
        <div class="ce-card"><div class="ce-card-head"><b>O clube</b></div>
            <div class="ce-field"><label>Neste contrato, o clube é</label><select class="ce-input" data-club-role>${Object.entries(C.clubRoles || { contratante: 'Contratante', contratada: 'Contratado' }).map(([k, l]) => `<option value="${k}" ${d.club_role === k ? 'selected' : ''}>${esc(l)}${k === 'contratada' ? ' (presta o serviço; a outra parte é a contratante)' : ''}</option>`).join('')}</select></div>
            <div class="ce-field"><label>CNPJ do clube</label><select class="ce-input" data-bind="establishment">${Object.entries(C.establishments || {}).map(([k, l]) => `<option value="${k}" ${d.establishment === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>
            <div class="ce-field"><label>Termo do clube</label><input class="ce-input" data-bind="contractor_term" value="${esc(d.contractor_term || (C.clubTerms || {})[d.club_role] || 'CONTRATANTE')}" maxlength="40" style="text-transform:uppercase"></div>
            ${qualBox('qualification.intro', d.qualification.intro, Q().intro, '', 'Frase de abertura')}
            ${qualBox('qualification.club', d.qualification.club, Q().club, 'club', 'Texto da qualificação do clube')}
        </div>
        <div class="ce-card"><div class="ce-card-head"><b>Vigência</b></div>
            <div class="ce-grid2"><div class="ce-field"><label>Meses a partir da assinatura</label><input class="ce-input" type="number" min="1" max="360" data-bind="validity.months" data-number value="${esc(val.months || '')}"></div>
            ${MODEL ? '<p class="ce-out" style="align-self:end">No modelo, só o prazo em meses: data fixa venceria.</p>' : `<div class="ce-field"><label>ou termina em</label><input class="ce-input" type="date" data-bind="validity.until" value="${esc(val.until || '')}"></div>`}</div>
            <p class="ce-out">Avisa quem redigiu e o setor a 60, 30 e 15 dias do fim. Em branco, sem vigência.</p>
        </div>
        ${d.parties.map(partyCard).join('')}
        <div style="display:flex;gap:6px;margin:0 0 14px"><button class="ce-btn is-small" data-cmd="party-add" data-role="fiador">+ Fiador</button><button class="ce-btn is-small is-ghost" data-cmd="party-add" data-role="contratada">+ Outra parte</button></div>
        <h3 id="ceSigners">Quem assina</h3>
        ${d.signers.map(signerCard).join('')}
        <div style="display:flex;gap:6px;flex-wrap:wrap"><button class="ce-btn is-small" data-cmd="signer-add" data-party="testemunha">+ Testemunha</button><button class="ce-btn is-small is-ghost" data-cmd="signer-add" data-party="contratada">+ Pela ${otherParty()}</button><button class="ce-btn is-small is-ghost" data-cmd="signer-add" data-party="contratante" data-source="director">+ Diretor</button></div>`;
}

function setPath(path, valor) {
    const partes = path.split('.');
    let o = S.doc;
    for (let i = 0; i < partes.length - 1; i++) {
        const k = /^\d+$/.test(partes[i]) ? +partes[i] : partes[i];
        if (o[k] == null) o[k] = {};
        o = o[k];
    }
    o[partes[partes.length - 1]] = valor;
}

let buscaParte = null;
function searchParty(i, termo) {
    clearTimeout(buscaParte);
    const caixa = $('[data-party-results="' + i + '"]');
    if (!caixa) return;
    if (termo.trim().length < 2) { caixa.innerHTML = ''; return; }
    buscaParte = setTimeout(() => {
        fetch(C.urls.parties + '?q=' + encodeURIComponent(termo.trim()), { headers: headers(false) })
            .then((r) => r.json())
            .then((lista) => {
                caixa._lista = lista;
                caixa.innerHTML = lista.length
                    ? lista.map((p, k) => `<button class="ce-list-btn" data-party-pick="${i}" data-k="${k}">${esc(p.name)}<small>${esc(p.document)}</small></button>`).join('')
                    : '<p class="ce-out">Nada nos Prestadores. Preencha abaixo: ao salvar, fica guardado.</p>';
            });
    }, 350);
}

/* ---------- Considerandos (11/12/2026): editar também na lateral ---------- */

function panelConsiderations(body) {
    const lista = S.doc.considerations;
    let h = `<h3>Considerandos</h3>
        <p class="ce-help">O que vem antes das cláusulas. O Lara escreve "${esc(S.frame.intro_considerations || 'CONSIDERANDO QUE:')}" e numera (I), (II)… Escreva aqui ou direto na página: os dois acompanham.</p>`;
    if (!lista.length) h += '<p class="ce-prob is-info">Nenhum considerando. Contrato sem considerandos vai direto às cláusulas.</p>';
    lista.forEach((html, i) => {
        h += `<div class="ce-card"><div class="ce-card-head"><b>(${roman(i + 1)})</b>
            <span style="display:flex;gap:4px">
                <button class="ce-btn is-small is-ghost" data-cmd="cons-up" data-i="${i}" title="Subir" ${i === 0 ? 'disabled' : ''}>↑</button>
                <button class="ce-btn is-small is-ghost" data-cmd="cons-down" data-i="${i}" title="Descer" ${i === lista.length - 1 ? 'disabled' : ''}>↓</button>
                <button class="ce-btn is-small is-danger" data-cmd="cons-remove" data-i="${i}">Tirar</button></span></div>
            <div class="ce-input ce-cons-side" contenteditable="true" spellcheck="true" data-cons-side="${i}" data-ph="Escreva o considerando…" style="min-height:64px">${toEditable(html)}</div>
        </div>`;
    });
    h += '<button class="ce-btn is-small" data-cmd="cons-new-side">+ Considerando</button>';
    body.innerHTML = h;
}

function moveConsideration(i, para) {
    const lista = S.doc.considerations;
    if (para < 0 || para >= lista.length) return;
    checkpoint();
    const [c] = lista.splice(i, 1);
    lista.splice(para, 0, c);
    changed({ structure: true, panel: true });
}

/* ---------- Conferência ---------- */

function panelConference(body) {
    const erros = S.problems.filter((p) => p.level === 'error');
    const avisos = S.problems.filter((p) => p.level !== 'error');
    const item = (p) => `<button class="ce-prob is-${p.level === 'error' ? 'error' : 'warning'}" ${p.clause ? 'data-goto="' + p.clause + '"' : ''}><small>${p.level === 'error' ? 'Trava o envio' : 'Aviso'}</small>${esc(p.message)}</button>`;
    body.innerHTML = '<h3>Conferência</h3><p class="ce-help">' + (MODEL
        ? 'A conferência do modelo: título, CNPJ do clube, cláusulas, remissões e variáveis que não existem. O que só o contrato preenche é conferido no contrato.'
        : 'A mesma conferência do envio à Gerência, atualizada enquanto você escreve.') + ' Clique para ir ao ponto.</p>'
        + (erros.length || avisos.length ? erros.map(item).join('') + avisos.map(item).join('') : '<p class="ce-prob is-info">' + (MODEL ? 'Nada a conferir no modelo.' : 'Nada a conferir: o contrato pode ir à Gerência.') + '</p>');
}

/* ---------- Claude ---------- */

function panelClaude(body) {
    const fonte = document.getElementById('ceClaudeSource');
    body.innerHTML = '<div class="ce-claude" data-claude-slot></div>';
    if (fonte) {
        const cartao = fonte.firstElementChild || fonte;
        $('[data-claude-slot]', body).appendChild(cartao);
        fonte.dataset.moved = '1';
    } else {
        const ja = document.querySelector('#revisao-ia');
        if (ja) $('[data-claude-slot]', body).appendChild(ja);
    }
}

/* ---------- Importação do Word ---------- */

function importKey() { return 'ce-import-' + C.contract.id; }
function importDone() { try { return JSON.parse(localStorage.getItem(importKey()) || '{}'); } catch (e) { return {}; } }
function importPending() {
    const feitos = importDone();
    return ((C.import.report || {}).doubts || []).filter((d, i) => !feitos[i]).length;
}

function panelImport(body) {
    const r = C.import.report || {};
    const feitos = importDone();
    const duvidas = r.doubts || [];
    const mapa = r.map || {};
    let h = `<h3>Importação do Word</h3><p class="ce-help"><b>${esc(C.import.name)}</b> · ${C.import.mode === 'manual' ? 'marcado por você' : (r.ai ? 'organizado com a ajuda do Claude' : 'organizado pelo Lara')}
        · ${r.clauses || 0} cláusulas, ${r.items || 0} itens${r.considerations ? ', ' + r.considerations + ' considerandos' : ''}.
        ${C.import.original ? ' <a href="' + esc(C.import.original) + '">Baixar o Word original</a>' : ''}</p>`;
    h += '<p class="ce-help" style="margin-top:-4px">No texto: <b>Enter</b> divide o item, <b>Tab</b> faz subitem, <b>Backspace</b> no começo junta com o anterior. Arrastar na navegação muda a ordem.</p>';
    if (duvidas.length) {
        h += '<p class="ce-help" style="font-weight:700;margin-bottom:6px">Para conferir (' + duvidas.length + ')</p>';
        h += duvidas.map((d, i) => `<div class="ce-prob is-warning ${feitos[i] ? 'is-done' : ''}" style="display:flex;gap:8px;align-items:flex-start">
            <input type="checkbox" data-import-done="${i}" ${feitos[i] ? 'checked' : ''} title="Conferido" style="margin-top:3px">
            <div style="flex:1">${esc(d.message)} ${d.target ? `<button class="ce-btn is-small is-ghost" data-goto-uid="${esc(d.target)}">Ir</button>` : ''}</div></div>`).join('');
    } else {
        h += '<p class="ce-prob is-info">Nada ficou em dúvida na separação das cláusulas.</p>';
    }
    if ((r.notes || []).length) {
        h += '<p class="ce-help" style="font-weight:700;margin:12px 0 6px">O que o Lara fez</p>' + r.notes.map((n) => '<p class="ce-prob is-info">' + esc(n) + '</p>').join('');
    }
    h += `<p class="ce-help" style="font-weight:700;margin:12px 0 6px">O Word como era <button class="ce-btn is-small is-ghost" data-cmd="toggle-orig">${S.origOpen ? 'Esconder' : 'Ver original'}</button></p>`;
    if (S.origOpen) {
        h += '<div class="ce-orig">' + (C.import.paragraphs || []).map((p) => `<div data-orig="${p.i}" ${mapa[p.i] ? 'data-goto-uid="' + esc(mapa[p.i]) + '"' : ''} title="${mapa[p.i] ? 'Ir para onde este parágrafo foi parar' : 'Não entrou no texto (abertura, fecho ou ignorado)'}" style="${mapa[p.i] ? '' : 'opacity:.55'}"><span class="n">${p.i + 1}</span>${p.num ? '<b>' + esc(p.num) + '</b> ' : ''}${p.html}</div>`).join('') + '</div>';
    }
    body.innerHTML = h;
}

/* ================================================================== */
/*  Operações de edição                                                */
/* ================================================================== */

function syncFrom(el) {
    if (el.classList.contains('ce-item')) {
        const a = findItem(el.dataset.uid);
        if (a) a.item.html = serialize(el);
    } else if (el.classList.contains('ce-cons-text')) {
        S.doc.considerations[+el.dataset.cons] = serialize(el);
    }
}

function currentItem() {
    const el = activeEditable();
    if (el && el.classList.contains('ce-item')) return { el, ...findItem(el.dataset.uid) };
    if (S.lastCaret && S.lastCaret.kind === 'item') {
        const e2 = $('.ce-item[data-uid="' + S.lastCaret.id + '"]');
        if (e2) return { el: e2, ...findItem(S.lastCaret.id) };
    }
    return null;
}

function splitItem() {
    const cur = currentItem();
    if (!cur || !cur.item) return;
    const sel = getSelection();
    if (!sel.rangeCount) return;
    checkpoint();
    const r = sel.getRangeAt(0);
    r.deleteContents();
    const depois = document.createRange();
    depois.selectNodeContents(cur.el);
    depois.setStart(r.endContainer, r.endOffset);
    const frag = depois.extractContents();
    const tmp = document.createElement('div');
    tmp.appendChild(frag);
    const antes = serialize(cur.el);
    const resto = serialize(tmp);
    // Item vazio que é subitem: Enter volta para item (como no Word).
    if (antes === '' && resto === '' && cur.item.level === 2) {
        cur.item.level = 1;
        changed({ structure: true });
        restoreCaret({ kind: 'item', id: cur.item.uid, offset: 0 });
        return;
    }
    cur.item.html = antes;
    const novo = { uid: newUid(), level: cur.item.level, html: resto };
    cur.clause.items.splice(cur.ii + 1, 0, novo);
    changed({ structure: true });
    restoreCaret({ kind: 'item', id: novo.uid, offset: 0 });
}

function addItemBelow() {
    const cur = currentItem();
    if (!cur || !cur.item) {
        const c = S.doc.clauses.find((x) => x.uid === S.focus);
        if (!c) { toast('Clique numa cláusula primeiro.'); return; }
        checkpoint();
        const novo = { uid: newUid(), level: 1, html: '' };
        c.items.push(novo);
        changed({ structure: true });
        restoreCaret({ kind: 'item', id: novo.uid, offset: 0 });
        return;
    }
    checkpoint();
    syncFrom(cur.el);
    const novo = { uid: newUid(), level: cur.item.level, html: '' };
    cur.clause.items.splice(cur.ii + 1, 0, novo);
    changed({ structure: true });
    restoreCaret({ kind: 'item', id: novo.uid, offset: 0 });
}

function setLevel(delta) {
    const cur = currentItem();
    if (!cur || !cur.item) return;
    const nivel = delta > 0 ? 2 : 1;
    if (cur.ii === 0 && nivel === 2) { toast('O primeiro item da cláusula não pode ser subitem.'); return; }
    if (cur.item.level === nivel) return;
    const off = caretOffset(cur.el);
    checkpoint();
    syncFrom(cur.el);
    cur.item.level = nivel;
    changed({ structure: true });
    restoreCaret({ kind: 'item', id: cur.item.uid, offset: off });
}

function mergeWithPrevious(cur) {
    if (cur.item.level === 2) { setLevel(-1); return; }
    if (cur.ii === 0) {
        if (serialize(cur.el) === '' && cur.clause.items.length > 1) {
            checkpoint();
            cur.clause.items.splice(0, 1);
            cur.clause.items[0].level = 1;
            changed({ structure: true });
            restoreCaret({ kind: 'item', id: cur.clause.items[0].uid, offset: 0 });
        }
        return;
    }
    checkpoint();
    syncFrom(cur.el);
    const anterior = cur.clause.items[cur.ii - 1];
    const elAnt = $('.ce-item[data-uid="' + anterior.uid + '"]');
    const pos = elAnt ? textLength(elAnt) : 0;
    anterior.html = joinHtml(anterior.html, cur.item.html);
    cur.clause.items.splice(cur.ii, 1);
    changed({ structure: true });
    restoreCaret({ kind: 'item', id: anterior.uid, offset: pos });
}

function mergeNext(cur) {
    const prox = cur.clause.items[cur.ii + 1];
    if (!prox) return;
    checkpoint();
    syncFrom(cur.el);
    const pos = textLength(cur.el);
    cur.item.html = joinHtml(cur.item.html, prox.html);
    cur.clause.items.splice(cur.ii + 1, 1);
    changed({ structure: true });
    restoreCaret({ kind: 'item', id: cur.item.uid, offset: pos });
}

/** Junta dois itens: o último parágrafo do primeiro continua com o primeiro do segundo. */
function joinHtml(a, b) {
    if (!a) return b;
    if (!b) return a;
    const fim = a.match(/^(.*)<\/p>\s*$/s);
    const ini = b.match(/^\s*<p>(.*?)<\/p>(.*)$/s);
    if (fim && ini) return fim[1] + (/\s$/.test(fim[1]) || /^\s/.test(ini[1]) ? '' : ' ') + ini[1] + '</p>' + ini[2];
    return a + b;
}

function newClause(where) {
    checkpoint();
    const c = { uid: newUid(), title: '', items: [{ uid: newUid(), level: 1, html: '' }] };
    const ci = clauseIndex(S.focus);
    const pos = where === 'end' || ci < 0 ? S.doc.clauses.length : ci + 1;
    S.doc.clauses.splice(pos, 0, c);
    S.focus = c.uid;
    changed({ structure: true });
    const t = $('.ce-title[data-uid="' + c.uid + '"]');
    if (t) { t.scrollIntoView({ block: 'center', behavior: 'smooth' }); t.focus({ preventScroll: true }); }
}

function moveClause(uid, para) {
    const de = clauseIndex(uid);
    if (de < 0 || para < 0 || para > S.doc.clauses.length - 1 || de === para) return;
    checkpoint();
    const [c] = S.doc.clauses.splice(de, 1);
    S.doc.clauses.splice(para, 0, c);
    S.focus = uid;
    changed({ structure: true });
    const sec = $('.ce-clause[data-clause="' + uid + '"]');
    if (sec) sec.scrollIntoView({ block: 'center', behavior: 'smooth' });
    toast('Cláusula movida para a posição ' + (para + 1) + '. A numeração e as remissões acompanharam.', true);
}

function deleteClause(uid) {
    const ci = clauseIndex(uid);
    if (ci < 0) return;
    checkpoint();
    const [c] = S.doc.clauses.splice(ci, 1);
    S.focus = (S.doc.clauses[ci] || S.doc.clauses[ci - 1] || {}).uid || null;
    changed({ structure: true });
    toast('Cláusula "' + (c.title || 'sem título') + '" excluída.', true);
}

/** Insere uma ficha (variável ou remissão) onde o cursor está — ou estava. */
function insertToken(token) {
    let el = activeEditable();
    if (!el && S.lastCaret && S.lastCaret.kind !== 'title') {
        restoreCaret(S.lastCaret);
        el = activeEditable();
    }
    if (!el) { toast('Clique no texto onde ela deve entrar e tente de novo.'); return false; }
    checkpoint();
    const sel = getSelection();
    const r = sel.getRangeAt(0);
    r.deleteContents();
    const tmp = document.createElement('span');
    tmp.innerHTML = chipHtml(token);
    const ficha = tmp.firstChild;
    r.insertNode(ficha);
    // Espaço depois da ficha (inseparável: o navegador apaga o espaço comum no
    // fim da linha). O cursor fica depois dele, dentro do mesmo texto.
    const prox = ficha.nextSibling;
    const depois = document.createRange();
    if (prox && prox.nodeType === 3 && /^[\s .,;:)]/.test(prox.nodeValue)) {
        depois.setStart(prox, /^[\s ]/.test(prox.nodeValue) ? 1 : 0);
    } else {
        const espaco = document.createTextNode(' ');
        ficha.after(espaco);
        depois.setStart(espaco, 1);
    }
    depois.collapse(true);
    sel.removeAllRanges();
    sel.addRange(depois);
    syncFrom(el);
    settle();
    changed();
    return true;
}

function pastePlain(e) {
    const el = editableOf(e.target);
    if (!el) return;
    e.preventDefault();
    const dados = e.clipboardData || window.clipboardData;
    // Tabela copiada do Word ou do Excel (11/12/2026): entra como tabela, no
    // item, logo depois do parágrafo do cursor. Dentro de uma célula, só o texto.
    const html = dados.getData('text/html') || '';
    if (/<table[\s>]/i.test(html) && el.classList.contains('ce-item') && !cellOfCaret()) {
        if (pasteTables(el, html)) return;
    }
    const texto = dados.getData('text/plain') || '';
    const linhas = texto.replace(/\r/g, '').split('\n').map((l) => l.trim()).filter((l) => l !== '');
    if (cellOfCaret()) {
        document.execCommand('insertText', false, linhas.join(' '));
        return;
    }
    if (linhas.length <= 1 || !el.classList.contains('ce-item')) {
        document.execCommand('insertText', false, linhas.join(' '));
        return;
    }
    // Várias linhas num item: a primeira entra aqui; as outras viram itens novos (sem o número digitado).
    const cur = currentItem();
    checkpoint();
    document.execCommand('insertText', false, linhas[0]);
    syncFrom(cur.el);
    const semNumero = (l) => l.replace(/^\s*\d{1,3}(\.\d{1,3}){0,3}\s*[.)\-–—]?\s+/, '');
    const novos = linhas.slice(1).map((l) => ({ uid: newUid(), level: cur.item.level, html: '<p>' + esc(semNumero(l)) + '</p>' }));
    cur.clause.items.splice(cur.ii + 1, 0, ...novos);
    changed({ structure: true });
    restoreCaret({ kind: 'item', id: novos[novos.length - 1].uid, offset: 9999 });
    toast(novos.length + ' linha(s) coladas viraram itens novos.', true);
}

/* ================================================================== */
/*  Tabelas (11/12/2026)                                               */
/*  Uma tabela mora dentro do texto de um item. Grade simples: linhas,  */
/*  colunas e a 1ª linha como cabeçalho; sem mesclar células.          */
/* ================================================================== */

const TABLE_MAX = { rows: 40, cols: 8 };

/** A célula (td/th) onde está o cursor, dentro de um item — ou null. */
function cellOfCaret() {
    const sel = getSelection();
    if (!sel.rangeCount) return null;
    const n = sel.getRangeAt(0).startContainer;
    const no = n.nodeType === 1 ? n : n.parentElement;
    const cel = no && no.closest('td, th');
    return cel && cel.closest('.ce-item') ? cel : null;
}

function cellCaret(cel, fim) {
    const r = document.createRange();
    r.selectNodeContents(cel);
    r.collapse(!fim);
    const sel = getSelection();
    sel.removeAllRanges();
    sel.addRange(r);
}

/** O bloco do item (filho direto) que contém o cursor; a tabela entra depois dele. */
function blockOfCaret(el) {
    const sel = getSelection();
    if (!sel.rangeCount || !el.contains(sel.getRangeAt(0).startContainer)) return el.lastChild;
    let n = sel.getRangeAt(0).startContainer;
    while (n && n.parentNode !== el) n = n.parentNode;
    return n || el.lastChild;
}

function newCell(tag) {
    const c = document.createElement(tag);
    c.appendChild(document.createElement('br'));
    return c;
}

function tableEdited(el, foco, fim) {
    if (foco && foco.isConnected) cellCaret(foco, fim);
    syncFrom(el);
    changed();
}

function insertTable(rows, cols) {
    if (!activeEditable()) restoreCaret(S.lastCaret);
    const el = activeEditable();
    if (!el || !el.classList.contains('ce-item')) { toast('Clique no texto de um item: a tabela entra nele, depois do parágrafo do cursor.'); return; }
    if (cellOfCaret()) { toast('Não dá para pôr uma tabela dentro de outra.'); return; }
    rows = Math.min(Math.max(1, rows), TABLE_MAX.rows);
    cols = Math.min(Math.max(1, cols), TABLE_MAX.cols);
    checkpoint();
    const tabela = document.createElement('table');
    const corpo = document.createElement('tbody');
    for (let i = 0; i < rows; i++) {
        const tr = document.createElement('tr');
        // A 1ª linha nasce como cabeçalho (desliga em "Cabeçalho").
        for (let j = 0; j < cols; j++) tr.appendChild(newCell(i === 0 && rows > 1 ? 'th' : 'td'));
        corpo.appendChild(tr);
    }
    tabela.appendChild(corpo);
    const bloco = blockOfCaret(el);
    if (bloco) el.insertBefore(tabela, bloco.nextSibling); else el.appendChild(tabela);
    tableEdited(el, tabela.querySelector('th, td'));
    toast('Tabela inserida. Tab passa de célula; os botões de Tabela incluem e tiram linhas e colunas.');
}

function pasteTables(el, html) {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    // hr de página colada é linha, não quebra de página: fica de fora.
    $$('style, script, meta, link, title, hr', doc).forEach((n) => n.remove());
    const limpo = serialize(doc.body);
    if (!/<table>/.test(limpo)) return false;
    checkpoint();
    const tmp = document.createElement('div');
    tmp.innerHTML = toEditable(limpo);
    const bloco = blockOfCaret(el);
    const depois = bloco ? bloco.nextSibling : null;
    let ultima = null;
    Array.from(tmp.childNodes).forEach((n) => { el.insertBefore(n, depois); if (n.nodeName === 'TABLE') ultima = n; });
    tableEdited(el, ultima && ultima.querySelector('th, td'));
    toast('A tabela colada entrou no item.', true);
    return true;
}

function tableCommand(cmd) {
    if (!cellOfCaret()) restoreCaret(S.lastCaret);
    const cel = cellOfCaret();
    if (!cel) { toast('Clique numa célula da tabela primeiro.'); return; }
    const el = cel.closest('.ce-item');
    const tr = cel.parentElement;
    const tabela = cel.closest('table');
    const linhas = $$('tr', tabela);
    const col = Array.from(tr.children).indexOf(cel);
    checkpoint();
    switch (cmd) {
        case 'table-row': {
            if (linhas.length >= TABLE_MAX.rows) { toast('A tabela já tem ' + TABLE_MAX.rows + ' linhas.'); return; }
            const nova = document.createElement('tr');
            Array.from(tr.children).forEach(() => nova.appendChild(newCell('td')));
            tr.after(nova);
            return tableEdited(el, nova.children[col]);
        }
        case 'table-col': {
            if (tr.children.length >= TABLE_MAX.cols) { toast('A tabela já tem ' + TABLE_MAX.cols + ' colunas.'); return; }
            let foco = null;
            linhas.forEach((l) => {
                const ref = l.children[Math.min(col, l.children.length - 1)];
                const c = newCell(ref && ref.nodeName === 'TH' ? 'th' : 'td');
                if (ref) ref.after(c); else l.appendChild(c);
                if (l === tr) foco = c;
            });
            return tableEdited(el, foco);
        }
        case 'table-row-del': {
            const vizinha = tr.nextElementSibling || tr.previousElementSibling;
            // A largura das colunas mora na 1ª linha: saindo ela, passa para a nova 1ª.
            if (tr === linhas[0] && vizinha) {
                Array.from(tr.children).forEach((c, i) => { if (vizinha.children[i] && c.style.width) vizinha.children[i].style.width = c.style.width; });
            }
            tr.remove();
            if (!vizinha) { tabela.remove(); return tableEdited(el, null); }
            return tableEdited(el, vizinha.children[Math.min(col, vizinha.children.length - 1)]);
        }
        case 'table-col-del': {
            linhas.forEach((l) => { if (l.children[col]) l.children[col].remove(); });
            if (!tr.children.length) { tabela.remove(); return tableEdited(el, null); }
            return tableEdited(el, tr.children[Math.min(col, tr.children.length - 1)]);
        }
        case 'table-head': {
            const primeira = linhas[0];
            const vira = primeira.children[0] && primeira.children[0].nodeName === 'TH' ? 'td' : 'th';
            let foco = cel;
            Array.from(primeira.children).forEach((c) => {
                const n = document.createElement(vira);
                n.style.cssText = c.style.cssText; // alinhamento, cor e largura ficam
                while (c.firstChild) n.appendChild(c.firstChild);
                c.replaceWith(n);
                if (c === cel) foco = n;
            });
            toast(vira === 'th' ? 'A 1ª linha é cabeçalho (negrito, repete no Word).' : 'A 1ª linha voltou a ser linha comum.');
            return tableEdited(el, foco);
        }
        case 'table-del':
            tabela.remove();
            toast('Tabela retirada.', true);
            return tableEdited(el, null);
    }
}

/** Tab e Shift+Tab andam pelas células; Tab na última cria uma linha. */
function tableTab(cel, voltar) {
    const tabela = cel.closest('table');
    const celulas = $$('td, th', tabela);
    const i = celulas.indexOf(cel);
    if (voltar) { if (i > 0) cellCaret(celulas[i - 1], true); return; }
    if (i < celulas.length - 1) { cellCaret(celulas[i + 1], true); return; }
    tableCommand('table-row');
}

function menuTable(btn) {
    let h = '<p>Inserir tabela <span data-table-size>1 × 1</span></p><div class="ce-tgrid">';
    for (let i = 1; i <= 8; i++) for (let j = 1; j <= TABLE_MAX.cols; j++) h += `<button data-menu-table="${i}x${j}" aria-label="${i} linhas e ${j} colunas"></button>`;
    h += '</div><p style="text-transform:none;font-weight:400;letter-spacing:0">Mais linhas depois, com "+ Linha" ou Tab na última célula.</p>';
    openMenu(btn, h);
}

/* ---------- Cor da célula, largura da coluna e quebra de página (16/12/2026) ---------- */

/** As células que a seleção toca (ou a do cursor), dentro de um item. */
function selectedCells() {
    const sel = getSelection();
    if (!sel.rangeCount) return [];
    const r = sel.getRangeAt(0);
    const no = r.commonAncestorContainer.nodeType === 1 ? r.commonAncestorContainer : r.commonAncestorContainer.parentElement;
    const item = no && no.closest('.ce-item');
    if (!item) return [];
    const cels = $$('td, th', item).filter((c) => r.intersectsNode(c));
    if (cels.length) return cels;
    const cel = cellOfCaret();
    return cel ? [cel] : [];
}

function cellColor(cor) {
    let cels = selectedCells();
    if (!cels.length) { restoreCaret(S.lastCaret); cels = selectedCells(); }
    if (!cels.length) { toast('Clique numa célula da tabela (ou selecione várias) primeiro.'); return; }
    const el = cels[0].closest('.ce-item');
    checkpoint();
    cels.forEach((c) => { c.style.backgroundColor = cor || ''; });
    tableEdited(el, null);
}

const COL_WIDTHS = [10, 15, 20, 25, 30, 40, 50, 60, 70];

function menuColWidth(btn) {
    let h = '<p>Largura da coluna do cursor</p>';
    h += '<button data-menu-width="">Automática</button>';
    h += '<div class="ce-widths">' + COL_WIDTHS.map((w) => `<button data-menu-width="${w}">${w}%</button>`).join('') + '</div>';
    h += '<button data-menu-width="equal">Igualar todas as colunas</button>';
    h += '<button data-menu-width="auto">Todas automáticas</button>';
    h += '<p style="text-transform:none;font-weight:400;letter-spacing:0">Em % da largura da página. A coluna automática fica com o que sobra.</p>';
    openMenu(btn, h);
}

/** v: '' (automática), número (%), 'equal' (todas iguais) ou 'auto' (todas automáticas). */
function setColWidth(v) {
    if (!cellOfCaret()) restoreCaret(S.lastCaret);
    const cel = cellOfCaret();
    if (!cel) { toast('Clique numa célula da coluna primeiro.'); return; }
    const el = cel.closest('.ce-item');
    const tabela = cel.closest('table');
    const primeira = $$('tr', tabela)[0];
    const cols = Array.from(primeira.children);
    const col = Array.from(cel.parentElement.children).indexOf(cel);
    checkpoint();
    // A largura só fica na 1ª linha; as outras linhas não guardam.
    $$('td, th', tabela).forEach((c) => { if (c.parentElement !== primeira) c.style.width = ''; });
    if (v === 'equal' || v === 'auto') {
        const w = v === 'equal' ? Math.floor(100 / cols.length) : 0;
        cols.forEach((c) => { c.style.width = w ? w + '%' : ''; });
        toast(v === 'equal' ? 'As colunas ficaram com a mesma largura.' : 'As colunas voltaram à largura automática.');
        return tableEdited(el, cel);
    }
    const alvo = cols[Math.min(col, cols.length - 1)];
    let w = v === '' ? 0 : +v;
    if (w) {
        const outras = cols.reduce((s, c) => s + (c === alvo ? 0 : cellWidth(c)), 0);
        if (outras + w > 100) {
            w = Math.max(5, 100 - outras);
            toast('As colunas passariam de 100%: esta ficou com ' + w + '%.');
        }
    }
    alvo.style.width = w ? w + '%' : '';
    tableEdited(el, cel);
}

function insertPageBreak() {
    if (!activeEditable()) restoreCaret(S.lastCaret);
    const el = activeEditable();
    if (!el || !el.classList.contains('ce-item')) { toast('Clique no texto de um item: a quebra entra depois do parágrafo do cursor.'); return; }
    if (cellOfCaret()) { toast('A quebra de página não entra dentro de uma tabela: clique no texto fora dela.'); return; }
    checkpoint();
    // Texto solto, sem parágrafo: vira um parágrafo antes, para a quebra ficar depois dele inteiro.
    if (!Array.from(el.childNodes).some((c) => c.nodeType === 1 && BLOCKS.has(c.nodeName))) {
        const p = document.createElement('p');
        while (el.firstChild) p.appendChild(el.firstChild);
        el.appendChild(p);
    }
    const hr = document.createElement('hr');
    const bloco = blockOfCaret(el);
    if (bloco) el.insertBefore(hr, bloco.nextSibling); else el.appendChild(hr);
    let depois = hr.nextElementSibling;
    if (!depois) {
        depois = document.createElement('p');
        depois.appendChild(document.createElement('br'));
        el.appendChild(depois);
    }
    cellCaret(depois.nodeName === 'TABLE' ? depois.querySelector('td, th') : depois, false);
    syncFrom(el);
    changed();
    toast('Quebra de página inserida: o que vem depois começa numa folha nova no PDF e no Word.', true);
}

/* ================================================================== */
/*  Sugestão de variável ao digitar                                    */
/* ================================================================== */

const AC = { open: false, list: [], idx: 0, node: null, start: 0, end: 0, el: null, dismissed: new Set() };

function candidates() {
    const idx = varIndex();
    const lista = Object.values(idx).map((v) => ({ key: v.key, label: v.label, kind: v.builtin ? 'pronto' : 'variável' }));
    (C.common || []).forEach((c) => {
        const k = keyFor(c.label);
        if (!idx[k]) lista.push({ key: k, label: c.label, kind: 'comum', type: c.type });
    });
    return lista;
}

function checkAutocomplete(el) {
    const sel = getSelection();
    if (!sel.rangeCount || !sel.isCollapsed) return closeAc();
    const r = sel.getRangeAt(0);
    const no = r.startContainer;
    if (no.nodeType !== 3) return closeAc();
    const antes = no.nodeValue.slice(0, r.startOffset);

    // [[ digitado: lista tudo e filtra.
    const colchete = /\[\[([^\[\]]{0,40})$/.exec(antes);
    if (colchete) {
        const q = norm(colchete[1]);
        const lista = candidates().filter((c) => !q || norm(c.label).includes(q) || c.key.includes(q.replace(/ /g, '_'))).slice(0, 8);
        return lista.length ? openAc(el, no, r.startOffset - colchete[0].length, r.startOffset, lista, 'Variáveis') : closeAc();
    }

    // [[Nome]] fechado: vira ficha (e variável, se ainda não existe).
    const fechado = /\[\[([^\[\]<>]{1,80})\]\]$/.exec(antes);
    if (fechado) {
        const k = tokenKey(fechado[1]);
        let token = fechado[1];
        if (k.key && !varIndex()[k.key]) {
            const chave = addVariable(fechado[1]);
            token = chave;
            renderPanel();
        } else if (k.key) token = k.key;
        replaceRange(no, r.startOffset - fechado[0].length, r.startOffset, token);
        return closeAc();
    }

    // 5 letras iguais ao nome de uma variável.
    const palavras = antes.split(/\s+/);
    const fimFrase = palavras.slice(-4);
    for (let k = Math.min(4, fimFrase.length); k >= 1; k--) {
        const frase = fimFrase.slice(-k).join(' ');
        const q = norm(frase);
        if (q.replace(/[^a-z0-9]/g, '').length < 5) continue;
        const inicio = r.startOffset - frase.length;
        const marca = el.dataset.uid + ':' + inicio;
        if (AC.dismissed.has(marca)) return closeAc();
        const lista = candidates().filter((c) => {
            const l = norm(c.label);
            return l.startsWith(q) || (k === 1 && l.split(' ').some((w) => w.startsWith(q)));
        }).slice(0, 6);
        if (lista.length) return openAc(el, no, inicio, r.startOffset, lista, 'Usar variável? Enter ou Tab insere · Esc ignora');
    }
    closeAc();
}

function openAc(el, node, start, end, lista, titulo) {
    Object.assign(AC, { open: true, list: lista, idx: 0, node, start, end, el });
    const box = $('[data-ac]');
    box.innerHTML = '<p>' + esc(titulo) + '</p>' + lista.map((c, i) => {
        const v = S.values[c.key];
        const sub = c.kind === 'comum' ? 'variável comum — cria agora' : (v && v.text ? v.text : 'a preencher');
        return `<button class="${i === 0 ? 'is-on' : ''}" data-ac-i="${i}"><span class="k">${esc(c.kind)}</span>${esc(c.label)}<small>${esc(sub)}</small></button>`;
    }).join('');
    const r = document.createRange();
    r.setStart(node, Math.min(end, node.nodeValue.length));
    r.collapse(true);
    const rect = r.getClientRects()[0] || el.getBoundingClientRect();
    box.hidden = false;
    const alto = box.offsetHeight;
    const top = rect.bottom + 6 + alto > innerHeight ? rect.top - alto - 6 : rect.bottom + 6;
    box.style.left = Math.min(rect.left, innerWidth - 350) + 'px';
    box.style.top = Math.max(8, top) + 'px';
}

function closeAc() {
    AC.open = false;
    const box = $('[data-ac]');
    if (box) box.hidden = true;
}

function acceptAc(i) {
    const c = AC.list[i];
    if (!c) return;
    let chave = c.key;
    if (c.kind === 'comum') { chave = addVariable(c.label, c.type); renderPanel(); }
    checkpoint();
    replaceRange(AC.node, AC.start, AC.end, chave);
    closeAc();
}

function replaceRange(node, start, end, token) {
    const el = editableOf(node);
    const r = document.createRange();
    r.setStart(node, Math.max(0, start));
    r.setEnd(node, Math.min(end, node.nodeValue.length));
    const sel = getSelection();
    sel.removeAllRanges();
    sel.addRange(r);
    insertToken(token);
    if (el) syncFrom(el);
}

/* ================================================================== */
/*  Menus da faixa                                                     */
/* ================================================================== */

function openMenu(btn, html) {
    const m = $('[data-menu]');
    m.innerHTML = html;
    m.hidden = false;
    const r = btn.getBoundingClientRect();
    m.style.left = Math.min(r.left, innerWidth - 390) + 'px';
    m.style.top = r.bottom + 4 + 'px';
}
function closeMenu() { const m = $('[data-menu]'); if (m) m.hidden = true; }

function menuVariables(btn) {
    const lista = Object.values(varIndex());
    openMenu(btn, '<p>Inserir no cursor</p>' + (lista.length ? lista.map((v) => `<button data-menu-token="${esc(v.key)}">${esc(v.label)}<small>${esc((S.values[v.key] || {}).text || 'a preencher')}</small></button>`).join('') : '<p>Nenhuma variável.</p>'));
}

/* ---------- Cor do texto, realce e alinhamento (16/12/2026) ---------- */

const PALETTE = {
    fore: [['Grená', '#8a1538'], ['Vermelho', '#c00000'], ['Laranja', '#c55a11'], ['Verde', '#2e7d32'], ['Azul', '#1f4e9a'], ['Roxo', '#6a3d9a'], ['Cinza', '#6b6b6b'], ['Preto', '#000000']],
    back: [['Amarelo', '#fff2a8'], ['Verde-claro', '#d9f2d0'], ['Azul-claro', '#d6e8fb'], ['Rosa', '#fadbe6'], ['Laranja-claro', '#fde3c8'], ['Cinza-claro', '#e7e6e6']],
};

/** Guarda a seleção antes do menu de cor: o seletor "Outra cor…" tira o foco do texto. */
function keepSelection() {
    const sel = getSelection();
    S.colorRange = sel.rangeCount && editableOf(sel.getRangeAt(0).startContainer) ? sel.getRangeAt(0).cloneRange() : null;
}

/** kind: 'fore' (cor do texto), 'back' (realce do trecho) ou 'cell' (fundo da célula, 16/12/2026). */
function menuColor(btn, kind) {
    keepSelection();
    const fore = kind === 'fore';
    const titulo = { fore: 'Cor do texto', back: 'Cor de fundo (realce)', cell: 'Cor de fundo da célula' }[kind];
    const h = '<p>' + titulo + '</p><div class="ce-swatches">'
        + PALETTE[fore ? 'fore' : 'back'].map(([nome, cor]) => `<button data-menu-color="${kind}" data-color="${cor}" title="${nome}" aria-label="${nome}" style="background:${cor}"></button>`).join('')
        + '</div>'
        + `<button data-menu-color="${kind}" data-color="">${fore ? 'Automático (sem cor)' : 'Sem fundo'}</button>`
        + `<label class="ce-color-custom">Outra cor… <input type="color" data-menu-color-custom="${kind}" value="${fore ? '#8a1538' : '#fff2a8'}"></label>`;
    openMenu(btn, h);
}

function applyColor(kind, cor) {
    if (S.colorRange) {
        const sel = getSelection();
        sel.removeAllRanges();
        sel.addRange(S.colorRange);
    }
    if (kind === 'cell') return cellColor(cor);
    const el = activeEditable();
    if (!el) { toast('Selecione o trecho do texto primeiro.'); return; }
    const fore = kind === 'fore';
    document.execCommand('styleWithCSS', false, true);
    document.execCommand(fore ? 'foreColor' : 'hiliteColor', false, cor || (fore ? NO_COLOR : 'transparent'));
    document.execCommand('styleWithCSS', false, false);
    if (!cor) {
        // "Sem cor": tira a marca que o comando deixou, para a página mostrar o padrão.
        $$('[style]', el).forEach((s) => {
            if (fore && cssHex(s.style.color) === NO_COLOR) s.style.color = '';
            if (!fore && s.style.backgroundColor === 'transparent') s.style.backgroundColor = '';
        });
    }
    syncFrom(el);
    startTyping();
    changed();
}

/** Alinha o parágrafo (ou as células, ou os itens da lista) que o cursor ou a seleção tocam. */
function setAlign(a) {
    if (!activeEditable()) restoreCaret(S.lastCaret);
    const el = activeEditable();
    if (!el) { toast('Clique no texto primeiro.'); return; }
    const sel = getSelection();
    const r = sel.getRangeAt(0);
    const toca = (n) => r.intersectsNode(n);
    let alvos = [
        ...$$('td, th', el).filter(toca),
        ...$$('li', el).filter((li) => !li.closest('td, th') && toca(li)),
        ...Array.from(el.children).filter((c) => (c.nodeName === 'P' || c.nodeName === 'DIV' || /^H[1-6]$/.test(c.nodeName)) && toca(c)),
    ];
    if (!alvos.length) {
        // Texto solto, sem parágrafo (item novo): vira um parágrafo antes de alinhar.
        if (!Array.from(el.childNodes).some((c) => c.nodeType === 1 && BLOCKS.has(c.nodeName))) {
            const off = caretOffset(el);
            const p = document.createElement('p');
            while (el.firstChild) p.appendChild(el.firstChild);
            el.appendChild(p);
            setCaret(el, off);
            alvos = [p];
        }
    }
    if (!alvos.length) { toast('Clique num parágrafo, item de lista ou célula.'); return; }
    alvos.forEach((b) => {
        b.style.textAlign = a;
        $$('[style]', b).forEach((d) => { d.style.textAlign = ''; });
    });
    syncFrom(el);
    startTyping();
    changed();
}

function menuCommon(btn) {
    openMenu(btn, '<p>Variável comum (cria e insere)</p>' + (C.common || []).map((c, i) => `<button data-menu-common="${i}">${esc(c.label)}<small>${esc((C.types || {})[c.type] || c.type)}</small></button>`).join(''));
}

function menuRefs(btn) {
    const nums = numbering();
    let h = '<p>Remissão (o número acompanha a ordem)</p>';
    S.doc.clauses.forEach((c, ci) => {
        h += `<button data-menu-token="ref:${c.uid}"><b>Cláusula ${ci + 1}</b> – ${esc(c.title || 'sem título')}</button>`;
        c.items.forEach((it) => { h += `<button data-menu-token="ref:${it.uid}" style="padding-left:22px">Item ${nums[it.uid]}<small>${esc(plain(it.html).slice(0, 70))}</small></button>`; });
    });
    openMenu(btn, h);
}

/* ================================================================== */
/*  Comandos                                                           */
/* ================================================================== */

function toast(texto, desfazer) {
    let t = $('.ce-toast');
    if (t) t.remove();
    t = document.createElement('div');
    t.className = 'ce-toast';
    t.innerHTML = '<span>' + esc(texto) + '</span>' + (desfazer ? '<button data-cmd="undo">Desfazer</button>' : '');
    root.appendChild(t);
    setTimeout(() => t.remove(), 5000);
}

function dialog(html) {
    const bg = document.createElement('div');
    bg.className = 'ce-dialog-bg';
    bg.innerHTML = '<div class="ce-dialog" role="dialog" aria-modal="true">' + html + '</div>';
    bg.addEventListener('click', (e) => { if (e.target === bg || e.target.closest('[data-dialog-close]')) bg.remove(); });
    root.appendChild(bg);
    return bg;
}

async function submitForm(next, note) {
    const ok = await flush();
    if (!ok) { toast('Não deu para salvar antes. Resolva o aviso no alto e tente de novo.'); return; }
    const form = document.getElementById('ctForm');
    form.querySelector('[data-next]').value = next;
    form.querySelector('[data-revision]').value = S.rev;
    form.querySelector('[data-content-json]').value = JSON.stringify(payload());
    form.querySelector('[data-note]').value = note || '';
    S.leaving = true;
    HTMLFormElement.prototype.submit.call(form);
}

function openSubmit() {
    const erros = S.problems.filter((p) => p.level === 'error');
    const avisos = S.problems.filter((p) => p.level !== 'error');
    if (erros.length) {
        const d = dialog(`<h2>Ainda não dá para enviar</h2><p class="ce-help">${erros.length} problema(s) travam o envio à Gerência:</p>
            ${erros.slice(0, 6).map((p) => '<p class="ce-prob is-error">' + esc(p.message) + '</p>').join('')}
            <div class="ce-dialog-actions"><button class="ce-btn" data-dialog-close>Fechar</button><button class="ce-btn is-primary" data-go-conf>Ver na Conferência</button></div>`);
        $('[data-go-conf]', d).addEventListener('click', () => { d.remove(); openPanel('conferencia'); });
        return;
    }
    const d = dialog(`<h2>Enviar à Gerência</h2><p class="ce-help">O contrato vai para validação. ${avisos.length ? avisos.length + ' aviso(s) na Conferência — não travam o envio.' : 'A Conferência não aponta nada.'}</p>
        <div class="ce-field"><label for="ceNote">Recado para a Gerência (opcional)</label><textarea id="ceNote" class="ce-input" rows="3" maxlength="2000" placeholder="Ex.: ajustei as cláusulas 3 e 5 conforme pedido."></textarea></div>
        <div class="ce-dialog-actions"><button class="ce-btn" data-dialog-close>Cancelar</button><button class="ce-btn is-primary" data-send>Enviar</button></div>`);
    $('[data-send]', d).addEventListener('click', (e) => { e.target.disabled = true; submitForm('submit', $('#ceNote', d).value); });
}

function run(cmd, btn) {
    const ci = clauseIndex(S.focus);
    switch (cmd) {
        case 'undo': return undo();
        case 'redo': return redo();
        case 'bold': case 'italic': case 'underline': case 'removeFormat':
            if (!activeEditable()) restoreCaret(S.lastCaret);
            document.execCommand(cmd);
            { const el = activeEditable(); if (el) { syncFrom(el); startTyping(); changed(); } }
            return;
        case 'align-left': case 'align-center': case 'align-right': case 'align-justify':
            return setAlign(cmd.slice(6));
        case 'menu-color': return menuColor(btn, 'fore');
        case 'menu-highlight': return menuColor(btn, 'back');
        case 'ul': case 'ol':
            if (!activeEditable()) restoreCaret(S.lastCaret);
            document.execCommand(cmd === 'ul' ? 'insertUnorderedList' : 'insertOrderedList');
            { const el = activeEditable(); if (el) { syncFrom(el); startTyping(); changed(); } }
            return;
        case 'item-below': return addItemBelow();
        case 'indent': if (!activeEditable()) restoreCaret(S.lastCaret); return setLevel(1);
        case 'outdent': if (!activeEditable()) restoreCaret(S.lastCaret); return setLevel(-1);
        case 'clause-new': return newClause('after');
        case 'clause-end': return newClause('end');
        case 'clause-up': if (ci >= 0) moveClause(S.focus, ci - 1); else toast('Clique numa cláusula primeiro.'); return;
        case 'clause-down': if (ci >= 0) moveClause(S.focus, ci + 1); else toast('Clique numa cláusula primeiro.'); return;
        case 'clause-del': if (ci >= 0) deleteClause(S.focus); else toast('Clique numa cláusula primeiro.'); return;
        case 'clause-to-library': return clauseToLibrary();
        case 'library': return openPanel('biblioteca');
        case 'library-end': S.focus = null; renderDoc(); return openPanel('biblioteca');
        case 'cons-new':
            checkpoint();
            S.doc.considerations.push('');
            changed({ structure: true });
            restoreCaret({ kind: 'cons', id: S.doc.considerations.length - 1, offset: 0 });
            return;
        case 'cons-del':
            checkpoint();
            S.doc.considerations.pop();
            changed({ structure: true });
            toast('Considerando tirado.', true);
            return;
        case 'cons-new-side': {
            checkpoint();
            S.doc.considerations.push('');
            changed({ structure: true, panel: true });
            const novo = $('[data-cons-side="' + (S.doc.considerations.length - 1) + '"]');
            if (novo) { novo.scrollIntoView({ block: 'nearest' }); novo.focus(); }
            return;
        }
        case 'cons-up': return moveConsideration(+btn.dataset.i, +btn.dataset.i - 1);
        case 'cons-down': return moveConsideration(+btn.dataset.i, +btn.dataset.i + 1);
        case 'cons-remove':
            checkpoint();
            S.doc.considerations.splice(+btn.dataset.i, 1);
            changed({ structure: true, panel: true });
            toast('Considerando tirado. Ctrl+Z desfaz.', true);
            return;
        case 'qual-field': {
            const ta = $('textarea[data-bind="' + btn.dataset.target + '"]');
            if (!ta) return;
            const campo = '{' + btn.dataset.field + '}';
            const ini = ta.selectionStart ?? ta.value.length;
            ta.value = ta.value.slice(0, ini) + campo + ta.value.slice(ta.selectionEnd ?? ini);
            ta.focus();
            ta.setSelectionRange(ini + campo.length, ini + campo.length);
            ta.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        case 'items-join': return joinSelected();
        case 'items-unselect': return clearSelection();
        case 'qual-reset':
            checkpoint();
            setPath(btn.dataset.target, '');
            changed({ panel: true });
            return;
        case 'menu-table': return menuTable(btn);
        case 'table-row': case 'table-col': case 'table-row-del': case 'table-col-del': case 'table-head': case 'table-del':
            return tableCommand(cmd);
        case 'menu-cellcolor': return menuColor(btn, 'cell');
        case 'menu-colwidth': return menuColWidth(btn);
        case 'page-break': return insertPageBreak();
        case 'menu-var': return menuVariables(btn);
        case 'menu-common': return menuCommon(btn);
        case 'menu-ref': return menuRefs(btn);
        case 'tab-conferencia': return openPanel('conferencia');
        case 'tab-claude': return openPanel('claude');
        case 'tab-importacao': return openPanel('importacao');
        case 'submit': return openSubmit();
        case 'show': location.href = C.urls.show; return;
        case 'word':
            flush().then(() => { location.href = C.urls.docx; });
            return;
        case 'vars-both': case 'vars-value': case 'vars-name':
            S.vars = cmd.slice(5);
            localStorage.setItem('ce-vars', S.vars);
            applyView(); renderRibbon(); renderStatus();
            return;
        case 'focus-mode': S.focusMode = !S.focusMode; applyView(); renderRibbon(); return;
        case 'toggle-nav': S.showNav = !S.showNav; applyView(); renderRibbon(); return;
        case 'toggle-panel': S.showPanel = !S.showPanel; applyView(); renderRibbon(); return;
        case 'zoom-in': S.zoom = Math.min(200, S.zoom + 10); applyView(); renderRibbon(); renderStatus(); return;
        case 'zoom-out': S.zoom = Math.max(60, S.zoom - 10); applyView(); renderRibbon(); renderStatus(); return;
        case 'zoom-reset': S.zoom = 100; applyView(); renderRibbon(); renderStatus(); return;
        case 'classic':
            flush().then(() => { location.href = C.urls.classic; });
            return;
        case 'reload': S.leaving = true; location.reload(); return;
        case 'force-save': S.conflict = null; S.dirty = true; save(true); return;
        case 'close-flash': S.flashShown = true; renderBanners(); return;
        case 'resolve-comment': return resolveComment(btn.dataset.id);
        case 'var-new': {
            const nome = prompt('Nome da variável (ex.: Valor mensal, Data de início):');
            if (!nome || !nome.trim()) return;
            const chave = addVariable(nome);
            S.hlVar = chave;
            changed({ panel: true });
            return;
        }
        case 'var-insert': return insertToken(btn.dataset.key);
        case 'var-remove': return removeVariable(btn.dataset.key);
        case 'var-remove-unused': return removeUnusedVariables();
        case 'save-model': return saveModel();
        case 'party-add':
            S.doc.parties.push({ uid: newUid(), role: btn.dataset.role, term: btn.dataset.role === 'fiador' ? 'FIADOR' : ((C.partyTerms || {})[S.doc.club_role] || 'CONTRATADA'), kind: 'pj', name: '', document: '', address: '' });
            changed({ panel: true });
            return;
        case 'party-remove':
            S.doc.parties.splice(+btn.dataset.i, 1);
            changed({ panel: true });
            return;
        case 'signer-add':
            S.doc.signers.push({ uid: newUid(), party: btn.dataset.party, source: btn.dataset.source || 'person', name: '', cpf: '', email: '', phone: '', caption: '' });
            changed({ panel: true });
            return;
        case 'signer-remove':
            S.doc.signers.splice(+btn.dataset.i, 1);
            changed({ panel: true });
            return;
        case 'toggle-orig': S.origOpen = !S.origOpen; return renderPanel();
    }
}

/**
 * "Salvar na biblioteca" (11/12/2026): janela com título, categoria (as do
 * setor como sugestão) e setor (os do usuário). Título repetido no setor: o
 * servidor devolve 409 e a janela pergunta se substitui ou salva como outra.
 * Remissão para fora da cláusula não vai junto — a janela avisa e, marcado,
 * escreve o número de hoje no lugar.
 */
function clauseToLibrary() {
    const c = S.doc.clauses.find((x) => x.uid === S.focus);
    if (!c) { toast('Clique numa cláusula primeiro.'); return; }
    $$('.ce-item').forEach(syncFrom);
    const L = C.library || {};
    const setores = L.sectors || [];
    if (!setores.length) { toast('Você não está em nenhum setor: não há biblioteca onde salvar.'); return; }
    const nums = numbering();
    const dentro = new Set(c.items.map((it) => it.uid));
    const fora = [];
    c.items.forEach((it) => String(it.html).replace(/\[\[\s*ref:([a-z0-9]+)\s*\]\]/gi, (m, u) => { u = u.toLowerCase(); if (!dentro.has(u) && !fora.includes(u)) fora.push(u); return m; }));
    const nomeRef = (u) => { const ci = clauseIndex(u); if (ci >= 0) return 'a cláusula ' + (ci + 1); return nums[u] ? 'o item ' + nums[u] : 'um ponto que não existe mais'; };
    const d = dialog(`<h2>Salvar na biblioteca</h2>
        <p class="ce-help">Uma cópia desta cláusula fica na biblioteca para usar em outros contratos. ${MODEL ? 'O modelo' : 'Este contrato'} não muda.</p>
        <div class="ce-field"><label for="ceLibTitle">Título</label><input id="ceLibTitle" class="ce-input" maxlength="200" value="${esc(c.title)}"></div>
        <div class="ce-grid2">
            <div class="ce-field"><label for="ceLibCat">Categoria (opcional)</label><input id="ceLibCat" class="ce-input" maxlength="80" list="ceLibCats" placeholder="Pagamento, Foro…" autocomplete="off"><datalist id="ceLibCats">${(L.categories || []).map((k) => '<option value="' + esc(k) + '">').join('')}</datalist></div>
            <div class="ce-field"><label for="ceLibSector">Setor</label><select id="ceLibSector" class="ce-input">${setores.map((x) => `<option value="${x.id}" ${String(x.id) === String(L.sectorId) ? 'selected' : ''}>${esc(x.name)}</option>`).join('')}</select></div>
        </div>
        ${fora.length ? `<div class="ce-prob is-warning">A cláusula cita ${esc(fora.map(nomeRef).join(', '))}, que não vai junto para a biblioteca.
            <label style="display:flex;gap:6px;align-items:center;margin-top:6px;font-weight:600"><input type="checkbox" id="ceLibFix" checked> Escrever o número de hoje no lugar, como texto fixo</label>
            <span class="ce-out" style="display:block;margin-top:4px">Sem isso, a remissão aparece como ?? quando a cláusula for usada em outro contrato.</span></div>` : ''}
        <div data-lib-msg></div>
        <div class="ce-dialog-actions"><button class="ce-btn" data-dialog-close>Cancelar</button><button class="ce-btn is-primary" data-lib-save>Salvar</button></div>`);
    const msg = $('[data-lib-msg]', d);
    const enviar = (comoNova, substituir) => {
        const titulo = $('#ceLibTitle', d).value.trim();
        if (!titulo) { msg.innerHTML = '<p class="ce-prob is-error">Dê um título à cláusula.</p>'; $('#ceLibTitle', d).focus(); return; }
        const fixa = !!($('#ceLibFix', d) && $('#ceLibFix', d).checked);
        const itens = c.items.map((it) => ({
            uid: it.uid,
            level: it.level,
            html: fixa ? String(it.html).replace(/\[\[\s*ref:([a-z0-9]+)\s*\]\]/gi, (m, u) => (dentro.has(u.toLowerCase()) ? m : esc(nums[u.toLowerCase()] || ''))) : it.html,
        }));
        const setor = $('#ceLibSector', d).value;
        const nomeSetor = (setores.find((x) => String(x.id) === String(setor)) || {}).name || '';
        const corpo = { sector_id: +setor, title: titulo, category: $('#ceLibCat', d).value.trim(), items: itens, as_new: comoNova ? 1 : 0 };
        const botoes = $$('button', d);
        botoes.forEach((b) => { b.disabled = true; });
        fetch(substituir ? L.update.replace('__ID__', substituir) : L.store, { method: substituir ? 'PUT' : 'POST', headers: headers(), body: JSON.stringify(corpo) })
            .then((r) => r.json().catch(() => ({})).then((j) => ({ status: r.status, j })))
            .then(({ status, j }) => {
                botoes.forEach((b) => { b.disabled = false; });
                if (status === 200 && j.ok) {
                    d.remove();
                    S.library = null;
                    if (S.panel === 'biblioteca') renderPanel();
                    toast('Cláusula "' + titulo + '" ' + (substituir ? 'substituída' : 'salva') + ' na biblioteca' + (nomeSetor ? ' de ' + nomeSetor : '') + '.');
                    return;
                }
                if (status === 409 && j.duplicate) {
                    const x = j.duplicate;
                    msg.innerHTML = `<div class="ce-prob is-warning">Já existe <b>${esc(x.title)}</b> na biblioteca${nomeSetor ? ' de ' + esc(nomeSetor) : ''}${x.category ? ' (' + esc(x.category) + ')' : ''}${x.by ? ', por ' + esc(x.by) : ''}${x.at ? ' em ' + esc(x.at) : ''}.
                        <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap"><button class="ce-btn is-small is-primary" data-lib-replace="${x.id}">Substituir a da biblioteca</button><button class="ce-btn is-small" data-lib-new>Salvar como outra</button></div>
                        <span class="ce-out" style="display:block;margin-top:4px">Substituir não muda os contratos que já usaram a cláusula.</span></div>`;
                    return;
                }
                const texto = status === 422 ? firstError(j)
                    : (status === 403 ? 'Você não pode gravar na biblioteca desse setor.'
                        : (status === 419 ? 'A sessão expirou. Recarregue a página.' : 'Não deu para salvar (erro ' + status + '). Tente de novo.'));
                msg.innerHTML = '<p class="ce-prob is-error">' + esc(texto) + '</p>';
            })
            .catch(() => {
                botoes.forEach((b) => { b.disabled = false; });
                msg.innerHTML = '<p class="ce-prob is-error">Sem conexão. Tente de novo.</p>';
            });
    };
    d.addEventListener('click', (e) => {
        if (e.target.closest('[data-lib-save]')) { enviar(false, null); return; }
        const rep = e.target.closest('[data-lib-replace]');
        if (rep) { enviar(false, rep.dataset.libReplace); return; }
        if (e.target.closest('[data-lib-new]')) enviar(true, null);
    });
    d.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('#ceLibTitle, #ceLibCat')) { e.preventDefault(); enviar(false, null); } });
    const t = $('#ceLibTitle', d);
    t.focus();
    t.select();
}

function resolveComment(id) {
    const c = S.comments.find((x) => String(x.id) === String(id));
    if (!c) return;
    fetch(c.url, { method: 'POST', headers: headers(), body: JSON.stringify({ resolved: true }) })
        .then((r) => {
            if (!r.ok) { toast('Não deu para marcar como resolvida.'); return; }
            S.comments = S.comments.filter((x) => x !== c);
            renderDoc();
            toast('Observação marcada como resolvida.');
        });
}

/* ================================================================== */
/*  Eventos                                                            */
/* ================================================================== */

function wire() {
    // Grade de "Inserir tabela": acende até a célula sob o mouse.
    document.addEventListener('mouseover', (e) => {
        const b = e.target.closest && e.target.closest('[data-menu-table]');
        if (!b) return;
        const [l, c] = b.dataset.menuTable.split('x').map(Number);
        $$('[data-menu-table]').forEach((x) => {
            const [xl, xc] = x.dataset.menuTable.split('x').map(Number);
            x.classList.toggle('is-on', xl <= l && xc <= c);
        });
        const rot = $('[data-table-size]');
        if (rot) rot.textContent = l + ' × ' + c;
    });

    // "Outra cor…" no menu de cor: aplica na seleção guardada ao abrir o menu.
    document.addEventListener('change', (e) => {
        const inp = e.target.closest && e.target.closest('[data-menu-color-custom]');
        if (!inp) return;
        closeMenu();
        applyColor(inp.dataset.menuColorCustom, inp.value);
    });

    // A faixa não tira o cursor do texto.
    root.addEventListener('mousedown', (e) => {
        if (e.target.closest('.ce-ribbon [data-cmd], .ce-ctools button, [data-menu] button, [data-ac] button')) e.preventDefault();
    });

    root.addEventListener('click', (e) => {
        const t = e.target;
        const rtab = t.closest('[data-rtab]');
        if (rtab) { S.ribbon = rtab.dataset.rtab; renderRibbon(); return; }
        const ptab = t.closest('[data-ptab]');
        if (ptab) { openPanel(ptab.dataset.ptab); return; }

        const mt = t.closest('[data-menu-token]');
        if (mt) { closeMenu(); insertToken(mt.dataset.menuToken); return; }
        const mtab = t.closest('[data-menu-table]');
        if (mtab) { closeMenu(); const [l, c] = mtab.dataset.menuTable.split('x').map(Number); insertTable(l, c); return; }
        const mcor = t.closest('[data-menu-color]');
        if (mcor) { closeMenu(); applyColor(mcor.dataset.menuColor, mcor.dataset.color); return; }
        const mlarg = t.closest('[data-menu-width]');
        if (mlarg) { closeMenu(); setColWidth(mlarg.dataset.menuWidth); return; }
        const mc = t.closest('[data-menu-common]');
        if (mc) {
            closeMenu();
            const c = C.common[+mc.dataset.menuCommon];
            const chave = addVariable(c.label, c.type);
            S.hlVar = chave;
            const inseriu = insertToken(chave);
            changed({ panel: true });
            if (!inseriu) openPanel('variaveis');
            return;
        }
        if (!t.closest('[data-menu]') && !t.closest('[data-cmd^="menu-"]')) closeMenu();

        const ac = t.closest('[data-ac-i]');
        if (ac) { acceptAc(+ac.dataset.acI); return; }

        const cmd = t.closest('[data-cmd]');
        if (cmd) { run(cmd.dataset.cmd, cmd); return; }

        // Número do item: seleciona para juntar (Shift = até aqui).
        const numero = t.closest('#cePage [data-num]');
        if (numero) { toggleSelect(numero.dataset.num, e.shiftKey); return; }

        const nav = t.closest('[data-nav-clause]');
        if (nav) { focusClause(nav.dataset.navClause); return; }
        const go = t.closest('[data-nav-go]');
        if (go) {
            const alvo = go.dataset.navGo === 'front' ? $('[data-fixed="front"]') : (go.dataset.navGo === 'back' ? $('[data-fixed="back"]') : $('.ce-cons-block'));
            if (alvo) alvo.scrollIntoView({ block: 'start', behavior: 'smooth' });
            openPanel(go.dataset.navGo === 'cons' ? 'considerandos' : 'partes');
            return;
        }
        const fixo = t.closest('[data-fixed]');
        if (fixo) {
            openPanel('partes');
            if (fixo.dataset.fixed === 'back') setTimeout(() => { const s = $('#ceSigners'); if (s) s.scrollIntoView({ block: 'start' }); }, 30);
            return;
        }

        const ficha = t.closest('#cePage .vc');
        if (ficha) {
            const k = ficha.dataset.var;
            if (S.doc.variables.some((v) => v.key === k)) { S.hlVar = k; openPanel('variaveis'); }
            else if (!k.startsWith('original:')) openPanel('partes');
            return;
        }
        const rem = t.closest('#cePage .rc');
        if (rem) { focusTarget(rem.dataset.ref); return; }

        const jump = t.closest('[data-var-jump]');
        if (jump) { S.hlVar = jump.dataset.varJump; renderPanel(); const inp = $('[data-var-value="' + S.hlVar + '"]'); if (inp) inp.focus(); return; }
        const lib = t.closest('[data-lib-insert]');
        if (lib) { insertLibrary(lib.dataset.libInsert); return; }
        const pick = t.closest('[data-party-pick]');
        if (pick) {
            const i = +pick.dataset.partyPick;
            const p = ($('[data-party-results="' + i + '"]')._lista || [])[+pick.dataset.k] || {};
            ['kind', 'name', 'document', 'address', 'details', 'rep_name', 'rep_cpf', 'email', 'phone', 'gender'].forEach((c) => { if (p[c] != null) S.doc.parties[i][c] = p[c]; });
            changed({ panel: true });
            return;
        }
        const goto = t.closest('[data-goto]');
        if (goto) { focusClause(goto.dataset.goto); return; }
        const gotoUid = t.closest('[data-goto-uid]');
        if (gotoUid) {
            $$('.ce-orig .is-on').forEach((x) => x.classList.remove('is-on'));
            if (gotoUid.dataset.orig) gotoUid.classList.add('is-on');
            focusTarget(gotoUid.dataset.gotoUid);
        }
    });

    // Foco: a cláusula do cursor fica em foco; o cursor fica guardado para "Inserir".
    root.addEventListener('focusin', (e) => {
        const sec = e.target.closest && e.target.closest('.ce-clause');
        if (sec) setFocus(sec.dataset.clause);
    });
    document.addEventListener('selectionchange', () => {
        const el = activeEditable();
        if (el) S.lastCaret = el.classList.contains('ce-item') ? { kind: 'item', id: el.dataset.uid, offset: caretOffset(el) } : { kind: 'cons', id: +el.dataset.cons, offset: caretOffset(el) };
    });

    // Clicar em qualquer ponto de uma cláusula (fora do texto) leva o cursor para ela.
    root.addEventListener('mousedown', (e) => {
        const sec = e.target.closest('.ce-clause');
        if (!sec || e.target.closest('.ce-item, .ce-title, .ce-ctools, .ce-comment, [data-num]')) return;
        e.preventDefault();
        setFocus(sec.dataset.clause);
        const itens = $$('.ce-item', sec);
        let alvo = itens[itens.length - 1];
        for (const it of itens) { if (it.getBoundingClientRect().bottom >= e.clientY) { alvo = it; break; } }
        if (alvo) setCaret(alvo, textLength(alvo));
    });

    root.addEventListener('input', (e) => {
        const t = e.target;
        if (t.matches('[data-doc-title]')) { S.doc.title = t.value; return changed(); }
        if (t.matches('[data-model-name]')) { S.modelName = t.value; return changed(); }
        if (t.classList.contains('ce-title')) {
            const c = S.doc.clauses.find((x) => x.uid === t.dataset.uid);
            if (c) { startTyping(); c.title = t.value; changed(); }
            return;
        }
        const el = editableOf(t);
        if (el && el.isContentEditable) {
            startTyping();
            syncFrom(el);
            // A aba Considerandos aberta acompanha o que se escreve na página.
            if (el.classList.contains('ce-cons-text')) {
                const lado = $('[data-cons-side="' + el.dataset.cons + '"]');
                if (lado) lado.innerHTML = toEditable(S.doc.considerations[+el.dataset.cons]);
            }
            changed();
            if (el.classList.contains('ce-item') || el.classList.contains('ce-cons-text')) checkAutocomplete(el);
            return;
        }
        if (t.matches('[data-nav-search]')) { S.navFilter = t.value; renderNav(); highlightSearch(); return; }
        if (t.matches('[data-lib-search]')) { S.libFilter = t.value; const pos = t.selectionStart; panelLibrary($('[data-pbody]')); const n = $('[data-lib-search]'); n.focus(); n.setSelectionRange(pos, pos); return; }
        if (t.matches('[data-var-value]')) {
            const v = S.doc.variables.find((x) => x.key === t.dataset.varValue);
            if (v) {
                let valor = t.value;
                if (t.type === 'date') { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(valor); if (m) valor = m[3] + '/' + m[2] + '/' + m[1]; }
                v.value = valor;
                // Enquanto o servidor não devolve o extenso, o texto mostra o que foi digitado.
                S.values[v.key] = { text: valor, error: null };
                refreshChips();
                changed();
                renderPanelCounts();
                updateMissing();
                updateVariableOutputs();
            }
            return;
        }
        if (t.matches('[data-var-label]')) {
            const v = S.doc.variables.find((x) => x.key === t.dataset.varLabel);
            if (v) { v.label = t.value; refreshChips(); changed(); }
            return;
        }
        if (t.matches('[data-party-search]')) { searchParty(+t.dataset.partySearch, t.value); return; }
        if (t.matches('[data-bind]') && t.nodeName !== 'SELECT') {
            // Texto-base igual ao padrão volta a ser "padrão" (acompanha o Lara).
            const valor = t.hasAttribute('data-qual-default') && t.value.trim() === t.dataset.qualDefault ? '' : t.value;
            setPath(t.dataset.bind, t.hasAttribute('data-number') ? (t.value ? +t.value : null) : valor);
            changed();
        }
        // Considerando escrito na aba lateral: a página acompanha.
        const lado = t.closest && t.closest('[data-cons-side]');
        if (lado) {
            const i = +lado.dataset.consSide;
            S.doc.considerations[i] = serialize(lado);
            const pg = $('.ce-cons-text[data-cons="' + i + '"]');
            if (pg) pg.innerHTML = toEditable(S.doc.considerations[i]);
            startTyping();
            changed();
        }
    });

    root.addEventListener('change', (e) => {
        const t = e.target;
        if (t.matches('[data-var-type]')) {
            const v = S.doc.variables.find((x) => x.key === t.dataset.varType);
            if (v) { v.type = t.value; S.hlVar = v.key; changed({ panel: true }); }
            return;
        }
        // Texto-base da qualificação: ao sair do campo, mostra "editado" e "Voltar ao texto padrão".
        if (t.matches('textarea[data-qual-default]')) { renderPanel(); return; }
        if (t.matches('[data-club-role]')) { setClubRole(t.value); return; }
        if (t.matches('[data-bind]') && t.nodeName === 'SELECT') {
            setPath(t.dataset.bind, t.value);
            changed({ panel: t.hasAttribute('data-rerender') });
            return;
        }
        if (t.matches('[data-director]')) {
            const s = S.doc.signers[+t.dataset.director];
            const [area, user] = t.value.split(':').map(Number);
            s.area_id = area || null;
            s.user_id = user || null;
            const a = (C.directors || []).find((x) => x.area_id === area);
            const hd = a && a.holders.find((x) => x.user_id === user);
            s.name = hd ? hd.name : '';
            s.director = t.value;
            changed();
            return;
        }
        if (t.matches('[data-import-done]')) {
            const feitos = importDone();
            feitos[t.dataset.importDone] = t.checked;
            localStorage.setItem(importKey(), JSON.stringify(feitos));
            renderPanel();
        }
    });

    root.addEventListener('paste', (e) => {
        if (editableOf(e.target)) { pastePlain(e); return; }
        // Considerando na aba lateral: cola só o texto, numa linha.
        if (e.target.closest && e.target.closest('[data-cons-side]')) {
            e.preventDefault();
            const texto = ((e.clipboardData || window.clipboardData).getData('text/plain') || '').replace(/\s+/g, ' ').trim();
            document.execCommand('insertText', false, texto);
        }
    });

    root.addEventListener('keydown', (e) => {
        const ctrl = e.ctrlKey || e.metaKey;
        const el = editableOf(e.target);

        // Esc desfaz a seleção de itens para juntar.
        if (e.key === 'Escape' && S.sel.length && !AC.open) { clearSelection(); return; }

        // Considerando na aba lateral é um parágrafo só: Enter não quebra.
        if (e.key === 'Enter' && e.target.closest && e.target.closest('[data-cons-side]')) { e.preventDefault(); return; }

        // Sugestão aberta: as setas, Enter, Tab e Esc são dela.
        if (AC.open && el) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                AC.idx = (AC.idx + (e.key === 'ArrowDown' ? 1 : AC.list.length - 1)) % AC.list.length;
                $$('[data-ac-i]').forEach((b, i) => b.classList.toggle('is-on', i === AC.idx));
                return;
            }
            if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); acceptAc(AC.idx); return; }
            if (e.key === 'Escape') { e.preventDefault(); AC.dismissed.add(el.dataset.uid + ':' + AC.start); closeAc(); return; }
        }

        if (ctrl && !e.shiftKey && e.key.toLowerCase() === 'z' && !e.target.matches('input:not(.ce-title), textarea, select')) { e.preventDefault(); undo(); return; }
        if (ctrl && (e.key.toLowerCase() === 'y' || (e.shiftKey && e.key.toLowerCase() === 'z')) && !e.target.matches('input:not(.ce-title), textarea, select')) { e.preventDefault(); redo(); return; }
        if (ctrl && e.key.toLowerCase() === 's') {
            e.preventDefault();
            if (MODEL) { saveModel(); return; }
            flush().then((ok) => toast(ok ? 'Salvo.' : 'Não salvou: veja o aviso no alto.'));
            return;
        }
        if (ctrl && e.key === 'Enter') { e.preventDefault(); newClause('after'); return; }

        // Título da cláusula: Enter desce para o primeiro item.
        if (e.target.classList && e.target.classList.contains('ce-title') && (e.key === 'Enter' || e.key === 'ArrowDown')) {
            e.preventDefault();
            const sec = e.target.closest('.ce-clause');
            const primeiro = sec && $('.ce-item', sec);
            if (primeiro) setCaret(primeiro, 0);
            return;
        }

        if (!el) return;

        if (ctrl && ['b', 'i', 'u'].includes(e.key.toLowerCase())) {
            e.preventDefault();
            run({ b: 'bold', i: 'italic', u: 'underline' }[e.key.toLowerCase()]);
            return;
        }

        const ehItem = el.classList.contains('ce-item');
        // Numa célula de tabela: Enter quebra a linha dentro dela, Tab anda de
        // célula, e as setas e o apagar ficam por conta do navegador.
        const cel = ehItem && cellOfCaret();
        if (cel) {
            if (e.key === 'Enter') { e.preventDefault(); document.execCommand('insertLineBreak'); return; }
            if (e.key === 'Tab') { e.preventDefault(); tableTab(cel, e.shiftKey); return; }
            return;
        }
        if (e.key === 'Enter' && e.shiftKey) { e.preventDefault(); document.execCommand('insertLineBreak'); return; }
        if (e.key === 'Enter') {
            e.preventDefault();
            if (ehItem) splitItem();
            else document.execCommand('insertParagraph');
            return;
        }
        if (e.key === 'Tab' && ehItem) { e.preventDefault(); setLevel(e.shiftKey ? -1 : 1); return; }

        const sel = getSelection();
        if (!sel.isCollapsed || !ehItem) return;
        const cur = { el, ...findItem(el.dataset.uid) };
        const pos = caretOffset(el);
        const total = textLength(el);

        if (e.key === 'Backspace' && pos === 0) { e.preventDefault(); mergeWithPrevious(cur); return; }
        if (e.key === 'Delete' && pos >= total) { e.preventDefault(); mergeNext(cur); return; }

        const itens = $$('.ce-item');
        const k = itens.indexOf(el);
        const linha = (dir) => {
            const r = sel.getRangeAt(0).getClientRects()[0];
            const b = el.getBoundingClientRect();
            if (!r) return true;
            return dir < 0 ? r.top - b.top < 14 : b.bottom - r.bottom < 14;
        };
        if ((e.key === 'ArrowUp' && linha(-1)) || (e.key === 'ArrowLeft' && pos === 0)) {
            if (k > 0) { e.preventDefault(); setCaret(itens[k - 1], textLength(itens[k - 1])); scrollIntoViewIfNeeded(itens[k - 1]); }
            return;
        }
        if ((e.key === 'ArrowDown' && linha(1)) || (e.key === 'ArrowRight' && pos >= total)) {
            if (k < itens.length - 1) { e.preventDefault(); setCaret(itens[k + 1], 0); scrollIntoViewIfNeeded(itens[k + 1]); }
        }
    });

    root.addEventListener('blur', (e) => {
        if (editableOf(e.target)) setTimeout(() => { if (!activeEditable()) closeAc(); }, 150);
    }, true);

    // Arrastar na navegação reordena (soltar no "Fecho e assinaturas" leva para o fim).
    let arrastada = null;
    root.addEventListener('dragstart', (e) => {
        const it = e.target.closest && e.target.closest('[data-nav-clause]');
        if (!it) return;
        arrastada = it.dataset.navClause;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', arrastada);
    });
    root.addEventListener('dragover', (e) => {
        if (!arrastada) return;
        const it = e.target.closest('[data-nav-clause], [data-nav-drop-end]');
        $$('.drop-before, .drop-after').forEach((x) => x.classList.remove('drop-before', 'drop-after'));
        if (!it) return;
        e.preventDefault();
        if (it.hasAttribute('data-nav-drop-end')) { it.classList.add('drop-before'); return; }
        const r = it.getBoundingClientRect();
        it.classList.add(e.clientY < r.top + r.height / 2 ? 'drop-before' : 'drop-after');
    });
    root.addEventListener('drop', (e) => {
        if (!arrastada) return;
        e.preventDefault();
        const it = e.target.closest('[data-nav-clause], [data-nav-drop-end]');
        const uid = arrastada;
        arrastada = null;
        $$('.drop-before, .drop-after').forEach((x) => x.classList.remove('drop-before', 'drop-after'));
        if (!it) return;
        if (it.hasAttribute('data-nav-drop-end')) { moveClause(uid, S.doc.clauses.length - 1); return; }
        const de = clauseIndex(uid);
        let para = clauseIndex(it.dataset.navClause);
        const r = it.getBoundingClientRect();
        if (e.clientY >= r.top + r.height / 2) para += 1;
        if (para > de) para -= 1;
        moveClause(uid, para);
    });
    root.addEventListener('dragend', () => { arrastada = null; $$('.drop-before, .drop-after').forEach((x) => x.classList.remove('drop-before', 'drop-after')); });

    // O formulário escondido (Claude: "Salvar e analisar") salva antes de ir.
    const form = document.getElementById('ctForm');
    if (form) form.addEventListener('submit', (e) => {
        if (S.leaving) return;
        e.preventDefault();
        submitForm(form.querySelector('[data-next]').value || 'ai-review', '');
    });

    window.addEventListener('beforeunload', (e) => {
        if (S.leaving) return;
        if (S.dirty || S.saving) { e.preventDefault(); e.returnValue = ''; }
    });
    window.addEventListener('scroll', closeAc, true);
}

function highlightSearch() {
    const f = norm(S.navFilter);
    $$('.ce-item').forEach((el) => el.classList.toggle('ce-hit', !!f && norm(el.textContent).includes(f)));
}

/* ================================================================== */
/*  Início                                                             */
/* ================================================================== */

function start() {
    renderShell();
    renderRibbon();
    renderBanners();
    S.focus = (S.doc.clauses[0] || {}).uid || null;
    renderDoc();
    renderNav();
    renderStatus();
    renderPanel();
    wire();
    // Os valores com extenso e a conferência do texto como está agora.
    preview();
}

if (C) start();

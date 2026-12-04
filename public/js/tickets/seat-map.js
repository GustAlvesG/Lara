/*
 * Mapa de lugares dos Ingressos (mesas, bistrôs, camarotes) no Lara.
 *
 *   TicketSeatMap.viewer(container, opts)  — mostra o mapa com a situação dos
 *     lugares (emissão: escolher um lugar livre; ocupação: ver quem está em
 *     cada um). Busca o JSON em `opts.url` e recarrega a cada `refresh_after`.
 *     A mesa cativa (`captive`) também se escolhe no painel. Desde 04/12/2026
 *     o aviso vem no clique: "M1 é mesa cativa de Fulano" (confirm), salvo se
 *     `opts.isCaptiveOwner(seat)` disser que quem compra é o dono. O servidor
 *     avisa de novo ao vender.
 *   TicketSeatMap.captives                 — "cativas de quem compra" (Vender,
 *     Emitir, Vendidas por fora): `ownedBy(list, {title, name})` acha as
 *     cativas da matrícula ou do nome; `isOwner(seat, {title, name})` confere
 *     um lugar do mapa.
 *   TicketSeatMap.editor(root, layout)     — desenha o mapa: lugares (clicar,
 *     arrastar, grade) e áreas de orientação (palco, piscina, banheiros).
 *     Desde 04/12/2026: desfazer/refazer (Ctrl+Z / Ctrl+Y), guias que grudam
 *     o lugar na linha/coluna de outro ao arrastar, alinhar pelas bordas,
 *     espaço fixo entre lugares, encaixe ajustável e linhas de grade.
 *
 * SVG puro, sem biblioteca. As posições são nas unidades do mapa
 * (`width` × `height`); o lugar guarda o centro (x, y) e o tamanho (w, h); a
 * área, o canto superior esquerdo e o tamanho. As cores vêm dos tokens do
 * tema (`rgb(var(--ok))`), então o escuro acompanha.
 */
(function () {
    'use strict';

    const NS = 'http://www.w3.org/2000/svg';
    const tone = (name, alpha) => (alpha === undefined ? `rgb(var(--${name}))` : `rgb(var(--${name}) / ${alpha})`);

    const AREA_COLORS = {
        stage: ['grena', 'grena'],
        water: ['a-portaria-ink', 'a-portaria-ink'],
        green: ['ok', 'ok'],
        service: ['ink-3', 'ink-3'],
        warn: ['warn', 'warn'],
    };

    const STATUS_STYLE = {
        free: { fill: tone('ok-soft'), stroke: tone('ok'), text: tone('ok') },
        held: { fill: tone('warn-soft'), stroke: tone('warn'), text: tone('warn') },
        sold: { fill: tone('danger-soft'), stroke: tone('danger'), text: tone('danger') },
        unavailable: { fill: tone('subtle'), stroke: tone('line-strong'), text: tone('ink-3'), dash: '4 3' },
        captive: { fill: tone('a-info'), stroke: tone('a-info-ink'), text: tone('a-info-ink'), dash: '6 2' },
        selected: { fill: tone('grena'), stroke: tone('grena-hover'), text: '#fff' },
    };

    const STATUS_LABELS = {
        free: 'Livre',
        held: 'Reservado (aguardando pagamento)',
        sold: 'Vendido',
        unavailable: 'Indisponível',
        captive: 'Mesa cativa',
    };

    // Cor por categoria no editor, para ver de relance quais mesas são de qual tipo.
    const CATEGORY_TONES = ['a-reservas', 'a-portaria', 'a-externos', 'a-freela', 'a-placar', 'a-lara', 'a-info', 'a-compras'];

    function node(tag, attrs, style) {
        const el = document.createElementNS(NS, tag);
        Object.entries(attrs || {}).forEach(([k, v]) => v !== null && v !== undefined && el.setAttribute(k, v));
        Object.assign(el.style, style || {});
        return el;
    }

    function categoryTone(category, categories) {
        if (!category) return null;
        const i = categories.indexOf(category);
        return CATEGORY_TONES[(i < 0 ? 0 : i) % CATEGORY_TONES.length];
    }

    /** Desenha fundo, áreas e lugares. `seatStyle(seat)` decide as cores; `seatTitle(seat)` o texto ao passar o mouse. */
    function draw(svg, layout, opts) {
        svg.replaceChildren();
        svg.setAttribute('viewBox', `0 0 ${layout.width} ${layout.height}`);
        svg.setAttribute('role', 'img');

        svg.appendChild(node('rect', { x: 0, y: 0, width: layout.width, height: layout.height, rx: 8 }, { fill: tone('surface'), stroke: tone('line') }));

        if (layout.background_url) {
            const img = node('image', { x: 0, y: 0, width: layout.width, height: layout.height, preserveAspectRatio: 'xMidYMid meet' });
            img.setAttributeNS('http://www.w3.org/1999/xlink', 'href', layout.background_url);
            img.setAttribute('href', layout.background_url);
            svg.appendChild(img);
        }

        (layout.areas || []).forEach((area, index) => {
            const [fill, stroke] = AREA_COLORS[area.color] || AREA_COLORS.service;
            const g = node('g', { 'data-area': index }, { cursor: opts.areaCursor || 'default' });
            const shape = area.shape === 'ellipse'
                ? node('ellipse', { cx: area.x + area.w / 2, cy: area.y + area.h / 2, rx: area.w / 2, ry: area.h / 2 })
                : node('rect', { x: area.x, y: area.y, width: area.w, height: area.h, rx: 6 });
            Object.assign(shape.style, { fill: tone(fill, 0.16), stroke: tone(stroke, 0.7), strokeWidth: 2 });
            if (opts.areaSelected && opts.areaSelected(index)) {
                Object.assign(shape.style, { stroke: tone('grena'), strokeWidth: 3, strokeDasharray: '6 4' });
            }
            g.appendChild(shape);
            if (area.label) {
                const size = Math.max(10, Math.min(28, area.h / 3, area.w / Math.max(4, area.label.length * 0.6)));
                const text = node('text', { x: area.x + area.w / 2, y: area.y + area.h / 2, 'text-anchor': 'middle', 'dominant-baseline': 'central' },
                    { fill: tone(stroke), fontSize: `${size}px`, fontWeight: 700, letterSpacing: '.04em', pointerEvents: 'none', textTransform: 'uppercase' });
                text.textContent = area.label;
                g.appendChild(text);
            }
            svg.appendChild(g);
        });

        (layout.seats || []).forEach((seat) => {
            const st = opts.seatStyle(seat);
            const g = node('g', { 'data-seat': seat.uid ?? seat.id, tabindex: st.focusable ? 0 : null }, { cursor: st.cursor || 'default' });
            const shape = seat.shape === 'circle'
                ? node('ellipse', { cx: seat.x, cy: seat.y, rx: seat.w / 2, ry: seat.h / 2 })
                : node('rect', { x: seat.x - seat.w / 2, y: seat.y - seat.h / 2, width: seat.w, height: seat.h, rx: seat.shape === 'square' ? 4 : 6 });
            Object.assign(shape.style, { fill: st.fill, stroke: st.stroke, strokeWidth: st.strokeWidth || 2, strokeDasharray: st.dash || '' });
            g.appendChild(shape);

            const size = Math.max(8, Math.min(18, Math.min(seat.w, seat.h) * 0.36));
            const text = node('text', { x: seat.x, y: seat.y, 'text-anchor': 'middle', 'dominant-baseline': 'central' },
                { fill: st.text, fontSize: `${size}px`, fontWeight: 700, pointerEvents: 'none' });
            text.textContent = seat.label;
            g.appendChild(text);

            if (st.badge) {
                const badge = node('text', { x: seat.x + seat.w / 2, y: seat.y - seat.h / 2, 'text-anchor': 'middle', 'dominant-baseline': 'central' },
                    { fill: tone('ink-2'), fontSize: '11px', pointerEvents: 'none' });
                badge.textContent = st.badge;
                g.appendChild(badge);
            }

            const title = node('title');
            title.textContent = opts.seatTitle ? opts.seatTitle(seat) : seat.label;
            g.appendChild(title);
            svg.appendChild(g);
        });
    }

    // "bloqueado no site até 20/12/2026 18:00" (o período vem como no campo datetime-local).
    const BLOCK_TEXT = { total: 'bloqueado (ninguém vende)', online: 'bloqueado no site (só O Lara vende)', local: 'bloqueado no Lara (só o site vende)' };
    function blockText(seat) {
        const when = (v) => (v ? new Date(v).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : null);
        return [BLOCK_TEXT[seat.block_mode] || 'bloqueado', seat.block_from ? `de ${when(seat.block_from)}` : null, seat.block_until ? `até ${when(seat.block_until)}` : null].filter(Boolean).join(' ');
    }

    function seatDescription(seat) {
        return [seat.label, seat.places ? `${seat.places} lugar${seat.places > 1 ? 'es' : ''}` : null, seat.category].filter(Boolean).join(' · ');
    }

    /** Zoom: muda a largura do SVG dentro do contêiner com rolagem. */
    function zoomControls(root, svg) {
        let zoom = 1;
        const apply = () => { svg.style.width = `${Math.round(zoom * 100)}%`; };
        root.querySelectorAll('[data-zoom]').forEach((btn) => btn.addEventListener('click', () => {
            const step = btn.dataset.zoom;
            zoom = step === 'reset' ? 1 : Math.max(0.5, Math.min(4, zoom + (step === 'in' ? 0.25 : -0.25)));
            apply();
        }));
        apply();
    }

    /* ------------------------------------------------------------ mesa cativa */

    // Nome sem acento, maiúscula nem espaço a mais: "José  Lima" = "jose lima".
    const normName = (s) => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
    // A mesma matrícula, sem zeros à esquerda (TicketSeat::sameTitle).
    const normTitle = (t) => String(t || '').trim().replace(/^0+/, '');
    const sameTitle = (a, b) => normTitle(a) !== '' && normTitle(a) === normTitle(b);
    // O nome digitado bate com o da cativa (um contém o outro, 3+ letras).
    const sameName = (typed, owner) => {
        const a = normName(typed);
        const b = normName(owner);
        return a.length >= 3 && b !== '' && (a === b || b.includes(a) || a.includes(b));
    };

    const captives = {
        normName,
        sameTitle,
        /** Quem compra é o dono? Sócio pela matrícula; não sócio pelo nome. */
        isOwner(seat, who) {
            if (seat.captive_title) return sameTitle(seat.captive_title, who.title);
            return !!seat.captive_name && !who.title && normName(seat.captive_name) === normName(who.name);
        },
        /** As cativas da matrícula (sócio) ou do nome (não sócio, ou sócio sem matrícula à mão). */
        ownedBy(list, who) {
            return (list || []).filter((c) => (who.title && c.title ? sameTitle(c.title, who.title) : false)
                || (!who.title && sameName(who.name, c.name)));
        },
    };

    function captiveQuestion(seat, data) {
        const owner = seat.captive_owner || 'outra pessoa';
        const until = data && data.captive_release_at && new Date(data.captive_release_at) > new Date()
            ? ` até ${new Date(data.captive_release_at).toLocaleDateString('pt-BR')}` : '';
        const ask = seat.captive_title
            ? 'Só escolha se quem compra é desse título ou se a venda para outra pessoa está combinada.'
            : 'Só escolha se quem compra é essa pessoa.';
        return `${seat.label} é mesa cativa de ${owner}${until}.\n\n${ask}\n\nEscolher esta mesa?`;
    }

    /* ------------------------------------------------------------------ viewer */

    function viewer(container, opts) {
        const svg = container.querySelector('svg[data-map]');
        const status = container.querySelector('[data-map-status]');
        let data = null;
        let selected = opts.selectedId ? Number(opts.selectedId) : null;
        let timer = null;

        zoomControls(container, svg);

        const pickable = (seat) => opts.mode === 'pick'
            && (seat.id === opts.currentSeatId
                || ((seat.status === 'free' || seat.status === 'captive') && (!opts.typeId || seat.type_id === Number(opts.typeId))));

        const render = () => {
            const typeNames = Object.fromEntries((data.types || []).map((t) => [t.id, t.name]));
            draw(svg, data, {
                seatStyle: (seat) => {
                    const isSel = seat.id === selected;
                    const base = STATUS_STYLE[isSel ? 'selected' : (seat.id === opts.currentSeatId ? 'free' : seat.status)] || STATUS_STYLE.unavailable;
                    const clickable = pickable(seat) || (opts.mode === 'view' && seat.order_id && opts.orderUrl);
                    return { ...base, cursor: clickable ? 'pointer' : 'not-allowed', focusable: clickable, strokeWidth: isSel ? 3 : 2 };
                },
                seatTitle: (seat) => {
                    const parts = [seatDescription(seat), seat.type_id ? typeNames[seat.type_id] : null, STATUS_LABELS[seat.status]];
                    if (seat.holder_name) parts.push(`${seat.holder_name} (pedido #${seat.order_id})`);
                    if (seat.external) parts.push(`vendida por fora: ${seat.external.name} (${seat.external.member ? 'sócio' : 'não sócio'})${seat.external.note ? ` — ${seat.external.note}` : ''}`);
                    if (seat.block) parts.push(seat.block);
                    if (seat.captive_owner) parts.push(`cativa de ${seat.captive_owner}`);
                    if (seat.active === false) parts.push('desativado');
                    return parts.filter(Boolean).join(' · ');
                },
            });
            if (status) {
                const count = (s) => data.seats.filter((seat) => seat.status === s).length;
                const captive = count('captive') ? ` · ${count('captive')} cativa(s)` : '';
                status.textContent = `${count('free')} livre(s)${captive} · ${count('held')} reservado(s) · ${count('sold')} vendido(s) · atualizado às ${new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
            }
        };

        const load = () => fetch(opts.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
            .then((json) => {
                data = json;
                // O lugar escolhido foi pego por outra pessoa enquanto a tela estava aberta.
                const mine = data.seats.find((s) => s.id === selected);
                if (selected && mine && !pickable(mine) && opts.mode === 'pick') {
                    selected = null;
                    opts.onPick && opts.onPick(null, data, 'taken');
                }
                render();
            })
            .catch(() => { if (status) status.textContent = 'Não foi possível carregar o mapa agora.'; })
            .finally(() => {
                clearTimeout(timer);
                const wait = ((data && data.refresh_after) || 15) * 1000;
                timer = setTimeout(() => (document.hidden ? (timer = setTimeout(load, wait)) : load()), wait);
            });

        const choose = (target) => {
            const g = target.closest('[data-seat]');
            if (!g || !data) return;
            const seat = data.seats.find((s) => String(s.id) === g.dataset.seat);
            if (!seat) return;
            if (opts.mode === 'view') {
                if (seat.order_id && opts.orderUrl) window.location.href = opts.orderUrl.replace('__ID__', seat.order_id);
                return;
            }
            if (!pickable(seat)) return;
            if (seat.status === 'captive' && seat.id !== opts.currentSeatId && seat.id !== selected
                && !(opts.isCaptiveOwner && opts.isCaptiveOwner(seat))
                && !window.confirm(captiveQuestion(seat, data))) return;
            selected = seat.id;
            render();
            opts.onPick && opts.onPick(seat, data);
        };

        svg.addEventListener('click', (e) => choose(e.target));
        svg.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(e.target); } });

        load();

        return {
            reload: load,
            setType(typeId) { opts.typeId = typeId; if (data) render(); },
            destroy() { clearTimeout(timer); },
        };
    }

    /* ------------------------------------------------------------------ editor */

    function editor(root, layout) {
        const svg = root.querySelector('svg[data-map]');
        const form = root.querySelector('form[data-layout-form]');
        const field = form.querySelector('input[name="layout"]');
        const panel = root.querySelector('[data-props]');
        const info = root.querySelector('[data-editor-status]');
        const q = (sel) => root.querySelector(sel);

        let uid = 0;
        const seats = (layout.seats || []).map((s) => ({ ...s, uid: ++uid }));
        const areas = (layout.areas || []).map((a) => ({ ...a, uid: ++uid }));
        const W = layout.width;
        const H = layout.height;
        let tool = 'select';
        let selection = { kind: null, uids: new Set() };
        let drag = null;
        let dirty = false;
        let step = 5; // encaixe (unidades do mapa)
        let showGrid = false;

        zoomControls(root, svg);

        const clamp = (v, min, max) => Math.max(min, Math.min(max, Math.round(v)));
        const snap = (v) => Math.round(v / step) * step;

        /*
         * Desfazer / refazer (Ctrl+Z, Ctrl+Y ou Ctrl+Shift+Z). Cada mudança
         * guarda antes uma foto do desenho (`checkpoint`). Mudanças seguidas da
         * mesma coisa (setas, digitar no mesmo campo) viram um passo só.
         */
        const HISTORY_LIMIT = 100;
        const COALESCE_MS = 1200;
        const undoStack = [];
        const redoStack = [];
        let lastCheckpoint = null;
        const snapshot = () => JSON.stringify({ seats, areas });
        const saved = { state: null };

        function checkpoint(key) {
            const now = Date.now();
            if (key && lastCheckpoint && lastCheckpoint.key === key && now - lastCheckpoint.at < COALESCE_MS) {
                lastCheckpoint.at = now;
                return;
            }
            undoStack.push(snapshot());
            if (undoStack.length > HISTORY_LIMIT) undoStack.shift();
            redoStack.length = 0;
            lastCheckpoint = key ? { key, at: now } : null;
        }

        function travel(from, to) {
            if (!from.length) return;
            to.push(snapshot());
            const state = JSON.parse(from.pop());
            seats.splice(0, seats.length, ...state.seats);
            areas.splice(0, areas.length, ...state.areas);
            const pool = selection.kind === 'area' ? areas : seats;
            const uids = new Set([...selection.uids].filter((id) => pool.some((it) => it.uid === id)));
            selection = uids.size ? { kind: selection.kind, uids } : { kind: null, uids: new Set() };
            lastCheckpoint = null;
            drag = null;
            dirty = snapshot() !== saved.state;
            render();
        }
        const undo = () => travel(undoStack, redoStack);
        const redo = () => travel(redoStack, undoStack);

        /*
         * Guias de alinhamento: perto (GUIDE_RANGE) do centro de outro lugar,
         * o lugar gruda na mesma linha/coluna e a guia aparece tracejada.
         * Alt segurado desliga.
         */
        const GUIDE_RANGE = 8;
        function guideFor(x, y, ignore) {
            let best = { x: null, y: null, dx: GUIDE_RANGE + 1, dy: GUIDE_RANGE + 1 };
            seats.forEach((s) => {
                if (ignore.has(s.uid)) return;
                const dx = Math.abs(s.x - x);
                const dy = Math.abs(s.y - y);
                if (dx <= GUIDE_RANGE && dx < best.dx) best = { ...best, x: s.x, dx };
                if (dy <= GUIDE_RANGE && dy < best.dy) best = { ...best, y: s.y, dy };
            });
            return { x: best.x, y: best.y };
        }
        const point = (e) => {
            const pt = svg.createSVGPoint();
            pt.x = e.clientX;
            pt.y = e.clientY;
            return pt.matrixTransform(svg.getScreenCTM().inverse());
        };
        const categories = () => [...new Set(seats.map((s) => s.category).filter(Boolean))].sort();
        const selectedSeats = () => (selection.kind === 'seat' ? seats.filter((s) => selection.uids.has(s.uid)) : []);
        const selectedArea = () => (selection.kind === 'area' ? areas.find((a) => selection.uids.has(a.uid)) : null);
        const touch = () => { dirty = true; render(); };

        const defaults = () => ({
            prefix: (q('[data-new="prefix"]').value || '').trim(),
            category: (q('[data-new="category"]').value || '').trim() || null,
            shape: q('[data-new="shape"]').value || 'circle',
            w: clamp(Number(q('[data-new="w"]').value) || 40, 10, 1000),
            h: clamp(Number(q('[data-new="h"]').value) || 40, 10, 1000),
            places: Number(q('[data-new="places"]').value) || null,
        });

        // Próximo número do prefixo: M1, M2… continua do maior que já existe.
        const nextNumber = (prefix) => {
            const re = new RegExp(`^${prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(\\d+)$`, 'i');
            return seats.reduce((max, s) => { const m = String(s.label).match(re); return m ? Math.max(max, Number(m[1])) : max; }, 0) + 1;
        };

        const addSeat = (x, y, d, label) => {
            const seat = { uid: ++uid, id: null, label, category: d.category, shape: d.shape, x: clamp(x, 0, W), y: clamp(y, 0, H), w: d.w, h: d.h, places: d.places, active: true, locked: false };
            seats.push(seat);
            return seat;
        };

        const setTool = (name) => {
            tool = name;
            root.querySelectorAll('[data-tool]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.tool === name)));
            svg.style.cursor = name === 'select' ? 'default' : 'crosshair';
            q('[data-tool-help]').textContent = {
                select: 'Clique para selecionar (Shift soma), arraste para mover, arraste no vazio para selecionar vários (Ctrl+A: todos). Perto de outro lugar ele gruda na mesma linha ou coluna (Alt solta). Setas movem; Delete apaga; Ctrl+Z desfaz.',
                seat: 'Clique no mapa para pôr um lugar com o próximo rótulo; perto de outro, ele entra na mesma linha ou coluna. Continua na ferramenta até trocar.',
                area: 'Arraste no mapa para desenhar a área (palco, piscina, banheiros). Depois dê o nome ao lado.',
                grid: 'Clique no mapa onde fica o primeiro lugar da grade (canto superior esquerdo).',
            }[name];
        };

        function render() {
            const cats = categories();
            draw(svg, { width: W, height: H, background_url: layout.background_url, areas, seats }, {
                areaCursor: tool === 'select' ? 'move' : 'crosshair',
                areaSelected: (index) => selection.kind === 'area' && selection.uids.has(areas[index].uid),
                seatStyle: (seat) => {
                    const sel = selection.kind === 'seat' && selection.uids.has(seat.uid);
                    const t = categoryTone(seat.category, cats);
                    return {
                        fill: sel ? tone('grena') : (t ? tone(t) : tone('surface')),
                        stroke: sel ? tone('grena-hover') : (t ? tone(`${t}-ink`) : tone('ink-2')),
                        text: sel ? '#fff' : (t ? tone(`${t}-ink`) : tone('ink')),
                        dash: seat.active ? '' : '4 3',
                        strokeWidth: sel ? 3 : 2,
                        cursor: tool === 'select' ? 'move' : 'crosshair',
                        badge: [seat.locked ? '🔒' : '', seat.captive_owner ? '★' : '', seat.block_mode ? '⛔' : ''].join('') || null,
                    };
                },
                seatTitle: (seat) => [seatDescription(seat), seat.active ? null : 'desativado', seat.locked ? 'já teve ingresso: rótulo e categoria travados' : null, seat.captive_owner ? `mesa cativa de ${seat.captive_owner}` : null, seat.block_mode ? blockText(seat) : null].filter(Boolean).join(' · '),
            });
            if (showGrid) {
                // Linhas de grade atrás das áreas e dos lugares.
                const gap = step >= 10 ? step : 50;
                const first = svg.querySelector('[data-area], [data-seat]');
                const g = node('g', { 'aria-hidden': 'true' }, { pointerEvents: 'none' });
                for (let x = gap; x < W; x += gap) g.appendChild(node('line', { x1: x, y1: 0, x2: x, y2: H }, { stroke: tone('line-strong', x % (gap * 5) === 0 ? 0.9 : 0.45), strokeWidth: 1 }));
                for (let y = gap; y < H; y += gap) g.appendChild(node('line', { x1: 0, y1: y, x2: W, y2: y }, { stroke: tone('line-strong', y % (gap * 5) === 0 ? 0.9 : 0.45), strokeWidth: 1 }));
                svg.insertBefore(g, first);
            }
            if (drag && drag.guides) {
                const style = { stroke: tone('grena'), strokeWidth: 1.5, strokeDasharray: '6 4', pointerEvents: 'none' };
                if (drag.guides.x !== null) svg.appendChild(node('line', { x1: drag.guides.x, y1: 0, x2: drag.guides.x, y2: H }, style));
                if (drag.guides.y !== null) svg.appendChild(node('line', { x1: 0, y1: drag.guides.y, x2: W, y2: drag.guides.y }, style));
            }
            if (drag && drag.band) {
                const b = drag.band;
                svg.appendChild(node('rect', { x: Math.min(b.x0, b.x1), y: Math.min(b.y0, b.y1), width: Math.abs(b.x1 - b.x0), height: Math.abs(b.y1 - b.y0) },
                    { fill: tone('grena', 0.08), stroke: tone('grena'), strokeDasharray: '4 3' }));
            }
            if (drag && drag.newArea) {
                const a = drag.newArea;
                svg.appendChild(node('rect', { x: Math.min(a.x0, a.x1), y: Math.min(a.y0, a.y1), width: Math.abs(a.x1 - a.x0), height: Math.abs(a.y1 - a.y0), rx: 6 },
                    { fill: tone('ink-3', 0.12), stroke: tone('ink-3'), strokeDasharray: '6 4' }));
            }
            renderPanel();
            const active = seats.filter((s) => s.active).length;
            info.textContent = `${seats.length} lugar(es) (${active} ativo(s)) · ${areas.length} área(s)` + (dirty ? ' · alterações não salvas' : '');
            info.classList.toggle('text-warn', dirty);
            root.querySelectorAll('[data-history]').forEach((b) => {
                b.disabled = (b.dataset.history === 'undo' ? undoStack : redoStack).length === 0;
            });
        }

        /* Painel de propriedades da seleção. */
        function renderPanel() {
            const list = selectedSeats();
            const area = selectedArea();
            const show = (name) => panel.querySelectorAll('[data-for]').forEach((el) => {
                el.style.display = el.dataset.for === name ? '' : 'none';
            });

            if (area) {
                show('area');
                setField('area-label', area.label || '');
                setField('area-shape', area.shape || 'rect');
                setField('area-color', area.color || 'service');
                setField('area-w', area.w);
                setField('area-h', area.h);
                return;
            }
            if (list.length === 0) {
                show('none');
                return;
            }

            show('seat');
            const one = list.length === 1 ? list[0] : null;
            const same = (key) => (list.every((s) => s[key] === list[0][key]) ? list[0][key] : '');
            const locked = list.some((s) => s.locked);
            panel.querySelector('[data-seat-count]').textContent = one ? `Lugar ${one.label}` : `${list.length} lugares selecionados`;
            setField('seat-label', one ? one.label : '', !one || one.locked);
            setField('seat-category', same('category') ?? '', locked);
            setField('seat-shape', same('shape') || '');
            setField('seat-w', same('w'));
            setField('seat-h', same('h'));
            setField('seat-places', same('places') ?? '');
            const act = panel.querySelector('[data-prop="seat-active"]');
            act.checked = list.every((s) => s.active);
            act.indeterminate = !act.checked && list.some((s) => s.active);
            setField('seat-block_mode', same('block_mode') || '');
            setField('seat-block_from', same('block_from') || '');
            setField('seat-block_until', same('block_until') || '');
            const blocked = list.some((s) => s.block_mode);
            panel.querySelectorAll('[data-block-period]').forEach((el) => { el.style.display = blocked ? '' : 'none'; });
            panel.querySelector('[data-locked-note]').style.display = locked ? '' : 'none';
            panel.querySelectorAll('[data-align], [data-distribute]').forEach((b) => { b.disabled = list.length < 2; });
        }

        function setField(name, value, disabled) {
            const el = panel.querySelector(`[data-prop="${name}"]`);
            if (document.activeElement !== el) el.value = value ?? '';
            el.disabled = !!disabled;
        }

        panel.addEventListener('input', (e) => {
            const prop = e.target.dataset.prop;
            if (!prop) return;
            checkpoint(`prop:${prop}:${[...selection.uids].join(',')}`);
            const value = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
            const area = selectedArea();
            if (area && prop.startsWith('area-')) {
                const key = prop.slice(5);
                area[key] = ['w', 'h'].includes(key) ? clamp(Number(value) || 10, 10, key === 'w' ? W : H) : value;
                return touch();
            }
            const list = selectedSeats();
            if (!list.length || !prop.startsWith('seat-')) return;
            const key = prop.slice(5);
            list.forEach((s) => {
                if (s.locked && (key === 'label' || key === 'category')) return;
                if (key === 'w' || key === 'h') s[key] = clamp(Number(value) || 10, 10, 1000);
                else if (key === 'places') s.places = value === '' ? null : clamp(Number(value), 1, 255);
                else if (key === 'category') s.category = value.trim() || null;
                else if (key === 'label') s.label = value.trim();
                else s[key] = value;
            });
            touch();
        });

        panel.addEventListener('click', (e) => {
            const btn = e.target.closest('button');
            if (!btn) return;
            if (btn.dataset.remove !== undefined) removeSelection();
            if (btn.dataset.align) {
                checkpoint();
                align(selectedSeats(), btn.dataset.align);
                touch();
            }
            if (btn.dataset.distribute) {
                checkpoint();
                distribute(selectedSeats(), btn.dataset.distribute === 'row' ? 'x' : 'y');
                touch();
            }
        });

        /*
         * Alinhar pelas bordas da seleção (o lugar guarda o centro, então a
         * borda é centro ± metade do tamanho): esquerda, centro, direita na
         * coluna; topo, meio, base na fileira.
         */
        function align(list, how) {
            const [key, size] = ['left', 'center-x', 'right'].includes(how) ? ['x', 'w'] : ['y', 'h'];
            const max = key === 'x' ? W : H;
            const lo = Math.min(...list.map((s) => s[key] - s[size] / 2));
            const hi = Math.max(...list.map((s) => s[key] + s[size] / 2));
            list.forEach((s) => {
                const target = { left: lo + s.w / 2, right: hi - s.w / 2, top: lo + s.h / 2, bottom: hi - s.h / 2 }[how] ?? (lo + hi) / 2;
                s[key] = clamp(target, 0, max);
            });
        }

        /*
         * Espaçar na fileira (x) ou na coluna (y). Com "Espaço entre lugares"
         * preenchido, cada lugar fica a essa distância (de borda a borda) do
         * anterior, a partir do primeiro; vazio, os centros ficam a distâncias
         * iguais entre o primeiro e o último.
         */
        function distribute(list, key) {
            const size = key === 'x' ? 'w' : 'h';
            const max = key === 'x' ? W : H;
            const sorted = [...list].sort((a, b) => a[key] - b[key]);
            const raw = q('[data-gap]')?.value;
            if (raw !== undefined && raw !== '') {
                const gap = Math.max(0, Number(raw) || 0);
                let edge = sorted[0][key] + sorted[0][size] / 2;
                sorted.slice(1).forEach((s) => {
                    s[key] = clamp(edge + gap + s[size] / 2, 0, max);
                    edge = s[key] + s[size] / 2;
                });
                return;
            }
            const first = sorted[0][key];
            const span = (sorted[sorted.length - 1][key] - first) / Math.max(1, sorted.length - 1);
            sorted.forEach((s, i) => { s[key] = Math.round(first + span * i); });
        }

        function removeSelection() {
            if (!selection.kind) return;
            checkpoint();
            if (selection.kind === 'area') {
                const keep = areas.filter((a) => !selection.uids.has(a.uid));
                areas.splice(0, areas.length, ...keep);
            } else {
                const blocked = selectedSeats().filter((s) => s.locked);
                if (blocked.length) {
                    window.alert(`Os lugares ${blocked.map((s) => s.label).join(', ')} já tiveram ingresso: desative em vez de apagar.`);
                }
                const keep = seats.filter((s) => !selection.uids.has(s.uid) || s.locked);
                seats.splice(0, seats.length, ...keep);
            }
            selection = { kind: null, uids: new Set() };
            touch();
        }

        /* Ponteiro no mapa. */
        svg.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            const p = point(e);
            const seatEl = e.target.closest('[data-seat]');
            const areaEl = e.target.closest('[data-area]');
            svg.setPointerCapture(e.pointerId);

            if (tool === 'seat') {
                const d = defaults();
                checkpoint();
                // Perto de outro lugar, entra na mesma linha/coluna.
                const g = e.altKey ? { x: null, y: null } : guideFor(snap(p.x), snap(p.y), new Set());
                const seat = addSeat(g.x ?? snap(p.x), g.y ?? snap(p.y), d, `${d.prefix}${nextNumber(d.prefix)}`);
                selection = { kind: 'seat', uids: new Set([seat.uid]) };
                return touch();
            }

            if (tool === 'grid') {
                const d = defaults();
                const rows = clamp(Number(q('[data-grid="rows"]').value) || 1, 1, 50);
                const cols = clamp(Number(q('[data-grid="cols"]').value) || 1, 1, 50);
                const gx = clamp(Number(q('[data-grid="gap-x"]').value) || 20, 0, 500) + d.w;
                const gy = clamp(Number(q('[data-grid="gap-y"]').value) || 20, 0, 500) + d.h;
                let n = nextNumber(d.prefix);
                const added = [];
                checkpoint();
                for (let r = 0; r < rows; r++) {
                    for (let c = 0; c < cols; c++) {
                        const x = snap(p.x) + d.w / 2 + c * gx;
                        const y = snap(p.y) + d.h / 2 + r * gy;
                        if (x <= W && y <= H) added.push(addSeat(x, y, d, `${d.prefix}${n++}`).uid);
                    }
                }
                selection = { kind: 'seat', uids: new Set(added) };
                setTool('select');
                return touch();
            }

            if (tool === 'area') {
                drag = { newArea: { x0: snap(p.x), y0: snap(p.y), x1: snap(p.x), y1: snap(p.y) } };
                return render();
            }

            // Selecionar / mover.
            if (seatEl || areaEl) {
                const kind = seatEl ? 'seat' : 'area';
                const id = seatEl ? Number(seatEl.dataset.seat) : areas[Number(areaEl.dataset.area)].uid;
                if (selection.kind !== kind || !selection.uids.has(id)) {
                    selection = e.shiftKey && selection.kind === kind && kind === 'seat'
                        ? { kind, uids: new Set([...selection.uids, id]) }
                        : { kind, uids: new Set([id]) };
                } else if (e.shiftKey && kind === 'seat') {
                    selection.uids.delete(id);
                }
                const items = kind === 'seat' ? selectedSeats() : areas.filter((a) => selection.uids.has(a.uid));
                // O lugar clicado é a referência das guias de alinhamento.
                const anchor = kind === 'seat' ? items.find((it) => it.uid === id) : null;
                drag = { move: true, x: p.x, y: p.y, start: items.map((it) => [it, it.x, it.y]), moved: false, anchor: anchor ? [anchor.x, anchor.y] : null, ignore: new Set(items.map((it) => it.uid)) };
                return render();
            }

            if (!e.shiftKey) selection = { kind: null, uids: new Set() };
            drag = { band: { x0: p.x, y0: p.y, x1: p.x, y1: p.y } };
            render();
        });

        svg.addEventListener('pointermove', (e) => {
            if (!drag) return;
            const p = point(e);
            if (drag.move) {
                let dx = snap(p.x - drag.x);
                let dy = snap(p.y - drag.y);
                if (dx === 0 && dy === 0 && !drag.moved) return;
                if (!drag.moved) checkpoint();
                drag.moved = true;
                drag.guides = null;
                if (drag.anchor && !e.altKey) {
                    const g = guideFor(drag.anchor[0] + dx, drag.anchor[1] + dy, drag.ignore);
                    if (g.x !== null) dx = g.x - drag.anchor[0];
                    if (g.y !== null) dy = g.y - drag.anchor[1];
                    drag.guides = g;
                }
                drag.start.forEach(([it, x0, y0]) => {
                    it.x = clamp(x0 + dx, 0, W);
                    it.y = clamp(y0 + dy, 0, H);
                });
                dirty = true;
            } else if (drag.band) {
                drag.band.x1 = p.x;
                drag.band.y1 = p.y;
            } else if (drag.newArea) {
                drag.newArea.x1 = clamp(snap(p.x), 0, W);
                drag.newArea.y1 = clamp(snap(p.y), 0, H);
            }
            render();
        });

        const finish = () => {
            if (!drag) return;
            if (drag.band) {
                const b = drag.band;
                const [x0, x1] = [Math.min(b.x0, b.x1), Math.max(b.x0, b.x1)];
                const [y0, y1] = [Math.min(b.y0, b.y1), Math.max(b.y0, b.y1)];
                const inside = seats.filter((s) => s.x >= x0 && s.x <= x1 && s.y >= y0 && s.y <= y1).map((s) => s.uid);
                if (inside.length) selection = { kind: 'seat', uids: new Set([...(selection.kind === 'seat' ? selection.uids : []), ...inside]) };
            }
            if (drag.newArea) {
                const a = drag.newArea;
                let [x, y, w, h] = [Math.min(a.x0, a.x1), Math.min(a.y0, a.y1), Math.abs(a.x1 - a.x0), Math.abs(a.y1 - a.y0)];
                if (w < 10 || h < 10) { w = 160; h = 80; }
                const area = { uid: ++uid, label: '', shape: 'rect', x: clamp(x, 0, W), y: clamp(y, 0, H), w: clamp(w, 10, W), h: clamp(h, 10, H), color: 'service' };
                checkpoint();
                areas.push(area);
                selection = { kind: 'area', uids: new Set([area.uid]) };
                setTool('select');
                dirty = true;
                drag = null;
                render();
                panel.querySelector('[data-prop="area-label"]').focus();
                return;
            }
            drag = null;
            render();
        };
        svg.addEventListener('pointerup', finish);
        svg.addEventListener('pointercancel', finish);

        document.addEventListener('keydown', (e) => {
            // Digitando num campo, as teclas são do campo (Ctrl+Z desfaz o texto).
            const typing = document.activeElement;
            if (typing && (['SELECT', 'TEXTAREA'].includes(typing.tagName) || (typing.tagName === 'INPUT' && !['checkbox', 'radio', 'button'].includes(typing.type)))) return;
            // Só com o foco no editor (ou em lugar nenhum): Ctrl+A/Z no resto da página seguem normais.
            const focus = document.activeElement;
            if (focus && focus !== document.body && !root.contains(focus)) return;
            const mod = e.ctrlKey || e.metaKey;
            const key = e.key.toLowerCase();
            if (mod && key === 'z') { e.preventDefault(); return e.shiftKey ? redo() : undo(); }
            if (mod && key === 'y') { e.preventDefault(); return redo(); }
            if (mod && key === 'a') {
                e.preventDefault();
                selection = { kind: 'seat', uids: new Set(seats.map((s) => s.uid)) };
                return render();
            }
            if (e.key === 'Escape' && selection.kind) { selection = { kind: null, uids: new Set() }; return render(); }
            if (!selection.kind) return;
            if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); return removeSelection(); }
            const nudge = e.shiftKey ? 10 : 1;
            const delta = { ArrowLeft: [-nudge, 0], ArrowRight: [nudge, 0], ArrowUp: [0, -nudge], ArrowDown: [0, nudge] }[e.key];
            if (!delta) return;
            e.preventDefault();
            checkpoint('arrows');
            const items = selection.kind === 'seat' ? selectedSeats() : [selectedArea()];
            items.forEach((it) => { it.x = clamp(it.x + delta[0], 0, W); it.y = clamp(it.y + delta[1], 0, H); });
            touch();
        });

        root.querySelectorAll('[data-tool]').forEach((b) => b.addEventListener('click', () => setTool(b.dataset.tool)));
        root.querySelectorAll('[data-history]').forEach((b) => b.addEventListener('click', () => (b.dataset.history === 'undo' ? undo() : redo())));
        q('[data-snap]')?.addEventListener('change', (e) => { step = Math.max(1, Number(e.target.value) || 5); render(); });
        q('[data-show-grid]')?.addEventListener('change', (e) => { showGrid = e.target.checked; render(); });

        form.addEventListener('submit', () => {
            field.value = JSON.stringify({
                seats: seats.map(({ id, label, category, shape, x, y, w, h, places, active, block_mode, block_from, block_until }) => ({ id, label, category, shape, x, y, w, h, places, active, block_mode: block_mode || null, block_from: block_mode && block_from ? block_from : null, block_until: block_mode && block_until ? block_until : null })),
                areas: areas.map(({ label, shape, x, y, w, h, color }) => ({ label, shape, x, y, w, h, color })),
            });
            dirty = false;
            saved.state = snapshot();
        });
        window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

        saved.state = snapshot();
        setTool('select');
        render();
    }

    window.TicketSeatMap = { viewer, editor, captives, STATUS_LABELS };
})();

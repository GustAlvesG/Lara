/*
 * Ingressos › Vender (resources/views/tickets/counter/show.blade.php).
 *
 * Estado do carrinho no navegador; quem decide preço, lote, cupom e lugar é
 * o Lara (POST .../calcular, o mesmo cálculo do pedido, sem gravar). No envio,
 * os itens viram campos escondidos `items[i][...]`:
 *   - sócio: um item por pessoa do título com ingresso (`holder_ref`);
 *   - não sócio: um item por ingresso de entrada (`holder_name`, `holder_cpf`);
 *   - lugar marcado (mesa, bistrô…): `seat_id`, com quem compra de responsável.
 * Sem build: carregado por asset(), como o seat-map.js.
 */
(function () {
    const form = document.getElementById('counter-form');
    if (!form) return;

    const cfg = JSON.parse(document.getElementById('counter-config').textContent);
    const q = (sel, root = form) => root.querySelector(sel);
    const qa = (sel, root = form) => [...root.querySelectorAll(sel)];
    const csrf = q('input[name=_token]').value;
    const digits = (s) => String(s || '').replace(/\D/g, '');
    const money = (v) => 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const show = (el, on, display = 'flex') => {
        if (!el) return;
        el.classList.toggle('hidden', !on);
        if (display !== 'flex') el.classList.toggle(display, on);
        else el.classList.toggle('flex', on);
    };

    const types = Object.fromEntries(cfg.types.map((t) => [t.id, t]));
    const entryTypes = cfg.types.filter((t) => !t.seated);

    const state = {
        kind: null,
        title: null,
        people: [],
        qty: Object.fromEntries(entryTypes.map((t) => [t.id, 0])),
        holders: {},
        seats: [],
        quote: null,
        error: null,
        busy: false,
    };

    const el = {
        cpf: q('[data-buyer-cpf]'),
        status: q('[data-buyer-status]'),
        kind: q('[data-buyer-kind]'),
        titleBox: q('[data-title-choice]'),
        title: q('[data-member-title]'),
        guest: q('[data-guest-fields]'),
        name: q('[data-buyer-name]'),
        hint: q('[data-member-hint]'),
        people: q('[data-people]'),
        holdersBox: q('[data-holders-section]'),
        holders: q('[data-holders]'),
        lines: q('[data-quote-lines]'),
        total: q('[data-total]'),
        warnings: q('[data-warnings]'),
        error: q('[data-quote-error]'),
        coupon: q('[data-coupon]'),
        cash: q('[data-cash]'),
        received: q('[data-received]'),
        change: q('[data-change]'),
        submit: q('[data-submit]'),
        force: q('[data-force]'),
        fields: q('[data-items-fields]'),
        print: q('[data-print]'),
        picker: document.getElementById('seat-picker'),
        captiveBox: q('[data-captive-box]'),
    };

    const setStatus = (text, tone) => {
        el.status.textContent = text || '';
        el.status.className = 'text-sm ' + ({ ok: 'text-ok', danger: 'text-danger', warn: 'text-warn' }[tone] || 'text-ink-2');
    };

    /* ------------------------------------------------------------ comprador */

    let restore = cfg.old || null;

    async function searchBuyer(title) {
        const cpf = digits(el.cpf.value);
        if (cpf.length !== 11) {
            setStatus('Digite os 11 números do CPF.', 'danger');
            return;
        }
        setStatus('Buscando no cadastro do clube…');
        const url = new URL(cfg.urls.buyer, window.location.origin);
        url.searchParams.set('cpf', cpf);
        if (title) url.searchParams.set('matricula', title);
        let data = {};
        let ok = false;
        try {
            const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            ok = r.ok;
            data = await r.json();
        } catch (e) { /* cai no aviso abaixo */ }
        if (!ok) {
            setStatus(data.message || 'Não foi possível buscar agora. Tente de novo.', 'danger');
            return;
        }
        applyBuyer(data);
    }

    function applyBuyer(data) {
        state.people = [];
        state.kind = null;
        show(el.titleBox, false, 'block');

        if (data.titles) {
            el.title.innerHTML = '<option value="">Escolha…</option>' + data.titles.map((t) => `<option value="${esc(t)}">${esc(t)}</option>`).join('');
            show(el.titleBox, true, 'block');
            setStatus('Sócio em mais de um título: escolha a matrícula.', 'warn');
            render();
            return;
        }

        if (data.kind === cfg.member) {
            state.kind = cfg.member;
            state.title = data.title;
            el.title.innerHTML = `<option value="${esc(data.title)}" selected>${esc(data.title)}</option>`;
            const old = restore ? (restore.items || []).filter((i) => !i.seat_id) : [];
            state.people = data.people.map((p) => {
                const mine = old.find((i) => (i.holder_mask ? i.holder_mask === p.cpf : p.is_buyer));
                if (mine) old.splice(old.indexOf(mine), 1);
                return { ...p, typeId: mine ? Number(mine.type_id) : null };
            });
            setStatus(`Sócio: ${data.name} · matrícula ${data.title} · preço de sócio.`, 'ok');
        } else {
            state.kind = cfg.guest;
            state.title = null;
            el.title.innerHTML = '';
            setStatus(data.offline
                ? 'Cadastro do clube fora do ar: vendendo como não sócio (preço de não sócio).'
                : 'Não sócio · preço de não sócio. Preencha o nome.', data.offline ? 'warn' : 'ok');
            if (restore) restoreGuest();
            if (!el.name.value) setTimeout(() => el.name.focus(), 0);
        }
        restore = null;
        render();
        scheduleQuote();
    }

    function restoreGuest() {
        const buyerCpf = digits(el.cpf.value);
        (restore.items || []).filter((i) => !i.seat_id).forEach((item) => {
            const typeId = Number(item.type_id);
            if (!(typeId in state.qty)) return;
            const index = state.qty[typeId]++;
            const isBuyer = digits(item.holder_cpf) === buyerCpf;
            state.holders[`${typeId}:${index}`] = { name: isBuyer ? '' : (item.holder_name || ''), cpf: isBuyer ? '' : (item.holder_cpf || ''), isBuyer };
        });
    }

    el.cpf.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); searchBuyer(); }
    });
    el.cpf.addEventListener('input', () => {
        // CPF mudou: quem compra precisa ser buscado de novo.
        if (state.kind) { state.kind = null; state.people = []; render(); }
        if (digits(el.cpf.value).length === 11) searchBuyer();
    });
    q('[data-buyer-search]').addEventListener('click', () => searchBuyer());
    el.title.addEventListener('change', () => { if (el.title.value && !state.kind) searchBuyer(el.title.value); });

    /* ------------------------------------------------------------- ingressos */

    qa('[data-type-card]').forEach((card) => {
        const typeId = Number(card.dataset.typeCard);
        card.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-qty]');
            if (!btn) return;
            state.qty[typeId] = Math.max(0, (state.qty[typeId] || 0) + Number(btn.dataset.qty));
            renderHolders();
            render();
            scheduleQuote();
        });
    });

    // Não sócio: uma linha por ingresso de entrada; o que já foi digitado fica.
    function holderRows() {
        const rows = [];
        entryTypes.forEach((t) => {
            for (let i = 0; i < (state.qty[t.id] || 0); i++) {
                const key = `${t.id}:${i}`;
                state.holders[key] ??= { name: '', cpf: '', isBuyer: false };
                rows.push({ key, typeId: t.id, ...state.holders[key] });
            }
        });
        if (rows.length && !rows.some((r) => r.isBuyer) && !rows.some((r) => r.name || r.cpf)) {
            state.holders[rows[0].key].isBuyer = true;
            rows[0].isBuyer = true;
        }
        return rows;
    }

    function renderHolders() {
        const rows = state.kind === cfg.guest ? holderRows() : [];
        show(el.holdersBox, rows.length > 0);
        el.holders.innerHTML = rows.map((r, i) => `
            <div class="grid grid-cols-1 gap-2 rounded-xl border border-line p-3 sm:grid-cols-5 sm:items-end" data-holder="${r.key}">
                <p class="text-sm font-semibold text-ink sm:col-span-5">Ingresso ${i + 1} · ${esc(types[r.typeId].name)}
                    <label class="ml-3 inline-flex items-center gap-1 text-xs font-normal text-ink-2"><input type="checkbox" data-is-buyer ${r.isBuyer ? 'checked' : ''}> é quem compra</label></p>
                <label class="text-xs text-ink-2 sm:col-span-3">Nome<input class="mt-1 h-11 w-full rounded-xl border border-line-strong bg-surface px-3 text-ink" data-h-name value="${esc(r.name)}" ${r.isBuyer ? 'disabled placeholder="(o nome de quem compra)"' : ''}></label>
                <label class="text-xs text-ink-2 sm:col-span-2">CPF<input inputmode="numeric" class="mt-1 h-11 w-full rounded-xl border border-line-strong bg-surface px-3 font-mono text-ink" data-h-cpf value="${esc(r.cpf)}" ${r.isBuyer ? 'disabled placeholder="(o CPF de quem compra)"' : ''}></label>
            </div>`).join('');
    }

    el.holders.addEventListener('input', (e) => {
        const row = e.target.closest('[data-holder]');
        if (!row) return;
        const h = state.holders[row.dataset.holder];
        if (e.target.matches('[data-h-name]')) h.name = e.target.value;
        if (e.target.matches('[data-h-cpf]')) h.cpf = e.target.value;
        render();
        scheduleQuote();
    });
    el.holders.addEventListener('change', (e) => {
        if (!e.target.matches('[data-is-buyer]')) return;
        const key = e.target.closest('[data-holder]').dataset.holder;
        // Só um ingresso é de quem compra.
        Object.entries(state.holders).forEach(([k, h]) => { h.isBuyer = k === key && e.target.checked; });
        renderHolders();
        render();
        scheduleQuote();
    });

    // Sócio: para cada pessoa do título, o ingresso dela (ou nenhum).
    function renderPeople() {
        const member = state.kind === cfg.member;
        show(el.people, member);
        show(el.hint, member, 'block');
        if (!member) { el.people.innerHTML = ''; return; }
        const options = (selected) => '<option value="">Não leva ingresso</option>'
            + entryTypes.map((t) => `<option value="${t.id}" ${Number(selected) === t.id ? 'selected' : ''}>${esc(t.name)}</option>`).join('');
        el.people.innerHTML = state.people.map((p, i) => `
            <div class="grid grid-cols-1 gap-2 rounded-xl border border-line p-3 sm:grid-cols-2 sm:items-center" data-person="${i}">
                <div>
                    <p class="font-semibold text-ink">${esc(p.name)}</p>
                    <p class="text-xs text-ink-3">${esc(p.cpf)}${p.titular ? ' · titular' : ''}${p.is_buyer ? ' · quem compra' : ''}${p.has_ticket ? ' · <strong class="text-warn">já tem ingresso neste evento</strong>' : ''}</p>
                </div>
                <select class="h-11 w-full rounded-xl border border-line-strong bg-surface px-3 text-ink" data-person-type>${options(p.typeId)}</select>
            </div>`).join('');
    }

    el.people.addEventListener('change', (e) => {
        if (!e.target.matches('[data-person-type]')) return;
        state.people[Number(e.target.closest('[data-person]').dataset.person)].typeId = Number(e.target.value) || null;
        render();
        scheduleQuote();
    });

    /* --------------------------------------------------------- lugar marcado */

    let viewer = null;
    const closePicker = () => {
        show(el.picker, false);
        if (viewer) { viewer.destroy(); viewer = null; }
    };

    function renderSeats() {
        qa('[data-type-card]').forEach((card) => {
            const box = q('[data-seat-chips]', card);
            if (!box) return;
            const typeId = Number(card.dataset.typeCard);
            // Na ordem das mesas (M1, M2… M10), não na ordem do clique.
            box.innerHTML = state.seats.filter((s) => s.typeId === typeId).sort((a, b) => String(a.label).localeCompare(String(b.label), 'pt-BR', { numeric: true, sensitivity: 'base' })).map((s) => `
                <span class="inline-flex items-center gap-1 rounded-full bg-grena-tint px-3 py-1 text-sm font-semibold text-ink">${esc(s.label)}
                    <button type="button" class="ml-1 text-ink-3 hover:text-danger" data-remove-seat="${s.seatId}" data-type="${typeId}" aria-label="Tirar ${esc(s.label)}">×</button></span>`).join('');
        });
    }

    form.addEventListener('click', (e) => {
        const remove = e.target.closest('[data-remove-seat]');
        if (remove) {
            state.seats = state.seats.filter((s) => !(s.seatId === Number(remove.dataset.removeSeat) && s.typeId === Number(remove.dataset.type)));
            renderSeats();
            render();
            scheduleQuote();
            return;
        }
        const pick = e.target.closest('[data-pick-seat]');
        if (!pick || !el.picker) return;
        const type = types[Number(pick.dataset.pickSeat)];
        closePicker();
        show(el.picker, true);
        q('[data-picker-title]', el.picker).textContent = '— ' + type.name;
        viewer = window.TicketSeatMap.viewer(document.getElementById('seat-picker-map'), {
            mode: 'pick',
            url: type.map_url,
            typeId: type.id,
            // Cativa de quem compra: sem o aviso no clique.
            isCaptiveOwner: (seat) => !!captiveTools && captiveTools.isOwner(seat, who()),
            onPick: (seat, data, why) => {
                if (!seat) {
                    if (why === 'taken') alert('Esse lugar acabou de ser reservado por outra pessoa. Escolha outro.');
                    return;
                }
                if (state.seats.some((s) => s.seatId === seat.id && s.typeId === type.id)) {
                    alert(`O lugar ${seat.label} já está nesta venda.`);
                    return;
                }
                state.seats.push({ typeId: type.id, seatId: seat.id, label: seat.label });
                closePicker();
                renderSeats();
                render();
                scheduleQuote();
            },
        });
        el.picker.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    q('[data-picker-close]')?.addEventListener('click', closePicker);

    /* ---------------------------------------------------------- itens e total */

    const buyerName = () => (el.name.value || '').trim();

    function items() {
        const list = [];
        const buyerCpf = digits(el.cpf.value);
        if (state.kind === cfg.member) {
            state.people.forEach((p) => { if (p.typeId) list.push({ type_id: p.typeId, holder_ref: p.ref }); });
        } else if (state.kind === cfg.guest) {
            holderRows().forEach((h) => list.push({
                type_id: h.typeId,
                holder_name: h.isBuyer ? buyerName() : h.name.trim(),
                holder_cpf: h.isBuyer ? buyerCpf : digits(h.cpf),
            }));
        }
        state.seats.forEach((s) => {
            const item = { type_id: s.typeId, seat_id: s.seatId };
            if (state.kind === cfg.guest) { item.holder_name = buyerName(); item.holder_cpf = buyerCpf; }
            list.push(item);
        });
        return list;
    }

    const payload = () => ({
        buyer_kind: state.kind,
        buyer_cpf: digits(el.cpf.value),
        member_title: state.title,
        buyer_name: buyerName(),
        items: items(),
        coupon_code: (el.coupon.value || '').trim(),
    });

    let timer = null;
    let seq = 0;
    function scheduleQuote() {
        clearTimeout(timer);
        timer = setTimeout(runQuote, 350);
    }

    async function runQuote() {
        const body = payload();
        if (!state.kind || body.items.length === 0) {
            state.quote = null;
            state.error = null;
            render();
            return;
        }
        const mine = ++seq;
        state.busy = true;
        render();
        let data = {};
        let ok = false;
        try {
            const r = await fetch(cfg.urls.quote, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(body),
            });
            ok = r.ok;
            data = await r.json();
        } catch (e) { /* aviso abaixo */ }
        if (mine !== seq) return;
        state.busy = false;
        state.quote = ok ? data : null;
        state.error = ok ? null : (data.message || 'Não foi possível calcular agora.');
        if (ok) {
            // Lugares que voltaram de um erro: o rótulo vem do cálculo.
            data.items.forEach((i) => {
                const seat = state.seats.find((s) => s.seatId === i.seat_id && s.typeId === i.type_id);
                if (seat && i.seat) seat.label = i.seat;
            });
            renderSeats();
        }
        render();
    }

    function holdersComplete() {
        if (state.kind !== cfg.guest) return true;
        if (buyerName().length < 3) return false;
        return holderRows().every((h) => h.isBuyer || (h.name.trim().length >= 3 && digits(h.cpf).length === 11));
    }

    const method = () => q('[data-method]:checked')?.value || '';

    /* ------------------------------------------------- mesas cativas (04/12/2026) */

    // Quem compra, para achar a cativa: sócio pela matrícula, não sócio pelo nome.
    const who = () => ({ title: state.kind === cfg.member ? state.title : null, name: state.kind === cfg.guest ? buyerName() : '' });
    const captiveTools = window.TicketSeatMap && window.TicketSeatMap.captives;

    function renderCaptives() {
        if (!el.captiveBox || !captiveTools) return;
        const mine = state.kind ? captiveTools.ownedBy(cfg.captives, who()) : [];
        show(el.captiveBox, mine.length > 0);
        if (!mine.length) { el.captiveBox.innerHTML = ''; return; }
        const rows = mine.flatMap((c) => c.options.map((o) => {
            const inSale = state.seats.some((s) => s.seatId === c.seat_id && s.typeId === o.type_id);
            const action = inSale
                ? '<span class="text-xs text-ok">na venda</span>'
                : !o.available
                    ? '<span class="text-xs text-ink-3">já vendida ou indisponível</span>'
                    : !types[o.type_id]
                        ? '<span class="text-xs text-ink-3">tipo fora da venda</span>'
                        : `<button type="button" class="rounded-lg border border-line-strong bg-surface px-3 py-1 text-xs font-semibold text-ink hover:border-grena" data-captive-add="${c.seat_id}" data-type="${o.type_id}" data-label="${esc(c.label)}">Pôr na venda</button>`;
            return `<li class="flex flex-wrap items-center justify-between gap-2"><span><strong>${esc(c.label)}</strong> · ${esc(o.type)} <span class="text-ink-3">· cativa de ${esc(c.owner || '')}</span></span>${action}</li>`;
        }));
        el.captiveBox.innerHTML = `<p class="font-semibold">Mesas cativas de quem compra</p><ul class="flex flex-col gap-1">${rows.join('')}</ul>`;
    }

    el.captiveBox?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-captive-add]');
        if (!btn) return;
        const seatId = Number(btn.dataset.captiveAdd);
        const typeId = Number(btn.dataset.type);
        if (state.seats.some((s) => s.seatId === seatId && s.typeId === typeId)) return;
        state.seats.push({ typeId, seatId, label: btn.dataset.label });
        renderSeats();
        render();
        scheduleQuote();
    });

    function render() {
        renderCaptives();
        show(el.guest, state.kind === cfg.guest, 'grid');
        qa('[data-qty-box]').forEach((box) => show(box, state.kind !== cfg.member));
        qa('[data-type-card]').forEach((card) => {
            const v = q('[data-qty-value]', card);
            if (v) v.textContent = state.qty[Number(card.dataset.typeCard)] || 0;
        });
        if (el.people.dataset.kind !== String(state.kind) || el.people.dataset.count !== String(state.people.length)) {
            el.people.dataset.kind = String(state.kind);
            el.people.dataset.count = String(state.people.length);
            renderPeople();
            renderHolders();
        }

        const quote = state.quote;
        if (quote && quote.items.length) {
            const groups = {};
            quote.items.forEach((i) => {
                const key = `${i.type}|${i.lot}|${i.amount}|${i.list_price}`;
                groups[key] ??= { ...i, count: 0, seats: [] };
                groups[key].count++;
                if (i.seat) groups[key].seats.push(i.seat);
            });
            el.lines.innerHTML = Object.values(groups).map((g) => `
                <li class="flex justify-between gap-2"><span>${g.count}× ${esc(g.type)} <span class="text-ink-3">(${esc(g.lot)}${g.seats.length ? ' · ' + esc(g.seats.join(', ')) : ''})</span>${g.discount_amount > 0 ? ` <span class="text-ok">−${money(g.discount_amount)} cada</span>` : ''}</span>
                <span class="font-mono">${money(g.amount * g.count)}</span></li>`).join('')
                + (quote.discount_total > 0 ? `<li class="flex justify-between text-ok"><span>Cupom ${esc(quote.coupon_code || '')}</span><span class="font-mono">−${money(quote.discount_total)}</span></li>` : '');
        } else {
            el.lines.innerHTML = `<li class="text-ink-3">${state.kind ? 'Escolha os ingressos.' : 'Busque o CPF e escolha os ingressos.'}</li>`;
        }
        const total = quote ? quote.total : 0;
        el.total.textContent = state.busy ? '…' : money(total);

        const warnings = quote ? quote.warnings : [];
        el.warnings.innerHTML = warnings.length ? '<p class="font-semibold">Atenção</p>' + warnings.map((w) => `<p>${esc(w)}</p>`).join('') : '';
        show(el.warnings, warnings.length > 0, 'block');
        el.error.textContent = state.error || '';
        show(el.error, !!state.error, 'block');

        const cash = method() === 'manual_cash';
        show(el.cash, cash, 'grid');
        const received = Number(el.received.value || 0);
        el.change.textContent = cash && el.received.value !== '' ? (received >= total ? money(received - total) : 'falta ' + money(total - received)) : '—';

        const ready = !!quote && !state.error && !state.busy && quote.items.length > 0 && method() !== '' && holdersComplete();
        el.submit.disabled = !ready;
        el.submit.textContent = (warnings.length ? 'Vender mesmo assim — ' : 'Vender — ') + money(total);
    }

    el.coupon.addEventListener('input', scheduleQuote);
    el.name.addEventListener('input', () => { render(); scheduleQuote(); });
    el.received.addEventListener('input', render);
    qa('[data-method]').forEach((r) => r.addEventListener('change', render));

    el.print.checked = localStorage.getItem('lara.counter.print') !== '0';
    el.print.addEventListener('change', () => localStorage.setItem('lara.counter.print', el.print.checked ? '1' : '0'));

    q('[data-reset]').addEventListener('click', () => { window.location.href = window.location.pathname; });

    form.addEventListener('submit', (e) => {
        if (el.submit.disabled) { e.preventDefault(); return; }
        el.kind.value = state.kind || '';
        el.force.value = state.quote && state.quote.warnings.length ? '1' : '';
        el.fields.innerHTML = '';
        items().forEach((item, i) => Object.entries(item).forEach(([k, v]) => {
            if (v === null || v === undefined || v === '') return;
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = `items[${i}][${k}]`;
            input.value = v;
            el.fields.appendChild(input);
        }));
        el.submit.disabled = true;
        el.submit.textContent = 'Vendendo…';
    });

    /* ---------------------------------------------- venda que voltou com erro */

    if (restore) {
        el.cpf.value = restore.buyer_cpf || '';
        el.coupon.value = restore.coupon_code || '';
        el.name.value = restore.buyer_name || '';
        q('[name=buyer_phone]').value = restore.buyer_phone || '';
        q('[name=buyer_email]').value = restore.buyer_email || '';
        q('[name=manual_notes]').value = restore.manual_notes || '';
        el.received.value = restore.received || '';
        const m = q(`[data-method][value="${restore.payment_method || ''}"]`);
        if (m) m.checked = true;
        (restore.items || []).filter((i) => i.seat_id).forEach((i) => state.seats.push({ typeId: Number(i.type_id), seatId: Number(i.seat_id), label: 'Lugar' }));
        renderSeats();
        if (digits(el.cpf.value).length === 11) searchBuyer(restore.member_title || null);
    }

    render();
})();

{{-- Mesas vendidas por fora de um mapa (04/12/2026): o lugar vendido antes de
     o evento estar no Lara (ou por outro canal), só com o nome de quem ficou
     com ele e se é sócio. Sai da venda no site e no balcão e aparece com o
     nome na ocupação e no "De quem é esta mesa?". Não gera ingresso. --}}
@php
    use App\Services\Ticket\TicketSeatHoldService;

    $select = 'mt-1 h-11 w-full rounded-xl border border-line-strong bg-surface px-3 text-ink';
    $th = 'px-4 py-3 text-left text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3';
    $dayLabel = fn (int $key) => $key === 0 ? null : $event->days->firstWhere('id', $key)?->label();
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title :title="'Vendidas por fora — ' . $map->name" :back="route('tickets.show', $event)">
            {{ $event->title }}. Guarde aqui as mesas que já foram vendidas fora do Lara: elas saem da venda no site e no balcão e aparecem com o nome na ocupação e no QR "De quem é esta mesa?". Não geram ingresso nem entram no financeiro.
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('tickets.maps.occupancy', [$event, $map]) }}"><x-icon name="eye" /> Ocupação</x-secondary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')
        @if ($errors->any())
            <div class="rounded-2xl bg-danger-soft px-5 py-4 text-sm text-danger" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <section class="rounded-card bg-surface p-5 shadow-card">
            <h2 class="mb-4 text-sm font-black uppercase tracking-widest text-ink-3">Guardar mesa vendida por fora</h2>
            <form method="POST" action="{{ route('tickets.maps.holds.store', [$event, $map]) }}" class="grid grid-cols-1 gap-4 sm:grid-cols-6 sm:items-end">
                @csrf
                <div class="sm:col-span-2">
                    <x-input-label for="hold-seats" value="Lugares" />
                    <x-text-input id="hold-seats" name="seats" class="mt-1 w-full" required maxlength="2000" :value="old('seats')" placeholder="M12, M13" list="hold-seat-labels" autocomplete="off" />
                    {{-- Só os lugares livres no dia escolhido (o script refaz a lista ao trocar o dia). --}}
                    <datalist id="hold-seat-labels">
                        @php
                            $captiveOwner = $captives->pluck('owner', 'label');
                            $firstDay = $event->days->isNotEmpty() ? (old('day') ?: TicketSeatHoldService::ALL_DAYS) : 0;
                        @endphp
                        @foreach ($available[$firstDay] ?? [] as $label)<option value="{{ $label }}">{{ isset($captiveOwner[$label]) ? 'cativa de ' . $captiveOwner[$label] : '' }}</option>@endforeach
                    </datalist>
                    <p class="mt-1 text-xs text-ink-3" id="hold-free-count"></p>
                </div>
                <div class="sm:col-span-2"><x-input-label for="hold-name" value="Nome de quem ficou com a mesa" /><x-text-input id="hold-name" name="holder_name" class="mt-1 w-full" required maxlength="120" :value="old('holder_name')" autocomplete="off" /></div>
                {{-- Mesas cativas (04/12/2026): as do nome digitado, para usar com um clique, e o aviso do lugar digitado que é cativa. --}}
                <div class="hidden flex-col gap-1 rounded-xl border border-line bg-subtle px-4 py-3 text-sm text-ink sm:col-span-6" id="hold-owner-captives" aria-live="polite"></div>
                <div class="{{ $errors->has('confirm_captive') ? 'flex' : 'hidden' }} flex-col gap-2 rounded-xl bg-warn-soft px-4 py-3 text-sm text-warn sm:col-span-6" id="hold-captive-warn" role="status">
                    <div data-captive-lines>@foreach ($errors->get('confirm_captive') as $line)<p>{{ $line }}</p>@endforeach</div>
                    <label class="inline-flex items-center gap-2 font-semibold"><input type="checkbox" name="confirm_captive" value="1" @checked(old('confirm_captive'))> Guardar mesmo sendo mesa cativa</label>
                </div>
                <div>
                    <x-input-label for="hold-member" value="É sócio?" />
                    <select id="hold-member" name="member" class="{{ $select }}" required>
                        <option value="1" @selected(old('member') === '1')>Sócio</option>
                        <option value="0" @selected(old('member', '0') === '0')>Não sócio</option>
                    </select>
                </div>
                @if ($event->days->isNotEmpty())
                    <div>
                        <x-input-label for="hold-day" value="Dia" />
                        <select id="hold-day" name="day" class="{{ $select }}" required>
                            <option value="{{ TicketSeatHoldService::ALL_DAYS }}" @selected(old('day') === TicketSeatHoldService::ALL_DAYS)>Todos os dias</option>
                            @foreach ($event->days as $day)
                                <option value="{{ $day->id }}" @selected((string) old('day') === (string) $day->id)>{{ $day->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="sm:col-span-5"><x-input-label for="hold-note" value="Observação (opcional)" /><x-text-input id="hold-note" name="note" class="mt-1 w-full" maxlength="255" :value="old('note')" placeholder="Ex.: pago na secretaria em 20/11" /></div>
                <div class="sm:text-right"><x-primary-button>Guardar</x-primary-button></div>
                <p class="text-xs text-ink-3 sm:col-span-6">Separe os lugares por vírgula. Vale o rótulo do desenho (M12) ou só o número (12), quando só um lugar tem esse número. Lugar que já tem ingresso no Lara não pode ser guardado.</p>
            </form>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Vendidas por fora neste mapa ({{ $holds->count() }})</h2>
            @if ($holds->isEmpty())
                <x-empty-state icon="ticket">Nenhuma mesa vendida por fora neste mapa.</x-empty-state>
            @else
                <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Lugar</th>@if ($event->days->isNotEmpty())<th class="{{ $th }}">Dia</th>@endif<th class="{{ $th }}">Nome</th><th class="{{ $th }}">Sócio</th><th class="{{ $th }}">Observação</th><th class="{{ $th }}">Guardada por</th><th class="{{ $th }}"></th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($holds as $hold)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-ink">{{ $hold->seat->label }}@if ($hold->seat->category) <span class="text-xs font-normal text-ink-3">· {{ $hold->seat->category }}</span>@endif</td>
                                    @if ($event->days->isNotEmpty())<td class="px-4 py-3 text-ink-2">{{ $dayLabel($hold->day_key) ?? '—' }}</td>@endif
                                    <td class="px-4 py-3 text-ink">{{ $hold->holder_name }}</td>
                                    <td class="px-4 py-3"><x-pill :kind="$hold->member ? 'ok' : 'off'">{{ $hold->member ? 'Sócio' : 'Não sócio' }}</x-pill></td>
                                    <td class="px-4 py-3 text-ink-2">{{ $hold->note ?? '—' }}</td>
                                    <td class="px-4 py-3 text-xs text-ink-3">{{ $hold->created_by_name ?? '—' }}<br>{{ $hold->created_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('tickets.maps.holds.destroy', [$event, $map, $hold]) }}" onsubmit="return confirm('Tirar a reserva de {{ addslashes($hold->seat->label) }}? O lugar volta à venda.')">
                                            @csrf @method('DELETE')
                                            <x-secondary-button type="submit" size="sm">Tirar</x-secondary-button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </x-page>

    <script src="{{ asset('js/tickets/seat-map.js') }}?v={{ filemtime(public_path('js/tickets/seat-map.js')) }}"></script>
    <script type="application/json" id="hold-data">{!! json_encode(['labels' => $labels->values(), 'captives' => $captives, 'available' => $available], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script>
        (function () {
            const data = JSON.parse(document.getElementById('hold-data').textContent);
            const seatsField = document.getElementById('hold-seats');
            const nameField = document.getElementById('hold-name');
            const memberField = document.getElementById('hold-member');
            const ownerBox = document.getElementById('hold-owner-captives');
            const warn = document.getElementById('hold-captive-warn');
            const lines = warn.querySelector('[data-captive-lines]');
            const confirmBox = warn.querySelector('input[name="confirm_captive"]');
            const tools = window.TicketSeatMap.captives;
            const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const show = (el, on) => { el.classList.toggle('hidden', !on); el.classList.toggle('flex', on); };

            // O lugar digitado, como o servidor acha: rótulo sem maiúscula, espaço
            // nem hífen, ou só o número se um lugar só tem esse número.
            const norm = (s) => String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/[^A-Z0-9]/g, '');
            const num = (s) => String(s).replace(/\D/g, '').replace(/^0+/, '');
            const resolve = (text) => {
                const exact = data.labels.find((l) => norm(l) === norm(text));
                if (exact || num(text) === '') return exact || null;
                const byNumber = data.labels.filter((l) => num(l) === num(text));
                return byNumber.length === 1 ? byNumber[0] : null;
            };
            const typed = () => seatsField.value.split(/[,;\n]+/).map((t) => t.trim()).filter(Boolean).map(resolve).filter(Boolean);

            const refresh = () => {
                // Aviso: lugar digitado que é cativa.
                const chosen = typed();
                const hit = data.captives.filter((c) => chosen.includes(c.label));
                if (hit.length) {
                    lines.innerHTML = hit.map((c) => `<p>${esc(c.label)} é mesa cativa de ${esc(c.owner)}.</p>`).join('');
                } else if (!lines.dataset.server) {
                    confirmBox.checked = false;
                }
                show(warn, hit.length > 0 || !!lines.dataset.server);

                // As cativas do nome digitado.
                // Só as cativas ainda livres no dia escolhido.
                const freeNow = data.available[document.getElementById('hold-day')?.value ?? '0'] || [];
                const mine = tools.ownedBy(data.captives, { title: null, name: nameField.value }).filter((c) => freeNow.includes(c.label));
                const missing = mine.filter((c) => !chosen.includes(c.label));
                show(ownerBox, mine.length > 0);
                ownerBox.innerHTML = mine.length ? `<p class="font-semibold">Mesas cativas com esse nome</p>
                    <p>${mine.map((c) => `<strong>${esc(c.label)}</strong> <span class="text-ink-3">(${esc(c.owner)})</span>`).join(', ')}</p>
                    ${missing.length ? `<p><button type="button" class="rounded-lg border border-line-strong bg-surface px-3 py-1 text-xs font-semibold text-ink hover:border-grena" data-use-captives>Usar ${missing.length > 1 ? 'estas mesas' : 'esta mesa'}</button></p>` : '<p class="text-xs text-ok">Já estão em Lugares.</p>'}` : '';
                ownerBox.dataset.missing = JSON.stringify(missing.map((c) => ({ label: c.label, member: !!c.title })));
            };

            ownerBox.addEventListener('click', (e) => {
                if (!e.target.closest('[data-use-captives]')) return;
                const missing = JSON.parse(ownerBox.dataset.missing || '[]');
                const current = seatsField.value.split(/[,;\n]+/).map((t) => t.trim()).filter(Boolean);
                seatsField.value = [...current, ...missing.map((c) => c.label)].join(', ');
                if (missing.some((c) => c.member)) memberField.value = '1';
                // Quem guarda escolheu pela cativa da própria pessoa: confirma.
                confirmBox.checked = true;
                refresh();
            });

            // A lista de sugestões: só os lugares livres no dia escolhido.
            const dayField = document.getElementById('hold-day');
            const datalist = document.getElementById('hold-seat-labels');
            const freeCount = document.getElementById('hold-free-count');
            const owners = Object.fromEntries(data.captives.map((c) => [c.label, c.owner]));
            const fillList = () => {
                const free = data.available[dayField ? dayField.value : '0'] || [];
                datalist.innerHTML = free.map((l) => `<option value="${esc(l)}">${owners[l] ? 'cativa de ' + esc(owners[l]) : ''}</option>`).join('');
                freeCount.textContent = free.length ? `${free.length} lugar(es) livre(s)${dayField ? ' neste dia' : ''}. Vendidos, já guardados, desativados e bloqueados não aparecem.` : 'Nenhum lugar livre para guardar.';
            };
            dayField?.addEventListener('change', () => { fillList(); refresh(); });
            fillList();

            if (lines.textContent.trim()) lines.dataset.server = '1';
            seatsField.addEventListener('input', () => { delete lines.dataset.server; refresh(); });
            nameField.addEventListener('input', refresh);
            refresh();
        })();
    </script>
</x-app-layout>

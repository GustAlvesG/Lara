{{--
    Espaços Sociais › Agenda (26/11/2026): o mês em calendário, com as reservas
    de cada dia (local e responsável), e o dia escolhido com todos os espaços.

    O quadro (partials/agenda-board) é trocado sem recarregar a página: os
    links com `data-agenda` são buscados com o header `X-Agenda-Board`, que faz
    o controller devolver só o quadro; a URL acompanha (history.pushState) e
    os meses vizinhos já ficam buscados. Sem JavaScript, os mesmos links
    recarregam a página inteira. Só aparecem as reservas que ocupam a data;
    recusadas, canceladas e expiradas ficam na lista.

    Exportar: as reservas de um período em tabela (PDF/Excel) ou calendário (PDF).
--}}
@php
    $field = 'h-11 w-full rounded-full border border-line-strong bg-surface px-4 text-sm text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint';
    $exportFrom = $month->copy()->startOfMonth()->toDateString();
    $exportTo = $month->copy()->endOfMonth()->toDateString();
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Agenda dos espaços sociais">
            O mês com as reservas de cada dia. Escolha um dia para ver todos os espaços.
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('social-booking.index') }}"><x-icon name="list" /> Lista</x-secondary-button-a>
                <x-secondary-button-a href="#exportar" data-open-export><x-icon name="download" /> Exportar</x-secondary-button-a>
                <x-primary-button-a href="{{ route('social-booking.create') }}"><x-icon name="plus" /> Nova pré-reserva</x-primary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')
        @if ($errors->any())
            <div class="rounded-2xl bg-danger-soft px-5 py-4 text-sm text-danger" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        {{-- Exportar um período. --}}
        <details id="exportar" class="rounded-card bg-surface shadow-card" @if ($errors->any()) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 font-bold text-ink">
                <span class="flex items-center gap-2"><x-icon name="download" class="h-4 w-4" /> Exportar reservas de um período</span>
                <x-icon name="chevron-down" class="h-4 w-4 text-ink-3" />
            </summary>
            <form method="GET" action="{{ route('social-booking.calendar.export') }}" class="grid grid-cols-1 gap-4 border-t border-line px-5 py-5 sm:grid-cols-2 lg:grid-cols-4" id="export-form">
                <div>
                    <x-input-label for="export-de" value="De" />
                    <input id="export-de" type="date" name="de" value="{{ old('de', $exportFrom) }}" required class="{{ $field }} mt-1 font-mono">
                </div>
                <div>
                    <x-input-label for="export-ate" value="Até" />
                    <input id="export-ate" type="date" name="ate" value="{{ old('ate', $exportTo) }}" required class="{{ $field }} mt-1 font-mono">
                </div>
                <div>
                    <x-input-label for="export-grupo" value="Grupo" />
                    <select id="export-grupo" name="grupo" class="{{ $field }} mt-1">
                        <option value="">Todos os grupos</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}" @selected($groupId === $group->id)>{{ $group->name }}</option>
                        @endforeach
                    </select>
                </div>
                <fieldset>
                    <legend class="text-sm font-medium text-ink">Formato</legend>
                    <div class="mt-2 flex flex-col gap-2 text-sm text-ink">
                        <label class="flex items-center gap-2"><input type="radio" name="formato" value="tabela" checked class="text-grena focus:ring-grena"> Tabela</label>
                        <label class="flex items-center gap-2"><input type="radio" name="formato" value="calendario" class="text-grena focus:ring-grena"> Calendário (PDF)</label>
                    </div>
                </fieldset>
                <fieldset id="export-arquivo">
                    <legend class="text-sm font-medium text-ink">Arquivo da tabela</legend>
                    <div class="mt-2 flex flex-col gap-2 text-sm text-ink">
                        <label class="flex items-center gap-2"><input type="radio" name="arquivo" value="pdf" checked class="text-grena focus:ring-grena"> PDF</label>
                        <label class="flex items-center gap-2"><input type="radio" name="arquivo" value="xlsx" class="text-grena focus:ring-grena"> Excel (.xlsx)</label>
                    </div>
                </fieldset>
                <div class="flex items-start sm:col-span-1 lg:col-span-2">
                    <label class="mt-6 flex items-start gap-2 text-sm text-ink">
                        <input type="checkbox" name="confirmadas" value="1" class="mt-0.5 rounded text-grena focus:ring-grena">
                        <span>Só as confirmadas (pagas). Sem marcar, entram também as em análise e as aguardando pagamento, com a situação de cada uma.</span>
                    </label>
                </div>
                <div class="flex items-end">
                    <x-primary-button type="submit"><x-icon name="download" /> Baixar</x-primary-button>
                </div>
                <p class="text-xs text-ink-3 sm:col-span-2 lg:col-span-4">
                    Na tabela, a Requisição marca <strong>Abastecimento</strong> quando a reserva tem alguma bebida do catálogo e <strong>Consumo no bar</strong> quando não tem. Informações gerais traz o total de mesas e cadeiras. Até {{ \App\Services\Social\SocialAgendaExport::MAX_DAYS }} dias por vez.
                </p>
            </form>
        </details>

        <div id="agenda-board" class="transition-opacity duration-150" aria-live="polite">
            @include('location.social.partials.agenda-board')
        </div>
    </x-page>

    <script>
        (function () {
            const board = document.getElementById('agenda-board');
            if (!board || !window.fetch || !window.history.pushState) return;

            const cache = new Map();
            const exportFrom = document.getElementById('export-de');
            const exportTo = document.getElementById('export-ate');
            let exportTouched = false;
            [exportFrom, exportTo].forEach(el => el && el.addEventListener('change', () => { exportTouched = true; }));

            function load(url) {
                if (!cache.has(url)) {
                    const request = fetch(url, { headers: { 'X-Agenda-Board': '1', 'Accept': 'text/html' }, cache: 'no-store', credentials: 'same-origin' })
                        .then(res => { if (!res.ok) throw new Error(res.status); return res.text(); });
                    cache.set(url, request);
                    request.catch(() => cache.delete(url));
                    // Agenda muda a cada pré-reserva: o que foi buscado vale por pouco tempo.
                    setTimeout(() => cache.delete(url), 30000);
                }
                return cache.get(url);
            }

            function prefetch() {
                const root = board.firstElementChild;
                (root && root.dataset.prefetch ? root.dataset.prefetch.split(' ') : []).filter(Boolean).forEach(url => load(url));
            }

            function syncExport() {
                const root = board.firstElementChild;
                if (exportTouched || !root || !exportFrom || !exportTo) return;
                exportFrom.value = root.dataset.monthStart;
                exportTo.value = root.dataset.monthEnd;
            }

            async function go(url, kind, push) {
                board.setAttribute('aria-busy', 'true');
                const slow = setTimeout(() => board.classList.add('opacity-60'), 120);
                try {
                    board.innerHTML = await load(url);
                    if (push) history.pushState({ agenda: true }, '', url);
                    syncExport();
                    prefetch();
                    if (kind === 'day' && window.matchMedia('(max-width: 1279px)').matches) {
                        document.getElementById('agenda-dia')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                } catch (e) {
                    window.location.href = url; // sem o quadro, cai na navegação comum
                } finally {
                    clearTimeout(slow);
                    board.classList.remove('opacity-60');
                    board.removeAttribute('aria-busy');
                }
            }

            board.addEventListener('click', (event) => {
                const a = event.target.closest('a[data-agenda]');
                if (!a || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
                event.preventDefault();
                go(a.href, a.dataset.agenda, true);
            });
            // Passar o mouse já busca (o clique chega com a resposta pronta).
            board.addEventListener('mouseover', (event) => {
                const a = event.target.closest('a[data-agenda]');
                if (a) load(a.href);
            });
            window.addEventListener('popstate', () => go(window.location.href, 'pop', false));

            // Exportar: o botão do topo abre o painel; Excel só vale para a tabela.
            const details = document.getElementById('exportar');
            document.querySelector('[data-open-export]')?.addEventListener('click', (event) => {
                event.preventDefault();
                details.open = true;
                details.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
            const form = document.getElementById('export-form');
            const fileBox = document.getElementById('export-arquivo');
            function syncFormat() {
                const calendar = form.querySelector('input[name="formato"]:checked')?.value === 'calendario';
                fileBox.classList.toggle('opacity-40', calendar);
                fileBox.querySelectorAll('input').forEach(i => { i.disabled = calendar; });
            }
            form.addEventListener('change', syncFormat);
            syncFormat();

            prefetch();
        })();
    </script>
</x-app-layout>

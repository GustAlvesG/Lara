{{--
    Empresas de Externos (refeita em 11/11/2026, identidade do módulo: o
    crachá). Faixa com os números do dia, busca que acha empresa e funcionário
    e um cartão por empresa (acesso agora, regras, funcionários sob demanda).
    A lista vem inteira: a busca filtra na página (js/information/filter.js).
--}}
@php
    $comAcesso = collect($accessStatuses ?? [])->filter()->count();
    $heroStats = [
        ['label' => 'Empresas cadastradas', 'value' => $companies->count()],
        ['label' => 'Com acesso liberado agora', 'value' => $comAcesso, 'tone' => 'ok'],
        ['label' => 'Bloqueadas agora', 'value' => $companies->count() - $comAcesso, 'tone' => ($companies->count() - $comAcesso) > 0 ? 'danger' : null],
        ['label' => 'Funcionários', 'value' => $companies->sum(fn ($c) => $c->workers->count())],
    ];
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Empresas">
            Terceirizados que entram no clube: cada empresa com as regras de acesso e os funcionários.
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('company.worker.quick.create') }}"><x-icon name="user-plus" /> Novo funcionário</x-secondary-button-a>
                <x-primary-button-a href="{{ route('company.create') }}"><x-icon name="plus" /> Nova empresa</x-primary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')

        <x-mod-hero variant="ext" eyebrow="Externos" title="Quem entra hoje, e por qual regra" :stats="$heroStats" label="Resumo das empresas">
            O acesso de cada empresa vem das regras de inclusão e exclusão vigentes agora.
        </x-mod-hero>

        <div class="relative w-full max-w-xl">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-ink-3" />
            <label for="search-filter-text" class="sr-only">Buscar empresa ou funcionário</label>
            <input type="search" id="search-filter-text" placeholder="Buscar empresa ou funcionário" autocomplete="off" onkeyup="filterCards()"
                   class="h-12 w-full rounded-full border border-transparent bg-surface pl-11 pr-4 text-[15px] text-ink shadow-card ring-1 ring-line transition placeholder:text-ink-3 hover:ring-line-strong focus:border-grena focus:ring-4 focus:ring-grena-tint">
        </div>

        <div>
            <div>
                <!-- Empresas -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6" id="elements-container">
                    @foreach ($companies as $company)
                        @php
                            $imageUrl = str_contains($company->image ?? '', 'http')
                                ? $company->image
                                : ($company->image ? asset('images/' . $company->image) : '');
                            // Sem imagem (ou arquivo sumido): iniciais na cor de Externos,
                            // sem serviço externo de placeholder.
                            $initials = mb_strtoupper(collect(preg_split('/\s+/', trim($company->name), -1, PREG_SPLIT_NO_EMPTY))->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
                            $today = now()->toDateString();
                            $hasRules = $company->rules->isNotEmpty();
                            $hasActiveRule = $company->rules->contains(function ($rule) use ($today) {
                                return $rule->type === 'include'
                                    && $rule->start_date <= $today
                                    && ($rule->end_date === null || $rule->end_date >= $today);
                            });
                            $accessAllowed = $accessStatuses[$company->id] ?? false;
                            $workersCount = $company->workers->count();
                            $rulesCount   = $company->rules->count();
                        @endphp

                        <div class="elements" data-company-id="{{ $company->id }}" data-company-name="{{ $company->name }}" data-details-url="{{ route('company.access-details', $company->id) }}">
                            <div class="flex h-full flex-col overflow-hidden rounded-card bg-surface shadow-card transition duration-200 hover:-translate-y-0.5 hover:shadow-pop motion-reduce:hover:translate-y-0">

                                <!-- Imagem + título: link para o perfil -->
                                <a href="{{ route('company.show', $company->id) }}" class="block group">
                                    <x-media :src="$imageUrl ?: null" :alt="'Imagem de ' . $company->name" area="externos" :initials="$initials" logo ratio="short" />

                                    <div class="px-4 pt-4 pb-1">
                                        <div class="flex items-start justify-between">
                                            <h3 class="font-display text-lg font-semibold leading-tight tracking-tight text-ink transition group-hover:text-grena-ink">
                                                {{ $company->name }}
                                            </h3>

                                            @if ($accessAllowed)
                                                <span class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-1 rounded-full bg-ok-soft text-ok whitespace-nowrap ml-2 flex-shrink-0">
                                                    <span class="w-2 h-2 rounded-full bg-ok inline-block animate-pulse"></span>
                                                    Acesso
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-1 rounded-full bg-danger-soft text-danger whitespace-nowrap ml-2 flex-shrink-0">
                                                    <span class="w-2 h-2 rounded-full bg-danger inline-block"></span>
                                                    Bloqueado
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </a>

                                <!-- Corpo: alertas + accordions -->
                                <div class="px-4 pb-4 pt-2 flex flex-col gap-2 flex-1">

                                    <!-- Alertas -->
                                    @if (!$hasRules)
                                        <div class="flex items-center gap-2 text-xs text-warn bg-warn-soft rounded-lg px-3 py-2">
                                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                            </svg>
                                            Nenhuma regra cadastrada
                                        </div>
                                    @elseif (!$hasActiveRule)
                                        <div class="flex items-center gap-2 text-xs text-warn bg-warn-soft rounded-lg px-3 py-2">
                                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            Nenhuma regra vigente
                                        </div>
                                    @endif

                                    <!-- Accordion: Funcionários -->
                                    <div class="border border-line rounded-lg overflow-hidden" data-accordion="workers">
                                        <button type="button" onclick="toggleAccordion(this, 'workers')"
                                                class="w-full flex items-center justify-between px-3 py-2.5 text-sm font-bold text-ink hover:bg-subtle transition">
                                            <span class="inline-flex items-center gap-2">
                                                <svg class="w-4 h-4 text-grena-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                </svg>
                                                {{ $workersCount }} {{ $workersCount === 1 ? 'Funcionário' : 'Funcionários' }}
                                            </span>
                                            <svg class="accordion-chevron w-4 h-4 text-ink-3 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                            </svg>
                                        </button>
                                        <div class="accordion-panel hidden px-3 pb-3">
                                            <div class="accordion-loading hidden py-3 flex justify-center">
                                                <div class="w-5 h-5 border-2 border-grena border-t-transparent rounded-full animate-spin"></div>
                                            </div>
                                            <ul class="accordion-list space-y-1"></ul>
                                            <a href="{{ route('company.worker.create', $company->id) }}"
                                               class="mt-2 w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold text-grena-ink bg-grena-tint hover:bg-grena-tint transition">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                                                </svg>
                                                Adicionar Funcionário
                                            </a>
                                        </div>
                                    </div>

                                    <!-- Accordion: Regras -->
                                    <div class="border border-line rounded-lg overflow-hidden" data-accordion="rules">
                                        <button type="button" onclick="toggleAccordion(this, 'rules')"
                                                class="w-full flex items-center justify-between px-3 py-2.5 text-sm font-bold text-ink hover:bg-subtle transition">
                                            <span class="inline-flex items-center gap-2">
                                                <svg class="w-4 h-4 text-grena-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                                </svg>
                                                {{ $rulesCount }} {{ $rulesCount === 1 ? 'Regra' : 'Regras' }}
                                            </span>
                                            <svg class="accordion-chevron w-4 h-4 text-ink-3 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                            </svg>
                                        </button>
                                        <div class="accordion-panel hidden px-3 pb-3">
                                            <div class="accordion-loading hidden py-3 flex justify-center">
                                                <div class="w-5 h-5 border-2 border-grena border-t-transparent rounded-full animate-spin"></div>
                                            </div>
                                            <ul class="accordion-list space-y-1.5"></ul>
                                            <a href="{{ route('company.rules.create', $company->id) }}"
                                               class="mt-2 w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold text-grena-ink bg-grena-tint hover:bg-grena-tint transition">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                                </svg>
                                                Nova Regra
                                            </a>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Resultados de funcionários (aparece ao digitar no campo de busca) -->
                <div id="worker-results-section" class="hidden mt-6 pt-6 border-t border-line">
                    <p id="worker-section-title" class="text-xs font-bold text-ink-3 uppercase tracking-wider mb-3">Funcionários encontrados</p>
                    <p id="worker-search-empty" class="text-sm text-ink-2 hidden">Nenhum funcionário encontrado.</p>
                    <div id="worker-search-results" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" style="display:none;"></div>
                </div>

            </div>

        </div>
    </x-page>

    @include('companies.partials.quick-release')

    <x-slot name="js">
        <script src="{{ asset('js/information/filter.js') }}"></script>
        <script>
        // Escapa texto vindo do banco antes de virar HTML.
        function escapeText(str) {
            return String(str ?? '').replace(/[&<>"']/g, s => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[s]);
        }

        // Botão "Liberar" (liberação rápida, 23/12/2026): abre a janela de
        // companies/partials/quick-release sem sair da lista.
        function releaseButton(companyId, workerId, name, companyName) {
            return `<button type="button" data-quick-release data-company-id="${companyId}" data-worker-id="${workerId}"
                        data-name="${name}" data-company-name="${companyName}"
                        class="inline-flex h-8 shrink-0 items-center gap-1 rounded-full bg-grena-tint px-3 text-xs font-bold text-grena-ink transition hover:bg-grena hover:text-white"
                        title="Liberar a entrada sem abrir o perfil">Liberar</button>`;
        }

        document.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-quick-release]');
            if (!btn) return;
            event.preventDefault();
            window.dispatchEvent(new CustomEvent('quick-release', {detail: {
                companyId: btn.dataset.companyId, workerId: btn.dataset.workerId,
                name: btn.dataset.name, companyName: btn.dataset.companyName,
            }}));
        });

        (function () {
            const input      = document.getElementById('search-filter-text');
            const section    = document.getElementById('worker-results-section');
            const results    = document.getElementById('worker-search-results');
            const empty      = document.getElementById('worker-search-empty');
            const searchUrl  = '{{ route('company.worker.search') }}';
            let timer;

            function renderCard(w) {
                w = Object.assign({}, w, {name: escapeText(w.name), company_name: escapeText(w.company_name), position: escapeText(w.position)});
                const initials = w.name.split(' ').filter(Boolean).slice(0, 2).map(n => n[0]).join('').toUpperCase();
                const avatar   = w.image
                    ? `<img src="${w.image}" alt="${w.name}" class="w-full h-full object-cover">`
                    : `<span class="text-xl font-bold text-grena-ink">${initials}</span>`;

                const cpfHtml      = w.document  ? `<p class="text-xs text-ink-3 font-mono">${w.document}</p>` : '';
                const phoneHtml    = w.telephone ? `<p class="text-xs text-ink-3">${w.telephone}</p>` : '';
                const positionHtml = w.position  ? `<p class="text-xs text-ink-2">${w.position}</p>` : '';

                return `
                <div class="bg-surface rounded-xl border border-line shadow-card p-4 flex items-center gap-4 transition hover:border-line-strong">
                        <a href="${w.worker_url}" class="w-14 h-14 rounded-full bg-grena-tint flex items-center justify-center overflow-hidden flex-shrink-0">
                            ${avatar}
                        </a>
                        <div class="min-w-0 flex-1">
                            <a href="${w.worker_url}" class="block font-bold text-ink truncate hover:text-grena-ink">${w.name}</a>
                            ${positionHtml}
                            ${cpfHtml}
                            ${phoneHtml}
                            <span role="link" tabindex="0"
                               class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-grena-ink hover:underline cursor-pointer"
                               onclick="event.preventDefault(); event.stopPropagation(); window.location.href='${w.company_url}';">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                </svg>
                                ${w.company_name}
                            </span>
                        </div>
                        ${releaseButton(w.company_id, w.id, w.name, w.company_name)}
                    </div>`;
            }

            // Mantém visíveis as empresas que possuem funcionários correspondentes à busca,
            // mesmo quando o nome da empresa em si não casa com o termo pesquisado.
            function revealCompaniesWithWorkers(workers) {
                const companyIds = new Set(workers.map(w => String(w.company_id)));
                document.querySelectorAll('#elements-container .elements').forEach(card => {
                    if (companyIds.has(card.getAttribute('data-company-id'))) {
                        card.style.display = '';
                    }
                });
            }

            function showWorkers(workers, emptyMsg) {
                results.innerHTML = '';
                if (workers.length === 0) {
                    empty.textContent = emptyMsg;
                    empty.classList.remove('hidden');
                    results.style.display = 'none';
                } else {
                    empty.classList.add('hidden');
                    workers.forEach(w => results.insertAdjacentHTML('beforeend', renderCard(w).trim()));
                    results.style.display = 'grid';
                }
                section.classList.remove('hidden');
                revealCompaniesWithWorkers(workers);
            }

            async function doSearch(q) {
                if (q.length < 2) {
                    section.classList.add('hidden');
                    return;
                }
                const res = await fetch(searchUrl + '?q=' + encodeURIComponent(q));
                const workers = await res.json();
                showWorkers(workers, 'Nenhum funcionário encontrado.');
            }

            if (input) {
                input.addEventListener('input', function () {
                    clearTimeout(timer);
                    const q = this.value.trim();
                    if (q.length < 2) {
                        section.classList.add('hidden');
                        return;
                    }
                    timer = setTimeout(() => doSearch(q), 300);
                });
            }
        })();
        </script>

        <script>
        // ---- Accordions do card de empresa (carregamento sob demanda) ----
        // Os detalhes (funcionários + status de acesso e regras) só são buscados
        // quando o usuário abre um accordion, e ficam em cache por empresa.
        (function () {
            const detailsCache = {};

            function escapeHtml(str) {
                return String(str ?? '').replace(/[&<>"']/g, s => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
                })[s]);
            }

            function accessBadge(allowed) {
                return allowed
                    ? '<span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-ok-soft text-ok whitespace-nowrap"><span class="w-1.5 h-1.5 rounded-full bg-ok"></span>Acesso</span>'
                    : '<span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-danger-soft text-danger whitespace-nowrap"><span class="w-1.5 h-1.5 rounded-full bg-danger"></span>Bloqueado</span>';
            }

            // Liberação rápida salva: troca o selo do funcionário e faz as regras
            // da empresa recarregarem na próxima abertura (a nova regra está lá).
            window.addEventListener('quick-release:done', function (event) {
                const d = event.detail;
                const card = document.querySelector(`#elements-container .elements[data-company-id="${d.companyId}"]`);
                if (!card) return;
                delete detailsCache[card.dataset.detailsUrl];
                const row = card.querySelector(`[data-worker-row="${d.workerId}"] [data-access-badge]`);
                if (row) row.innerHTML = accessBadge(d.allowed);
                const rules = card.querySelector('[data-accordion="rules"]');
                if (rules) {
                    delete rules.dataset.loaded;
                    if (!rules.querySelector('.accordion-panel').classList.contains('hidden')) {
                        rules.querySelector('.accordion-panel').classList.add('hidden');
                        rules.querySelector('button').click();
                    }
                }
            });

            function fetchDetails(url) {
                if (!detailsCache[url]) {
                    detailsCache[url] = fetch(url)
                        .then(r => {
                            if (!r.ok) throw new Error('HTTP ' + r.status);
                            return r.json();
                        })
                        .catch(err => { delete detailsCache[url]; throw err; });
                }
                return detailsCache[url];
            }

            function renderWorkers(list, workers, card) {
                if (!workers.length) {
                    list.innerHTML = '<li class="text-xs italic text-ink-3 py-1">Nenhum funcionário cadastrado.</li>';
                    return;
                }
                // Orderna por nome e exibe um badge indicando se o acesso está permitido ou bloqueado
                workers.sort((a, b) => a.name.localeCompare(b.name));

                list.innerHTML = workers.map(w => {
                    const badge = accessBadge(w.allowed);
                    return `<li class="flex items-center justify-between gap-2 py-1 border-b border-line last:border-0" data-worker-row="${w.id}">
                        <a href="${w.url}" class="min-w-0 flex-1 text-sm text-ink hover:text-grena-ink truncate">${escapeHtml(w.name)}</a>
                        <span data-access-badge>${badge}</span>
                        ${releaseButton(card.dataset.companyId, w.id, escapeHtml(w.name), escapeHtml(card.dataset.companyName))}
                    </li>`;
                }).join('');
            }

            function renderRules(list, rules) {
                if (!rules.length) {
                    list.innerHTML = '<li class="text-xs italic text-ink-3 py-1">Nenhuma regra cadastrada.</li>';
                    return;
                }
                list.innerHTML = rules.map(r => {
                    const isInclude = r.type === 'include';
                    const typeBadge = isInclude
                        ? '<span class="text-[10px] font-black uppercase px-1.5 py-0.5 rounded bg-grena-tint text-grena-ink">Inclusão</span>'
                        : '<span class="text-[10px] font-black uppercase px-1.5 py-0.5 rounded bg-danger-soft text-danger">Exclusão</span>';
                    const workerBadge = r.worker
                        ? `<span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-grena-tint text-grena-ink">${escapeHtml(r.worker)}</span>`
                        : '';
                    const period = r.start_date
                        ? `${r.start_date}${r.end_date ? ' até ' + r.end_date : ' (indeterminado)'}`
                        : '';
                    const time = (r.start_time && r.end_time) ? ` · ${r.start_time}–${r.end_time}` : '';
                    const days = (r.weekdays && r.weekdays.length) ? ` · ${r.weekdays.join(', ')}` : '';
                    return `<li class="py-1 border-b border-line last:border-0">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            ${typeBadge}${workerBadge}
                            <span class="text-sm font-semibold text-ink">${escapeHtml(r.description || 'Regra')}</span>
                        </div>
                        <p class="text-[11px] text-ink-3 mt-0.5">${escapeHtml(period + time + days)}</p>
                    </li>`;
                }).join('');
            }

            window.toggleAccordion = function (btn, type) {
                const wrapper = btn.closest('[data-accordion]');
                const panel   = wrapper.querySelector('.accordion-panel');
                const chevron = btn.querySelector('.accordion-chevron');
                const willOpen = panel.classList.contains('hidden');

                panel.classList.toggle('hidden', !willOpen);
                chevron.classList.toggle('rotate-180', willOpen);

                if (!willOpen || wrapper.dataset.loaded === 'true' || wrapper.dataset.loading === 'true') {
                    return;
                }

                const card    = btn.closest('.elements');
                const loading = wrapper.querySelector('.accordion-loading');
                const list    = wrapper.querySelector('.accordion-list');

                wrapper.dataset.loading = 'true';
                loading.classList.remove('hidden');

                fetchDetails(card.dataset.detailsUrl)
                    .then(data => {
                        if (type === 'workers') renderWorkers(list, data.workers || [], card);
                        else renderRules(list, data.rules || []);
                        wrapper.dataset.loaded = 'true';
                    })
                    .catch(() => {
                        list.innerHTML = '<li class="text-xs text-danger py-1">Erro ao carregar. Tente novamente.</li>';
                    })
                    .finally(() => {
                        loading.classList.add('hidden');
                        delete wrapper.dataset.loading;
                    });
            };
        })();
        </script>
    </x-slot>
</x-app-layout>

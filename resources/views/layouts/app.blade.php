<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @php
            // O menu sai de App\View\Navigation (permissões, rotas e a página
            // atual); a barra de Módulos e a busca usam estas variáveis.
            $nav = \App\View\Navigation::build(auth()->user(), request());
            $navGroups = $nav['groups'];
            $navIndex = $nav['index'];
            $navCurrent = $nav['current'];

            // Guia do navegador: "Lara - X" (App\View\PageTitle).
            $tabTitle = \App\View\PageTitle::make($pageTitle
                ?? \App\View\PageTitle::heading((string) ($header ?? ''), (string) $slot)
                ?? $navCurrent['label'] ?? null);
        @endphp
        <title>{{ $tabTitle }}</title>

        <!-- Icon -->
        <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon" />

        @include('partials.theme-script')

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700|unbounded:500,600,700|jetbrains-mono:500,600&display=swap" rel="stylesheet" />
        <script src="https://cdnjs.cloudflare.com/ajax/libs/webcamjs/1.0.25/webcam.min.js"></script>
        {{-- Só nas telas ainda não repaginadas: ver App\View\Components\AppLayout. --}}
        @if ($bootstrapGrid ?? true)
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap/dist/css/bootstrap-grid.min.css">
        @endif
        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- @vite(['resources/sass/app.scss', 'resources/js/app.js']) --}}

        <style>[x-cloak]{display:none!important;}</style>
        {{-- Entrada da capa, passo dos botões e sublinhado dos links: o mesmo
             movimento das telas de entrar e da página inicial. --}}
        @include('partials.entrada-estilos')
        {{ $css ?? '' }}
    </head>
    <body class="font-sans antialiased">
        @php
            $unreadNotifications = auth()->user()->unreadNotifications()->latest()->limit(8)->get();
        @endphp

        <script>
            // Estado da navegação: favoritos, recentes, o painel de Módulos e
            // a busca (Ctrl+K). Fica aqui, e nao inline no x-data,
            // porque leitura de localStorage precisa de try/catch — em janela
            // anonima o acesso lanca e derrubaria o menu inteiro.
            //
            // Favoritos e ordem do menu sao da CONTA: vem do servidor (prefs)
            // e cada mudanca e gravada la. O localStorage fica so de copia —
            // limpar os dados do navegador nao apaga mais os favoritos.
            window.laraShell = function (navIndex, navGroups, currentKey, prefs) {
                // Faixa de acentos combinantes do NFD. Montada por codigo de
                // caractere de proposito: escrita literal, seriam bytes
                // invisiveis no blade, que e justamente o que costuma virar
                // mojibake no round-trip de editor.
                var DIACRITICS = new RegExp('[' + String.fromCharCode(0x300) + '-' + String.fromCharCode(0x36f) + ']', 'g');

                function read(key, fallback) {
                    try {
                        var value = localStorage.getItem(key);
                        return value === null ? fallback : value;
                    } catch (e) {
                        return fallback;
                    }
                }

                function write(key, value) {
                    try {
                        localStorage.setItem(key, value);
                    } catch (e) {}
                }

                function readList(key) {
                    var parsed;

                    try {
                        parsed = JSON.parse(read(key, '[]'));
                    } catch (e) {
                        return [];
                    }

                    return Array.isArray(parsed) ? parsed : [];
                }

                // `null` no servidor = a pessoa nunca salvou: vale o que
                // este navegador tiver, e o init() sobe isso uma vez.
                prefs = prefs || {};
                var saved = prefs.saved || {};
                var fromServer = Array.isArray(saved.favorites) || Array.isArray(saved.order);
                var syncTimer = null;

                return {
                    navIndex: navIndex,
                    navGroups: navGroups,
                    currentKey: currentKey,
                    favorites: Array.isArray(saved.favorites) ? saved.favorites : readList('navFavorites'),
                    recent: readList('navRecent'),
                    navOrder: Array.isArray(saved.order) ? saved.order : readList('navOrder'),
                    paletteOpen: false,
                    organizerOpen: false,
                    launcherOpen: false,
                    launcherTab: 'todas',
                    dragKey: null,
                    query: '',
                    cursor: 0,

                    // A página aberta vai para o topo dos recentes. Só entra o
                    // que está no menu desta pessoa: tela de detalhe e perfil
                    // não têm chave (currentKey nulo) e não poluem a lista.
                    init() {
                        if (fromServer) {
                            // A copia local acompanha a conta.
                            write('navFavorites', JSON.stringify(this.favorites));
                            write('navOrder', JSON.stringify(this.navOrder));
                        } else if (this.favorites.length || this.navOrder.length) {
                            // Primeira vez com a conta vazia: sobe o que o
                            // navegador ja tinha.
                            this.syncPrefs();
                        }

                        if (!this.currentKey) {
                            return;
                        }

                        var key = this.currentKey;
                        this.recent = [key].concat(this.recent.filter(function (k) { return k !== key; })).slice(0, 8);
                        write('navRecent', JSON.stringify(this.recent));
                    },

                    // Grava favoritos e ordem na conta. Junta mudancas
                    // seguidas (arrastar, varias estrelas) num envio so; se
                    // falhar, a copia local segura ate a proxima mudanca.
                    syncPrefs() {
                        if (!prefs.url) {
                            return;
                        }

                        var self = this;
                        clearTimeout(syncTimer);
                        syncTimer = setTimeout(function () {
                            fetch(prefs.url, {
                                method: 'PUT',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': prefs.token || '',
                                },
                                body: JSON.stringify({ favorites: self.favorites, order: self.navOrder }),
                            }).catch(function () {});
                        }, 400);
                    },

                    // ----- Painel de Módulos -----

                    openLauncher(tab) {
                        this.launcherTab = tab || 'todas';
                        this.launcherOpen = true;
                        this.paletteOpen = false;
                    },

                    toggleLauncher(tab) {
                        if (this.launcherOpen) {
                            this.launcherOpen = false;
                            return;
                        }

                        this.openLauncher(tab);
                    },

                    // ----- Recentes -----

                    // Sem a página atual: ela já está na capa e no "você está em".
                    get recentItems() {
                        var index = this.navIndex;
                        var current = this.currentKey;

                        return this.recent
                            .filter(function (key) { return key !== current; })
                            .map(function (key) {
                                return index.find(function (item) { return item.key === key; });
                            })
                            .filter(Boolean)
                            .slice(0, 5);
                    },

                    // ----- Favoritos -----

                    isFav(key) {
                        return this.favorites.indexOf(key) !== -1;
                    },

                    setFavorites(list) {
                        this.favorites = list;
                        write('navFavorites', JSON.stringify(list));
                        this.syncPrefs();
                    },

                    toggleFav(key) {
                        this.setFavorites(this.isFav(key)
                            ? this.favorites.filter(function (k) { return k !== key; })
                            : this.favorites.concat([key]));
                    },

                    // Favorito e so a chave da rota: se o item sair do menu
                    // (permissao revogada, rota removida) ele simplesmente nao
                    // e encontrado no indice e some da lista.
                    get favItems() {
                        var index = this.navIndex;

                        return this.favorites
                            .map(function (key) {
                                return index.find(function (item) { return item.key === key; });
                            })
                            .filter(Boolean);
                    },

                    // ----- Ordem dos grupos do menu -----

                    get orderedNavKeys() {
                        var known = this.navGroups.map(function (g) { return g.key; });

                        var ordered = this.navOrder.filter(function (k) {
                            return known.indexOf(k) !== -1;
                        });

                        // Grupo que a pessoa ainda nao viu (permissao nova, item
                        // novo no codigo) entra na posicao padrao dele, e nao
                        // empilhado no fim, onde passaria despercebido.
                        known.forEach(function (key, i) {
                            if (ordered.indexOf(key) === -1) {
                                ordered.splice(Math.min(i, ordered.length), 0, key);
                            }
                        });

                        return ordered;
                    },

                    get orderedNavGroups() {
                        var groups = this.navGroups;

                        return this.orderedNavKeys
                            .map(function (key) {
                                return groups.find(function (g) { return g.key === key; });
                            })
                            .filter(Boolean);
                    },

                    // Vira `order` do flexbox: reordena sem mexer no DOM que o
                    // Blade montou.
                    navRank(key) {
                        var i = this.orderedNavKeys.indexOf(key);

                        return i === -1 ? 99 : i;
                    },

                    setNavOrder(list) {
                        this.navOrder = list;
                        write('navOrder', JSON.stringify(list));
                        this.syncPrefs();
                    },

                    resetNavOrder() {
                        this.setNavOrder([]);
                    },

                    get navOrderIsCustom() {
                        return this.navOrder.length > 0;
                    },

                    // ----- Reordenacao (setas e arrastar) -----

                    movedList(list, key, delta) {
                        var from = list.indexOf(key);

                        if (from === -1) {
                            return null;
                        }

                        var to = Math.min(list.length - 1, Math.max(0, from + delta));

                        if (to === from) {
                            return null;
                        }

                        var copy = list.slice();
                        copy.splice(to, 0, copy.splice(from, 1)[0]);

                        return copy;
                    },

                    moveNav(key, delta) {
                        var list = this.movedList(this.orderedNavKeys, key, delta);

                        if (list) {
                            this.setNavOrder(list);
                        }
                    },

                    moveFav(key, delta) {
                        var list = this.movedList(this.favorites, key, delta);

                        if (list) {
                            this.setFavorites(list);
                        }
                    },

                    // Arrastar reordena ao passar por cima do vizinho, sem
                    // esperar o soltar — assim a lista mostra o resultado
                    // enquanto a pessoa arrasta.
                    dragOverNav(key) {
                        var list = this.draggedOver(this.orderedNavKeys, key);

                        if (list) {
                            this.setNavOrder(list);
                        }
                    },

                    dragOverFav(key) {
                        var list = this.draggedOver(this.favorites, key);

                        if (list) {
                            this.setFavorites(list);
                        }
                    },

                    draggedOver(list, key) {
                        if (!this.dragKey || this.dragKey === key) {
                            return null;
                        }

                        var from = list.indexOf(this.dragKey);
                        var to = list.indexOf(key);

                        if (from === -1 || to === -1) {
                            return null;
                        }

                        var copy = list.slice();
                        copy.splice(to, 0, copy.splice(from, 1)[0]);

                        return copy;
                    },

                    // Busca sem acento e sem caixa: "servicos" acha
                    // "Serviços / Contratos".
                    fold(text) {
                        return (text || '').toString().normalize('NFD').replace(DIACRITICS, '').toLowerCase();
                    },

                    get results() {
                        var self = this;
                        var query = this.fold(this.query).trim();

                        if (!query) {
                            return this.favItems.length ? this.favItems : this.navIndex.slice(0, 8);
                        }

                        var terms = query.split(/\s+/);

                        return this.navIndex
                            .map(function (item) {
                                var label = self.fold(item.label);
                                var haystack = label + ' ' + self.fold(item.group);
                                var matches = terms.every(function (term) { return haystack.indexOf(term) !== -1; });

                                if (!matches) {
                                    return null;
                                }

                                // Quem comeca com o termo vem antes de quem so
                                // o contem, e o casamento no rotulo ganha do
                                // casamento no nome do grupo.
                                var score = label.indexOf(terms[0]) === 0 ? 0 : (label.indexOf(terms[0]) !== -1 ? 1 : 2);

                                return { item: item, score: score };
                            })
                            .filter(Boolean)
                            .sort(function (a, b) { return a.score - b.score; })
                            .map(function (hit) { return hit.item; })
                            .slice(0, 12);
                    },

                    openPalette() {
                        this.paletteOpen = true;
                        this.launcherOpen = false;
                        this.query = '';
                        this.cursor = 0;
                        this.$nextTick(function () {
                            if (this.$refs.paletteInput) {
                                this.$refs.paletteInput.focus();
                            }
                        }.bind(this));
                    },

                    closePalette() {
                        this.paletteOpen = false;
                    },

                    moveCursor(delta) {
                        var total = this.results.length;

                        if (!total) {
                            return;
                        }

                        this.cursor = (this.cursor + delta + total) % total;
                    },

                    openResult() {
                        var target = this.results[this.cursor];

                        if (target) {
                            window.location.href = target.url;
                        }
                    },
                };
            };
        </script>

        <div
            x-data="laraShell(@js($navIndex), @js($navGroups), @js($navCurrent['key'] ?? null), @js(['saved' => auth()->user()->nav_preferences, 'url' => url('/nav-preferences'), 'token' => csrf_token()]))"
            @keydown.window.ctrl.k.prevent="openPalette()"
            @keydown.window.meta.k.prevent="openPalette()"
            @keydown.escape.window="paletteOpen = false; launcherOpen = false"
            class="min-h-screen bg-canvas"
        >
            @include('partials.navigation-areas')

            <!-- Content -->
            <div class="nav-tabbar-pad">
                {{-- Capa da área da página atual, com as páginas irmãs como
                     abas e a estrela de favoritar. Item solto do menu (Home
                     Assistant) tem capa sem abas; criar/editar caem na aba do
                     recurso (ver Navigation::current()). --}}
                @if ($cover && $navCurrent)
                    <x-area-cover
                        :area="$navCurrent['group']['area']"
                        :title="__($navCurrent['group']['label'])"
                        :icon="$navCurrent['group']['glyph']"
                        :tabs="$navCurrent['tabs']"
                    >
                        <button type="button" @click="toggleFav(currentKey)" :aria-pressed="isFav(currentKey)"
                            class="inline-flex h-8 items-center gap-[7px] rounded-full border-[1.5px] px-[13px] text-[13px] font-bold transition"
                            style="border-color: rgb(var(--ci) / .35); background-color: rgb(var(--surface) / .55); color: rgb(var(--ci))">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linejoin="round" fill="none"
                                :fill="isFav(currentKey) ? 'currentColor' : 'none'" aria-hidden="true">
                                <path d="M11.48 3.5a.56.56 0 011.04 0l2.12 4.7 5.11.6c.47.05.66.64.31.96l-3.8 3.45 1.03 5.05c.09.46-.4.82-.81.59L12 16.3l-4.48 2.55c-.41.23-.9-.13-.81-.59l1.03-5.05-3.8-3.45c-.35-.32-.16-.91.31-.96l5.11-.6z" />
                            </svg>
                            <span x-text="isFav(currentKey) ? 'Favorito' : 'Favoritar'">Favoritar</span>
                        </button>
                        {{ $coverActions ?? '' }}
                    </x-area-cover>
                @endif

                <!-- Page Heading -->
                @if (isset($header))
                    <header>
                        <div class="max-w-7xl mx-auto pt-6 pb-2 px-4 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endif

                <!-- Page Content -->
                <main class="lara-tables">
                    {{ $slot }}
                </main>

                @include('partials.footer')
            </div>

            {{-- HAL (IA): balão no canto, em toda tela, para quem tem a
                 permissão. O sino mora na barra de cima. --}}
            @can(\App\Authorization\Permissions::LARA)
                @include('partials.lara-widget')
            @endcan

            <!-- Busca de páginas (Ctrl+K) -->
            @include('partials.nav-palette')

            <!-- Organizar menu: ordem dos grupos e dos favoritos -->
            @include('partials.nav-organizer')
        </div>

        {{-- JQUERY --}}
        <script
            src="https://code.jquery.com/jquery-3.7.1.js"
            integrity="sha256-eKhayi8LEQwp4NKxN+CfCh+3qOVUtJn3QNZ0TciWLP4="
            crossorigin="anonymous"></script>
        {{ $js ?? '' }}

        @auth
        {{-- Pop-up das notificações com `popup` (28/12/2026). Estilo próprio,
             pelas variáveis do tema: não depende de classe nova no build. --}}
        <style>
            #lara-popup[hidden] { display: none; }
            #lara-popup { position: fixed; inset: 0; z-index: 90; display: grid; place-items: center; padding: 16px; }
            #lara-popup .lp-backdrop { position: absolute; inset: 0; background: rgb(0 0 0 / .45); }
            #lara-popup .lp-card { position: relative; width: min(28rem, 100%); border-radius: 20px; border: 1px solid rgb(var(--line, 230 222 224));
                background: rgb(var(--surface)); color: rgb(var(--ink)); box-shadow: 0 24px 60px rgb(0 0 0 / .3);
                border-top: 6px solid rgb(var(--grena)); padding: 20px 22px 18px; }
            #lara-popup[data-kind="work_schedule_approved"] .lp-card { border-top-color: #15803d; }
            #lara-popup[data-kind="work_schedule_returned"] .lp-card { border-top-color: #d97706; }
            #lara-popup .lp-title { font-size: 1.05rem; font-weight: 700; margin: 0 0 6px; }
            #lara-popup .lp-message { font-size: .9rem; color: rgb(var(--ink-2)); margin: 0; white-space: pre-line; overflow-wrap: anywhere; }
            #lara-popup .lp-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; margin-top: 18px; }
            #lara-popup .lp-count { margin-right: auto; font-size: .75rem; color: rgb(var(--ink-3)); }
            #lara-popup .lp-btn { border-radius: 999px; padding: 8px 16px; font-size: .85rem; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid transparent; }
            #lara-popup .lp-open { background: rgb(var(--grena)); color: #fff; }
            #lara-popup .lp-open:hover { background: rgb(var(--grena-hover)); }
            #lara-popup .lp-later { background: transparent; color: rgb(var(--ink-2)); border-color: rgb(var(--line, 230 222 224)); }
        </style>
        <div id="lara-popup" hidden role="dialog" aria-modal="true" aria-labelledby="lara-popup-title">
            <div class="lp-backdrop" data-popup-backdrop></div>
            <div class="lp-card">
                <p class="lp-title" id="lara-popup-title" data-popup-title></p>
                <p class="lp-message" data-popup-message></p>
                <div class="lp-actions">
                    <span class="lp-count" data-popup-count></span>
                    <button type="button" class="lp-btn lp-later" data-popup-later>Depois</button>
                    <a class="lp-btn lp-open" data-popup-open href="#">Abrir a escala</a>
                </div>
            </div>
        </div>
        <script>
        (function () {
            const POLL_MS  = 30000;
            const ICON_URL = '{{ asset("favicon.ico") }}';
            let since = new Date().toISOString();

            function requestPermission() {
                if ('Notification' in window && Notification.permission === 'default') {
                    Notification.requestPermission();
                }
            }

            function showNotification(title, body, url, tag) {
                if (!('Notification' in window) || Notification.permission !== 'granted') return;
                const n = new Notification(title, { body: body, icon: ICON_URL, tag: tag || undefined });
                n.onclick = function () {
                    window.focus();
                    if (url) window.location.href = url;
                    n.close();
                };
            }

            // Pop-up dentro do Lara (28/12/2026): para as notificações com
            // `popup` (envio da escala ao RH e a resposta do RH). Aparece
            // mesmo sem a permissão do navegador; uma de cada vez. "Abrir"
            // marca como lida e leva à tela; "Depois" só fecha (o navegador
            // lembra e não reabre — continua no sino).
            const DISMISSED_KEY = 'lara-popups-dismissed';
            const queue = [];
            const queued = new Set();
            let current = null;

            function dismissed() {
                try { return JSON.parse(localStorage.getItem(DISMISSED_KEY) || '[]'); } catch (_) { return []; }
            }

            function dismiss(id) {
                const ids = dismissed().filter(function (x) { return x !== id; });
                ids.push(id);
                try { localStorage.setItem(DISMISSED_KEY, JSON.stringify(ids.slice(-100))); } catch (_) {}
            }

            function enqueue(popups) {
                const skip = dismissed();
                (popups || []).forEach(function (p) {
                    if (queued.has(p.id) || skip.indexOf(p.id) !== -1) return;
                    queued.add(p.id);
                    queue.push(p);
                });
                if (!current) next();
            }

            function next() {
                const box = document.getElementById('lara-popup');
                current = queue.shift() || null;
                if (!current) { box.hidden = true; return; }
                box.dataset.kind = current.kind || '';
                box.querySelector('[data-popup-title]').textContent = current.title;
                box.querySelector('[data-popup-message]').textContent = current.message;
                box.querySelector('[data-popup-open]').href = current.open;
                box.querySelector('[data-popup-open]').textContent = current.action || 'Abrir';
                box.querySelector('[data-popup-count]').textContent = queue.length ? '+' + queue.length + ' na fila' : '';
                box.hidden = false;
                box.querySelector('[data-popup-open]').focus();
            }

            document.addEventListener('click', function (e) {
                if (!current) return;
                if (e.target.closest('[data-popup-later]') || e.target.matches('[data-popup-backdrop]')) {
                    dismiss(current.id);
                    next();
                }
            });
            document.addEventListener('keydown', function (e) {
                if (current && e.key === 'Escape') { dismiss(current.id); next(); }
            });

            async function poll() {
                try {
                    const res = await fetch('/notifications/unread-json?since=' + encodeURIComponent(since), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    since = data.checked_at;
                    data.notifications.forEach(function (n) {
                        showNotification(n.title, n.message, n.url, n.id);
                    });
                    enqueue(data.popups);
                } catch (_) {}
            }

            requestPermission();
            poll(); // já na entrada: quem estava fora vê o pop-up que chegou
            setInterval(poll, POLL_MS);
        })();
        </script>

        {{-- Push no computador (28/12/2026, App\Services\Notifications\BrowserPush):
             chega com o Chrome/Edge em segundo plano, sem janela do Lara aberta.
             Quem já deu a permissão de notificação é inscrito sozinho (a não ser
             que tenha desligado neste computador); o botão fica no sino. --}}
        @php($pushKey = app(\App\Services\Notifications\BrowserPush::class)->publicKey())
        @if ($pushKey)
        <script>
        (function () {
            const KEY = {{ \Illuminate\Support\Js::from($pushKey) }};
            const STORE = {{ \Illuminate\Support\Js::from(route('notifications.push.store', absolute: false)) }};
            const OFF_KEY = 'lara-push-off';
            // Sessão nova a cada login (e o logout apaga a inscrição): confirma de novo.
            let synced = {{ session()->has(\App\Services\Notifications\BrowserPush::SESSION_KEY) ? 'true' : 'false' }};
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const supported = window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

            function keyBytes(base64) {
                const pad = '='.repeat((4 - base64.length % 4) % 4);
                const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
                return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
            }

            function send(method, body) {
                return fetch(STORE, {
                    method: method,
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(body),
                }).then(function (r) {
                    if (r.ok) return r.json();
                    return r.json().catch(function () { return {}; }).then(function (j) { throw new Error(j.message || 'Não deu certo. Tente de novo.'); });
                });
            }

            function payload(sub, test) {
                const json = sub.toJSON();
                const enc = (PushManager.supportedContentEncodings || ['aesgcm'])[0];
                return { endpoint: json.endpoint, keys: json.keys, contentEncoding: enc, test: !!test };
            }

            function paint(state, note) {
                document.querySelectorAll('[data-push-box]').forEach(function (box) {
                    box.hidden = state === 'unsupported';
                    const btn = box.querySelector('[data-push-toggle]');
                    const msg = box.querySelector('[data-push-note]');
                    btn.dataset.state = state;
                    btn.textContent = state === 'on' ? 'Desligar avisos neste computador' : 'Receber avisos no computador';
                    btn.disabled = state === 'busy';
                    msg.textContent = note || (state === 'on'
                        ? 'Ligados: chegam mesmo com o navegador minimizado.'
                        : state === 'blocked' ? 'O navegador bloqueou os avisos do Lara. Libere no cadeado ao lado do endereço.' : '');
                });
            }

            if (!supported) { paint('unsupported'); return; }

            let reg = null;

            async function subscribe(test) {
                const sub = await reg.pushManager.getSubscription()
                    || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(KEY) });
                await send('POST', payload(sub, test));
                synced = true;
                return sub;
            }

            async function turnOn() {
                paint('busy');
                const perm = await Notification.requestPermission();
                if (perm !== 'granted') { paint('blocked'); return; }
                try {
                    await subscribe(true);
                    localStorage.removeItem(OFF_KEY);
                    paint('on', 'Ligados. Em instantes chega um aviso de teste.');
                } catch (e) { paint('off', e.message); }
            }

            async function turnOff() {
                paint('busy');
                try {
                    const sub = await reg.pushManager.getSubscription();
                    if (sub) {
                        await send('DELETE', { endpoint: sub.endpoint }).catch(function () {});
                        await sub.unsubscribe();
                    }
                    localStorage.setItem(OFF_KEY, '1');
                    paint('off', 'Desligados neste computador. O sino e a janela do Lara continuam.');
                } catch (e) { paint('on', e.message); }
            }

            document.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-push-toggle]');
                if (!btn || !reg) return;
                e.preventDefault();
                btn.dataset.state === 'on' ? turnOff() : turnOn();
            });

            navigator.serviceWorker.register('/sw.js').then(async function (r) {
                reg = r;
                const sub = await reg.pushManager.getSubscription();
                const off = localStorage.getItem(OFF_KEY) === '1';

                if (Notification.permission === 'denied') { paint('blocked'); return; }

                if (Notification.permission === 'granted' && !off) {
                    // Já deu a permissão: inscreve (ou confirma, uma vez por sessão,
                    // que este computador é de quem está logado agora).
                    if (!sub || !synced) {
                        try { await subscribe(false); } catch (_) { paint(sub ? 'on' : 'off'); return; }
                    }
                    paint('on');
                    return;
                }

                paint(sub && !off ? 'on' : 'off');
            }).catch(function () { paint('unsupported'); });
        })();
        </script>
        @endif
        @endauth
    </body>
</html>

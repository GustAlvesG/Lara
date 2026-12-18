{{--
    Novo contrato, em passos como o documento comum (signature.documents.
    partials.steps): 1. Contrato (setor, modelo, papel do clube, título); 2. Outra parte (a
    contratada — ou a contratante, com o clube contratado —, com busca no cadastro). Ao criar, ela já entra como
    parte e como quem assina pela contratada; o editor abre nas variáveis,
    cláusulas e signatários (04/11/2026, pedido do usuário).

    10/12/2026: terceira opção, "A partir de um Word" — envia o .docx e escolhe
    se o Lara organiza sozinho ou se a pessoa marca onde começa e termina cada
    parte (ContractImportController). Contrato novo numa tela só: os dois
    blocos (contrato e contratado) aparecem juntos, sem passos.

    05/11/2026: no alto, Contrato ou Aditivo. Aditivo é um formulário à parte
    (kind=addendum + o contrato assinado): nasce com as partes, o CNPJ, as
    variáveis e quem assina pela contratada do último aditivo assinado (ou do
    principal) — ContractService::createAddendum.
--}}
@php
    $field = 'w-full rounded-xl border border-line-strong bg-surface px-4 py-2.5 text-sm text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint';
    $label = 'mb-1 block text-sm font-bold text-ink';
    $card = 'space-y-5 rounded-card bg-surface p-6 shadow-card';
    $tipo = old('party.kind', 'pj');
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page narrow>
        <x-page-title title="Novo contrato" :back="route('contracts.index')">
            Do zero, de um modelo, de um contrato assinado (aditivo) ou de um Word. O texto se escreve no editor, em tela cheia.
        </x-page-title>

        @include('partials.alerts')

        @if($sectors->isEmpty())
            <x-empty-state icon="x">
                Você não está em nenhum setor. Peça à TI para incluí-lo no seu setor antes de redigir contratos —
                o contrato pertence ao setor de quem o redige.
            </x-empty-state>
        @else
            @php $tipoInicial = old('kind') === 'addendum' ? 'addendum' : (old('tipo_novo') === 'word' || $errors->has('file') ? 'word' : 'contract'); @endphp
            {{-- O que redigir: cartões com o que cada opção faz (UX, 11/11/2026). --}}
            @php
                $opcoesNovo = [
                    'contract' => ['Contrato novo', 'Do zero ou de um modelo da Biblioteca. Você diz se o clube contrata ou é contratado, informa a outra parte e segue para as cláusulas.', 'doc'],
                    'addendum' => ['Aditivo de contrato assinado', 'Parte de um contrato já assinado: partes, CNPJ e variáveis vêm prontos dele.', 'plus'],
                    'word' => ['A partir de um Word', 'Envie um .docx, mesmo mal formatado: o Lara separa cláusulas e itens, ou você marca onde começa e termina cada parte.', 'download'],
                ];
            @endphp
            <fieldset class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <legend class="mb-2 text-sm font-bold text-ink">O que você vai redigir?</legend>
                @foreach($opcoesNovo as $valor => [$rotulo, $explica, $glyph])
                    <label class="group cursor-pointer">
                        <input type="radio" name="tipo_novo" value="{{ $valor }}" class="peer sr-only" data-new-kind @checked($tipoInicial === $valor)>
                        <span class="flex h-full items-start gap-3 rounded-card border-2 border-line bg-surface p-4 shadow-card transition group-hover:border-line-strong peer-checked:border-[rgb(var(--pen-ink))] peer-checked:bg-[rgb(var(--pen-ink)/.05)] peer-focus-visible:ring-4 peer-focus-visible:ring-grena-tint dark:peer-checked:border-[rgb(var(--pen-glow))]">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[rgb(var(--pen-ink))] text-white">
                                <x-icon :name="$glyph" class="h-5 w-5" />
                            </span>
                            <span class="min-w-0">
                                <span class="block font-display text-base font-semibold tracking-tight text-ink">{{ $rotulo }}</span>
                                <span class="mt-0.5 block text-sm text-ink-2">{{ $explica }}</span>
                            </span>
                        </span>
                    </label>
                @endforeach
            </fieldset>

            {{-- Aditivo: escolhe o contrato assinado; partes, variáveis e o signatário da contratada vêm dele. --}}
            <form method="POST" action="{{ route('contracts.store') }}" @class(['lara-form space-y-5', 'hidden' => $tipoInicial !== 'addendum']) data-addendum-create>
                @csrf
                <input type="hidden" name="kind" value="addendum">
                <section class="{{ $card }}">
                    @if($originals->isEmpty())
                        <p class="text-sm text-ink-2">Nenhum contrato assinado que você possa ver. Aditivo só de contrato já assinado.</p>
                    @else
                        <div>
                            <label for="parent_id" class="{{ $label }}">Aditivo do contrato</label>
                            <select name="parent_id" id="parent_id" class="{{ $field }}" required>
                                <option value="">Escolha o contrato assinado…</option>
                                @foreach($originals as $original)
                                    <option value="{{ $original->id }}" @selected((int) old('parent_id') === $original->id)>
                                        {{ $original->number }} — {{ $original->title }}{{ $original->counterpartyName() ? ' — ' . $original->counterpartyName() : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('parent_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                            <p class="mt-1 text-xs text-ink-3">Só contratos já assinados. O aditivo fica no setor do contrato e ganha o número dele com A1, A2…</p>
                        </div>
                        <div>
                            <label for="addendum_title" class="{{ $label }}">Título (nome interno)</label>
                            <input type="text" name="title" id="addendum_title" maxlength="200" value="{{ old('title') }}" class="{{ $field }}"
                                   placeholder="Em branco = Termo aditivo ao contrato CT-e - …">
                        </div>
                        <p class="text-xs text-ink-3">
                            Vêm do último aditivo assinado (ou do contrato, se não houver): a contratada e os fiadores, o CNPJ do clube,
                            as variáveis e quem assina pela contratada. Testemunhas e fiador que assina, você escolhe de novo. No texto,
                            use também as variáveis do contrato original (<code class="font-mono">[[original:…]]</code>, em "Inserir variável").
                        </p>
                        <div class="flex justify-end">
                            <x-primary-button>Criar aditivo e ir para as cláusulas</x-primary-button>
                        </div>
                    @endif
                </section>
            </form>

            {{-- A partir de um Word (10/12/2026): o .docx vira contrato em rascunho. --}}
            <form method="POST" action="{{ route('contracts.import.store') }}" enctype="multipart/form-data" @class(['lara-form space-y-5', 'hidden' => $tipoInicial !== 'word']) data-word-create>
                @csrf
                <section class="{{ $card }}">
                    <div>
                        <label for="word_sector_id" class="{{ $label }}">Setor</label>
                        <select name="sector_id" id="word_sector_id" class="{{ $field }}" required>
                            @foreach($sectors as $sector)
                                <option value="{{ $sector->id }}" @selected((int) old('sector_id') === $sector->id)>{{ $sector->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="word_file" class="{{ $label }}">Arquivo do Word (.docx)</label>
                        <input type="file" name="file" id="word_file" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required
                               class="block w-full rounded-xl border border-dashed border-line-strong bg-subtle/60 px-4 py-6 text-sm text-ink file:mr-4 file:rounded-full file:border-0 file:bg-grena file:px-4 file:py-2 file:text-sm file:font-bold file:text-white">
                        @error('file')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-ink-3">
                            Pode ser qualquer Word, mesmo mal formatado. Arquivo .doc antigo: abra no Word e salve como .docx.
                            O texto não muda; a numeração, a qualificação e as assinaturas passam a ser do Lara.
                        </p>
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="{{ $label }}">Como separar as cláusulas</legend>
                        @foreach([
                            'auto' => ['O Lara organiza sozinho (recomendado)', 'Reconhece cláusulas, itens, subitens e alíneas pelo próprio documento e abre o editor. O que ficar em dúvida aparece na aba Importação. Se não reconhecer sozinho, pede ao Claude só para apontar os títulos: o começo de cada parágrafo vai à Anthropic, sem CPF, CNPJ e e-mail.'],
                            'manual' => ['Eu marco onde começa e termina cada parte', 'Você vê o Word em parágrafos e aponta a abertura, os considerandos, cada cláusula e o fecho. Dá para partir da sugestão do Lara.'],
                        ] as $valor => [$rotulo, $explica])
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 hover:border-line-strong">
                                <input type="radio" name="mode" value="{{ $valor }}" class="mt-1" @checked(old('mode', 'auto') === $valor)>
                                <span><span class="block text-sm font-bold text-ink">{{ $rotulo }}</span><span class="block text-xs text-ink-2">{{ $explica }}</span></span>
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="flex items-center justify-end gap-3">
                        <span class="hidden text-sm text-ink-2" data-word-wait aria-live="polite">Lendo o Word… pode levar alguns segundos.</span>
                        <x-primary-button data-word-submit>Enviar o Word</x-primary-button>
                    </div>
                </section>
            </form>

            <form method="POST" action="{{ route('contracts.store') }}" @class(['lara-form space-y-5', 'hidden' => $tipoInicial !== 'contract']) data-contract-create>
                @csrf

                {{-- 1. Contrato --}}
                <section class="{{ $card }}" data-step="Contrato" data-step-keys="sector_id,model_id,club_role,title">
                    <div>
                        <label for="sector_id" class="{{ $label }}">Setor</label>
                        <select name="sector_id" id="sector_id" class="{{ $field }}" required>
                            @foreach($sectors as $sector)
                                <option value="{{ $sector->id }}" @selected((int) old('sector_id') === $sector->id)>{{ $sector->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-ink-3">Só o setor escolhido (e a Gerência) vê este contrato.</p>
                        @error('sector_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="model_id" class="{{ $label }}">Modelo</label>
                        <select name="model_id" id="model_id" class="{{ $field }}">
                            <option value="">Em branco</option>
                            @foreach($models as $model)
                                <option value="{{ $model->id }}" data-sector="{{ $model->sector_id }}" data-club-role="{{ $model->content['club_role'] ?? 'contratante' }}" @selected((int) old('model_id') === $model->id)>
                                    {{ $model->name }} — {{ $model->sector_name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-ink-3">O modelo traz título, termos das partes, variáveis (sem valor), considerandos e cláusulas.</p>
                    </div>

                    {{-- O clube contrata ou é contratado (18/12/2026). O modelo escolhido marca o dele. --}}
                    <div>
                        <span class="{{ $label }}" id="club_role_label">Neste contrato, o clube é</span>
                        <div class="inline-flex w-fit gap-1 rounded-full bg-subtle p-1" role="radiogroup" aria-labelledby="club_role_label">
                            @foreach(\App\Services\Signature\Contracts\ContractContent::CLUB_ROLES as $valor => $rotulo)
                                <label class="cursor-pointer">
                                    <input type="radio" name="club_role" value="{{ $valor }}" class="peer sr-only" data-club-role @checked(old('club_role', 'contratante') === $valor)>
                                    <span class="inline-flex h-10 items-center rounded-full px-4 text-sm font-bold text-ink-2 transition peer-checked:bg-surface peer-checked:text-ink peer-checked:shadow-card peer-focus-visible:ring-4 peer-focus-visible:ring-grena-tint">{{ $rotulo === 'Contratado' ? 'Contratado (presta o serviço)' : 'Contratante (contrata o serviço)' }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-ink-3">Contratado: o clube presta o serviço, cede o espaço ou vende o patrocínio, e a outra parte é a CONTRATANTE. Dá para trocar depois, no editor (aba Partes).</p>
                        @error('club_role')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="title" class="{{ $label }}">Título</label>
                        <input type="text" name="title" id="title" maxlength="200" value="{{ old('title') }}" class="{{ $field }}"
                               placeholder="Contrato de prestação de serviços (em branco = o do modelo)">
                        @error('title')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                    </div>
                </section>

                {{-- 2. A outra parte (a contratada ou, com o clube contratado, a contratante) --}}
                <section class="{{ $card }}" data-step="Outra parte" data-step-keys="party">
                    <div class="rounded-2xl border border-dashed border-line-strong bg-subtle/60 p-4">
                        <label for="party_search" class="mb-1 block text-sm font-bold text-ink">Já contratou antes? Busque nos Prestadores</label>
                        <p class="mb-2 text-xs text-ink-3">Achando, os campos abaixo se preenchem sozinhos. Senão, preencha: ao criar, a outra parte fica guardada.</p>
                        <div class="relative">
                            <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-ink-3" />
                            <input type="search" id="party_search" data-member-search data-party-search class="{{ $field }} pl-10" placeholder="Nome, CNPJ ou CPF" autocomplete="off">
                        </div>
                        <div data-party-results class="mt-2 grid gap-1.5" aria-live="polite"></div>
                    </div>

                    <div class="inline-flex w-fit gap-1 rounded-full bg-subtle p-1" role="radiogroup" aria-label="Tipo da outra parte">
                        @foreach(['pj' => 'Empresa (CNPJ)', 'pf' => 'Pessoa física (CPF)'] as $valor => $rotulo)
                            <label class="cursor-pointer">
                                <input type="radio" name="party[kind]" value="{{ $valor }}" class="peer sr-only" data-party-kind @checked($tipo === $valor)>
                                <span class="inline-flex h-10 items-center rounded-full px-4 text-sm font-bold text-ink-2 transition peer-checked:bg-surface peer-checked:text-ink peer-checked:shadow-card peer-focus-visible:ring-4 peer-focus-visible:ring-grena-tint">{{ $rotulo }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="party_name" class="{{ $label }}">Nome / razão social</label>
                            <input type="text" id="party_name" name="party[name]" value="{{ old('party.name') }}" class="{{ $field }}" maxlength="200" required>
                            @error('party.name')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="party_document" class="{{ $label }}" data-doc-label>{{ $tipo === 'pf' ? 'CPF' : 'CNPJ' }}</label>
                            <input type="text" id="party_document" name="party[document]" value="{{ old('party.document') }}" class="{{ $field }}" maxlength="20" required>
                            @error('party.document')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="party_phone" class="{{ $label }}">Telefone</label>
                            <input type="text" id="party_phone" name="party[phone]" value="{{ old('party.phone') }}" class="{{ $field }}" maxlength="30">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="party_address" class="{{ $label }}">Endereço (sede ou residência)</label>
                            <input type="text" id="party_address" name="party[address]" value="{{ old('party.address') }}" class="{{ $field }}" maxlength="300" required
                                   placeholder="Rua, nº, bairro, cidade/UF, CEP">
                            @error('party.address')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div data-only="pj" @class(['grid grid-cols-1 gap-4 sm:col-span-2 sm:grid-cols-2', 'hidden' => $tipo === 'pf'])>
                            <div>
                                <label for="party_rep_name" class="{{ $label }}">Representante (quem assina pela empresa)</label>
                                <input type="text" id="party_rep_name" name="party[rep_name]" value="{{ old('party.rep_name') }}" class="{{ $field }}" maxlength="200" @required($tipo === 'pj')>
                                @error('party.rep_name')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="party_rep_cpf" class="{{ $label }}">CPF do representante</label>
                                <input type="text" id="party_rep_cpf" name="party[rep_cpf]" value="{{ old('party.rep_cpf') }}" class="{{ $field }}" maxlength="14" inputmode="numeric" @required($tipo === 'pj')>
                                @error('party.rep_cpf')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div data-only="pf" @class(['sm:col-span-2', 'hidden' => $tipo !== 'pf'])>
                            <label for="party_gender" class="{{ $label }}">Concordância ("inscrito/inscrita")</label>
                            <select id="party_gender" name="party[gender]" class="{{ $field }}">
                                <option value="m" @selected(old('party.gender', 'm') === 'm')>Masculino</option>
                                <option value="f" @selected(old('party.gender') === 'f')>Feminino</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="party_email" class="{{ $label }}">E-mail</label>
                            <input type="email" id="party_email" name="party[email]" value="{{ old('party.email') }}" class="{{ $field }}" maxlength="150">
                            <p class="mt-1 text-xs text-ink-3">Para mandar o link de assinatura a distância a quem assina pela outra parte.</p>
                            @error('party.email')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="party_details" class="{{ $label }}">Qualificação complementar (opcional)</label>
                            <textarea id="party_details" name="party[details]" rows="2" class="{{ $field }}" maxlength="500"
                                      placeholder="Pessoa física: brasileira, casada, empresária, RG nº …   Empresa: Inscrição Estadual nº …">{{ old('party.details') }}</textarea>
                        </div>
                    </div>
                    <p class="text-xs text-ink-3">
                        A outra parte fica guardada em Prestadores para os próximos contratos e já entra em "Quem assina".
                        Fiadores e outras partes se incluem no editor.
                    </p>
                </section>

                {{-- Numa tela só (10/12/2026): sem os passos, contrato e outra parte aparecem juntos. --}}
                <div class="flex flex-wrap justify-end gap-2" data-step-actions>
                    <x-primary-button>Criar e abrir o documento</x-primary-button>
                </div>
            </form>
        @endif
    </x-page>

    <script>
        (function () {
            var form = document.querySelector('[data-contract-create]');
            if (!form) return;

            // Contrato novo × aditivo × Word: um formulário de cada.
            var formularios = {
                contract: form,
                addendum: document.querySelector('[data-addendum-create]'),
                word: document.querySelector('[data-word-create]'),
            };
            document.querySelectorAll('[data-new-kind]').forEach(function (r) {
                r.addEventListener('change', function () {
                    if (!r.checked) return;
                    Object.keys(formularios).forEach(function (k) { formularios[k].classList.toggle('hidden', k !== r.value); });
                });
            });
            formularios.word.addEventListener('submit', function () {
                formularios.word.querySelector('[data-word-wait]').classList.remove('hidden');
                formularios.word.querySelector('[data-word-submit]').disabled = true;
            });

            // O modelo é do setor: ao trocar o setor, só os modelos dele ficam escolhíveis.
            var setor = document.getElementById('sector_id');
            var modelo = document.getElementById('model_id');
            function filtra() {
                Array.prototype.forEach.call(modelo.options, function (op) {
                    if (!op.dataset.sector) return;
                    op.hidden = op.dataset.sector !== setor.value;
                    if (op.hidden && op.selected) modelo.value = '';
                });
            }
            setor.addEventListener('change', filtra);
            filtra();

            // O modelo diz o papel do clube (18/12/2026); a pessoa ainda pode trocar.
            modelo.addEventListener('change', function () {
                var op = modelo.options[modelo.selectedIndex];
                var papel = (op && op.dataset.clubRole) || 'contratante';
                var radio = form.querySelector('[data-club-role][value="' + papel + '"]');
                if (radio) radio.checked = true;
            });

            // Empresa × pessoa física: troca os campos do representante e o rótulo do documento.
            function tipo() {
                var marcado = form.querySelector('[data-party-kind]:checked');
                return marcado ? marcado.value : 'pj';
            }
            function aplicaTipo() {
                var t = tipo();
                form.querySelectorAll('[data-only]').forEach(function (bloco) {
                    var mostra = bloco.getAttribute('data-only') === t;
                    bloco.classList.toggle('hidden', !mostra);
                    bloco.querySelectorAll('input').forEach(function (campo) {
                        if (bloco.getAttribute('data-only') === 'pj') campo.required = mostra;
                    });
                });
                form.querySelector('[data-doc-label]').textContent = t === 'pf' ? 'CPF' : 'CNPJ';
            }
            form.querySelectorAll('[data-party-kind]').forEach(function (r) { r.addEventListener('change', aplicaTipo); });
            aplicaTipo();

            // Busca no cadastro de contratadas (a mesma do editor).
            var busca = form.querySelector('[data-party-search]');
            var caixa = form.querySelector('[data-party-results]');
            var lista = [];
            var espera = null;
            function escapa(t) {
                return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }
            busca.addEventListener('input', function () {
                clearTimeout(espera);
                var termo = busca.value.trim();
                if (termo.length < 2) { caixa.innerHTML = ''; return; }
                espera = setTimeout(function () {
                    fetch(@json(route('contracts.parties')) + '?q=' + encodeURIComponent(termo), { headers: { 'Accept': 'application/json' } })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            lista = res;
                            caixa.innerHTML = res.length
                                ? res.map(function (p, i) {
                                    return '<button type="button" class="flex w-full items-center justify-between gap-3 rounded-xl bg-surface px-4 py-2.5 text-left text-sm shadow-card ring-1 ring-line transition hover:ring-line-strong focus:outline-none focus-visible:ring-4 focus-visible:ring-grena-tint" data-party-pick="' + i + '">'
                                        + '<span class="min-w-0"><span class="block truncate font-semibold text-ink">' + escapa(p.name) + '</span>'
                                        + '<span class="block font-mono text-xs text-ink-3">' + escapa(p.document) + '</span></span>'
                                        + '<span class="shrink-0 text-xs font-bold text-grena-ink">Usar</span></button>';
                                }).join('')
                                : '<p class="px-1 text-xs text-ink-3">Nada no cadastro. Preencha abaixo: ao criar, fica guardado.</p>';
                        });
                }, 350);
            });
            caixa.addEventListener('click', function (e) {
                var b = e.target.closest('[data-party-pick]');
                if (!b) return;
                var p = lista[+b.getAttribute('data-party-pick')] || {};
                var radio = form.querySelector('[data-party-kind][value="' + (p.kind === 'pf' ? 'pf' : 'pj') + '"]');
                if (radio) radio.checked = true;
                ['name', 'document', 'address', 'details', 'rep_name', 'rep_cpf', 'email', 'phone', 'gender'].forEach(function (c) {
                    var el = form.querySelector('[name="party[' + c + ']"]');
                    if (el && p[c] != null) el.value = p[c];
                });
                aplicaTipo();
                caixa.innerHTML = '';
                busca.value = '';
            });
        })();
    </script>
</x-app-layout>

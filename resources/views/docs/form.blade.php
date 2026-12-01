{{--
    Escrever e editar documentação. Três jeitos de escrever, em abas:
      - Editor visual (padrão): como um editor de texto, com código, tabela,
        quadros de aviso, imagem e link para outra documentação;
      - Markdown: para quem prefere (ou para colar um .md);
      - HTML: avançado.
    Grava o que foi escrito (`source`, no formato da aba ativa) e o servidor
    monta o HTML limpo (DocContent). A prévia ao lado vem do mesmo DocContent:
    a prévia é a documentação que vai sair.

    Trocar de aba: Visual ⇄ HTML levam o texto junto (é HTML dos dois lados);
    Markdown → Visual/HTML converte pelo servidor; Visual/HTML → Markdown não
    converte (a aba Markdown guarda o próprio texto).

    Nada de chaves duplas literais fora das diretivas (o Blade compilaria).
--}}
@php
    use App\Models\Docs\Doc;
    use App\Models\Docs\DocVersion;

    $editing = $doc->exists;
    $hint = 'mt-1.5 text-xs text-ink-3';
    $tool = 'inline-flex h-8 items-center gap-1.5 rounded-full border border-line-strong bg-surface px-3 text-[13px] font-bold text-ink transition hover:border-ink-3 disabled:opacity-50';
    $square = 'inline-grid h-8 min-w-8 place-items-center rounded-lg px-2 text-[13px] font-bold text-ink transition hover:bg-subtle';
    $format = old('format', $version?->format ?? DocVersion::FORMAT_VISUAL);
    $source = old('source', $version?->source ?? '');
    $chosenSectors = array_map('intval', old('sector_ids', $selectedSectors));
@endphp

<x-app-layout :bootstrap-grid="false">
    @vite('resources/js/docs.js')

    <x-page wide>
        <x-page-title :title="$editing ? 'Editar documentação' : 'Nova documentação'" :back="$editing ? route('club-docs.show', $doc) : route('club-docs.index')">
            @if ($editing)
                {{ $doc->title }} · versão {{ $doc->versions_count }}. Salvar cria a versão {{ $doc->versions_count + 1 }}; as anteriores ficam no histórico.
            @else
                Escreva o processo como você explicaria a um colega novo. Dá para salvar como rascunho e publicar depois.
            @endif
        </x-page-title>

        @include('partials.alerts')

        @if (session('doc_conflict'))
            @php $conflict = session('doc_conflict'); @endphp
            <div class="rounded-2xl bg-warn-soft px-5 py-4 text-warn" role="alert">
                <p class="font-bold">Alguém salvou esta documentação enquanto você editava</p>
                <p class="mt-1 text-sm text-ink-2">
                    A versão {{ $conflict['number'] }} foi salva por {{ $conflict['by'] }} em {{ $conflict['at'] }}. Seu texto continua aqui embaixo, nada se perdeu.
                    <a href="{{ route('club-docs.show', $doc) }}" target="_blank" class="font-bold underline">Abrir a versão dela em outra aba</a> para comparar;
                    depois, marque "Salvar mesmo assim" no fim da página — a versão dela continua no histórico.
                </p>
            </div>
        @endif

        <form method="POST" action="{{ $editing ? route('club-docs.update', $doc) : route('club-docs.store') }}"
              x-data="docEditor({{ Js::from([
                  'format' => $format,
                  'source' => $source,
                  'visibility' => old('visibility', $doc->visibility ?? Doc::VISIBILITY_GENERAL),
                  'previewUrl' => route('club-docs.preview'),
                  'uploadUrl' => route('club-docs.images.store'),
                  'linkUrl' => route('club-docs.link-search'),
              ]) }})"
              @submit="beforeSubmit()"
              class="flex flex-col gap-4">
            @csrf
            @if ($editing)
                @method('PUT')
                <input type="hidden" name="base_version_id" value="{{ old('base_version_id', $doc->current_version_id) }}">
            @endif
            <input type="hidden" name="format" :value="format">
            <input type="hidden" name="source" x-ref="sourceField">

            <section class="rounded-card bg-surface p-5 shadow-card sm:p-6">
                <h3 class="mb-4 text-base font-bold text-ink">Sobre a documentação</h3>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <x-input-label for="title" class="mb-1.5">Título <span class="text-danger">*</span></x-input-label>
                        <x-text-input type="text" name="title" id="title" required maxlength="200" value="{{ old('title', $doc->title) }}" placeholder="Ex.: Backup dos bancos SQL Server da VM Multiclubes" />
                        @if ($editing)
                            <p class="{{ $hint }}">O endereço não muda com o título: <span class="font-mono">{{ route('club-docs.show', $doc) }}</span></p>
                        @endif
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>

                    <div class="md:col-span-2">
                        <x-input-label for="summary" value="Resumo" class="mb-1.5" />
                        <textarea name="summary" id="summary" maxlength="500" rows="2"
                                  class="w-full rounded-2xl border border-line-strong bg-surface px-4 py-3 text-[15px] text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint"
                                  placeholder="Uma ou duas frases: o que a documentação explica e para quem.">{{ old('summary', $doc->summary) }}</textarea>
                        <p class="{{ $hint }}">Aparece no cartão da lista e no topo da leitura.</p>
                        <x-input-error :messages="$errors->get('summary')" class="mt-1" />
                    </div>

                    <fieldset>
                        <legend class="mb-1.5 text-sm font-bold text-ink">Quem lê</legend>
                        <div class="flex flex-col gap-2">
                            <label class="flex items-start gap-2 text-sm text-ink">
                                <input type="radio" name="visibility" value="{{ Doc::VISIBILITY_GENERAL }}" x-model="visibility" class="mt-0.5 text-grena focus:ring-grena-tint">
                                <span><span class="font-bold">Geral</span> — todo mundo que entra no Lara.</span>
                            </label>
                            <label class="flex items-start gap-2 text-sm text-ink">
                                <input type="radio" name="visibility" value="{{ Doc::VISIBILITY_SECTORS }}" x-model="visibility" class="mt-0.5 text-grena focus:ring-grena-tint">
                                <span><span class="font-bold">Só alguns setores</span> — quem não está neles não vê nem acha na busca.</span>
                            </label>
                        </div>
                        <div x-show="visibility === '{{ Doc::VISIBILITY_SECTORS }}'" x-cloak class="mt-3 grid grid-cols-1 gap-1.5 rounded-2xl bg-subtle p-3 sm:grid-cols-2">
                            @forelse ($sectors as $sector)
                                <label class="flex items-center gap-2 text-sm {{ $sector['locked'] ? 'text-ink-3' : 'text-ink' }}" @if ($sector['locked']) title="Você não é deste setor: só quem gerencia as documentações mexe nele." @endif>
                                    <input type="checkbox" name="sector_ids[]" value="{{ $sector['id'] }}" class="rounded text-grena focus:ring-grena-tint"
                                           @checked(in_array($sector['id'], $chosenSectors, true)) @disabled($sector['locked'])>
                                    {{ $sector['name'] }} @if ($sector['locked'])<x-icon name="lock" class="h-3.5 w-3.5" />@endif
                                </label>
                            @empty
                                <p class="text-sm text-ink-3">Você não está em nenhum setor: a documentação só pode ser geral.</p>
                            @endforelse
                        </div>
                        <x-input-error :messages="$errors->get('sector_ids')" class="mt-1" />
                    </fieldset>

                    <div class="flex flex-col gap-5">
                        <div>
                            <x-input-label for="status" value="Situação" class="mb-1.5" />
                            @if ($doc->status === Doc::STATUS_ARCHIVED)
                                <input type="hidden" name="status" value="{{ Doc::STATUS_PUBLISHED }}">
                                <p class="rounded-2xl bg-subtle px-4 py-3 text-sm text-ink-2">Arquivada — continua arquivada ao salvar. Para voltar à lista, use "Desarquivar" na leitura.</p>
                            @else
                                <x-select-input name="status" id="status">
                                    <option value="{{ Doc::STATUS_PUBLISHED }}" @selected(old('status', $doc->status) === Doc::STATUS_PUBLISHED)>Publicada — aparece para quem lê</option>
                                    <option value="{{ Doc::STATUS_DRAFT }}" @selected(old('status', $doc->status) === Doc::STATUS_DRAFT)>Rascunho — só quem edita vê</option>
                                </x-select-input>
                            @endif
                        </div>

                        {{-- Tags: o mesmo campo dos Avisos e do InfoClube — Enter adiciona. --}}
                        <div x-data="docTags({{ Js::from(array_values((array) old('tags', $tags))) }})">
                            <span class="mb-1.5 block text-sm font-bold text-ink">Tags</span>
                            <div class="flex min-h-11 flex-wrap items-center gap-2 rounded-xl border border-line-strong bg-surface p-2 transition focus-within:border-grena focus-within:ring-4 focus-within:ring-grena-tint" @click="$refs.tagField.focus()">
                                <template x-for="(tag, index) in items" :key="index">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-area-info px-2 py-1 text-xs font-semibold text-area-info-ink">
                                        <span x-text="'#' + tag"></span>
                                        <input type="hidden" name="tags[]" :value="tag">
                                        <button type="button" @click.stop="remove(index)" class="opacity-70 hover:opacity-100" title="Remover tag">
                                            <x-icon name="x" class="h-3 w-3" />
                                        </button>
                                    </span>
                                </template>
                                <input type="text" x-ref="tagField" x-model="draft"
                                       @keydown.enter.prevent="add()"
                                       @keydown.,.prevent="add()"
                                       @keydown.backspace="if (draft === '') removeLast()"
                                       @blur="add()"
                                       aria-label="Adicionar tag"
                                       placeholder="Digite e tecle Enter…"
                                       class="min-w-[120px] flex-1 border-0 bg-transparent p-0 text-sm text-ink placeholder:text-ink-3 focus:ring-0">
                            </div>
                            <p class="{{ $hint }}">Tags inexistentes são criadas automaticamente. Não diferencia maiúsculas de minúsculas.</p>
                            <x-input-error :messages="$errors->get('tags')" class="mt-1" />
                            @if ($knownTags->isNotEmpty())
                                <div class="mt-2 flex flex-wrap gap-1">
                                    @foreach ($knownTags->take(30) as $known)
                                        <button type="button" x-show="!items.includes(@js($known))"
                                                class="rounded-full bg-subtle px-2 py-0.5 text-[11px] font-bold text-ink-3 hover:bg-grena-tint hover:text-grena-ink"
                                                @click="addName(@js($known))">#{{ $known }}</button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            <section class="rounded-card bg-surface p-5 shadow-card sm:p-6">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-base font-bold text-ink">Texto</h3>
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="inline-flex rounded-full border border-line-strong bg-subtle p-1" role="tablist" aria-label="Como escrever">
                            @foreach (DocVersion::FORMATS as $value => $label)
                                <button type="button" role="tab" :aria-selected="(format === '{{ $value }}').toString()" @click="switchTo('{{ $value }}')"
                                        class="h-8 rounded-full px-4 text-[13px] font-bold transition" :class="format === '{{ $value }}' ? 'bg-surface text-ink shadow-card' : 'text-ink-3 hover:text-ink'">
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                        <button type="button" class="{{ $tool }}" @click="showPreview = !showPreview" :aria-pressed="showPreview.toString()">
                            <x-icon name="eye" class="h-3.5 w-3.5" /> <span x-text="showPreview ? 'Esconder prévia' : 'Mostrar prévia'">Prévia</span>
                        </button>
                    </div>
                </div>

                {{-- Barra do editor visual: @mousedown.prevent mantém o texto selecionado. --}}
                <div x-show="format === 'visual'" class="sticky top-0 z-10 mb-2 flex flex-wrap items-center gap-0.5 rounded-xl border border-line-strong bg-subtle p-1.5" role="toolbar" aria-label="Formatação do texto">
                    <button type="button" class="{{ $square }}" title="Texto normal" @mousedown.prevent="command('formatBlock', '<p>')">Texto</button>
                    <button type="button" class="{{ $square }} text-base" title="Título de seção" @mousedown.prevent="command('formatBlock', '<h2>')">Título</button>
                    <button type="button" class="{{ $square }}" title="Subtítulo" @mousedown.prevent="command('formatBlock', '<h3>')">Subtítulo</button>
                    <span class="mx-1 h-5 w-px bg-line-strong"></span>
                    <button type="button" class="{{ $square }}" title="Negrito" @mousedown.prevent="command('bold')"><span class="font-black">N</span></button>
                    <button type="button" class="{{ $square }}" title="Itálico" @mousedown.prevent="command('italic')"><span class="font-serif italic">I</span></button>
                    <button type="button" class="{{ $square }}" title="Sublinhado" @mousedown.prevent="command('underline')"><span class="underline">S</span></button>
                    <button type="button" class="{{ $square }}" title="Riscado" @mousedown.prevent="command('strikeThrough')"><span class="line-through">R</span></button>
                    <button type="button" class="{{ $square }} font-mono" title="Código no meio do texto (nome de arquivo, comando curto)" @mousedown.prevent="inlineCode()">&lt;/&gt;</button>
                    <span class="mx-1 h-5 w-px bg-line-strong"></span>
                    <button type="button" class="{{ $square }}" title="Lista com marcadores" @mousedown.prevent="command('insertUnorderedList')">• Lista</button>
                    <button type="button" class="{{ $square }}" title="Lista numerada (passo a passo)" @mousedown.prevent="command('insertOrderedList')">1. Lista</button>
                    <button type="button" class="{{ $square }}" title="Citação" @mousedown.prevent="command('formatBlock', '<blockquote>')">❝ Citação</button>
                    <span class="mx-1 h-5 w-px bg-line-strong"></span>
                    <button type="button" class="{{ $square }}" title="Bloco de código (script, comando, configuração)" @mousedown.prevent="codeBlock()">Bloco de código</button>
                    <button type="button" class="{{ $square }}" title="Tabela" @mousedown.prevent="table()">Tabela</button>
                    <button type="button" class="{{ $square }} text-grena-ink" title="Quadro de atenção" @mousedown.prevent="callout('warn')">Atenção</button>
                    <button type="button" class="{{ $square }} text-ok" title="Quadro de dica" @mousedown.prevent="callout('tip')">Dica</button>
                    <button type="button" class="{{ $square }}" title="Quadro de observação" @mousedown.prevent="callout('note')">Obs.</button>
                    <span class="mx-1 h-5 w-px bg-line-strong"></span>
                    <button type="button" class="{{ $square }}" title="Transformar o texto selecionado em link" @mousedown.prevent="insertLink()">Link</button>
                    <button type="button" class="{{ $square }}" title="Link para outra documentação" @mousedown.prevent="openDocLink()"><x-icon name="doc" class="h-3.5 w-3.5" /> <span class="ml-1">Documentação</span></button>
                    <button type="button" class="{{ $square }}" title="Imagem" @mousedown.prevent="pickImage()" :disabled="uploading">
                        <x-icon name="image" class="h-3.5 w-3.5" /> <span class="ml-1" x-text="uploading ? 'Enviando…' : 'Imagem'">Imagem</span>
                    </button>
                    <button type="button" class="{{ $square }}" title="Linha divisória" @mousedown.prevent="command('insertHorizontalRule')">Divisória</button>
                    <button type="button" class="{{ $square }} text-ink-3" title="Tirar a formatação do trecho selecionado" @mousedown.prevent="command('removeFormat'); command('unlink')">Limpar</button>
                </div>

                {{-- Ferramentas do Markdown e do HTML: inserem o trecho no cursor. --}}
                <div x-show="format !== 'visual'" x-cloak class="mb-2 flex flex-wrap items-center gap-1.5" role="toolbar" aria-label="Inserir no texto">
                    <button type="button" class="{{ $tool }}" @click="snippet('title')">Título</button>
                    <button type="button" class="{{ $tool }}" @click="snippet('code')">Bloco de código</button>
                    <button type="button" class="{{ $tool }}" @click="snippet('table')">Tabela</button>
                    <button type="button" class="{{ $tool }}" @click="snippet('warn')">Atenção</button>
                    <button type="button" class="{{ $tool }}" @click="snippet('tip')">Dica</button>
                    <button type="button" class="{{ $tool }}" @click="snippet('note')">Observação</button>
                    <button type="button" class="{{ $tool }}" @click="openDocLink()"><x-icon name="doc" class="h-3.5 w-3.5" /> Link para documentação</button>
                    <button type="button" class="{{ $tool }}" @click="pickImage()" :disabled="uploading">
                        <x-icon name="image" class="h-3.5 w-3.5" /> <span x-text="uploading ? 'Enviando…' : 'Imagem'">Imagem</span>
                    </button>
                    <button type="button" class="{{ $tool }}" @click="$refs.textFile.click()"><x-icon name="download" class="h-3.5 w-3.5 rotate-180" /> <span x-text="format === 'markdown' ? 'Abrir arquivo .md' : 'Abrir arquivo .html'">Abrir arquivo</span></button>
                </div>
                <input type="file" x-ref="image" class="hidden" accept="image/png,image/jpeg,image/gif,image/webp" @change="uploadImage($event)">
                <input type="file" x-ref="textFile" class="hidden" :accept="format === 'markdown' ? '.md,.markdown,.txt,text/markdown,text/plain' : '.html,.htm,text/html'" @change="openFile($event)">

                <p x-show="error" x-cloak x-text="error" class="mb-3 rounded-xl bg-danger-soft px-4 py-2 text-sm text-danger"></p>
                <p x-show="missing.length" x-cloak class="mb-3 rounded-xl bg-warn-soft px-4 py-2 text-sm text-warn">
                    Link para documentação que não existe: <span class="font-mono" x-text="missing.join(', ')"></span>. Ele aparece marcado em vermelho na prévia.
                </p>
                <p x-show="warnings.length" x-cloak class="mb-3 rounded-xl bg-warn-soft px-4 py-2 text-sm text-warn">
                    Parece haver uma senha ou token no texto (<span x-text="warnings.map(w => w.kind + ', linha ' + w.line).join('; ')"></span>). Senha de verdade fica no cofre de senhas; troque por ********.
                </p>

                <div class="grid grid-cols-1 gap-4" :class="showPreview && 'xl:grid-cols-2'">
                    <div class="flex min-w-0 flex-col">
                        <div x-show="format === 'visual'">
                            <div x-ref="visual" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Texto da documentação"
                                 @input="syncVisual()" @keyup="saveRange()" @mouseup="saveRange()" @blur="saveRange()" @paste.prevent="pastePlain($event)"
                                 @keydown.tab.prevent="insertTab()"
                                 class="doc-prose doc-editor min-h-[620px] overflow-y-auto rounded-xl border border-line-strong bg-surface p-6 focus:border-grena focus:outline-none focus:ring-4 focus:ring-grena-tint"></div>
                            <p class="{{ $hint }}">Escreva como num editor de texto. Texto colado entra sem a formatação de lá; dentro de um bloco de código, entra exatamente como foi copiado.</p>
                        </div>

                        <div x-show="format === 'markdown'" x-cloak>
                            <p x-show="markdown.trim() === ''" class="mb-2 rounded-xl bg-subtle px-4 py-2 text-xs text-ink-2">
                                O texto do editor visual não é convertido para Markdown: escreva aqui, cole ou abra um arquivo .md.
                                Quadros: comece uma citação com <span class="font-mono">&gt; [!ATENCAO]</span>, <span class="font-mono">[!DICA]</span> ou <span class="font-mono">[!NOTA]</span>.
                                Link para documentação: <span class="font-mono">[texto](doc:endereco-da-doc)</span>.
                            </p>
                            <textarea x-ref="markdown" x-model="markdown" spellcheck="false" aria-label="Texto em Markdown"
                                      @keydown.tab.prevent="insert('    ')"
                                      class="h-[620px] w-full resize-y rounded-xl border border-line-strong bg-subtle p-3 font-mono text-[13px] leading-relaxed text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint"></textarea>
                        </div>

                        <div x-show="format === 'html'" x-cloak>
                            <textarea x-ref="html" x-model="html" spellcheck="false" aria-label="Código HTML"
                                      @keydown.tab.prevent="insert('  ')"
                                      class="h-[620px] w-full resize-y rounded-xl border border-line-strong bg-subtle p-3 font-mono text-[12.5px] leading-relaxed text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint"></textarea>
                            <p class="{{ $hint }}">Script, estilo e formulário são retirados ao salvar. Para o quadro de aviso: <span class="font-mono">&lt;aside class="doc-callout doc-callout--warn"&gt;</span> (warn, tip, note ou danger).</p>
                        </div>
                        <x-input-error :messages="$errors->get('source')" class="mt-1" />
                    </div>

                    <div x-show="showPreview" class="flex min-w-0 flex-col">
                        <p class="mb-2 text-xs font-bold uppercase tracking-[0.14em] text-ink-3">Prévia — como vai ficar <span x-show="loading" class="normal-case tracking-normal">(atualizando…)</span></p>
                        <div class="h-[620px] overflow-y-auto rounded-xl border border-line bg-canvas p-6">
                            <div x-ref="preview" class="doc-prose" data-doc-content></div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="rounded-card bg-surface p-5 shadow-card sm:p-6">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div>
                        <x-input-label for="note" value="O que mudou (opcional)" class="mb-1.5" />
                        <x-text-input type="text" name="note" id="note" maxlength="300" value="{{ old('note') }}" placeholder="Ex.: troca do IP do servidor Veeam" />
                        <p class="{{ $hint }}">Aparece no histórico ao lado desta versão.</p>
                    </div>
                    @if ($editing)
                        <div class="flex flex-col gap-3 pt-6">
                            <label class="flex items-start gap-2 text-sm text-ink">
                                <input type="checkbox" name="minor" value="1" class="mt-0.5 rounded text-grena focus:ring-grena-tint" @checked(old('minor'))>
                                <span><span class="font-bold">Correção pequena</span> — erro de digitação, formatação. Quem já concluiu a leitura não recebe "Atualizada desde a sua leitura".</span>
                            </label>
                            @if (session('doc_conflict'))
                                <label class="flex items-start gap-2 text-sm text-warn">
                                    <input type="checkbox" name="force" value="1" class="mt-0.5 rounded text-grena focus:ring-grena-tint">
                                    <span><span class="font-bold">Salvar mesmo assim</span> — o meu texto vira a versão atual; a outra continua no histórico.</span>
                                </label>
                            @endif
                        </div>
                    @endif
                </div>
            </section>

            <div class="flex flex-wrap justify-end gap-2.5">
                <x-secondary-button-a href="{{ $editing ? route('club-docs.show', $doc) : route('club-docs.index') }}">Cancelar</x-secondary-button-a>
                <x-primary-button><x-icon name="check" /> {{ $editing ? 'Salvar nova versão' : 'Salvar' }}</x-primary-button>
            </div>

            {{-- Link para outra documentação: busca no que a pessoa lê. --}}
            <div x-show="linkOpen" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" @keydown.escape.window="linkOpen = false" @click.self="linkOpen = false">
                <div class="flex max-h-[80vh] w-full max-w-xl flex-col gap-3 rounded-card bg-surface p-5 shadow-pop" role="dialog" aria-modal="true" aria-label="Link para documentação">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-bold text-ink">Link para outra documentação</h3>
                        <button type="button" class="text-ink-3 hover:text-ink" @click="linkOpen = false" aria-label="Fechar"><x-icon name="x" /></button>
                    </div>
                    <input type="search" x-ref="linkQuery" x-model="linkQuery" @input.debounce.300ms="searchDocs()" placeholder="Buscar pelo título"
                           class="h-11 w-full rounded-full border border-line-strong bg-surface px-4 text-sm text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint">
                    <p class="text-xs text-ink-3">Escolha a documentação ou um trecho dela. O link continua funcionando se o título mudar; quem não lê a outra documentação vê o texto marcado como indisponível.</p>
                    <ul class="flex flex-col gap-1 overflow-y-auto">
                        <template x-for="item in linkResults" :key="item.id">
                            <li class="rounded-xl border border-line p-3">
                                <button type="button" class="w-full text-left" @click="chooseDoc(item, null)">
                                    <span class="font-bold text-ink" x-text="item.title"></span>
                                    <span class="block text-xs text-ink-3" x-text="item.audience"></span>
                                </button>
                                <div x-show="item.sections.length" class="mt-2 flex flex-wrap gap-1">
                                    <template x-for="section in item.sections" :key="section.id">
                                        <button type="button" class="rounded-full bg-subtle px-2 py-0.5 text-[11px] text-ink-2 hover:bg-grena-tint hover:text-grena-ink" @click="chooseDoc(item, section)" x-text="section.text"></button>
                                    </template>
                                </div>
                            </li>
                        </template>
                        <li x-show="!linkResults.length" class="px-1 py-4 text-center text-sm text-ink-3">Nenhuma documentação encontrada.</li>
                    </ul>
                </div>
            </div>
        </form>
    </x-page>

    <script>
        // Igual ao tagsInput dos Avisos (avisos/partials/editor-scripts).
        function docTags(existing) {
            return {
                items: Array.isArray(existing) ? existing.slice() : [],
                draft: '',
                add() {
                    const name = this.draft.trim().replace(/^#+/, '').toLowerCase();
                    this.draft = '';
                    this.addName(name);
                },
                addName(name) {
                    if (name === '' || this.items.includes(name)) return;
                    this.items.push(name);
                },
                remove(index) {
                    this.items.splice(index, 1);
                },
                removeLast() {
                    if (this.items.length) this.items.pop();
                },
            };
        }

        function docEditor(config) {
            const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
            const escapeHtml = (value) => String(value)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            const fence = '```';

            const snippets = {
                markdown: {
                    title: '\n## Título da seção\n\n',
                    code: '\n' + fence + 'powershell\n# comando aqui\n' + fence + '\n',
                    table: '\n| Coluna | Coluna |\n| --- | --- |\n| valor | valor |\n',
                    warn: '\n> [!ATENCAO]\n> Texto do aviso.\n',
                    tip: '\n> [!DICA]\n> Texto da dica.\n',
                    note: '\n> [!NOTA]\n> Texto da observação.\n',
                },
                html: {
                    title: '<h2>Título da seção</h2>\n',
                    code: '<pre><code class="language-powershell"># comando aqui</code></pre>\n',
                    table: '<table>\n  <thead><tr><th>Coluna</th><th>Coluna</th></tr></thead>\n  <tbody><tr><td>valor</td><td>valor</td></tr></tbody>\n</table>\n',
                    warn: '<aside class="doc-callout doc-callout--warn"><p>Texto do aviso.</p></aside>\n',
                    tip: '<aside class="doc-callout doc-callout--tip"><p>Texto da dica.</p></aside>\n',
                    note: '<aside class="doc-callout doc-callout--note"><p>Texto da observação.</p></aside>\n',
                },
            };

            return {
                format: config.format || 'visual',
                visual: config.format === 'visual' ? config.source : '',
                markdown: config.format === 'markdown' ? config.source : '',
                html: config.format === 'html' ? config.source : '',
                visibility: config.visibility,
                showPreview: true,
                loading: false,
                uploading: false,
                error: '',
                missing: [],
                warnings: [],
                range: null,
                timer: null,
                request: 0,
                dirty: false,
                linkOpen: false,
                linkQuery: '',
                linkResults: [],
                linkTarget: null,

                init() {
                    this.$refs.visual.innerHTML = this.visual;
                    document.execCommand('defaultParagraphSeparator', false, 'p');
                    this.$watch('markdown', () => { this.dirty = true; this.schedule(); });
                    this.$watch('html', () => { this.dirty = true; this.schedule(); });
                    window.addEventListener('beforeunload', (event) => {
                        if (this.dirty) { event.preventDefault(); event.returnValue = ''; }
                    });
                    this.render();
                },

                source() {
                    return this.format === 'visual' ? this.visual : (this.format === 'markdown' ? this.markdown : this.html);
                },

                beforeSubmit() {
                    if (this.format === 'visual') this.visual = this.$refs.visual.innerHTML;
                    this.$refs.sourceField.value = this.source();
                    this.dirty = false;
                },

                // --- prévia ---

                schedule() {
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => this.render(), 500);
                },

                async compile(format, source) {
                    const response = await fetch(config.previewUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                        body: JSON.stringify({ format, source }),
                    });
                    if (!response.ok) throw new Error();
                    return response.json();
                },

                async render() {
                    const ticket = ++this.request;
                    this.loading = true;
                    try {
                        const data = await this.compile(this.format, this.source());
                        if (ticket !== this.request) return;
                        this.$refs.preview.innerHTML = data.html || '<p class="text-ink-3">A prévia aparece aqui.</p>';
                        this.missing = data.missing || [];
                        this.warnings = data.warnings || [];
                        this.error = '';
                        window.DocsCode?.enhance(this.$refs.preview);
                    } catch (e) {
                        if (ticket === this.request) this.error = 'Não foi possível atualizar a prévia. Confira a conexão; o texto continua na tela.';
                    } finally {
                        if (ticket === this.request) this.loading = false;
                    }
                },

                // --- abas ---

                async switchTo(target) {
                    if (target === this.format) return;
                    if (this.format === 'visual') this.visual = this.$refs.visual.innerHTML;
                    const from = this.format;

                    if (target === 'markdown') {
                        this.format = 'markdown';
                    } else if (from === 'markdown') {
                        if (this.markdown.trim() !== '') {
                            if (!confirm('Converter o Markdown para ' + (target === 'visual' ? 'o editor visual' : 'HTML') + '? Daqui em diante vale o texto convertido; o Markdown fica nesta aba só até salvar.')) return;
                            try {
                                const data = await this.compile('markdown', this.markdown);
                                this[target] = data.source_html || '';
                            } catch (e) {
                                this.error = 'Não foi possível converter o Markdown. Confira a conexão.';
                                return;
                            }
                        }
                        this.format = target;
                    } else {
                        // Visual ⇄ HTML: é HTML dos dois lados, o texto vai junto.
                        const current = from === 'visual' ? this.visual : this.html;
                        const other = target === 'visual' ? this.visual : this.html;
                        if (other.trim() !== '' && other !== current && current.trim() !== ''
                            && !confirm('Levar o texto para a aba ' + (target === 'visual' ? 'Editor visual' : 'HTML') + '? O que estava escrito lá é trocado por este.')) {
                            this.format = target;
                            this.syncVisualRef();
                            this.render();
                            return;
                        }
                        if (current.trim() !== '') this[target] = current;
                        this.format = target;
                    }

                    this.syncVisualRef();
                    this.dirty = true;
                    this.render();
                },

                syncVisualRef() {
                    if (this.format === 'visual') this.$refs.visual.innerHTML = this.visual;
                },

                // --- editor visual ---

                syncVisual() {
                    this.visual = this.$refs.visual.innerHTML;
                    this.dirty = true;
                    this.schedule();
                },

                saveRange() {
                    const selection = window.getSelection();
                    if (selection.rangeCount && this.$refs.visual.contains(selection.anchorNode)) {
                        this.range = selection.getRangeAt(0).cloneRange();
                    }
                },

                restoreRange() {
                    this.$refs.visual.focus();
                    if (!this.range) return;
                    const selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(this.range);
                },

                selectedText() {
                    return this.range ? this.range.toString() : '';
                },

                command(name, value = null) {
                    this.restoreRange();
                    document.execCommand(name, false, value);
                    this.saveRange();
                    this.syncVisual();
                },

                insertHtml(html) {
                    this.command('insertHTML', html);
                },

                inPre() {
                    let node = this.range ? this.range.startContainer : null;
                    while (node && node !== this.$refs.visual) {
                        if (node.nodeName === 'PRE') return true;
                        node = node.parentNode;
                    }
                    return false;
                },

                insertTab() {
                    this.saveRange();
                    if (this.inPre()) this.command('insertText', '    ');
                },

                inlineCode() {
                    this.saveRange();
                    this.insertHtml('<code>' + escapeHtml(this.selectedText() || 'código') + '</code>&nbsp;');
                },

                codeBlock() {
                    this.saveRange();
                    const text = this.selectedText();
                    const lang = (prompt('Linguagem do código (powershell, sql, bash, cmd, php, json, html…). Deixe vazio para texto simples:', 'powershell') ?? null);
                    if (lang === null) return;
                    const clean = lang.trim().toLowerCase().replace(/[^a-z0-9+#_-]/g, '');
                    this.insertHtml('<pre><code' + (clean ? ' class="language-' + clean + '"' : '') + '>' + escapeHtml(text || 'cole o código aqui') + '</code></pre><p><br></p>');
                },

                callout(kind) {
                    this.saveRange();
                    const text = this.selectedText() || ({ warn: 'Texto do aviso.', tip: 'Texto da dica.', note: 'Texto da observação.' })[kind];
                    this.insertHtml('<aside class="doc-callout doc-callout--' + kind + '"><p>' + escapeHtml(text) + '</p></aside><p><br></p>');
                },

                table() {
                    this.saveRange();
                    const answer = prompt('Quantas colunas e linhas? (ex.: 3x4)', '3x3');
                    if (!answer) return;
                    const [cols, rows] = answer.toLowerCase().split(/[x×*, ]+/).map((n) => Math.max(1, Math.min(12, parseInt(n, 10) || 0)));
                    if (!cols || !rows) return;
                    let html = '<table><thead><tr>';
                    for (let c = 1; c <= cols; c++) html += '<th>Coluna ' + c + '</th>';
                    html += '</tr></thead><tbody>';
                    for (let r = 0; r < rows; r++) {
                        html += '<tr>';
                        for (let c = 0; c < cols; c++) html += '<td>&nbsp;</td>';
                        html += '</tr>';
                    }
                    this.insertHtml(html + '</tbody></table><p><br></p>');
                },

                insertLink() {
                    this.saveRange();
                    const selected = this.selectedText();
                    let url = (prompt('Endereço do link (ex.: https://www.exemplo.com.br):', 'https://') || '').trim();
                    if (url === '' || url === 'https://') return;
                    if (!/^(https?:|mailto:|tel:|\/|#)/i.test(url)) url = 'https://' + url;

                    if (selected.trim() !== '') {
                        this.command('createLink', url);
                    } else {
                        const label = prompt('Texto do link:', url);
                        if (label) this.insertHtml('<a href="' + escapeHtml(url) + '">' + escapeHtml(label) + '</a>');
                    }
                },

                // Colar sempre como texto; dentro de bloco de código, igual ao copiado.
                pastePlain(event) {
                    this.saveRange();
                    const text = (event.clipboardData || window.clipboardData).getData('text/plain');
                    if (!text) return;

                    if (this.inPre()) {
                        this.command('insertText', text.replace(/\r\n?/g, '\n'));
                        return;
                    }

                    const html = text.replace(/\r\n?/g, '\n').split(/\n{2,}/)
                        .map((block) => '<p>' + escapeHtml(block).replace(/\n/g, '<br>') + '</p>')
                        .join('');
                    this.insertHtml(html);
                },

                // --- Markdown e HTML ---

                area() {
                    return this.format === 'markdown' ? this.$refs.markdown : this.$refs.html;
                },

                insert(text) {
                    const area = this.area();
                    const key = this.format;
                    const start = area.selectionStart ?? this[key].length;
                    const end = area.selectionEnd ?? this[key].length;
                    this[key] = this[key].slice(0, start) + text + this[key].slice(end);
                    this.$nextTick(() => {
                        area.focus();
                        area.selectionStart = area.selectionEnd = start + text.length;
                    });
                },

                snippet(name) {
                    this.insert(snippets[this.format][name]);
                },

                openFile(event) {
                    const file = event.target.files[0];
                    event.target.value = '';
                    if (!file) return;
                    const key = this.format;
                    if (this[key].trim() !== '' && !confirm('Trocar o texto atual pelo arquivo ' + file.name + '?')) return;
                    const reader = new FileReader();
                    reader.onload = () => { this[key] = String(reader.result); };
                    reader.readAsText(file);
                },

                // --- link para documentação ---

                openDocLink() {
                    if (this.format === 'visual') this.saveRange();
                    this.linkTarget = this.format === 'visual' ? this.selectedText() : (() => {
                        const area = this.area();
                        return this[this.format].slice(area.selectionStart, area.selectionEnd);
                    })();
                    this.linkOpen = true;
                    this.searchDocs();
                    this.$nextTick(() => this.$refs.linkQuery.focus());
                },

                async searchDocs() {
                    try {
                        const response = await fetch(config.linkUrl + '?q=' + encodeURIComponent(this.linkQuery), { headers: { 'Accept': 'application/json' } });
                        this.linkResults = (await response.json()).data || [];
                    } catch (e) {
                        this.linkResults = [];
                    }
                },

                chooseDoc(item, section) {
                    const target = 'doc:' + item.slug + (section ? '#' + section.id : '');
                    const label = (this.linkTarget || '').trim() || (section ? section.text : item.title);
                    this.linkOpen = false;

                    if (this.format === 'markdown') {
                        this.insert('[' + label.replace(/[\[\]]/g, '') + '](' + target + ')');
                    } else if (this.format === 'html') {
                        this.insert('<a href="' + target + '">' + escapeHtml(label) + '</a>');
                    } else {
                        this.insertHtml('<a href="' + target + '">' + escapeHtml(label) + '</a>&nbsp;');
                    }
                },

                // --- imagens ---

                pickImage() {
                    if (this.format === 'visual') this.saveRange();
                    this.$refs.image.click();
                },

                async uploadImage(event) {
                    const file = event.target.files[0];
                    event.target.value = '';
                    if (!file) return;

                    this.error = '';
                    this.uploading = true;
                    const body = new FormData();
                    body.append('image', file);

                    try {
                        const response = await fetch(config.uploadUrl, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } });
                        const data = await response.json();
                        if (!response.ok) {
                            this.error = data.errors?.image?.[0] || data.message || 'Não foi possível enviar a imagem.';
                            return;
                        }
                        const alt = file.name.replace(/\.[^.]+$/, '');
                        if (this.format === 'visual') {
                            this.insertHtml('<img src="' + escapeHtml(data.url) + '" alt="' + escapeHtml(alt) + '">');
                        } else if (this.format === 'markdown') {
                            this.insert('![' + alt + '](' + data.url + ')\n');
                        } else {
                            this.insert('<img src="' + data.url + '" alt="' + escapeHtml(alt) + '">\n');
                        }
                    } catch (e) {
                        this.error = 'Não foi possível enviar a imagem. Confira a conexão e tente de novo.';
                    } finally {
                        this.uploading = false;
                    }
                },
            };
        }
    </script>
</x-app-layout>

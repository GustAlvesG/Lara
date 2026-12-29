{{--
    Docs › Importar pacote. Dois passos na mesma tela, com os mesmos arquivos:
      1. Enviar: .md e imagens soltos, ou um .zip → `club-docs.import.check`
         confere e devolve o que vai acontecer (não grava nada);
      2. Conferir: ajustar título, quem lê, tags e situação, escolher o que
         entra → `club-docs.import.store` grava tudo ou nada.
    Os arquivos ficam no navegador entre um passo e outro.

    Nada de chaves duplas literais fora das diretivas (o Blade compilaria).
--}}
@php
    use App\Models\Docs\Doc;

    $input = 'w-full rounded-xl border border-line-strong bg-surface px-3.5 text-sm text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint';
    $config = [
        'checkUrl' => route('club-docs.import.check'),
        'storeUrl' => route('club-docs.import.store'),
        'previewUrl' => route('club-docs.preview'),
        'maxFiles' => $maxFiles,
        'maxBytes' => $maxBytes,
    ];
@endphp

<x-app-layout :bootstrap-grid="false">
    @vite('resources/js/docs.js')

    <x-page>
        <x-page-title title="Importar pacote" :back="route('club-docs.index')">
            Envie de uma vez as documentações de um assunto. O Lara cria os links entre elas e monta o conjunto na ordem de leitura.
        </x-page-title>

        @include('partials.alerts')

        <div x-data="docImport({{ Js::from($config) }})" class="flex flex-col gap-4">
            <div x-show="error" x-cloak x-ref="error" class="rounded-2xl bg-danger-soft px-5 py-4 text-sm font-semibold text-danger" role="alert" x-text="error"></div>

            {{-- 1. Enviar --}}
            <section x-show="!result" class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card sm:p-6">
                <label for="files" @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="dragging = false; addFiles($event.dataTransfer.files)"
                       :data-dragging="dragging"
                       class="flex cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 border-dashed border-line-strong px-6 py-10 text-center transition hover:border-grena focus-within:border-grena data-[dragging=true]:border-grena data-[dragging=true]:bg-grena-tint">
                    <x-icon name="paperclip" class="h-7 w-7 text-ink-3" />
                    <span class="font-bold text-ink">Arraste os arquivos .md ou o .zip para cá</span>
                    <span class="text-sm text-ink-3">ou clique para escolher. Junte o README.md e as imagens, se houver.</span>
                    <input type="file" id="files" multiple accept=".md,.markdown,.zip,.png,.jpg,.jpeg,.gif,.webp" class="sr-only" @change="addFiles($event.target.files); $event.target.value = ''">
                </label>

                <ul x-show="files.length" x-cloak class="flex flex-col gap-1">
                    <template x-for="(file, index) in files" :key="file.name">
                        <li class="flex items-center gap-2 rounded-xl px-3 py-1.5 text-sm hover:bg-subtle">
                            <span class="min-w-0 flex-1 truncate font-mono text-ink" x-text="file.name"></span>
                            <span class="text-xs text-ink-3" x-text="size(file.size)"></span>
                            <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-danger hover:bg-danger-soft" @click="files.splice(index, 1)" :aria-label="'Tirar ' + file.name"><x-icon name="x" class="h-4 w-4" /></button>
                        </li>
                    </template>
                </ul>

                <div x-show="needsName" x-cloak class="rounded-2xl bg-subtle p-4">
                    <x-input-label for="package-name" value="Nome do conjunto" class="mb-1.5" />
                    <input type="text" id="package-name" x-model="name" maxlength="200" list="package-names" placeholder="Ex.: Backup do clube" class="{{ $input }} h-11" @keydown.enter.prevent="check()">
                    <datalist id="package-names"><template x-for="title in packages" :key="title"><option :value="title"></option></template></datalist>
                    <p class="mt-1.5 text-xs text-ink-3">O pacote não diz a qual conjunto pertence. É pelo nome que o Lara reconhece um reenvio: se já importou este pacote antes, use o mesmo nome.</p>
                </div>

                <div class="flex justify-end gap-2.5">
                    <x-secondary-button-a href="{{ route('club-docs.index') }}">Cancelar</x-secondary-button-a>
                    <x-primary-button type="button" @click="check()" ::disabled="busy || !files.length || (needsName && !name.trim())">
                        <x-icon name="eye" class="h-4 w-4" /> <span x-text="busy ? 'Conferindo…' : 'Conferir'"></span>
                    </x-primary-button>
                </div>
            </section>

            {{-- 2. Conferir --}}
            <template x-if="result">
                <div class="flex flex-col gap-4">
                    <template x-if="result.notices.length">
                        <ul class="flex flex-col gap-1 rounded-2xl bg-subtle px-5 py-4 text-sm text-ink-2">
                            <template x-for="notice in result.notices" :key="notice"><li x-text="notice"></li></template>
                        </ul>
                    </template>

                    <section class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card sm:p-6">
                        <label class="flex items-start gap-2 text-sm text-ink">
                            <input type="checkbox" x-model="result.collection.make" class="mt-0.5 rounded text-grena focus:ring-grena-tint">
                            <span class="font-bold" x-text="result.collection.exists ? 'Atualizar o conjunto' : 'Montar o conjunto na ordem abaixo'"></span>
                        </label>
                        <div x-show="result.collection.make" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <x-input-label for="collection-title" value="Nome do conjunto" class="mb-1.5" />
                                <input type="text" id="collection-title" x-model="result.collection.title" maxlength="200" class="{{ $input }} h-11">
                            </div>
                            <div>
                                <x-input-label for="collection-description" value="Descrição" class="mb-1.5" />
                                <input type="text" id="collection-description" x-model="result.collection.description" maxlength="1000" class="{{ $input }} h-11">
                            </div>
                        </div>
                    </section>

                    <ol class="flex flex-col gap-3">
                        <template x-for="(item, index) in result.items" :key="item.key">
                            <li class="flex flex-col gap-4 rounded-card bg-surface p-5 shadow-card">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-subtle font-mono text-sm font-bold text-ink-2" x-text="index + 1"></span>
                                    <span class="min-w-0 flex-1 truncate font-mono text-xs text-ink-3" x-text="item.path"></span>
                                    <span x-show="item.state === 'new'"><x-pill kind="ok" :icon="false">Nova</x-pill></span>
                                    <span x-show="item.state === 'changed'"><x-pill kind="info">Atualizada</x-pill></span>
                                    <span x-show="item.state === 'unchanged'"><x-pill kind="off">Sem mudança</x-pill></span>
                                    <span x-show="item.state === 'conflict'"><x-pill kind="warn" :icon="false">Editada pela tela</x-pill></span>
                                    <span x-show="item.state === 'blocked'"><x-pill kind="danger" :icon="false">Sem permissão</x-pill></span>
                                    <x-select-input class="!w-auto" x-model="item.action" ::disabled="item.locked" ::aria-label="'O que fazer com ' + item.path">
                                        <option value="import" x-text="item.state === 'new' ? 'Importar' : 'Atualizar com o arquivo'"></option>
                                        <option value="skip" x-text="item.state === 'new' ? 'Não importar' : 'Manter como está'"></option>
                                    </x-select-input>
                                </div>

                                <template x-if="item.action === 'skip'">
                                    <p class="font-semibold text-ink-2"><span x-text="item.title"></span>
                                        <template x-if="item.url"><a :href="item.url" target="_blank" class="ml-2 text-sm font-bold text-grena-ink hover:underline">Abrir a do Lara</a></template>
                                    </p>
                                </template>

                                <template x-if="item.action === 'import'">
                                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        <label class="md:col-span-2">
                                            <span class="mb-1.5 block text-sm font-bold text-ink">Título</span>
                                            <input type="text" x-model="item.title" maxlength="200" class="{{ $input }} h-11">
                                        </label>
                                        <label class="md:col-span-2">
                                            <span class="mb-1.5 block text-sm font-bold text-ink">Resumo</span>
                                            <textarea x-model="item.summary" maxlength="500" rows="2" class="{{ $input }} py-2.5"></textarea>
                                        </label>
                                        <fieldset>
                                            <legend class="mb-1.5 text-sm font-bold text-ink">Quem lê</legend>
                                            <x-select-input x-model="item.visibility" ::aria-invalid="!audienceOk(item)" class="aria-[invalid=true]:border-danger">
                                                <option value="">Escolha…</option>
                                                <option value="{{ Doc::VISIBILITY_GENERAL }}">Geral — todo mundo</option>
                                                <option value="{{ Doc::VISIBILITY_SECTORS }}">Só alguns setores</option>
                                            </x-select-input>
                                            <div x-show="item.visibility === '{{ Doc::VISIBILITY_SECTORS }}'" class="mt-2 grid max-h-44 grid-cols-1 gap-1.5 overflow-y-auto rounded-xl bg-subtle p-3 sm:grid-cols-2">
                                                @forelse ($sectors as $sector)
                                                    <label class="flex items-center gap-2 text-sm text-ink">
                                                        <input type="checkbox" value="{{ $sector->id }}" :checked="item.sector_ids.includes({{ $sector->id }})" @change="toggleSector(item, {{ $sector->id }})" class="rounded text-grena focus:ring-grena-tint">
                                                        {{ $sector->name }}
                                                    </label>
                                                @empty
                                                    <p class="text-sm text-ink-3">Você não está em nenhum setor.</p>
                                                @endforelse
                                            </div>
                                            <p x-show="item.kept_sectors.length && item.visibility === '{{ Doc::VISIBILITY_SECTORS }}'" class="mt-1.5 text-xs text-ink-3" x-text="'Continua também em: ' + item.kept_sectors.join(', ')"></p>
                                        </fieldset>
                                        <div class="flex flex-col gap-4">
                                            <label>
                                                <span class="mb-1.5 block text-sm font-bold text-ink">Tags</span>
                                                <input type="text" x-model="item.tagsText" placeholder="separadas por vírgula" class="{{ $input }} h-11">
                                            </label>
                                            <label>
                                                <span class="mb-1.5 block text-sm font-bold text-ink">Situação</span>
                                                <x-select-input x-model="item.status">
                                                    <option value="{{ Doc::STATUS_PUBLISHED }}">Publicada — aparece para quem lê</option>
                                                    <option value="{{ Doc::STATUS_DRAFT }}">Rascunho — só quem edita vê</option>
                                                </x-select-input>
                                            </label>
                                        </div>
                                    </div>
                                </template>

                                <p x-show="item.links.length" class="text-sm text-ink-2"><span class="font-bold">Links para:</span> <span x-text="item.links.join('; ')"></span></p>

                                <ul x-show="item.warnings.length" class="flex flex-col gap-1 rounded-xl bg-warn-soft px-4 py-3 text-sm text-ink-2">
                                    <template x-for="warning in item.warnings" :key="warning"><li x-text="warning"></li></template>
                                </ul>

                                <div>
                                    <button type="button" class="text-sm font-bold text-grena-ink hover:underline" @click="togglePreview(item, $el)" :aria-expanded="item.open" x-text="item.open ? 'Esconder o texto' : 'Ver o texto'"></button>
                                    <div x-show="item.open" class="mt-3 max-h-[480px] overflow-y-auto rounded-xl border border-line p-5">
                                        <p class="mb-3 text-xs text-ink-3">Os links entre as documentações e as imagens do pacote só funcionam depois de importar.</p>
                                        <div class="doc-prose" data-doc-content></div>
                                    </div>
                                </div>
                            </li>
                        </template>
                    </ol>

                    <div class="flex flex-wrap items-center justify-end gap-2.5">
                        <p x-show="pending" class="mr-auto text-sm font-semibold text-danger" x-text="pending"></p>
                        <x-secondary-button @click="result = null; error = ''">Voltar aos arquivos</x-secondary-button>
                        <x-primary-button type="button" @click="store()" ::disabled="busy || !!pending || !chosen.length">
                            <x-icon name="check" /> <span x-text="busy ? 'Importando…' : 'Importar ' + chosen.length + (chosen.length === 1 ? ' documentação' : ' documentações')"></span>
                        </x-primary-button>
                    </div>
                </div>
            </template>
        </div>
    </x-page>

    <script>
        function docImport(config) {
            const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

            return {
                files: [], name: '', packages: [], needsName: false,
                result: null, error: '', busy: false, dragging: false,

                size(bytes) {
                    return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + ' KB' : (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
                },

                addFiles(list) {
                    this.error = '';
                    this.needsName = false;
                    for (const file of Array.from(list)) {
                        // Escolher de novo o mesmo arquivo troca pela versão nova.
                        this.files = [...this.files.filter((f) => f.name !== file.name), file];
                    }
                },

                get chosen() { return this.result ? this.result.items.filter((i) => i.action === 'import') : []; },

                audienceOk(item) {
                    return item.visibility === 'general' || (item.visibility === 'sectors' && (item.sector_ids.length > 0 || item.kept_sectors.length > 0));
                },

                get pending() {
                    if (this.chosen.some((i) => !(i.title || '').trim())) return 'Há documentação sem título.';
                    if (this.chosen.some((i) => !this.audienceOk(i))) return 'Escolha quem lê cada documentação.';
                    if (this.result?.collection.make && !(this.result.collection.title || '').trim()) return 'Dê um nome ao conjunto.';
                    return '';
                },

                toggleSector(item, id) {
                    item.sector_ids = item.sector_ids.includes(id) ? item.sector_ids.filter((s) => s !== id) : [...item.sector_ids, id];
                },

                fail(message) {
                    this.error = message;
                    this.$nextTick(() => this.$refs.error.scrollIntoView({ block: 'center' }));
                },

                async send(url, extra = {}) {
                    const total = this.files.reduce((sum, f) => sum + f.size, 0);
                    if (this.files.length > config.maxFiles) {
                        this.fail('São ' + this.files.length + ' arquivos; o servidor aceita ' + config.maxFiles + ' por vez. Junte tudo num .zip e envie o .zip.');
                        return null;
                    }
                    // Folga de 1 MB para os outros campos do envio.
                    if (config.maxBytes && total > config.maxBytes - 1048576) {
                        this.fail('O envio tem ' + this.size(total) + ' e o servidor aceita ' + this.size(config.maxBytes) + '. Envie um .zip, ou deixe as imagens para depois.');
                        return null;
                    }

                    const body = new FormData();
                    this.files.forEach((f) => body.append('files[]', f, f.name));
                    body.append('file_count', this.files.length);
                    body.append('name', this.name);
                    Object.entries(extra).forEach(([key, value]) => body.append(key, value));

                    this.busy = true;
                    this.error = '';
                    try {
                        const response = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } });
                        const data = await response.json().catch(() => ({}));
                        if (response.ok) return data;
                        if (response.status === 413) this.fail('O envio é grande demais para o servidor. Envie um .zip menor.');
                        else if (response.status === 419) this.fail('A sessão expirou. Recarregue a página e entre de novo.');
                        else this.fail(Object.values(data.errors || {})[0]?.[0] || data.message || 'Não foi possível ler o pacote.');
                    } catch (e) {
                        // Também acontece quando o arquivo mudou no disco depois de escolhido.
                        this.fail('O envio falhou. Se você alterou algum arquivo depois de escolher, escolha-o de novo.');
                    } finally {
                        this.busy = false;
                    }
                    return null;
                },

                async check() {
                    const data = await this.send(config.checkUrl);
                    if (!data) return;
                    if (data.needs_name) {
                        this.needsName = true;
                        this.packages = data.packages;
                        return;
                    }
                    data.items.forEach((i) => { i.tagsText = i.tags.join(', '); i.open = false; });
                    this.result = data;
                    window.scrollTo({ top: 0 });
                },

                async store() {
                    const items = {};
                    this.result.items.forEach((i) => {
                        items[i.key] = {
                            action: i.action, title: i.title, summary: i.summary, visibility: i.visibility || null, sector_ids: i.sector_ids, status: i.status,
                            tags: i.tagsText.split(',').map((t) => t.trim()).filter(Boolean),
                        };
                    });
                    const data = await this.send(config.storeUrl, {
                        plan: JSON.stringify({ fingerprint: this.result.fingerprint, items, collection: this.result.collection }),
                    });
                    if (data) window.location.href = data.redirect;
                },

                async togglePreview(item, button) {
                    item.open = !item.open;
                    const target = button.parentElement.querySelector('[data-doc-content]');
                    if (!item.open || target.dataset.loaded) return;
                    try {
                        const response = await fetch(config.previewUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                            body: JSON.stringify({ format: 'markdown', source: item.source }),
                        });
                        if (!response.ok) throw new Error();
                        // HTML já limpo pelo DocContent, o mesmo da leitura.
                        target.innerHTML = (await response.json()).html;
                        target.dataset.loaded = '1';
                        window.DocsCode?.enhance(target);
                    } catch (e) {
                        target.textContent = 'Não foi possível montar a prévia.';
                    }
                },
            };
        }
    </script>
</x-app-layout>

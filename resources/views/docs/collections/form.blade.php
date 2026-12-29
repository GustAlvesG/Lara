{{--
    Montar um conjunto: título, descrição e as documentações, em ordem
    (setas para subir e descer). Só aparecem as documentações que a pessoa
    lê; as de outros setores que já estavam no conjunto ficam, no fim.
--}}
@php
    $editing = $collection->exists;
    $hint = 'mt-1.5 text-xs text-ink-3';
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page narrow>
        <x-page-title :title="$editing ? 'Editar conjunto' : 'Novo conjunto'" :back="$editing ? route('club-docs.collections.show', $collection) : route('club-docs.collections.index')">
            Junte as documentações de um assunto na ordem em que faz sentido ler.
        </x-page-title>

        <form method="POST" action="{{ $editing ? route('club-docs.collections.update', $collection) : route('club-docs.collections.store') }}"
              x-data="docCollection({{ Js::from(['available' => $available, 'selected' => array_map('intval', old('doc_ids', $selected))]) }})"
              class="flex flex-col gap-4">
            @csrf
            @if ($editing) @method('PUT') @endif

            <section class="flex flex-col gap-5 rounded-card bg-surface p-5 shadow-card sm:p-6">
                <div>
                    <x-input-label for="title" class="mb-1.5">Título <span class="text-danger">*</span></x-input-label>
                    <x-text-input type="text" name="title" id="title" required maxlength="200" value="{{ old('title', $collection->title) }}" placeholder="Ex.: Backups" />
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="description" value="Descrição" class="mb-1.5" />
                    <textarea name="description" id="description" maxlength="1000" rows="3"
                              class="w-full rounded-2xl border border-line-strong bg-surface px-4 py-3 text-[15px] text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint">{{ old('description', $collection->description) }}</textarea>
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-card bg-surface p-5 shadow-card sm:p-6">
                <h3 class="text-base font-bold text-ink">Documentações, em ordem</h3>
                @if ($hiddenCount)
                    <p class="rounded-xl bg-subtle px-4 py-2 text-xs text-ink-2">Mais {{ $hiddenCount }} {{ $hiddenCount === 1 ? 'documentação' : 'documentações' }} de setores que você não vê {{ $hiddenCount === 1 ? 'está' : 'estão' }} no conjunto e {{ $hiddenCount === 1 ? 'continua' : 'continuam' }} no fim da lista.</p>
                @endif

                <template x-for="(id, index) in selected" :key="id">
                    <div class="flex items-center gap-2 rounded-xl border border-line px-3 py-2">
                        <input type="hidden" name="doc_ids[]" :value="id">
                        <span class="w-6 text-right font-mono text-xs text-ink-3" x-text="index + 1"></span>
                        <span class="min-w-0 flex-1 truncate text-sm font-semibold text-ink" x-text="title(id)"></span>
                        <button type="button" class="grid h-8 w-8 place-items-center rounded-lg hover:bg-subtle disabled:opacity-30" :disabled="index === 0" @click="move(index, -1)" aria-label="Subir"><x-icon name="chevron-down" class="h-4 w-4 rotate-180" /></button>
                        <button type="button" class="grid h-8 w-8 place-items-center rounded-lg hover:bg-subtle disabled:opacity-30" :disabled="index === selected.length - 1" @click="move(index, 1)" aria-label="Descer"><x-icon name="chevron-down" class="h-4 w-4" /></button>
                        <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-danger hover:bg-danger-soft" @click="remove(index)" aria-label="Tirar do conjunto"><x-icon name="x" class="h-4 w-4" /></button>
                    </div>
                </template>
                <p x-show="!selected.length" class="text-sm text-ink-3">Nenhuma documentação ainda: escolha abaixo.</p>

                <div class="mt-2 border-t border-line pt-4">
                    <x-input-label for="add-doc" value="Acrescentar" class="mb-1.5" />
                    <input type="search" id="add-doc" x-model="query" placeholder="Buscar pelo título"
                           class="h-11 w-full rounded-full border border-line-strong bg-surface px-4 text-sm text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint">
                    <ul class="mt-2 flex max-h-72 flex-col gap-1 overflow-y-auto">
                        <template x-for="doc in candidates" :key="doc.id">
                            <li>
                                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-sm hover:bg-subtle" @click="add(doc.id)">
                                    <span class="truncate text-ink" x-text="title(doc.id)"></span>
                                    <span class="shrink-0 text-xs font-bold text-grena-ink">+ Acrescentar</span>
                                </button>
                            </li>
                        </template>
                        <li x-show="!candidates.length" class="px-3 py-2 text-sm text-ink-3">Nada para acrescentar.</li>
                    </ul>
                    <p class="{{ $hint }}">Rascunho pode entrar, mas só aparece para quem lê depois de publicado.</p>
                </div>
            </section>

            <div class="flex flex-wrap justify-end gap-2.5">
                <x-secondary-button-a href="{{ $editing ? route('club-docs.collections.show', $collection) : route('club-docs.collections.index') }}">Cancelar</x-secondary-button-a>
                <x-primary-button><x-icon name="check" /> Salvar</x-primary-button>
            </div>
        </form>
    </x-page>

    <script>
        function docCollection(config) {
            const normalize = (text) => String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

            return {
                available: config.available,
                selected: config.selected,
                query: '',

                title(id) {
                    const doc = this.available.find((d) => d.id === id);
                    return doc ? doc.title + (doc.archived ? ' (arquivada)' : doc.draft ? ' (rascunho)' : '') : '#' + id;
                },

                get candidates() {
                    const q = normalize(this.query.trim());
                    return this.available
                        .filter((d) => !this.selected.includes(d.id))
                        .filter((d) => q === '' || normalize(d.title).includes(q))
                        .slice(0, 30);
                },

                add(id) { this.selected.push(id); this.query = ''; },
                remove(index) { this.selected.splice(index, 1); },
                move(index, delta) {
                    const target = index + delta;
                    if (target < 0 || target >= this.selected.length) return;
                    const copy = [...this.selected];
                    [copy[index], copy[target]] = [copy[target], copy[index]];
                    this.selected = copy;
                },
            };
        }
    </script>
</x-app-layout>

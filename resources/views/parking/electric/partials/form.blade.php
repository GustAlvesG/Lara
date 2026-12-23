{{--
    Cadastro e edição de moto elétrica: sócio (busca no MultiClubes), veículo e
    fotos. Vai por fetch (evForm) para um erro — chassi repetido, MultiClubes
    fora — não fazer a pessoa perder as fotos que já tirou. A foto é reduzida
    no aparelho antes de subir; o servidor reprocessa de novo.

    Recebe `$vehicle` (edição) ou nada (cadastro).
--}}
@php
    $vehicle = $vehicle ?? null;
    $hint = 'mt-1.5 text-xs text-ink-3';
    $section = 'rounded-card bg-surface p-5 shadow-card sm:p-6';
    $max = \App\Models\Parking\ElectricVehicle::MAX_PHOTOS;
    $config = [
        'url' => $vehicle ? route('electric-vehicles.update', $vehicle) : route('electric-vehicles.store'),
        'method' => $vehicle ? 'PUT' : 'POST',
        'membersUrl' => route('electric-vehicles.members'),
        'max' => $max,
        'maxMb' => \App\Services\Images\PhotoReencoder::MAX_UPLOAD_KB / 1024,
        'member' => $vehicle ? [
            'id' => $vehicle->member_id,
            'name' => $vehicle->member_name,
            'title_code' => $vehicle->title_code,
            'titular' => $vehicle->member_titular,
            'document' => '',
        ] : null,
        'noChassis' => $vehicle !== null && $vehicle->chassis === null,
        'current' => $vehicle ? $vehicle->photos->map(fn ($photo) => [
            'id' => $photo->id,
            'url' => route('electric-vehicles.photo', [$vehicle, $photo, 'size' => 'thumb']),
        ])->values()->all() : [],
    ];
@endphp

<script>
    // No corpo da página, antes do Alpine iniciar (ele vem como módulo).
    window.evForm = window.evForm || function (config) {
        return {
            member: config.member,
            term: '',
            people: null,
            searching: false,
            noChassis: config.noChassis,
            current: config.current,
            removed: [],
            added: [],
            preparing: false,
            saving: false,
            errors: {},

            get total() { return this.current.length + this.added.length; },
            get errorList() { return Object.values(this.errors).flat(); },
            error(field) {
                const key = Object.keys(this.errors).find(k => k === field || k.startsWith(field + '.'));
                return key ? [].concat(this.errors[key])[0] : '';
            },

            async searchMembers() {
                const term = this.term.trim();
                const number = /^[\d.\-\/\s]+$/.test(term);
                delete this.errors.member_id;
                if (!term || (!number && term.length < 3)) {
                    this.errors.member_id = 'Digite a matrícula, o CPF ou pelo menos 3 letras do nome.';
                    return;
                }
                this.searching = true;
                this.people = null;
                try {
                    const response = await fetch(config.membersUrl + '?term=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                    const body = await response.json();
                    if (response.ok) {
                        this.people = body.members;
                    } else {
                        this.errors.member_id = body.message || 'Não foi possível buscar. Tente de novo.';
                    }
                } catch (e) {
                    this.errors.member_id = 'Sem resposta do servidor. Confira a conexão e tente de novo.';
                }
                this.searching = false;
            },
            choose(person) {
                this.member = person;
                this.people = null;
                this.term = '';
                delete this.errors.member_id;
            },

            async addPhotos(event) {
                const files = Array.from(event.target.files || []);
                event.target.value = '';
                delete this.errors.photos;
                const free = config.max - this.total;
                if (files.length > free) {
                    this.errors.photos = 'São no máximo ' + config.max + ' fotos por veículo.' + (free ? ' Entraram as ' + free + ' primeiras.' : '');
                }
                this.preparing = true;
                for (const file of files.slice(0, Math.max(0, free))) {
                    const blob = await this.shrink(file);
                    if (blob.size > config.maxMb * 1024 * 1024) {
                        this.errors.photos = 'Cada foto pode ter no máximo ' + config.maxMb + ' MB.';
                        continue;
                    }
                    this.added.push({ key: Math.random(), blob: blob, name: blob === file ? file.name : 'foto.jpg', url: URL.createObjectURL(blob) });
                }
                this.preparing = false;
            },
            // Foto de celular tem 5–10 MB: reduz antes de subir. O que o
            // navegador não souber abrir vai como está, e o servidor decide.
            async shrink(file) {
                const url = URL.createObjectURL(file);
                try {
                    const image = new Image();
                    await new Promise((ok, fail) => { image.onload = ok; image.onerror = fail; image.src = url; });
                    const scale = Math.min(1, 1600 / Math.max(image.naturalWidth, image.naturalHeight));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.round(image.naturalWidth * scale);
                    canvas.height = Math.round(image.naturalHeight * scale);
                    const context = canvas.getContext('2d');
                    context.fillStyle = '#fff';
                    context.fillRect(0, 0, canvas.width, canvas.height);
                    context.drawImage(image, 0, 0, canvas.width, canvas.height);
                    const blob = await new Promise(done => canvas.toBlob(done, 'image/jpeg', 0.88));
                    return blob || file;
                } catch (e) {
                    return file;
                } finally {
                    URL.revokeObjectURL(url);
                }
            },
            dropCurrent(photo) {
                this.removed.push(photo.id);
                this.current = this.current.filter(p => p.id !== photo.id);
                delete this.errors.photos;
            },
            dropAdded(photo) {
                URL.revokeObjectURL(photo.url);
                this.added = this.added.filter(p => p.key !== photo.key);
                delete this.errors.photos;
            },

            async save(form) {
                this.errors = {};
                if (!this.member) {
                    this.errors.member_id = 'Busque e escolha o sócio.';
                }
                if (this.total === 0) {
                    this.errors.photos = 'Inclua pelo menos uma foto do veículo.';
                }
                if (this.errorList.length) {
                    return this.showErrors();
                }

                const data = new FormData(form);
                data.set('_method', config.method);
                data.set('member_id', this.member.id);
                this.removed.forEach(id => data.append('remove_photos[]', id));
                this.added.forEach(photo => data.append('photos[]', photo.blob, photo.name));

                this.saving = true;
                try {
                    const response = await fetch(config.url, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
                    const body = await response.json().catch(() => ({}));
                    if (response.ok && body.redirect) {
                        window.location.assign(body.redirect);
                        return;
                    }
                    this.errors = body.errors || { geral: {
                        413: 'As fotos ficaram grandes demais para enviar juntas. Tire uma delas e tente de novo.',
                        419: 'A página ficou aberta por muito tempo. Recarregue e preencha de novo.',
                        403: 'Você não tem permissão para cadastrar motos elétricas.',
                    }[response.status] || 'Não foi possível salvar. Tente de novo; se continuar, avise a TI.' };
                } catch (e) {
                    this.errors = { geral: 'Sem resposta do servidor. Confira a conexão e tente de novo: nada do que você preencheu se perdeu.' };
                }
                this.saving = false;
                this.showErrors();
            },
            showErrors() {
                this.$nextTick(() => this.$refs.errors.scrollIntoView({ behavior: 'smooth', block: 'center' }));
            },
        };
    };
</script>

<form method="POST" action="{{ $config['url'] }}" enctype="multipart/form-data" class="flex flex-col gap-5" novalidate
      x-data="evForm({{ \Illuminate\Support\Js::from($config) }})" x-on:submit.prevent="save($el)">
    @csrf

    <div x-ref="errors" x-show="errorList.length" x-cloak class="rounded-2xl bg-danger-soft p-4 text-sm text-danger" role="alert">
        <p class="mb-1 font-bold">Corrija antes de salvar:</p>
        <ul class="list-inside list-disc">
            <template x-for="message in errorList" :key="message"><li x-text="message"></li></template>
        </ul>
    </div>

    {{-- Sócio --}}
    <section class="{{ $section }}" aria-labelledby="ev-socio">
        <h3 id="ev-socio" class="font-display text-lg font-semibold tracking-tight text-ink">Sócio</h3>

        <div x-show="member" x-cloak class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-subtle px-4 py-3">
            <div class="min-w-0">
                <p class="font-bold text-ink" x-text="member?.name"></p>
                <p class="text-sm text-ink-2">
                    Matrícula <span class="font-mono" x-text="member?.title_code"></span> ·
                    <span x-text="member?.titular ? 'Titular' : 'Dependente'"></span><span x-show="member?.document" x-text="' · CPF ' + member?.document"></span>
                </p>
            </div>
            <x-secondary-button size="sm" x-on:click="member = null; $nextTick(() => $refs.term.focus())">Trocar</x-secondary-button>
        </div>

        <div x-show="!member" @if ($vehicle) x-cloak @endif class="mt-4">
            <x-input-label for="ev-term" class="mb-1.5">Matrícula, nome ou CPF <span class="text-danger">*</span></x-input-label>
            <div class="flex flex-wrap gap-2">
                <div class="min-w-[14rem] flex-1">
                    <x-text-input type="search" id="ev-term" x-ref="term" x-model="term" autocomplete="off" maxlength="100"
                                  x-on:keydown.enter.prevent="searchMembers()" />
                </div>
                <x-secondary-button class="h-11" x-on:click="searchMembers()" x-bind:disabled="searching">
                    <x-icon name="search" /> <span x-text="searching ? 'Buscando…' : 'Buscar'">Buscar</span>
                </x-secondary-button>
            </div>
            <p class="{{ $hint }}">Busca no MultiClubes. Só aparecem sócios ativos, titulares e dependentes.</p>
            <p x-show="error('member_id')" x-cloak class="mt-1.5 text-sm font-medium text-danger" x-text="error('member_id')" role="alert"></p>

            <div aria-live="polite">
                <p x-show="people && people.length === 0" x-cloak class="mt-3 text-sm text-ink-2">
                    Nenhum sócio ativo encontrado. Confira a matrícula ou busque pelo CPF.
                </p>
                <ul x-show="people && people.length" x-cloak class="mt-3 max-h-80 divide-y divide-line overflow-y-auto rounded-2xl border border-line">
                    <template x-for="person in people || []" :key="person.id">
                        <li>
                            <button type="button" x-on:click="choose(person)"
                                    class="flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 text-left transition hover:bg-subtle focus:outline-none focus-visible:bg-subtle">
                                <span class="min-w-0 font-bold text-ink" x-text="person.name"></span>
                                <span class="text-sm text-ink-2">
                                    Mat. <span class="font-mono" x-text="person.title_code"></span> · <span x-text="person.titular ? 'Titular' : 'Dependente'"></span><span x-show="person.document" x-text="' · CPF ' + person.document"></span>
                                </span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
        </div>
    </section>

    {{-- Veículo --}}
    <section class="{{ $section }}" aria-labelledby="ev-veiculo">
        <h3 id="ev-veiculo" class="font-display text-lg font-semibold tracking-tight text-ink">Veículo</h3>

        <div class="mt-4 flex flex-col gap-5">
            <div>
                <div x-show="!noChassis" @if ($config['noChassis']) x-cloak @endif>
                    <x-input-label for="chassis" class="mb-1.5">Identificação <span class="text-danger">*</span></x-input-label>
                    <x-text-input type="text" name="chassis" id="chassis" maxlength="60" autocomplete="off" value="{{ $vehicle?->chassis }}"
                                  class="font-mono uppercase tracking-wider" />
                    <p class="{{ $hint }}">Pode digitar com espaço ou hífen: o Lara guarda só letras e números.</p>
                    <p x-show="error('chassis')" x-cloak class="mt-1.5 text-sm font-medium text-danger" x-text="error('chassis')" role="alert"></p>
                </div>

                <label class="mt-3 flex items-center gap-2 text-sm font-semibold text-ink">
                    <input type="checkbox" name="no_chassis" value="1" x-model="noChassis" class="rounded border-line-strong text-grena focus:ring-grena-tint">
                    Sem identificação / ilegível
                </label>

                <div x-show="noChassis" @unless ($config['noChassis']) x-cloak @endunless class="mt-3">
                    <x-input-label for="no_chassis_reason" class="mb-1.5">Motivo <span class="text-danger">*</span></x-input-label>
                    <x-text-input type="text" name="no_chassis_reason" id="no_chassis_reason" maxlength="255" value="{{ $vehicle?->no_chassis_reason }}"
                                  placeholder="Ex.: número raspado pelo uso" />
                    <p class="{{ $hint }}">Sem a identificação, a portaria reconhece o veículo só pelas fotos: capriche nelas.</p>
                    <p x-show="error('no_chassis_reason')" x-cloak class="mt-1.5 text-sm font-medium text-danger" x-text="error('no_chassis_reason')" role="alert"></p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="brand_model" value="Marca e modelo" class="mb-1.5" />
                    <x-text-input type="text" name="brand_model" id="brand_model" maxlength="80" value="{{ $vehicle?->brand_model }}" />
                </div>
                <div>
                    <x-input-label for="color" value="Cor" class="mb-1.5" />
                    <x-text-input type="text" name="color" id="color" maxlength="40" value="{{ $vehicle?->color }}" />
                </div>
            </div>

            <div>
                <x-input-label for="notes" value="Observação" class="mb-1.5" />
                <textarea id="notes" name="notes" rows="3" maxlength="1000" class="block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-ink transition focus:border-grena focus:ring-4 focus:ring-grena-tint">{{ $vehicle?->notes }}</textarea>
                <p class="{{ $hint }}">Aparece só aqui no Lara, não no aplicativo da guarita.</p>
            </div>
        </div>
    </section>

    {{-- Fotos --}}
    <section class="{{ $section }}" aria-labelledby="ev-fotos">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 id="ev-fotos" class="font-display text-lg font-semibold tracking-tight text-ink">Fotos <span class="text-danger">*</span></h3>
            <p class="text-sm text-ink-3"><span x-text="total">{{ count($config['current']) }}</span> de {{ $max }}</p>
        </div>
        <p class="mt-1 text-sm text-ink-2">De 1 a {{ $max }}: o veículo inteiro, de lado, e a identificação de perto.</p>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3" x-show="total" @if ($config['current'] === []) x-cloak @endif>
            <template x-for="photo in current" :key="'c' + photo.id">
                <div class="relative overflow-hidden rounded-2xl border border-line bg-subtle">
                    <img :src="photo.url" alt="Foto do veículo" class="aspect-[4/3] w-full object-cover">
                    <button type="button" x-on:click="dropCurrent(photo)" aria-label="Tirar esta foto" title="Tirar esta foto"
                            class="absolute right-2 top-2 grid h-9 w-9 place-items-center rounded-full bg-surface text-danger shadow-card transition hover:bg-danger-soft"><x-icon name="trash" /></button>
                </div>
            </template>
            <template x-for="photo in added" :key="photo.key">
                <div class="relative overflow-hidden rounded-2xl border border-line bg-subtle">
                    <img :src="photo.url" alt="Foto nova do veículo" class="aspect-[4/3] w-full object-cover">
                    <button type="button" x-on:click="dropAdded(photo)" aria-label="Tirar esta foto" title="Tirar esta foto"
                            class="absolute right-2 top-2 grid h-9 w-9 place-items-center rounded-full bg-surface text-danger shadow-card transition hover:bg-danger-soft"><x-icon name="trash" /></button>
                </div>
            </template>
        </div>

        {{-- `capture` abre a câmera no celular e no tablet; no computador não
             há o que abrir, então lá fica só a escolha de arquivo. --}}
        <input type="file" x-ref="camera" accept="image/*" capture="environment" class="hidden" tabindex="-1" x-on:change="addPhotos($event)">
        <input type="file" x-ref="files" accept="image/jpeg,image/png,image/webp" multiple class="hidden" tabindex="-1" x-on:change="addPhotos($event)">

        <div class="mt-4 flex flex-wrap items-center gap-2" x-show="total < {{ $max }}">
            <x-secondary-button x-show="window.matchMedia('(pointer: coarse)').matches" x-cloak x-on:click="$refs.camera.click()" x-bind:disabled="preparing"><x-icon name="image" /> Tirar foto</x-secondary-button>
            <x-secondary-button x-on:click="$refs.files.click()" x-bind:disabled="preparing"><x-icon name="plus" /> Escolher arquivo</x-secondary-button>
            <span x-show="preparing" x-cloak class="text-sm text-ink-3" role="status">Preparando a foto…</span>
        </div>
        <p x-show="error('photos')" x-cloak class="mt-2 text-sm font-medium text-danger" x-text="error('photos')" role="alert"></p>
    </section>

    <div class="flex flex-wrap justify-end gap-2.5">
        <x-secondary-button-a href="{{ $vehicle ? route('electric-vehicles.show', $vehicle) : route('electric-vehicles.index') }}">Cancelar</x-secondary-button-a>
        <x-primary-button x-bind:disabled="saving || preparing">
            <x-icon name="check" /> <span x-text="saving ? 'Salvando…' : '{{ $vehicle ? 'Salvar' : 'Cadastrar' }}'">{{ $vehicle ? 'Salvar' : 'Cadastrar' }}</span>
        </x-primary-button>
    </div>
</form>

<input type="hidden" name="place_group_id" value="{{ $place_group->id ?? $item->group->id ?? '' }}">
@php
    $formGroup = $place_group ?? ($item->group ?? null);
    $isSocial = $formGroup && $formGroup->isSocial();
    $conflictOptions = $conflictOptions ?? collect();
    $selectedConflicts = collect(old('conflicts', $selectedConflicts ?? []))->map(fn ($id) => (int) $id)->all();
@endphp

<div class="space-y-5">

    {{-- ─── Informações Básicas ──────────────────────────────────────── --}}
    <div class="rounded-2xl border border-line overflow-hidden">
        <div class="px-5 py-3 bg-subtle border-b border-line">
            <p class="text-[10px] font-black uppercase tracking-widest text-ink-3">
                Informações Básicas
            </p>
        </div>
        <div class="px-5 py-5 bg-surface grid grid-cols-1 sm:grid-cols-2 gap-4">

            {{-- Nome --}}
            <div class="sm:col-span-2">
                <label for="name" class="block text-sm font-semibold text-ink mb-1">
                    Nome do Local
                </label>
                <x-text-input name="name" id="name" class="w-full" value="{{ $item->name ?? '' }}" required/>
            </div>

            {{-- Status --}}
            <div>
                <label for="status_id" class="block text-sm font-semibold text-ink mb-1">
                    Status
                </label>
                <select name="status_id" id="status_id"
                    class="w-full px-3 py-2 border border-line-strong rounded-lg shadow-card
                           focus:border-grena focus:ring-grena-tint
                           bg-surface text-ink text-sm">
                    <option value="1" @if(isset($item) && $item->status_id == 1) selected @endif>Ativo</option>
                    <option value="2" @if(isset($item) && $item->status_id == 2) selected @endif>Inativo</option>
                </select>
            </div>

            {{-- Preço --}}
            <div>
                <label for="price" class="block text-sm font-semibold text-ink mb-1">
                    Preço
                </label>
                <x-text-input type="number" step="0.01" min="0.00" name="price" id="price" class="w-full"
                    value="{{ $item->price ?? '' }}" required/>
            </div>

        </div>
    </div>

    @if ($isSocial)
    {{-- ─── Espaço social ─────────────────────────────────────────────── --}}
    {{--
        O que o app mostra e o que o Lara confere na pré-reserva: preço (acima)
        é a diária; não sócios incluídos e extras pagos formam o limite da
        lista nominal; capacidade é o total de pessoas (sócios + não sócios).
    --}}
    <div class="rounded-2xl border border-grena/40 overflow-hidden">
        <div class="px-5 py-3 bg-grena-tint border-b border-grena/40">
            <p class="text-[10px] font-black uppercase tracking-widest text-grena-ink">Espaço social</p>
        </div>
        <div class="px-5 py-5 bg-surface grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="capacity" class="block text-sm font-semibold text-ink mb-1">Capacidade total (pessoas)</label>
                <x-text-input type="number" min="1" name="capacity" id="capacity" class="w-full" value="{{ old('capacity', $item->capacity ?? '') }}" />
                <p class="mt-1 text-xs text-ink-3">Sócios + não sócios.</p>
            </div>
            <div>
                <label for="max_guests" class="block text-sm font-semibold text-ink mb-1">Não sócios incluídos no preço</label>
                <x-text-input type="number" min="0" name="max_guests" id="max_guests" class="w-full" value="{{ old('max_guests', $item->max_guests ?? 0) }}" required />
            </div>
            <div>
                <label for="extra_guests" class="block text-sm font-semibold text-ink mb-1">Não sócios extras (máximo)</label>
                <x-text-input type="number" min="0" name="extra_guests" id="extra_guests" class="w-full" value="{{ old('extra_guests', $item->extra_guests ?? 0) }}" />
            </div>
            <div>
                <label for="extra_guest_price" class="block text-sm font-semibold text-ink mb-1">Preço por convidado extra</label>
                <x-text-input type="number" step="0.01" min="0" name="extra_guest_price" id="extra_guest_price" class="w-full" value="{{ old('extra_guest_price', $item->extra_guest_price ?? 0) }}" />
            </div>
            <div>
                <label for="base_tables" class="block text-sm font-semibold text-ink mb-1">Mesas incluídas</label>
                <x-text-input type="number" min="0" name="base_tables" id="base_tables" class="w-full" value="{{ old('base_tables', $item->base_tables ?? '') }}" />
            </div>
            <div>
                <label for="base_chairs" class="block text-sm font-semibold text-ink mb-1">Cadeiras incluídas</label>
                <x-text-input type="number" min="0" name="base_chairs" id="base_chairs" class="w-full" value="{{ old('base_chairs', $item->base_chairs ?? '') }}" />
                <p class="mt-1 text-xs text-ink-3">Mesas, cadeiras e jogos a mais vêm do catálogo (Espaços Sociais › Bebidas e mobiliário).</p>
            </div>
            <div>
                <label for="event_duration_hours" class="block text-sm font-semibold text-ink mb-1">Duração do evento (horas)</label>
                <x-text-input type="number" min="1" max="24" name="event_duration_hours" id="event_duration_hours" class="w-full" value="{{ old('event_duration_hours', $item->event_duration_hours ?? '') }}" />
                <p class="mt-1 text-xs text-ink-3">Preenchido, o sócio informa o início e o fim é início + duração. Vazio, sem horário.</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="event_earliest_start" class="block text-sm font-semibold text-ink mb-1">Início a partir de</label>
                    <x-text-input type="time" name="event_earliest_start" id="event_earliest_start" class="w-full" value="{{ old('event_earliest_start', isset($item->event_earliest_start) ? substr($item->event_earliest_start, 0, 5) : '') }}" />
                </div>
                <div>
                    <label for="event_latest_start" class="block text-sm font-semibold text-ink mb-1">Início até</label>
                    <x-text-input type="time" name="event_latest_start" id="event_latest_start" class="w-full" value="{{ old('event_latest_start', isset($item->event_latest_start) ? substr($item->event_latest_start, 0, 5) : '') }}" />
                </div>
            </div>
            <div class="sm:col-span-2">
                <label for="amenities" class="block text-sm font-semibold text-ink mb-1">Itens fornecidos</label>
                <textarea name="amenities" id="amenities" rows="2" class="w-full rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-ink shadow-card focus:border-grena focus:ring-grena-tint" placeholder="Ex.: 15 jogos de mesa com 4 cadeiras, fogão e geladeira.">{{ old('amenities', $item->amenities ?? '') }}</textarea>
            </div>
            {{-- Contrato pelo modelo de Assinaturas (01/12/2026): vazio = o do grupo. --}}
            @php
                $contractTemplates = $contractTemplates ?? collect();
                $contractChoice = (int) old('social_contract_template_id', $item->social_contract_template_id ?? 0);
                $groupTemplate = $contractTemplates->firstWhere('root_id', (int) ($formGroup->social_contract_template_id ?? 0));
            @endphp
            <div class="sm:col-span-2">
                <label for="social_contract_template_id" class="block text-sm font-semibold text-ink mb-1">Modelo do contrato (Assinaturas)</label>
                <select name="social_contract_template_id" id="social_contract_template_id"
                    class="w-full px-3 py-2 border border-line-strong rounded-lg shadow-card focus:border-grena focus:ring-grena-tint bg-surface text-ink text-sm">
                    <option value="">O do grupo{{ $groupTemplate ? ' — ' . $groupTemplate->name : ' (sem modelo)' }}</option>
                    @foreach ($contractTemplates as $template)
                        <option value="{{ $template->root_id }}" @selected($contractChoice === (int) $template->root_id)>{{ $template->name }} (v{{ $template->version }})</option>
                    @endforeach
                </select>
                @error('social_contract_template_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-ink-3">Só se este espaço tiver um contrato diferente do resto do grupo.</p>
            </div>
            <div class="sm:col-span-2">
                <label for="description" class="block text-sm font-semibold text-ink mb-1">Observações</label>
                <textarea name="description" id="description" rows="2" class="w-full rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-ink shadow-card focus:border-grena focus:ring-grena-tint" placeholder="Ex.: Proibida a utilização de fogão.">{{ old('description', $item->description ?? '') }}</textarea>
            </div>
        </div>
    </div>
    @endif

    {{-- ─── Conflitos de uso ─────────────────────────────────────────── --}}
    {{--
        Vale nos dois sentidos (Place::conflictingPlaceIds): marcar aqui a
        quadra que o salão ocupa também faz a reserva da quadra bloquear o
        salão. É também como se monta um espaço combinado ("Sauna + Tênis"):
        ele conflita com cada um dos dois.
    --}}
    <div class="rounded-2xl border border-line overflow-hidden">
        <div class="px-5 py-3 bg-subtle border-b border-line">
            <p class="text-[10px] font-black uppercase tracking-widest text-ink-3">Não pode ser usado no mesmo dia que</p>
        </div>
        <div class="px-5 py-4 bg-surface">
            <select name="conflicts[]" id="conflicts" multiple size="6"
                class="w-full px-3 py-2 border border-line-strong rounded-lg shadow-card focus:border-grena focus:ring-grena-tint bg-surface text-ink text-sm">
                @foreach ($conflictOptions as $option)
                    <option value="{{ $option->id }}" @selected(in_array($option->id, $selectedConflicts, true))>
                        {{ optional($option->group)->name }} – {{ $option->name }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1.5 text-xs text-ink-3">
                Uma reserva ativa em qualquer um dos espaços marcados ocupa este no dia (e vice-versa).
                Segure Ctrl para marcar mais de um. Deixe vazio se o espaço é independente.
            </p>
        </div>
    </div>

    @unless ($isSocial)
    {{-- ─── Home Assistant ───────────────────────────────────────────── --}}
    @php
        $canManageHA = auth()->user()->can('home-assistant');
    @endphp
    <div class="rounded-2xl border overflow-hidden
        {{ $canManageHA ? 'border-grena/40' : 'border-line' }}">

        <div class="px-5 py-3 border-b flex items-center gap-2
            {{ $canManageHA
                ? 'bg-grena-tint border-grena/40'
                : 'bg-subtle border-line' }}">
            <svg class="w-4 h-4 {{ $canManageHA ? 'text-grena-ink' : 'text-ink-3' }}"
                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
            </svg>
            <p class="text-[10px] font-black uppercase tracking-widest
                {{ $canManageHA ? 'text-grena-ink' : 'text-ink-3' }}">
                Home Assistant
            </p>
            @if (!$canManageHA)
                <span class="ml-auto inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold
                             bg-line text-ink-2">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                    Restrito a TI
                </span>
            @endif
        </div>

        <div class="px-5 py-4 bg-surface">
            <label for="contactor_id" class="block text-sm font-semibold text-ink mb-1">
                Switch vinculado
            </label>
            <select name="contactor_id" id="contactor_id"
                @if (!$canManageHA) disabled @endif
                class="w-full px-3 py-2 border rounded-lg shadow-card text-sm transition
                       focus:border-grena focus:ring-grena-tint
                       {{ $canManageHA
                            ? 'border-line-strong bg-surface text-ink'
                            : 'border-line bg-subtle text-ink-3 cursor-not-allowed' }}">
                <option value="">— Nenhum —</option>
                @foreach($contactors as $contactor)
                    <option value="{{ $contactor->id }}"
                        @if(isset($item) && $item->contactor_id == $contactor->id) selected @endif>
                        {{ $contactor->name }} ({{ $contactor->entity_id }})
                    </option>
                @endforeach
            </select>
            @if (!$canManageHA)
                <p class="mt-1.5 text-xs text-ink-3">
                    Apenas o departamento de TI pode alterar este campo.
                </p>
            @endif
        </div>
    </div>

    {{-- ─── Autoatendimento do sócio ──────────────────────────────────── --}}
    {{--
        Sem a permissão de Home Assistant: quem decide se a quadra pode ser
        acesa pelo sócio é quem administra os espaços, não a TI. O que é
        restrito ali em cima é o switch, que é fiação.
    --}}
    <div class="rounded-2xl border border-line overflow-hidden">
        <div class="px-5 py-3 bg-subtle border-b border-line">
            <p class="text-[10px] font-black uppercase tracking-widest text-ink-3">
                Autoatendimento do sócio
            </p>
        </div>
        <div class="px-5 py-4 bg-surface">
            <label for="self_service_lighting" class="flex items-start gap-3 cursor-pointer">
                {{-- Campo oculto: checkbox desmarcado não é enviado, e sem ele desmarcar nunca gravaria. --}}
                <input type="hidden" name="self_service_lighting" value="0">
                <input type="checkbox" name="self_service_lighting" id="self_service_lighting" value="1"
                    @if(old('self_service_lighting', isset($item) ? $item->self_service_lighting : false)) checked @endif
                    class="mt-0.5 w-4 h-4 rounded border-line-strong text-grena-ink focus:ring-grena-tint">
                <span>
                    <span class="block text-sm font-semibold text-ink">
                        Permitir que o sócio acenda a luz pelo aplicativo
                    </span>
                    <span class="block mt-0.5 text-xs text-ink-2">
                        Vale só nos horários de uso livre (fim de semana e feriados liberados),
                        por tempo limitado e uma quadra por sócio. Precisa de um switch vinculado
                        acima — sem ele, a quadra não aparece no aplicativo.
                    </span>
                </span>
            </label>
        </div>
    </div>
    @endunless

    {{-- ─── Imagem ────────────────────────────────────────────────────── --}}
    <div class="rounded-2xl border border-line overflow-hidden">
        <div class="px-5 py-3 bg-subtle border-b border-line">
            <p class="text-[10px] font-black uppercase tracking-widest text-ink-3">
                Imagem
            </p>
        </div>
        <div class="px-5 py-5 bg-surface">
            <p class="text-sm text-ink-2 mb-4">
                Imagem para exibição no site: envie o arquivo ou cole o link (imgur, postimg…).
            </p>
            <div class="max-w-md">
                @include('partials.image-source', ['name' => 'image', 'label' => 'Imagem do espaço', 'current' => $item->image ?? null, 'ratio' => 'aspect-square'])
            </div>
        </div>
    </div>

</div>

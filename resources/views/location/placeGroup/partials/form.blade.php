<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    
    <!-- COLUNA DA ESQUERDA: CONFIGURAÇÕES (2/3 da largura no desktop) -->
    <div class="lg:col-span-2 space-y-8">
        
        <!-- Secção 1: Identificação Básica -->
        <div class="bg-surface p-6 rounded-2xl shadow-card border border-line">
            <div class="flex items-center gap-2 mb-6">
                <div class="p-2 bg-grena-tint rounded-lg text-grena-ink">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <h3 class="text-lg font-bold text-ink uppercase tracking-tight">Identificação</h3>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <x-input-label for="name" :value="__('Nome do Grupo')" />
                    <x-text-input name="name" id="name" class="block mt-1 w-full" type="text" :value="old('name', $item->name ?? '')" required placeholder="Ex: Quadras de Ténis" />
                </div>

                <div>
                    <x-input-label for="category" :value="__('Tipo de Espaço')" />
                    @php $category = old('category', $item->category ?? request('category', \App\Models\PlaceGroup::CATEGORY_SPORT)) ?: \App\Models\PlaceGroup::CATEGORY_SPORT; @endphp
                    <select name="category" id="category" class="w-full mt-1 px-3 py-2 border border-line-strong rounded-lg shadow-card focus:border-grena focus:ring-grena-tint bg-surface text-ink">
                        @foreach (\App\Models\PlaceGroup::CATEGORIES as $value => $label)
                            <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-ink-3">Esportiva: reserva por horário, paga na hora. Social: o dia inteiro, com pré-reserva, contrato e aprovação da equipe.</p>
                </div>
            </div>
        </div>

        <!-- Secção 2: Horários de Operação e Vendas (só quadras: o espaço social é o dia inteiro) -->
        <div class="bg-surface p-6 rounded-2xl shadow-card border border-line" data-sport-only>
            <div class="flex items-center gap-2 mb-6">
                <div class="p-2 bg-warn-soft rounded-lg text-warn">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <h3 class="text-lg font-bold text-ink uppercase tracking-tight">Gestão de Horários</h3>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                <!-- Bloco de Funcionamento -->
                <div class="p-4 bg-subtle rounded-xl border border-line">
                    <p class="text-xs font-black text-ink-3 uppercase tracking-widest mb-4">Horário de Agendamento</p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="start_time" :value="__('Abertura')" />
                            <x-text-input name="start_time" id="start_time" type="time" class="block mt-1 w-full" :value="old('start_time', $item->start_time ?? null)" required />
                        </div>
                        <div>
                            <x-input-label for="end_time" :value="__('Fechamento')" />
                            <x-text-input name="end_time" id="end_time" type="time" class="block mt-1 w-full" :value="old('end_time', $item->end_time ?? null)" required />
                        </div>
                    </div>
                </div>

                <!-- Bloco de Vendas -->
                <div class="p-4 bg-grena-tint rounded-xl border border-grena/40">
                    <p class="text-xs font-black text-grena-ink uppercase tracking-widest mb-4">Janela de Vendas (App)</p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="start_time_sales" :value="__('Início')" />
                            <x-text-input name="start_time_sales" id="start_time_sales" type="time" class="block mt-1 w-full" :value="old('start_time_sales', $item->start_time_sales ?? null)"  />
                        </div>
                        <div>
                            <x-input-label for="end_time_sales" :value="__('Fim')" />
                            <x-text-input name="end_time_sales" id="end_time_sales" type="time" class="block mt-1 w-full" :value="old('end_time_sales', $item->end_time_sales ?? null)"  />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Secção 3: Regras e Limites de Agendamento -->
        <div class="bg-surface p-6 rounded-2xl shadow-card border border-line">
            <div class="flex items-center gap-2 mb-6">
                <div class="p-2 bg-ok-soft rounded-lg text-ok">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                </div>
                <h3 class="text-lg font-bold text-ink uppercase tracking-tight">Regras de Reserva</h3>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <div>
                    <x-input-label for="minimum_antecedence" :value="__('Ant. Mín. (d)')" />
                    <x-text-input name="minimum_antecedence" id="minimum_antecedence" type="number" class="block mt-1 w-full" :value="old('minimum_antecedence', $item->minimum_antecedence ?? '0')" />
                </div>

                <div>
                    <x-input-label for="maximum_antecedence" :value="__('Ant. Máx. (d)')" />
                    <x-text-input name="maximum_antecedence" id="maximum_antecedence" type="number" class="block mt-1 w-full" :value="old('maximum_antecedence', $item->maximum_antecedence ?? '0')" />
                </div>

                <div data-sport-only>
                    <x-input-label for="duration" :value="__('Duração')" />
                    <x-text-input name="duration" id="duration" type="time" class="block mt-1 w-full" :value="old('duration', $item->duration ?? '01:00')" required />
                </div>

                <div data-sport-only>
                    <x-input-label for="daily_limit" :value="__('Limite Diário')" />
                    <x-text-input name="daily_limit" id="daily_limit" type="number" class="block mt-1 w-full" :value="old('daily_limit', $item->daily_limit ?? '1')" required />
                </div>
            </div>

            <p class="mt-3 text-xs text-ink-3" data-social-only>No espaço social, a data precisa estar entre hoje + antecedência mínima e hoje + antecedência máxima (em dias). Máxima 0 = sem limite.</p>

            <!-- Dias da Semana -->
            <div class="mt-8 pt-6 border-t border-line">
                <p class="text-xs font-black text-ink-3 uppercase tracking-widest mb-4">Disponibilidade Semanal</p>
                <div class="flex flex-wrap gap-2">
                    @php
                        $weekdays = [
                            'dom' => ['Dom', 1], 'seg' => ['Seg', 2], 'ter' => ['Ter', 3], 'qua' => ['Qua', 4],
                            'qui' => ['Qui', 5], 'sex' => ['Sex', 6], 'sab' => ['Sab', 7],
                        ];
                        $selectedWeekdays = old('weekdays', $item->weekdays ?? [1,2,3,4,5,6,7]);
                    @endphp
                    @foreach($weekdays as $key => $label)
                    <label class="flex-1 min-w-[65px] cursor-pointer group">
                        <input type="checkbox" name="weekdays[]" value="{{ $label[1] }}" class="hidden peer" {{ in_array($label[1], $selectedWeekdays) ? 'checked' : '' }}>
                        <div class="py-3 border-2 border-line rounded-xl bg-surface text-center transition-all peer-checked:border-grena peer-checked:bg-grena-tint group-hover:bg-subtle shadow-card">
                            <span class="text-xs font-black uppercase text-ink-3 peer-checked:text-grena-ink">
                                {{ $key }}
                            </span>
                        </div>
                    </label>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Secção 4: só espaço social -->
        <div class="bg-surface p-6 rounded-2xl shadow-card border border-line" data-social-only>
            <div class="flex items-center gap-2 mb-6">
                <div class="p-2 bg-grena-tint rounded-lg text-grena-ink">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M9 20H4v-2a3 3 0 015.356-1.857M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                </div>
                <h3 class="text-lg font-bold text-ink uppercase tracking-tight">Espaço social</h3>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <div>
                    <x-input-label for="social_payment_days" :value="__('Prazo p/ pagar (d)')" />
                    <x-text-input name="social_payment_days" id="social_payment_days" type="number" min="1" class="block mt-1 w-full" :value="old('social_payment_days', $item->social_payment_days ?? \App\Models\PlaceGroup::DEFAULT_SOCIAL_PAYMENT_DAYS)" />
                </div>
                <div>
                    <x-input-label for="social_active_limit" :value="__('Ativas ao mesmo tempo')" />
                    <x-text-input name="social_active_limit" id="social_active_limit" type="number" min="1" class="block mt-1 w-full" :value="old('social_active_limit', $item->social_active_limit ?? '')" placeholder="Sem limite" />
                </div>
                <div>
                    <x-input-label for="social_limit_count" :value="__('Máx. de reservas')" />
                    <x-text-input name="social_limit_count" id="social_limit_count" type="number" min="1" class="block mt-1 w-full" :value="old('social_limit_count', $item->social_limit_count ?? '')" placeholder="Sem limite" />
                </div>
                <div>
                    <x-input-label for="social_limit_days" :value="__('A cada (dias)')" />
                    <x-text-input name="social_limit_days" id="social_limit_days" type="number" min="1" class="block mt-1 w-full" :value="old('social_limit_days', $item->social_limit_days ?? '')" placeholder="Sem limite" />
                </div>
            </div>
            <p class="mt-3 text-xs text-ink-3">
                O prazo para pagar conta da aprovação e nunca passa da véspera do evento. Os limites valem por sócio, no grupo; em branco, não se aplicam.
                "Máx. de reservas a cada X dias" usa as datas dos eventos (ex.: 1 a cada 30 dias).
            </p>

            {{-- Contrato pelo modelo de Assinaturas (01/12/2026): o espaço pode usar outro. --}}
            @php
                $contractTemplates = $contractTemplates ?? collect();
                $contractChoice = (int) old('social_contract_template_id', $item->social_contract_template_id ?? 0);
            @endphp
            <div class="mt-6">
                <x-input-label for="social_contract_template_id" :value="__('Modelo do contrato (Assinaturas)')" />
                <select name="social_contract_template_id" id="social_contract_template_id"
                    class="mt-1 w-full rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-ink shadow-card focus:border-grena focus:ring-grena-tint">
                    <option value="">Sem modelo — contrato feito fora do Lara</option>
                    @foreach ($contractTemplates as $template)
                        <option value="{{ $template->root_id }}" @selected($contractChoice === (int) $template->root_id)>{{ $template->name }} (v{{ $template->version }})</option>
                    @endforeach
                </select>
                @error('social_contract_template_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-ink-3">
                    Com modelo, a reserva gera o documento de assinatura já preenchido (sócio, espaço, data, valores) e o contrato fica ok quando todos assinam.
                    Cada espaço pode usar outro modelo na edição dele. Os campos que o Lara preenche estão no guia de Espaços Sociais.
                </p>
            </div>

            <div class="mt-6">
                <x-input-label for="social_rules" :value="__('Regras mostradas ao sócio (app e e-mail)')" />
                <textarea name="social_rules" id="social_rules" rows="4" class="mt-1 w-full rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-ink shadow-card focus:border-grena focus:ring-grena-tint" placeholder="Ex.: Crianças com idade inferior a 4 anos não são contabilizadas como convidados.">{{ old('social_rules', $item->social_rules ?? '') }}</textarea>
            </div>
        </div>
    </div>

    <!-- COLUNA DA DIREITA: MÍDIA (1/3 da largura no desktop) -->
    <div class="space-y-6">
        <div class="bg-surface p-6 rounded-2xl shadow-card border border-line sticky top-24">
            <h3 class="text-sm font-black text-grena-ink uppercase tracking-widest mb-4">Mídia e Design</h3>
            
            <div class="space-y-8">
                {{-- Cada imagem por arquivo ou por link web (imgur, postimg…) --}}
                @include('partials.image-source', ['name' => 'image_vertical', 'label' => 'Imagem vertical', 'current' => $item->image_vertical ?? null, 'ratio' => 'aspect-[3/4]'])

                <div class="border-t border-line"></div>

                @include('partials.image-source', ['name' => 'image_horizontal', 'label' => 'Imagem horizontal', 'current' => $item->image_horizontal ?? null, 'ratio' => 'aspect-video'])
            </div>
        </div>
    </div>
</div>
<script>
    // Quadra x espaço social: cada categoria mostra só o que usa. O que some
    // deixa de ser obrigatório, mas continua sendo enviado — horários vazios
    // ganham o dia inteiro, que é o que o espaço social ocupa.
    (function () {
        const select = document.getElementById('category');
        if (!select) return;

        const apply = () => {
            const social = select.value === 'social';
            document.querySelectorAll('[data-sport-only]').forEach(el => {
                el.classList.toggle('hidden', social);
                el.querySelectorAll('input').forEach(input => {
                    if (input.dataset.wasRequired === undefined) input.dataset.wasRequired = input.required ? '1' : '0';
                    input.required = !social && input.dataset.wasRequired === '1';
                });
            });
            document.querySelectorAll('[data-social-only]').forEach(el => el.classList.toggle('hidden', !social));

            if (social) {
                const fill = (id, value) => { const el = document.getElementById(id); if (el && !el.value) el.value = value; };
                fill('start_time', '00:00');
                fill('end_time', '23:59');
                fill('duration', '23:59');
                fill('daily_limit', '1');
            }
        };

        select.addEventListener('change', apply);
        apply();
    })();
</script>

{{--
    Assinaturas → Termo de Menores → Balcão (18/12/2026). O atendente confere
    os documentos ORIGINAIS (do pai ou da mãe e do menor, com a filiação),
    digita os dados e gera o termo; a assinatura é no tablet de assinatura
    comum, liberada na tela do documento. Serve para quem não é sócio, para o
    sócio que o tablet recusou (neto, enteado, filho sem cadastro) e para o
    termo com acompanhante. Ver MinorTermController::issueCounter e
    MinorTermIssuer.
--}}
@php
    $campo = 'w-full rounded-xl border-line-strong shadow-card focus:border-grena focus:ring-grena-tint';
    $rotulo = 'mb-1 block text-sm font-bold text-ink';
    $tipo = old('kind', 'responsavel');
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Termo de Menores">
            Emissão no balcão: confira os documentos originais, preencha e libere a assinatura do pai ou da mãe no
            tablet do balcão. O comprovante com o QR da entrada vai por e-mail depois da assinatura.
        </x-page-title>

        @include('signature.minor-terms.partials.tabs', ['active' => 'counter'])
        @include('partials.alerts')

        @error('minor_term')
            <div class="rounded-2xl bg-warn-soft px-5 py-3 text-sm text-ink" role="alert">{{ $message }}</div>
        @enderror

        @if($terms->isEmpty())
            <x-empty-state icon="doc">Nenhum termo ativo: cadastre o termo do evento em "Termos dos eventos".</x-empty-state>
        @else
            <form action="{{ route('minor-terms.counter.issue') }}" method="POST" class="space-y-5" data-counter-form>
                @csrf

                <section class="rounded-card bg-surface p-6 shadow-card">
                    <h3 class="mb-4 font-display text-base font-semibold text-ink">Evento</h3>
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <div>
                            <label for="signature_minor_term_id" class="{{ $rotulo }}">Termo</label>
                            <select name="signature_minor_term_id" id="signature_minor_term_id" required class="{{ $campo }}">
                                @foreach($terms as $t)
                                    <option value="{{ $t->id }}" data-companion="{{ $t->offersCompanion() ? '1' : '0' }}"
                                            @selected((int) old('signature_minor_term_id', $current?->id) === $t->id)>
                                        {{ $t->name }} ({{ $t->periodLabel() }})
                                    </option>
                                @endforeach
                            </select>
                            @error('signature_minor_term_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <fieldset>
                            <legend class="{{ $rotulo }}">O menor entra com</legend>
                            <div class="flex flex-wrap gap-4 pt-2 text-sm text-ink">
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="kind" value="responsavel" @checked($tipo === 'responsavel') class="text-grena-ink focus:ring-grena-tint">
                                    o pai ou a mãe
                                </label>
                                <label class="flex items-center gap-2" data-kind-companion>
                                    <input type="radio" name="kind" value="acompanhante" @checked($tipo === 'acompanhante') class="text-grena-ink focus:ring-grena-tint">
                                    um acompanhante autorizado
                                </label>
                            </div>
                            <p class="mt-1 text-xs text-ink-2" data-no-companion hidden>Este evento não oferece acompanhante.</p>
                        </fieldset>
                    </div>
                </section>

                <section class="rounded-card bg-surface p-6 shadow-card">
                    <h3 class="mb-4 font-display text-base font-semibold text-ink">Pai ou mãe (quem assina)</h3>
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <div class="md:col-span-2">
                            <label for="responsible_name" class="{{ $rotulo }}">Nome completo</label>
                            <input type="text" name="responsible_name" id="responsible_name" maxlength="150" required value="{{ old('responsible_name') }}" class="{{ $campo }}">
                        </div>
                        <fieldset class="md:col-span-2">
                            <legend class="{{ $rotulo }}">É o</legend>
                            <div class="flex gap-4 text-sm text-ink">
                                <label class="flex items-center gap-2"><input type="radio" name="responsible_relationship" value="pai" required @checked(old('responsible_relationship') === 'pai') class="text-grena-ink focus:ring-grena-tint"> pai</label>
                                <label class="flex items-center gap-2"><input type="radio" name="responsible_relationship" value="mae" @checked(old('responsible_relationship') === 'mae') class="text-grena-ink focus:ring-grena-tint"> mãe</label>
                            </div>
                            @error('responsible_relationship')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </fieldset>
                        <div>
                            <label for="responsible_cpf" class="{{ $rotulo }}">CPF</label>
                            <input type="text" name="responsible_cpf" id="responsible_cpf" inputmode="numeric" maxlength="20" required value="{{ old('responsible_cpf') }}" class="{{ $campo }}">
                            @error('responsible_cpf')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="responsible_rg" class="{{ $rotulo }}">RG (opcional)</label>
                            <input type="text" name="responsible_rg" id="responsible_rg" maxlength="20" value="{{ old('responsible_rg') }}" class="{{ $campo }}">
                        </div>
                        <div>
                            <label for="responsible_email" class="{{ $rotulo }}">E-mail (para o comprovante)</label>
                            <input type="email" name="responsible_email" id="responsible_email" maxlength="150" value="{{ old('responsible_email') }}" class="{{ $campo }}">
                            @error('responsible_email')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="title_code" class="{{ $rotulo }}">Título (se for sócio)</label>
                            <input type="text" name="title_code" id="title_code" maxlength="20" value="{{ old('title_code') }}" class="{{ $campo }}">
                        </div>
                        <div class="md:col-span-2">
                            <label for="responsible_address" class="{{ $rotulo }}">Endereço (opcional)</label>
                            <input type="text" name="responsible_address" id="responsible_address" maxlength="255" value="{{ old('responsible_address') }}" class="{{ $campo }}">
                        </div>
                    </div>
                </section>

                <section class="rounded-card bg-surface p-6 shadow-card">
                    <h3 class="mb-4 font-display text-base font-semibold text-ink">Menor</h3>
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <div class="md:col-span-2">
                            <label for="minor_name" class="{{ $rotulo }}">Nome completo</label>
                            <input type="text" name="minor_name" id="minor_name" maxlength="150" required value="{{ old('minor_name') }}" class="{{ $campo }}">
                        </div>
                        <div>
                            <label for="minor_birth_date" class="{{ $rotulo }}">Nascimento</label>
                            <input type="date" name="minor_birth_date" id="minor_birth_date" required value="{{ old('minor_birth_date') }}" class="{{ $campo }}">
                            @error('minor_birth_date')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="minor_cpf" class="{{ $rotulo }}">CPF (opcional)</label>
                            <input type="text" name="minor_cpf" id="minor_cpf" inputmode="numeric" maxlength="20" value="{{ old('minor_cpf') }}" class="{{ $campo }}">
                        </div>
                        <div>
                            <label for="minor_rg" class="{{ $rotulo }}">RG (opcional)</label>
                            <input type="text" name="minor_rg" id="minor_rg" maxlength="20" value="{{ old('minor_rg') }}" class="{{ $campo }}">
                        </div>
                    </div>
                </section>

                <section class="rounded-card bg-surface p-6 shadow-card" data-companion-section @if($tipo !== 'acompanhante') hidden @endif>
                    <h3 class="mb-1 font-display text-base font-semibold text-ink">Acompanhante</h3>
                    <p class="mb-4 text-xs text-ink-2">O adulto que vem com o menor. Ele assina na entrada do evento, com um documento com foto.</p>
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <div>
                            <label for="companion_name" class="{{ $rotulo }}">Nome completo</label>
                            <input type="text" name="companion_name" id="companion_name" maxlength="150" value="{{ old('companion_name') }}" class="{{ $campo }}">
                            @error('companion_name')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="companion_cpf" class="{{ $rotulo }}">CPF</label>
                            <input type="text" name="companion_cpf" id="companion_cpf" inputmode="numeric" maxlength="20" value="{{ old('companion_cpf') }}" class="{{ $campo }}">
                            @error('companion_cpf')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                <section class="rounded-card bg-surface p-6 shadow-card">
                    <label class="flex items-start gap-2 text-sm text-ink">
                        <input type="checkbox" name="originals_checked" value="1" required @checked(old('originals_checked'))
                               class="mt-0.5 rounded border-line-strong text-grena-ink focus:ring-grena-tint">
                        <span>
                            <b>Conferi os documentos originais</b>: o documento com foto do pai ou da mãe e o do menor (certidão
                            de nascimento ou RG), que mostra a filiação.
                        </span>
                    </label>
                    @error('originals_checked')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror

                    <div class="mt-5 flex justify-end">
                        <x-primary-button>Gerar termo</x-primary-button>
                    </div>
                </section>
            </form>
        @endif
    </x-page>

    <script>
    (function () {
        var form = document.querySelector('[data-counter-form]');
        if (!form) { return; }

        var termo = form.querySelector('#signature_minor_term_id');
        var secao = form.querySelector('[data-companion-section]');
        var opcao = form.querySelector('[data-kind-companion]');
        var aviso = form.querySelector('[data-no-companion]');

        function atualiza() {
            var oferece = termo.options[termo.selectedIndex].getAttribute('data-companion') === '1';
            var radio = opcao.querySelector('input');

            opcao.hidden = !oferece;
            aviso.hidden = oferece;

            if (!oferece && radio.checked) {
                form.querySelector('input[name="kind"][value="responsavel"]').checked = true;
            }

            var comAcompanhante = form.querySelector('input[name="kind"]:checked').value === 'acompanhante';
            secao.hidden = !comAcompanhante;
            form.querySelector('#companion_name').required = comAcompanhante;
            form.querySelector('#companion_cpf').required = comAcompanhante;
        }

        termo.addEventListener('change', atualiza);
        form.querySelectorAll('input[name="kind"]').forEach(function (r) { r.addEventListener('change', atualiza); });
        atualiza();
    })();
    </script>
</x-app-layout>

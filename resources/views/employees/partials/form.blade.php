{{--
    Campos do funcionário, para o cadastro e para a ficha. Rescisão só aparece
    na ficha: quem é cadastrado agora ainda não saiu.
--}}
@php
    $employee = $employee ?? null;
    $hint = 'mt-1.5 text-xs text-ink-3';
@endphp

<div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
    <div>
        <x-input-label for="employee_code" class="mb-1.5">Matrícula <span class="text-danger">*</span></x-input-label>
        <x-text-input type="text" name="employee_code" id="employee_code" required maxlength="20"
            value="{{ old('employee_code', $employee->employee_code ?? '') }}" class="font-mono" />
        <p class="{{ $hint }}">Se um usuário do painel tiver a mesma matrícula, ele é este funcionário e entra no setor dele.</p>
        <x-input-error :messages="$errors->get('employee_code')" class="mt-1" />
    </div>

    <div>
        <x-input-label for="cpf" class="mb-1.5">CPF <span class="text-danger">*</span></x-input-label>
        <x-text-input type="text" name="cpf" id="cpf" required inputmode="numeric" maxlength="14"
            value="{{ old('cpf', $employee ? \App\Support\Cpf::format($employee->cpf) : '') }}" class="font-mono" placeholder="000.000.000-00" />
        <x-input-error :messages="$errors->get('cpf')" class="mt-1" />
    </div>

    <div class="sm:col-span-2">
        <x-input-label for="name" class="mb-1.5">Nome completo <span class="text-danger">*</span></x-input-label>
        <x-text-input type="text" name="name" id="name" required maxlength="255" value="{{ old('name', $employee->name ?? '') }}" />
        <p class="{{ $hint }}">No pedido de carro de aplicativo, a pessoa é conferida pelo primeiro nome.</p>
        <x-input-error :messages="$errors->get('name')" class="mt-1" />
    </div>

    <div>
        <x-input-label for="sector_id" class="mb-1.5">Setor <span class="text-danger">*</span></x-input-label>
        <x-select-input name="sector_id" id="sector_id" required>
            <option value="">Escolha o setor</option>
            @foreach ($sectors as $sectorId => $sectorName)
                <option value="{{ $sectorId }}" @selected((string) old('sector_id', $employee->sector_id ?? '') === (string) $sectorId)>{{ $sectorName }}</option>
            @endforeach
        </x-select-input>
        <x-input-error :messages="$errors->get('sector_id')" class="mt-1" />
    </div>

    <div>
        <x-input-label for="position" value="Cargo" class="mb-1.5" />
        <x-text-input type="text" name="position" id="position" maxlength="255" value="{{ old('position', $employee->position ?? '') }}" />
        <x-input-error :messages="$errors->get('position')" class="mt-1" />
    </div>

    <div class="sm:col-span-2">
        {{-- O campo vazio antes da caixa: desmarcada, o old() volta falso em vez do valor gravado. --}}
        <input type="hidden" name="trust_position" value="0">
        <label class="flex cursor-pointer items-start gap-2.5 text-sm text-ink">
            <input type="checkbox" name="trust_position" id="trust_position" value="1" @checked(old('trust_position', $employee->trust_position ?? false))
                   onchange="document.getElementById('work_model').required = !this.checked; document.getElementById('work_model_mark').hidden = this.checked"
                   class="mt-0.5 h-4 w-4 rounded border-line-strong text-grena-ink">
            <span><strong>Cargo de confiança</strong>
                <span class="block text-xs text-ink-3">Horário livre: a pessoa fica de fora das escalas do setor, e o modelo de trabalho deixa de ser obrigatório.</span></span>
        </label>
        <x-input-error :messages="$errors->get('trust_position')" class="mt-1" />
    </div>

    <div>
        <x-input-label for="work_model" class="mb-1.5">Modelo de trabalho <span id="work_model_mark" class="text-danger" @if (old('trust_position', $employee->trust_position ?? false)) hidden @endif>*</span></x-input-label>
        <x-select-input name="work_model" id="work_model" :required="! old('trust_position', $employee->trust_position ?? false)">
            <option value="">Escolha o modelo</option>
            @foreach (\App\Models\Employee::WORK_MODELS as $value => $modelLabel)
                <option value="{{ $value }}" @selected(old('work_model', $employee->work_model ?? '') === $value)>{{ $modelLabel }}</option>
            @endforeach
        </x-select-input>
        <p class="{{ $hint }}">Decide as travas da escala: 5x2 (até 8h24 por dia, 42h na semana e 2 folgas) ou 12x36 (plantão de 12h e 36h de descanso).</p>
        <x-input-error :messages="$errors->get('work_model')" class="mt-1" />
    </div>

    <div>
        <x-input-label for="sex" class="mb-1.5">Sexo <span class="text-danger">*</span></x-input-label>
        <x-select-input name="sex" id="sex" required>
            <option value="">Escolha</option>
            @foreach (\App\Models\Employee::SEXES as $value => $sexLabel)
                <option value="{{ $value }}" @selected(old('sex', $employee->sex ?? '') === $value)>{{ $sexLabel }}</option>
            @endforeach
        </x-select-input>
        <p class="{{ $hint }}">Na escala, funcionárias têm 2 domingos de folga por mês.</p>
        <x-input-error :messages="$errors->get('sex')" class="mt-1" />
    </div>

    <div class="sm:col-span-2">
        <input type="hidden" name="work_schedule_compensation" value="0">
        <label class="flex cursor-pointer items-start gap-2.5 text-sm text-ink">
            <input type="checkbox" name="work_schedule_compensation" id="work_schedule_compensation" value="1" @checked(old('work_schedule_compensation', $employee->work_schedule_compensation ?? false))
                   class="mt-0.5 h-4 w-4 rounded border-line-strong text-grena-ink">
            <span><strong>Compensação semanal</strong>
                <span class="block text-xs text-ink-3">Só para quem é 5x2 e tem o acordo assinado: o dia pode passar do limite, e a semana não. Exemplo: 4 dias de 8h30 e 1 de 8h00. Se o setor inteiro compensa, marque o setor em Regras da Escala.</span></span>
        </label>
        <x-input-error :messages="$errors->get('work_schedule_compensation')" class="mt-1" />
    </div>

    <div>
        <x-input-label for="admission_date" value="Data de admissão" class="mb-1.5" />
        <x-text-input type="date" name="admission_date" id="admission_date" class="sm:max-w-xs"
            value="{{ old('admission_date', $employee?->admission_date?->format('Y-m-d')) }}" />
        <x-input-error :messages="$errors->get('admission_date')" class="mt-1" />
    </div>

    @if ($employee)
        <div class="sm:col-span-2 grid grid-cols-1 gap-5 border-t border-line pt-5 sm:grid-cols-2">
            <div>
                <x-input-label for="termination_date" value="Rescisão" class="mb-1.5" />
                <x-text-input type="date" name="termination_date" id="termination_date" class="sm:max-w-xs"
                    value="{{ old('termination_date', $employee->termination_date?->format('Y-m-d')) }}" />
                <p class="{{ $hint }}">A partir desta data o funcionário não pede carro de aplicativo nem dirige a frota. Limpar a data limpa o motivo junto.</p>
                <x-input-error :messages="$errors->get('termination_date')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="termination_reason" value="Motivo da rescisão" class="mb-1.5" />
                <x-text-input type="text" name="termination_reason" id="termination_reason" maxlength="255"
                    value="{{ old('termination_reason', $employee->termination_reason) }}" placeholder="Pedido de demissão, dispensa…" />
                <x-input-error :messages="$errors->get('termination_reason')" class="mt-1" />
            </div>
        </div>
    @endif
</div>

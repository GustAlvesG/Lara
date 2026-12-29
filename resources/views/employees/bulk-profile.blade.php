{{--
    Completar modelo de trabalho e sexo em lote (21/12/2026). Quem foi
    cadastrado antes da Escala não tem os dois, e sem eles a escala não
    publica. Um clique por campo (botões de opção, não select); "Preencher os
    vazios" põe o mesmo modelo em todos da página que ainda não têm. No envio,
    só vão as linhas que mudaram — a página tem até 100 funcionários e o PHP
    corta formulários muito grandes (max_input_vars).
--}}
@php
    $th = 'px-4 py-3 text-left text-xs font-bold text-ink-3';
    $td = 'px-4 py-2';
    $selectClass = 'h-11 w-full rounded-full border border-line-strong bg-surface px-4 text-sm text-ink focus:border-grena focus:ring-4 focus:ring-grena-tint sm:w-auto';
@endphp

<x-app-layout :bootstrap-grid="false">
    <style>
        .bp-seg { display: inline-flex; border: 1px solid rgb(var(--line-strong)); border-radius: 9999px; overflow: hidden; }
        .bp-seg label { cursor: pointer; }
        .bp-seg input { position: absolute; opacity: 0; pointer-events: none; }
        .bp-seg span { display: inline-block; padding: .3rem .8rem; font-size: 13px; font-weight: 700; color: rgb(var(--ink-2)); }
        .bp-seg label + label span { border-left: 1px solid rgb(var(--line-strong)); }
        .bp-seg input:checked + span { background: rgb(var(--grena)); color: #fff; }
        .bp-seg input:focus-visible + span { outline: 3px solid rgb(var(--grena-tint)); outline-offset: -3px; }
        tr.bp-changed td:first-child { box-shadow: inset 4px 0 0 rgb(var(--grena)); }
    </style>

    <x-page>
        <x-page-title title="Completar modelo de trabalho e sexo">
            A escala só publica quem tem os dois no cadastro. Marque aqui vários de uma vez e salve no fim da página.
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('employees.index') }}">Voltar a Funcionários</x-secondary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')

        <p class="mb-4 text-sm text-ink-2">
            @if ($missingTotal === 0)
                Todos os funcionários ativos já têm modelo de trabalho e sexo.
            @else
                <strong class="text-ink">{{ $missingTotal }}</strong> {{ $missingTotal === 1 ? 'funcionário ativo ainda está incompleto' : 'funcionários ativos ainda estão incompletos' }}.
            @endif
        </p>

        <x-search-bar placeholder="Buscar por nome ou matrícula" :filters="['sector_id', 'faltando']">
            <x-slot:controls>
                <select name="sector_id" class="{{ $selectClass }}" aria-label="Setor">
                    <option value="">Todos os setores</option>
                    @foreach ($sectors as $sectorId => $sectorName)
                        <option value="{{ $sectorId }}" @selected((string) $filters['sector_id'] === (string) $sectorId)>{{ $sectorName }}</option>
                    @endforeach
                </select>
                <select name="faltando" class="{{ $selectClass }}" aria-label="Quem mostrar">
                    <option value="1" @selected($filters['faltando'] === '1')>Só os incompletos</option>
                    <option value="0" @selected($filters['faltando'] !== '1')>Todos os ativos</option>
                </select>
            </x-slot:controls>
        </x-search-bar>

        @if ($employees->isEmpty())
            <x-empty-state icon="users">
                Ninguém para completar com esses filtros.
            </x-empty-state>
        @else
            <form method="POST" action="{{ route('employees.bulk-profile.update') }}" id="bp-form">
                @csrf
                @method('PUT')

                <div class="mb-3 flex flex-wrap items-center gap-2 text-sm text-ink-2">
                    <span class="font-bold text-ink">Preencher os vazios desta página com:</span>
                    @foreach (\App\Models\Employee::WORK_MODELS as $value => $label)
                        <x-secondary-button size="sm" data-fill-model="{{ $value }}">{{ $label }}</x-secondary-button>
                    @endforeach
                    <span class="text-xs text-ink-3">Não troca quem já tem modelo. Depois ajuste um por um, se precisar.</span>
                </div>

                <div class="overflow-hidden rounded-card bg-surface shadow-card">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b border-line">
                                    <th class="{{ $th }}">Nome</th>
                                    <th class="{{ $th }}">Matrícula</th>
                                    <th class="{{ $th }}">Setor</th>
                                    <th class="{{ $th }}">Modelo de trabalho</th>
                                    <th class="{{ $th }}">Sexo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($employees as $employee)
                                    <tr class="border-b border-line last:border-0" data-bp-row
                                        data-original-model="{{ $employee->work_model }}" data-original-sex="{{ $employee->sex }}">
                                        <td class="{{ $td }}">
                                            <a href="{{ route('employees.show', $employee) }}" class="font-semibold text-ink hover:text-grena-ink">{{ $employee->name }}</a>
                                            @if ($employee->position)
                                                <p class="text-xs text-ink-3">{{ $employee->position }}</p>
                                            @endif
                                            @if ($employee->trust_position)
                                                <p class="text-xs text-ink-3">Cargo de confiança: fora das escalas</p>
                                            @endif
                                        </td>
                                        <td class="{{ $td }} font-mono text-ink">{{ $employee->employee_code }}</td>
                                        <td class="{{ $td }} text-ink-2">{{ $employee->sector?->name ?? '—' }}</td>
                                        <td class="{{ $td }}">
                                            <div class="bp-seg" role="radiogroup" aria-label="Modelo de trabalho de {{ $employee->name }}">
                                                @foreach (\App\Models\Employee::WORK_MODELS as $value => $label)
                                                    <label><input type="radio" name="employees[{{ $employee->id }}][work_model]" value="{{ $value }}" data-field="model" @checked($employee->work_model === $value)><span>{{ $label }}</span></label>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td class="{{ $td }}">
                                            <div class="bp-seg" role="radiogroup" aria-label="Sexo de {{ $employee->name }}">
                                                @foreach (\App\Models\Employee::SEXES as $value => $label)
                                                    <label><input type="radio" name="employees[{{ $employee->id }}][sex]" value="{{ $value }}" data-field="sex" @checked($employee->sex === $value)><span>{{ $label }}</span></label>
                                                @endforeach
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="sticky bottom-0 z-10 mt-4 flex flex-wrap items-center justify-end gap-3 rounded-card bg-surface p-3 shadow-card">
                    <span class="text-sm text-ink-2" id="bp-count">Nenhuma mudança ainda.</span>
                    <x-primary-button type="submit">Salvar as mudanças</x-primary-button>
                </div>
            </form>

            <div class="mt-4">{{ $employees->links() }}</div>
        @endif
    </x-page>

    <script>
        (function () {
            const form = document.getElementById('bp-form');
            if (!form) return;

            const rows = Array.from(form.querySelectorAll('[data-bp-row]'));
            const counter = document.getElementById('bp-count');
            const valueOf = (row, field) => (row.querySelector('input[data-field="' + field + '"]:checked') || {}).value || '';
            const changed = (row) => valueOf(row, 'model') !== row.dataset.originalModel || valueOf(row, 'sex') !== row.dataset.originalSex;

            function refresh() {
                let n = 0;
                rows.forEach((row) => {
                    const isChanged = changed(row);
                    row.classList.toggle('bp-changed', isChanged);
                    if (isChanged) n++;
                });
                counter.textContent = n === 0 ? 'Nenhuma mudança ainda.' : (n === 1 ? '1 funcionário mudado.' : n + ' funcionários mudados.');
                return n;
            }

            form.addEventListener('change', refresh);

            form.querySelectorAll('[data-fill-model]').forEach((button) => {
                button.addEventListener('click', () => {
                    rows.forEach((row) => {
                        if (valueOf(row, 'model') !== '') return;
                        const radio = row.querySelector('input[data-field="model"][value="' + button.dataset.fillModel + '"]');
                        if (radio) radio.checked = true;
                    });
                    refresh();
                });
            });

            // Só as linhas mudadas vão para o servidor.
            form.addEventListener('submit', (event) => {
                if (refresh() === 0) {
                    event.preventDefault();
                    counter.textContent = 'Nada mudou: marque o modelo ou o sexo de alguém antes de salvar.';
                    return;
                }
                rows.forEach((row) => {
                    if (!changed(row)) row.querySelectorAll('input').forEach((input) => { input.disabled = true; });
                });
                form.dataset.submitting = '1';
            });

            window.addEventListener('beforeunload', (event) => {
                if (form.dataset.submitting !== '1' && rows.some(changed)) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
        })();
    </script>
</x-app-layout>

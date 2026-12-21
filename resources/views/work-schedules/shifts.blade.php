{{--
    Turnos de um setor (Funcionários › Escalas › Turnos): entrada e saída. O
    intervalo não se cadastra — a escala desconta sozinha.
--}}
@php
    $th = 'px-4 py-3 text-left text-xs font-bold text-ink-3';
    $td = 'px-4 py-2';
    $input = 'h-9 rounded-lg border border-line-strong bg-surface px-2 text-sm text-ink';
    $backUrl = is_string($back) && str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : null;
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Turnos" :back="$backUrl ?? route('work-schedules.index')">
            Entrada e saída de cada turno do setor. O intervalo de refeição não é cadastrado: acima de 6 horas, a escala desconta {{ $breakMinutes }} minutos sozinha (de 4 a 6 horas, 15 minutos).
        </x-page-title>

        @include('partials.alerts')

        @if ($sectors->isEmpty())
            <x-empty-state icon="clock">Você não está em nenhum setor.</x-empty-state>
        @else
            <form method="GET" action="{{ route('work-schedules.shifts.index') }}" class="flex flex-wrap items-end gap-3 rounded-card bg-surface p-5 shadow-card">
                <div>
                    <x-input-label for="sector_id" value="Setor" class="mb-1.5" />
                    <x-select-input name="sector_id" id="sector_id" onchange="this.form.submit()">
                        @foreach ($sectors as $id => $name)
                            <option value="{{ $id }}" @selected($sectorId === (int) $id)>{{ $name }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                @if ($backUrl)
                    <input type="hidden" name="voltar" value="{{ $backUrl }}">
                @endif
            </form>

            <form method="POST" action="{{ route('work-schedules.shifts.store') }}" class="grid grid-cols-1 items-end gap-4 rounded-card bg-surface p-5 shadow-card sm:grid-cols-5 sm:px-6">
                @csrf
                <input type="hidden" name="sector_id" value="{{ $sectorId }}">
                @if ($backUrl)
                    <input type="hidden" name="voltar" value="{{ $backUrl }}">
                @endif
                <div class="sm:col-span-2">
                    <x-input-label for="name" value="Nome" class="mb-1.5" />
                    <x-text-input name="name" id="name" required maxlength="60" value="{{ old('name') }}" placeholder="Manhã, Noite, Plantão diurno…" />
                </div>
                <div>
                    <x-input-label for="code" value="Sigla na grade" class="mb-1.5" />
                    <x-text-input name="code" id="code" required maxlength="4" value="{{ old('code') }}" placeholder="M" class="font-mono" />
                </div>
                <div>
                    <x-input-label for="start_time" value="Entrada" class="mb-1.5" />
                    <x-text-input type="time" name="start_time" id="start_time" required value="{{ old('start_time') }}" />
                </div>
                <div>
                    <x-input-label for="end_time" value="Saída" class="mb-1.5" />
                    <x-text-input type="time" name="end_time" id="end_time" required value="{{ old('end_time') }}" />
                </div>
                <p class="text-xs text-ink-3 sm:col-span-4">Saída antes da entrada = o turno passa da meia-noite. Exemplo 5x2: 07:00 às 16:24 (8h24 de trabalho + 1h de intervalo). Exemplo 12x36: 07:00 às 19:00.</p>
                <x-primary-button class="justify-center"><x-icon name="plus" /> Cadastrar</x-primary-button>
                @foreach (['name', 'code', 'start_time', 'end_time', 'sector_id'] as $field)
                    <x-input-error :messages="$errors->get($field)" class="sm:col-span-5" />
                @endforeach
            </form>

            @if ($shifts->isEmpty())
                <x-empty-state icon="clock">Este setor ainda não tem turnos.</x-empty-state>
            @else
                <div class="overflow-hidden rounded-card bg-surface shadow-card">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b border-line">
                                    <th class="{{ $th }}">Turno (nome, sigla, entrada, saída)</th>
                                    <th class="{{ $th }} text-right">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($shifts as $shift)
                                    <tr class="border-b border-line last:border-0">
                                        <td class="{{ $td }}">
                                            <form method="POST" action="{{ route('work-schedules.shifts.update', $shift) }}" id="shift-{{ $shift->id }}" class="flex flex-wrap items-center gap-2">
                                                @csrf
                                                @method('PUT')
                                                @if ($backUrl)
                                                    <input type="hidden" name="voltar" value="{{ $backUrl }}">
                                                @endif
                                                <input name="name" value="{{ $shift->name }}" maxlength="60" required class="{{ $input }} w-40" aria-label="Nome">
                                                <input name="code" value="{{ $shift->code }}" maxlength="4" required class="{{ $input }} w-16 font-mono" aria-label="Sigla">
                                                <input type="time" name="start_time" value="{{ $shift->start_time }}" required class="{{ $input }}" aria-label="Entrada">
                                                <input type="time" name="end_time" value="{{ $shift->end_time }}" required class="{{ $input }}" aria-label="Saída">
                                                <span class="text-ink-2">{{ $shift->describe($breakMinutes) }}</span>
                                                <label class="inline-flex items-center gap-1 text-ink-2"><input type="checkbox" name="active" value="1" @checked($shift->active)> Ativo</label>
                                                <x-secondary-button type="submit" size="sm">Salvar</x-secondary-button>
                                                @if ($shift->entries_count)
                                                    <span class="text-xs text-ink-3">usado em {{ $shift->entries_count }} dia(s)</span>
                                                @endif
                                            </form>
                                        </td>
                                        <td class="{{ $td }} text-right">
                                            <form method="POST" action="{{ route('work-schedules.shifts.destroy', $shift) }}" onsubmit="return confirm('Excluir o turno {{ addslashes($shift->name) }}? Se já foi usado, ele fica inativo.');">
                                                @csrf
                                                @method('DELETE')
                                                @if ($backUrl)
                                                    <input type="hidden" name="voltar" value="{{ $backUrl }}">
                                                @endif
                                                <button type="submit" title="Excluir" aria-label="Excluir o turno {{ $shift->name }}"
                                                        class="inline-grid h-8 w-8 place-items-center rounded-full text-ink-3 transition hover:bg-danger-soft hover:text-danger">
                                                    <x-icon name="trash" />
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </x-page>
</x-app-layout>

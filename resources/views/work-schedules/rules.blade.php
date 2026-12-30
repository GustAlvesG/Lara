{{--
    Funcionários › Regras da Escala: os limites da jornada com data de
    vigência (EC 141/2026), os feriados e as folgas concedidas. Mudou a lei, a convenção ou a decisão
    do STF: cadastre uma regra nova a partir da data.
--}}
@php
    use App\Models\WorkSchedule\WorkScheduleRule as R;
    $th = 'px-4 py-3 text-left text-xs font-bold text-ink-3';
    $td = 'px-4 py-3';
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Regras da Escala">
            Os limites que a escala confere, os feriados e as folgas concedidas pelo clube. Uma regra vale a partir da data de vigência até a próxima; nada disso fica no código.
        </x-page-title>

        @include('partials.alerts')

        <section class="overflow-hidden rounded-card bg-surface shadow-card">
            <div class="border-b border-line p-5 sm:px-6">
                <h3 class="font-display text-base font-semibold text-ink">Limites da jornada</h3>
                <p class="mt-1 text-sm text-ink-2">
                    Valem para quem é 5x2 (o 12x36 tem plantão de até 12h e 36h de descanso). Vigente hoje:
                    @if ($current)
                        <strong>{{ R::formatMinutes($current->daily_minutes) }} por dia + {{ R::formatMinutes($current->break_minutes) }} de intervalo, {{ R::formatMinutes($current->weekly_minutes) }} de segunda a domingo, {{ $current->rest_days_per_week }} folga(s) na semana</strong>.
                    @else
                        nenhuma regra cadastrada.
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('work-schedules.rules.store') }}" class="grid grid-cols-1 items-end gap-4 border-b border-line p-5 sm:grid-cols-7 sm:px-6">
                @csrf
                <div>
                    <x-input-label for="valid_from" value="Vale a partir de" class="mb-1.5" />
                    <x-text-input type="date" name="valid_from" id="valid_from" required value="{{ old('valid_from') }}" />
                </div>
                <div>
                    <x-input-label for="weekly_hours" value="Semana (hh:mm)" class="mb-1.5" />
                    <x-text-input name="weekly_hours" id="weekly_hours" required placeholder="42:00" value="{{ old('weekly_hours') }}" class="font-mono" />
                </div>
                <div>
                    <x-input-label for="daily_hours" value="Dia (hh:mm)" class="mb-1.5" />
                    <x-text-input name="daily_hours" id="daily_hours" required placeholder="08:24" value="{{ old('daily_hours') }}" class="font-mono" />
                </div>
                <div>
                    <x-input-label for="break_minutes" value="Intervalo (min)" class="mb-1.5" />
                    <x-text-input type="number" name="break_minutes" id="break_minutes" required min="15" max="120" value="{{ old('break_minutes', 60) }}" />
                </div>
                <div>
                    <x-input-label for="rest_days_per_week" value="Folgas na semana" class="mb-1.5" />
                    <x-text-input type="number" name="rest_days_per_week" id="rest_days_per_week" required min="1" max="2" value="{{ old('rest_days_per_week', 2) }}" />
                </div>
                <div>
                    <x-input-label for="compensation_extra_hours" value="Extra na compensação" class="mb-1.5" />
                    <x-text-input name="compensation_extra_hours" id="compensation_extra_hours" required placeholder="02:00" value="{{ old('compensation_extra_hours', '02:00') }}" class="font-mono" />
                </div>
                <x-primary-button class="justify-center"><x-icon name="plus" /> Cadastrar</x-primary-button>
                <div class="sm:col-span-7">
                    <x-input-label for="notes" value="Observação (de onde vem a regra)" class="mb-1.5" />
                    <x-text-input name="notes" id="notes" maxlength="255" value="{{ old('notes') }}" placeholder="Convenção coletiva 2027, decisão do STF…" />
                </div>
                @foreach (['valid_from', 'weekly_hours', 'daily_hours', 'break_minutes', 'rest_days_per_week', 'compensation_extra_hours', 'notes'] as $field)
                    <x-input-error :messages="$errors->get($field)" class="sm:col-span-7" />
                @endforeach
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-line">
                            <th class="{{ $th }}">Vale a partir de</th>
                            <th class="{{ $th }}">Semana</th>
                            <th class="{{ $th }}">Dia</th>
                            <th class="{{ $th }}">Intervalo</th>
                            <th class="{{ $th }}">Folgas</th>
                            <th class="{{ $th }}">Extra na compensação</th>
                            <th class="{{ $th }}">Observação</th>
                            <th class="{{ $th }} text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rules as $rule)
                            <tr class="border-b border-line last:border-0">
                                <td class="{{ $td }} font-mono text-ink">
                                    {{ $rule->valid_from->format('d/m/Y') }}
                                    @if ($current && $current->is($rule))
                                        <x-pill kind="ok" class="ml-1">Vigente</x-pill>
                                    @endif
                                </td>
                                <td class="{{ $td }} text-ink-2">{{ R::formatMinutes($rule->weekly_minutes) }}</td>
                                <td class="{{ $td }} text-ink-2">{{ R::formatMinutes($rule->daily_minutes) }}</td>
                                <td class="{{ $td }} text-ink-2">{{ R::formatMinutes($rule->break_minutes) }}</td>
                                <td class="{{ $td }} text-ink-2">{{ $rule->rest_days_per_week }}</td>
                                <td class="{{ $td }} text-ink-2">+{{ R::formatMinutes($rule->compensation_extra_minutes) }}</td>
                                <td class="{{ $td }} text-ink-2">{{ $rule->notes ?: '—' }}</td>
                                <td class="{{ $td }} text-right">
                                    <form method="POST" action="{{ route('work-schedules.rules.destroy', $rule) }}" onsubmit="return confirm('Excluir esta regra? As escalas passam a seguir a regra anterior.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="Excluir" aria-label="Excluir a regra de {{ $rule->valid_from->format('d/m/Y') }}"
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
        </section>

        <section class="overflow-hidden rounded-card bg-surface shadow-card">
            <div class="border-b border-line p-5 sm:px-6">
                <h3 class="font-display text-base font-semibold text-ink">Compensação semanal</h3>
                <p class="mt-1 text-sm text-ink-2">
                    Marque os setores que têm acordo de compensação: neles o dia do 5x2 pode passar do limite
                    @if ($current)
                        em até {{ R::formatMinutes($current->compensation_extra_minutes) }} (até {{ R::formatMinutes($current->daily_minutes + $current->compensation_extra_minutes) }} por dia),
                    @endif
                    desde que a semana não passe do limite semanal. Exemplo: 4 dias de 8h30 e 1 de 8h00 fecham 42h.
                    Sem a marca, o dia acima do limite bloqueia a escala.
                    Se só algumas pessoas do setor têm o acordo, deixe o setor sem a marca e use a caixa <strong>Compensação semanal</strong> na ficha de cada uma.
                </p>
            </div>

            @if ($sectors->isEmpty())
                <p class="p-5 text-sm text-ink-3 sm:px-6">Nenhum setor cadastrado.</p>
            @else
                <form method="POST" action="{{ route('work-schedules.rules.compensation.update') }}" class="p-5 sm:px-6">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($sectors as $sector)
                            <label class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm text-ink hover:bg-subtle">
                                <input type="checkbox" name="sectors[]" value="{{ $sector->id }}" @checked($sector->work_schedule_compensation)
                                       class="h-4 w-4 rounded border-line-strong text-grena-ink">
                                {{ $sector->name }}
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('sectors')" class="mt-2" />
                    <div class="mt-4 flex justify-end">
                        <x-primary-button><x-icon name="check" /> Salvar setores</x-primary-button>
                    </div>
                </form>
            @endif
        </section>

        @php $ruleBreak = $current?->break_minutes ?? 60; @endphp
        <section class="overflow-hidden rounded-card bg-surface shadow-card">
            <div class="border-b border-line p-5 sm:px-6">
                <h3 class="font-display text-base font-semibold text-ink">Intervalo por setor</h3>
                <p class="mt-1 text-sm text-ink-2">
                    O intervalo de refeição que a escala desconta sozinha em cada setor (acima de 6 horas de permanência).
                    Vazio = o da regra ({{ R::formatMinutes($ruleBreak) }}). Para não furar as outras regras, vai de
                    {{ R::formatMinutes($ruleBreak) }} a {{ R::formatMinutes($breakMax) }} (CLT, art. 71); o limite do dia e da semana não mudam:
                    com intervalo de 1h30, o dia de {{ $current ? R::formatMinutes($current->daily_minutes) : '8h24' }} vai, por exemplo, de 07:00 a
                    {{ \App\Services\WorkSchedule\WorkTime::addMinutes('07:00', ($current?->daily_minutes ?? 504) + 90) }}.
                </p>
            </div>

            @if ($sectors->isEmpty())
                <p class="p-5 text-sm text-ink-3 sm:px-6">Nenhum setor cadastrado.</p>
            @else
                <form method="POST" action="{{ route('work-schedules.rules.breaks.update') }}" class="p-5 sm:px-6">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($sectors as $sector)
                            @php $value = old('breaks.' . $sector->id, $sector->work_schedule_break_minutes ? sprintf('%d:%02d', intdiv($sector->work_schedule_break_minutes, 60), $sector->work_schedule_break_minutes % 60) : ''); @endphp
                            <div>
                                <label class="flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 text-sm text-ink hover:bg-subtle">
                                    <span class="min-w-0 truncate">{{ $sector->name }}</span>
                                    <input type="text" name="breaks[{{ $sector->id }}]" value="{{ $value }}" inputmode="numeric" pattern="\d{1,2}:[0-5]\d"
                                           placeholder="{{ sprintf('%d:%02d', intdiv($ruleBreak, 60), $ruleBreak % 60) }}" aria-label="Intervalo de {{ $sector->name }} (horas:minutos)"
                                           class="w-20 rounded-lg border-line-strong bg-surface px-2 py-1 text-right font-mono text-sm {{ $value !== '' ? 'font-bold text-grena-ink' : '' }}">
                                </label>
                                <x-input-error :messages="$errors->get('breaks.' . $sector->id)" class="px-2" />
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-4 flex justify-end">
                        <x-primary-button><x-icon name="check" /> Salvar intervalos</x-primary-button>
                    </div>
                </form>
            @endif
        </section>

        @if ($current && $sectors->isNotEmpty())
            @php $hhmm = fn (?int $m) => $m ? sprintf('%d:%02d', intdiv($m, 60), $m % 60) : ''; @endphp
            <section class="overflow-hidden rounded-card bg-surface shadow-card">
                <div class="border-b border-line p-5 sm:px-6">
                    <h3 class="font-display text-base font-semibold text-ink">Limite de horas por setor</h3>
                    <p class="mt-1 text-sm text-ink-2">
                        Quanto quem é 5x2 trabalha, no máximo, por dia e de segunda a domingo em cada setor. Vazio = o da regra
                        ({{ R::formatMinutes($current->daily_minutes) }} por dia e {{ R::formatMinutes($current->weekly_minutes) }} na semana).
                        O setor pode ter limite menor, nunca maior; se uma regra nova baixar o limite, vale o menor dos dois.
                    </p>
                </div>
                <form method="POST" action="{{ route('work-schedules.rules.hours.update') }}" class="p-5 sm:px-6">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 gap-x-8 gap-y-2 lg:grid-cols-2">
                        @foreach ($sectors as $sector)
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg px-2 py-1.5 text-sm text-ink hover:bg-subtle">
                                    <span class="min-w-0 flex-1 truncate">{{ $sector->name }}</span>
                                    @foreach (['daily' => ['Dia', $sector->work_schedule_daily_minutes, $current->daily_minutes], 'weekly' => ['Semana', $sector->work_schedule_weekly_minutes, $current->weekly_minutes]] as $field => [$fieldLabel, $own, $ruleValue])
                                        @php $value = old("{$field}.{$sector->id}", $hhmm($own)); @endphp
                                        <label class="flex items-center gap-2 text-xs text-ink-3">{{ $fieldLabel }}
                                            <input type="text" name="{{ $field }}[{{ $sector->id }}]" value="{{ $value }}" inputmode="numeric" pattern="\d{1,2}:[0-5]\d"
                                                   placeholder="{{ $hhmm($ruleValue) }}" aria-label="Limite por {{ mb_strtolower($fieldLabel) }} de {{ $sector->name }} (horas:minutos)"
                                                   class="w-20 rounded-lg border-line-strong bg-surface px-2 py-1 text-right font-mono text-sm {{ filled($value) ? 'font-bold text-grena-ink' : '' }}">
                                        </label>
                                    @endforeach
                                </div>
                                <x-input-error :messages="array_merge($errors->get('daily.' . $sector->id), $errors->get('weekly.' . $sector->id))" class="px-2" />
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-4 flex justify-end">
                        <x-primary-button><x-icon name="check" /> Salvar limites</x-primary-button>
                    </div>
                </form>
            </section>
        @endif

        <section class="overflow-hidden rounded-card bg-surface shadow-card">
            <div class="border-b border-line p-5 sm:px-6">
                <h3 class="font-display text-base font-semibold text-ink">Feriados</h3>
                <p class="mt-1 text-sm text-ink-2">Nacionais, estaduais e municipais. A escala avisa quem do 5x2 trabalha no feriado (pagar em dobro ou dar folga compensatória).</p>
            </div>

            <form method="POST" action="{{ route('work-schedules.rules.holidays.store') }}" class="grid grid-cols-1 items-end gap-4 border-b border-line p-5 sm:grid-cols-4 sm:px-6">
                @csrf
                <div>
                    <x-input-label for="date" value="Data" class="mb-1.5" />
                    <x-text-input type="date" name="date" id="date" required value="{{ old('date') }}" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="holiday_name" value="Nome" class="mb-1.5" />
                    <x-text-input name="name" id="holiday_name" required maxlength="120" value="{{ old('name') }}" placeholder="Natal, Aniversário da cidade…" />
                </div>
                <x-primary-button class="justify-center"><x-icon name="plus" /> Cadastrar</x-primary-button>
                @foreach (['date', 'name'] as $field)
                    <x-input-error :messages="$errors->get($field)" class="sm:col-span-4" />
                @endforeach
            </form>

            @if ($holidays->isEmpty())
                <p class="p-5 text-sm text-ink-3 sm:px-6">Nenhum feriado cadastrado.</p>
            @else
                <ul class="divide-y divide-line text-sm">
                    @foreach ($holidays as $holiday)
                        <li class="flex items-center justify-between gap-3 px-5 py-2 sm:px-6">
                            <span><span class="font-mono text-ink">{{ $holiday->date->format('d/m/Y') }}</span> <span class="text-ink-2">{{ $holiday->name }}</span></span>
                            <form method="POST" action="{{ route('work-schedules.rules.holidays.destroy', $holiday) }}" onsubmit="return confirm('Excluir este feriado?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="Excluir" aria-label="Excluir o feriado {{ $holiday->name }}"
                                        class="inline-grid h-8 w-8 place-items-center rounded-full text-ink-3 transition hover:bg-danger-soft hover:text-danger">
                                    <x-icon name="trash" />
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Folgas concedidas (29/12/2026): não contam no máximo de folgas da semana. --}}
        <section class="overflow-hidden rounded-card bg-surface shadow-card">
            <div class="border-b border-line p-5 sm:px-6">
                <h3 class="font-display text-base font-semibold text-ink">Folgas concedidas pelo clube</h3>
                <p class="mt-1 text-sm text-ink-2">Dias específicos em que o clube dá folga. Quem estiver de folga nesse dia não o tem contado no máximo de folgas da semana, em todos os setores. Quem trabalha nele não recebe aviso.</p>
            </div>

            <form method="POST" action="{{ route('work-schedules.rules.days-off.store') }}" class="grid grid-cols-1 items-end gap-4 border-b border-line p-5 sm:grid-cols-4 sm:px-6">
                @csrf
                <div>
                    <x-input-label for="day_off_date" value="Data" class="mb-1.5" />
                    <x-text-input type="date" name="day_off_date" id="day_off_date" required value="{{ old('day_off_date') }}" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="day_off_name" value="Motivo" class="mb-1.5" />
                    <x-text-input name="day_off_name" id="day_off_name" required maxlength="120" value="{{ old('day_off_name') }}" placeholder="Folga de Ano-Novo, ponte do feriado…" />
                </div>
                <x-primary-button class="justify-center"><x-icon name="plus" /> Cadastrar</x-primary-button>
                @foreach (['day_off_date', 'day_off_name'] as $field)
                    <x-input-error :messages="$errors->get($field)" class="sm:col-span-4" />
                @endforeach
            </form>

            @if ($grantedDaysOff->isEmpty())
                <p class="p-5 text-sm text-ink-3 sm:px-6">Nenhuma folga concedida cadastrada.</p>
            @else
                <ul class="divide-y divide-line text-sm">
                    @foreach ($grantedDaysOff as $dayOff)
                        <li class="flex items-center justify-between gap-3 px-5 py-2 sm:px-6">
                            <span><span class="font-mono text-ink">{{ $dayOff->date->format('d/m/Y') }}</span> <span class="text-ink-2">{{ $dayOff->name }}</span></span>
                            <form method="POST" action="{{ route('work-schedules.rules.days-off.destroy', $dayOff) }}" onsubmit="return confirm('Excluir esta folga concedida? O dia volta a contar no máximo de folgas da semana.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="Excluir" aria-label="Excluir a folga concedida {{ $dayOff->name }}"
                                        class="inline-grid h-8 w-8 place-items-center rounded-full text-ink-3 transition hover:bg-danger-soft hover:text-danger">
                                    <x-icon name="trash" />
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </x-page>
</x-app-layout>

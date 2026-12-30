{{--
    Totais do mês por funcionário (30/12/2026): só na tela da versão, e só
    para o coordenador do setor e o RH (ScheduleAccess::seesTotals). Saíram do PDF para o
    mural não virar comparação de folgas. Recebe os dados de versionData().
--}}
@php use App\Services\WorkSchedule\{Fmt, ScheduleSheet}; @endphp
<section class="overflow-hidden rounded-card bg-surface shadow-card" data-month-totals>
    <div class="border-b border-line p-5 sm:px-6">
        <h3 class="font-display text-base font-semibold text-ink">Totais do mês</h3>
        <p class="text-sm text-ink-2">Só o coordenador do setor e o RH veem este quadro. Não sai em nenhum PDF.
            {{ $hasStatuses ? 'Férias, afastamento e dias fora do contrato não contam como folga.' : 'Esta versão é anterior a 30/12/2026 e não guarda férias nem afastamento: esses dias aparecem contados como folga.' }}
        </p>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b border-line text-xs font-bold text-ink-3">
                    <th class="px-4 py-2 text-left">Funcionário</th>
                    <th class="px-4 py-2 text-right">Dias</th>
                    <th class="px-4 py-2 text-right">Horas</th>
                    <th class="px-4 py-2 text-right">Folgas</th>
                    <th class="px-4 py-2 text-right">Domingos trabalhados</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($employees as $employee)
                    @php
                        $own = $entries[$employee['id']] ?? [];
                        $sum = ScheduleSheet::totals($schedule->monthStart(), array_map(fn ($e) => (int) $e['work_minutes'], $own), fn ($date) => $statuses[$employee['id']][$date] ?? null);
                    @endphp
                    <tr class="border-b border-line last:border-0">
                        <td class="px-4 py-2 font-semibold text-ink">{{ $employee['name'] }}</td>
                        <td class="px-4 py-2 text-right text-ink">{{ $sum['days'] }}</td>
                        <td class="px-4 py-2 text-right text-ink">{{ Fmt::hours($sum['minutes']) }}</td>
                        <td class="px-4 py-2 text-right text-ink">{{ $sum['offs'] }}</td>
                        <td class="px-4 py-2 text-right text-ink">{{ $sum['sundays'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

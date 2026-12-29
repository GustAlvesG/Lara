<?php

namespace App\Http\Controllers\WorkSchedule;

use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\WorkSchedule\GrantedDayOff;
use App\Models\WorkSchedule\Holiday;
use App\Models\WorkSchedule\WorkScheduleRule;
use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Limits;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Funcionários › Regras da Escala (`funcionarios.escala.regras`): os limites
 * da lei com vigência, os feriados e as folgas concedidas pelo clube. Mudou a lei, a convenção ou a decisão do
 * STF: cadastra-se uma regra nova a partir da data — nada no código.
 */
class WorkScheduleRuleController extends Controller
{
    public function index()
    {
        return view('work-schedules.rules', [
            'rules' => WorkScheduleRule::orderByDesc('valid_from')->get(),
            'current' => WorkScheduleRule::effectiveOn(now()),
            'holidays' => Holiday::whereYear('date', '>=', now()->year - 1)->orderBy('date')->get(),
            'grantedDaysOff' => GrantedDayOff::whereYear('date', '>=', now()->year - 1)->orderBy('date')->get(),
            'sectors' => Sector::orderBy('name')->get(['id', 'name', 'work_schedule_compensation', 'work_schedule_break_minutes', 'work_schedule_daily_minutes', 'work_schedule_weekly_minutes']),
            'breakMax' => Limits::BREAK_MAX,
        ]);
    }

    public function storeRule(Request $request)
    {
        $data = $request->validate([
            'valid_from' => ['required', 'date', Rule::unique('work_schedule_rules', 'valid_from')],
            'weekly_hours' => ['required', 'regex:/^\d{1,2}:[0-5]\d$/'],
            'daily_hours' => ['required', 'regex:/^\d{1,2}:[0-5]\d$/'],
            'break_minutes' => ['required', 'integer', 'between:15,120'],
            'rest_days_per_week' => ['required', 'integer', 'between:1,2'],
            'compensation_extra_hours' => ['required', 'regex:/^\d{1,2}:[0-5]\d$/'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'valid_from.unique' => 'Já existe uma regra a partir desta data. Exclua-a antes de cadastrar outra.',
        ], [
            'valid_from' => 'vigência', 'weekly_hours' => 'limite semanal', 'daily_hours' => 'limite diário',
            'break_minutes' => 'intervalo', 'rest_days_per_week' => 'folgas por semana', 'notes' => 'observação',
            'compensation_extra_hours' => 'extra da compensação',
        ]);

        // Horas como texto "42:00" e "08:24" (date_format recusaria hora acima de 23).
        WorkScheduleRule::create([
            'valid_from' => $data['valid_from'],
            'weekly_minutes' => $this->minutes($data['weekly_hours']),
            'daily_minutes' => $this->minutes($data['daily_hours']),
            'break_minutes' => (int) $data['break_minutes'],
            'rest_days_per_week' => (int) $data['rest_days_per_week'],
            'compensation_extra_minutes' => $this->minutes($data['compensation_extra_hours']),
            'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('work-schedules.rules.index')->with('success', 'Regra cadastrada. Ela vale para as escalas a partir da data de vigência.');
    }

    public function destroyRule(WorkScheduleRule $rule)
    {
        if (WorkScheduleRule::count() <= 1) {
            return back()->with('error', 'É preciso manter pelo menos uma regra.');
        }

        $rule->delete();

        return redirect()->route('work-schedules.rules.index')->with('success', 'Regra excluída.');
    }

    /**
     * Os setores com acordo de compensação semanal: neles o dia do 5x2 pode
     * passar do limite até o extra da regra; a semana continua igual. Quem
     * marca é o RH (o acordo é assinado), não o próprio setor.
     */
    public function updateCompensation(Request $request)
    {
        $data = $request->validate([
            'sectors' => ['nullable', 'array'],
            'sectors.*' => ['integer', Rule::exists('sectors', 'id')],
        ]);

        $ids = array_map('intval', $data['sectors'] ?? []);

        Sector::query()->whereIn('id', $ids)->update(['work_schedule_compensation' => true]);
        Sector::query()->whereNotIn('id', $ids === [] ? [0] : $ids)->update(['work_schedule_compensation' => false]);

        $count = count($ids);
        $message = match ($count) {
            0 => 'Nenhum setor com compensação semanal.',
            1 => '1 setor com compensação semanal.',
            default => "{$count} setores com compensação semanal.",
        };

        return redirect()->route('work-schedules.rules.index')->with('success', $message . ' As escalas passam a conferir assim a partir de agora; as versões já publicadas não mudam.');
    }

    /**
     * O intervalo de refeição de cada setor (23/12/2026). Vazio = o da regra
     * vigente. Para não furar as outras regras, fica entre o intervalo da
     * regra (o mínimo) e o máximo da CLT (`Limits::BREAK_MAX`). Quem marca é o
     * RH, como a compensação. Vale na hora para os rascunhos; versão publicada
     * não muda.
     */
    public function updateBreaks(Request $request)
    {
        $min = WorkScheduleRule::effectiveOn(now())?->break_minutes ?? 60;
        $max = Limits::BREAK_MAX;

        $data = $request->validate([
            'breaks' => ['nullable', 'array'],
            'breaks.*' => ['nullable', 'regex:/^\d{1,2}:[0-5]\d$/'],
        ], ['breaks.*.regex' => 'Use horas e minutos, como 1:30.']);

        $sectorIds = Sector::pluck('id')->all();
        $errors = [];
        $values = [];
        foreach ($data['breaks'] ?? [] as $sectorId => $value) {
            if (!in_array((int) $sectorId, $sectorIds, true)) {
                continue;
            }
            if ($value === null || $value === '') {
                $values[(int) $sectorId] = null;
                continue;
            }
            $minutes = $this->minutes($value);
            if ($minutes < $min || $minutes > $max) {
                $errors["breaks.{$sectorId}"] = sprintf('O intervalo vai de %s (o da regra) a %s.', Fmt::hours($min), Fmt::hours($max));
                continue;
            }
            $values[(int) $sectorId] = $minutes === $min ? null : $minutes; // igual ao da regra = segue a regra
        }

        if ($errors !== []) {
            return back()->withErrors($errors)->withInput();
        }

        foreach ($values as $sectorId => $minutes) {
            Sector::whereKey($sectorId)->update(['work_schedule_break_minutes' => $minutes]);
        }

        $custom = count(array_filter($values, fn ($m) => $m !== null));
        $message = match ($custom) {
            0 => 'Todos os setores seguem o intervalo da regra.',
            1 => '1 setor com intervalo próprio.',
            default => "{$custom} setores com intervalo próprio.",
        };

        return redirect()->route('work-schedules.rules.index')->with('success', $message . ' As escalas passam a contar assim a partir de agora; as versões já publicadas não mudam.');
    }

    /**
     * O limite de horas de cada setor, por dia e por semana (28/12/2026). Vazio
     * = o da regra vigente. O setor só reduz: acima da regra (a lei) é recusado,
     * e se uma regra nova baixar o limite, vale o menor dos dois
     * (Limits::withSectorHours). Quem marca é o RH. Vale na hora para os
     * rascunhos; versão publicada não muda.
     */
    public function updateHours(Request $request)
    {
        $rule = WorkScheduleRule::effectiveOn(now());
        abort_if($rule === null, 422, 'Cadastre primeiro uma regra de limites.');

        $data = $request->validate([
            'daily' => ['nullable', 'array'],
            'daily.*' => ['nullable', 'regex:/^\d{1,2}:[0-5]\d$/'],
            'weekly' => ['nullable', 'array'],
            'weekly.*' => ['nullable', 'regex:/^\d{1,2}:[0-5]\d$/'],
        ], ['daily.*.regex' => 'Use horas e minutos, como 7:00.', 'weekly.*.regex' => 'Use horas e minutos, como 36:00.']);

        $fields = [
            'daily' => ['work_schedule_daily_minutes', $rule->daily_minutes, 'do dia'],
            'weekly' => ['work_schedule_weekly_minutes', $rule->weekly_minutes, 'da semana'],
        ];
        $sectorIds = Sector::pluck('id')->all();
        $errors = [];
        $changes = [];

        foreach ($fields as $field => [$column, $max, $label]) {
            foreach ($data[$field] ?? [] as $sectorId => $value) {
                if (!in_array((int) $sectorId, $sectorIds, true)) {
                    continue;
                }

                $minutes = blank($value) ? null : $this->minutes($value);

                if ($minutes !== null && ($minutes < 60 || $minutes > $max)) {
                    $errors["{$field}.{$sectorId}"] = sprintf('O limite %s vai de 1h a %s (o da regra).', $label, Fmt::hours($max));
                    continue;
                }

                $changes[(int) $sectorId][$column] = $minutes === $max ? null : $minutes; // igual ao da regra = segue a regra
            }
        }

        if ($errors !== []) {
            return back()->withErrors($errors)->withInput();
        }

        foreach ($changes as $sectorId => $columns) {
            Sector::whereKey($sectorId)->update($columns);
        }

        $custom = Sector::whereNotNull('work_schedule_daily_minutes')->orWhereNotNull('work_schedule_weekly_minutes')->count();
        $message = match ($custom) {
            0 => 'Todos os setores seguem os limites da regra.',
            1 => '1 setor com limite de horas próprio.',
            default => "{$custom} setores com limite de horas próprio.",
        };

        return redirect()->route('work-schedules.rules.index')->with('success', $message . ' As escalas passam a conferir assim a partir de agora; as versões já publicadas não mudam.');
    }

    public function storeHoliday(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')],
            'name' => ['required', 'string', 'max:120'],
        ], ['date.unique' => 'Já existe um feriado nesta data.'], ['date' => 'data', 'name' => 'nome']);

        Holiday::create($data);

        return redirect()->route('work-schedules.rules.index')->with('success', "Feriado {$data['name']} cadastrado.");
    }

    public function destroyHoliday(Holiday $holiday)
    {
        $holiday->delete();

        return redirect()->route('work-schedules.rules.index')->with('success', 'Feriado excluído.');
    }

    /**
     * Folga concedida pelo clube (29/12/2026): quem está de folga nesse dia não
     * o tem contado no máximo de folgas da semana. Vale para todos os setores,
     * na hora para as escalas em montagem; versão publicada não muda.
     */
    public function storeDayOff(Request $request)
    {
        $data = $request->validate([
            'day_off_date' => ['required', 'date', Rule::unique('granted_days_off', 'date')],
            'day_off_name' => ['required', 'string', 'max:120'],
        ], ['day_off_date.unique' => 'Já existe uma folga concedida nesta data.'], ['day_off_date' => 'data', 'day_off_name' => 'motivo']);

        $dayOff = GrantedDayOff::create(['date' => $data['day_off_date'], 'name' => $data['day_off_name']]);

        return redirect()->route('work-schedules.rules.index')
            ->with('success', "Folga concedida em {$dayOff->date->format('d/m/Y')} cadastrada. Quem estiver de folga nesse dia não a tem contada no máximo da semana.");
    }

    public function destroyDayOff(GrantedDayOff $dayOff)
    {
        $dayOff->delete();

        return redirect()->route('work-schedules.rules.index')->with('success', 'Folga concedida excluída.');
    }

    private function minutes(string $value): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $value));

        return $hours * 60 + $minutes;
    }
}

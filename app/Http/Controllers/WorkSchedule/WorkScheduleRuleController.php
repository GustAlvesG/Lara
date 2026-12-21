<?php

namespace App\Http\Controllers\WorkSchedule;

use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\WorkSchedule\Holiday;
use App\Models\WorkSchedule\WorkScheduleRule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Funcionários › Regras da Escala (`funcionarios.escala.regras`): os limites
 * da lei com vigência e os feriados. Mudou a lei, a convenção ou a decisão do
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
            'sectors' => Sector::orderBy('name')->get(['id', 'name', 'work_schedule_compensation']),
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

    private function minutes(string $value): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $value));

        return $hours * 60 + $minutes;
    }
}

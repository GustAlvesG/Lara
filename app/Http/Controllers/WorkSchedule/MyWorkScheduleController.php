<?php

namespace App\Http\Controllers\WorkSchedule;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\WorkSchedule\WorkSchedule;
use App\Models\WorkSchedule\WorkScheduleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * "Minha escala": o funcionário vê os próprios dias na última versão
 * PUBLICADA (nunca o rascunho). Sem permissão: cada um só enxerga a si, pela
 * matrícula do usuário (o vínculo funcionário ↔ usuário do Lara é só esse).
 * É para onde leva a notificação de escala publicada.
 */
class MyWorkScheduleController extends Controller
{
    public function index(Request $request)
    {
        $month = $this->month($request->query('mes'));
        $matricula = $request->user()->matricula;
        $employee = filled($matricula) ? Employee::where('employee_code', $matricula)->first() : null;

        $published = [];

        if ($employee) {
            $schedules = WorkSchedule::with('sector:id,name')
                ->whereDate('month', $month->toDateString())
                ->where('current_version', '>', 0)
                ->get();

            foreach ($schedules as $schedule) {
                /** @var WorkScheduleVersion|null $version */
                $version = $schedule->latestVersion();
                $entries = $version?->entriesFor($employee->id) ?? [];
                $listed = collect($version?->snapshot['employees'] ?? [])->contains('id', $employee->id);

                if ($version && ($entries !== [] || $listed)) {
                    $published[] = ['schedule' => $schedule, 'version' => $version, 'entries' => $entries, 'statuses' => $version->statusesFor($employee->id)];
                }
            }
        }

        $days = [];
        for ($day = $month; $day->lte($month->endOfMonth()); $day = $day->addDay()) {
            $days[] = $day;
        }

        return view('work-schedules.mine', [
            'month' => $month,
            'employee' => $employee,
            'published' => $published,
            'days' => $days,
        ]);
    }

    private function month(mixed $value): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }
}

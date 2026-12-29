<?php

namespace App\Services\WorkSchedule;

use App\Models\Employee;
use App\Models\WorkSchedule\GrantedDayOff;
use App\Models\WorkSchedule\Holiday;
use App\Models\WorkSchedule\WorkSchedule;
use App\Models\WorkSchedule\WorkScheduleEntry;
use App\Models\WorkSchedule\WorkScheduleRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Monta o ScheduleContext de uma escala a partir do banco.
 *
 * Os dias desta escala vêm do rascunho gravado ou, na validação enquanto
 * monta, da grade que a tela mandou (`$grid`). Para as contas que atravessam
 * o mês (semana de segunda a domingo, dias seguidos, descanso entre turnos),
 * entram também os dias das outras escalas do funcionário duas semanas para
 * cada lado — inclusive de outro setor.
 */
final class ScheduleContextBuilder
{
    private const MARGIN_DAYS = 14;

    /**
     * @param  array<int, array<string, array{start: string, end: string}>>|null  $grid
     *         [employee_id][Y-m-d] => horários; null = usar o rascunho gravado
     */
    public function build(WorkSchedule $schedule, ?Collection $employees = null, ?array $grid = null): ScheduleContext
    {
        $employees ??= $schedule->employees();
        $limits = self::limits();
        $monthStart = $schedule->monthStart();
        $sectorBreak = $schedule->sector?->work_schedule_break_minutes;

        $context = new ScheduleContext(
            monthStart: $monthStart,
            employees: $employees->mapWithKeys(fn (Employee $e) => [$e->id => EmployeeProfile::fromEmployee($e)])->all(),
            shifts: [],
            limits: $limits,
            sectorBreakMinutes: $sectorBreak,
        );

        $shifts = [];

        if ($grid === null) {
            $grid = [];

            foreach ($schedule->entries()->get() as $entry) {
                $grid[$entry->employee_id][$entry->date->toDateString()] = ['start' => $entry->start_time, 'end' => $entry->end_time];
            }
        }

        foreach ($grid as $employeeId => $days) {
            foreach ($days as $date => $times) {
                $shifts[] = self::shift($context, (int) $employeeId, $date, $times['start'], $times['end'], true);
            }
        }

        $others = WorkScheduleEntry::query()
            ->with('schedule.sector:id,name,work_schedule_break_minutes')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->where('work_schedule_id', '<>', $schedule->id)
            ->whereDate('date', '>=', $monthStart->subDays(self::MARGIN_DAYS)->toDateString())
            ->whereDate('date', '<=', $context->monthEnd()->addDays(self::MARGIN_DAYS)->toDateString())
            ->get();

        foreach ($others as $entry) {
            $shifts[] = self::shift(
                $context, $entry->employee_id, $entry->date->toDateString(), $entry->start_time, $entry->end_time,
                false, $entry->schedule?->sector?->name ?? '',
                $entry->schedule?->sector?->work_schedule_break_minutes,
            );
        }

        // Com a folga dos dois lados: a semana que atravessa o mês também conta
        // feriado e folga concedida.
        $namesByDate = fn (string $model) => $model::query()
            ->whereDate('date', '>=', $monthStart->subDays(self::MARGIN_DAYS)->toDateString())
            ->whereDate('date', '<=', $context->monthEnd()->addDays(self::MARGIN_DAYS)->toDateString())
            ->get()
            ->mapWithKeys(fn ($day) => [$day->date->toDateString() => $day->name])
            ->all();

        return new ScheduleContext(
            $monthStart, $context->employees, $shifts, $limits, $namesByDate(Holiday::class),
            (bool) $schedule->sector?->work_schedule_compensation,
            $sectorBreak,
            $schedule->sector?->work_schedule_daily_minutes,
            $schedule->sector?->work_schedule_weekly_minutes,
            $namesByDate(GrantedDayOff::class),
        );
    }

    /** @return list<Limits> */
    public static function limits(): array
    {
        return WorkScheduleRule::orderBy('valid_from')->get()
            ->map(fn (WorkScheduleRule $r) => new Limits(
                CarbonImmutable::parse($r->valid_from)->startOfDay(),
                $r->weekly_minutes, $r->daily_minutes, $r->break_minutes, $r->rest_days_per_week,
                (int) $r->compensation_extra_minutes,
            ))->all();
    }

    /**
     * Dia de outra escala (`$own` falso) conta com o intervalo do setor dela
     * (`$otherSectorBreak`); o desta escala, com o do setor desta.
     */
    public static function shift(ScheduleContext $context, int $employeeId, string $date, string $start, string $end, bool $own, string $source = '', ?int $otherSectorBreak = null): WorkedShift
    {
        $startAt = CarbonImmutable::parse("{$date} {$start}");
        $span = WorkTime::spanMinutes($start, $end);
        $break = ($own ? $context->limitsOn($date) : $context->ruleLimitsOn($date)->withSectorBreak($otherSectorBreak))->breakMinutes;

        return new WorkedShift(
            employeeId: $employeeId,
            date: $date,
            start: $startAt,
            end: $startAt->addMinutes($span),
            workMinutes: WorkTime::workMinutes($span, $break),
            own: $own,
            source: $source,
        );
    }
}

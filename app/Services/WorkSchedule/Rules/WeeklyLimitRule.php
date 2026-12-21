<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * 5x2: horas da semana de SEGUNDA A DOMINGO acima do limite vigente (42h). A
 * semana que atravessa o mês soma os dias da escala vizinha; o turno conta na
 * semana do dia em que começa. A 12x36 não passa por aqui (decisão de
 * 21/12/2026).
 */
final class WeeklyLimitRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is5x2() || $context->ownShiftsOf($employee->id) === []) {
                continue;
            }

            foreach ($context->weeks() as [$monday, $sunday]) {
                $total = 0;
                $dates = [];

                foreach ($context->shiftsOf($employee->id) as $shift) {
                    if ($shift->date >= $monday->toDateString() && $shift->date <= $sunday->toDateString()) {
                        $total += $shift->workMinutes;

                        if ($shift->own && $context->inMonth($shift->date)) {
                            $dates[] = $shift->date;
                        }
                    }
                }

                $limit = $context->limitsOn($sunday)->weeklyMinutes;

                if ($total > $limit && $dates !== []) {
                    yield Issue::block('weekly_limit', $employee->id, sprintf(
                        'Semana de %s a %s: %s de trabalho; o limite é %s.',
                        $monday->format('d/m'), $sunday->format('d/m'), Fmt::hours($total), Fmt::hours($limit),
                    ), $dates);
                }
            }
        }
    }
}

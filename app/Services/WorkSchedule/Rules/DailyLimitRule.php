<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/** 5x2: trabalho do dia acima do limite vigente (8h24), sem contar o intervalo. */
final class DailyLimitRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is5x2()) {
                continue;
            }

            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                $limits = $context->limitsOn($shift->date);

                if ($shift->workMinutes > $limits->dailyMinutes) {
                    yield Issue::block('daily_limit', $employee->id, sprintf(
                        '%s: %s de trabalho; o limite é %s por dia, mais %s de intervalo.',
                        Fmt::day($shift->date), Fmt::hours($shift->workMinutes),
                        Fmt::hours($limits->dailyMinutes), Fmt::hours($limits->breakMinutes),
                    ), [$shift->date]);
                }
            }
        }
    }
}

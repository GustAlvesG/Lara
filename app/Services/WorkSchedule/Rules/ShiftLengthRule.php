<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\Limits;
use App\Services\WorkSchedule\ScheduleContext;

/** 12x36: plantão de no máximo 12h de permanência (intervalo dentro dele). */
final class ShiftLengthRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is12x36()) {
                continue;
            }

            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                if ($shift->spanMinutes() > Limits::SHIFT_MAX_12X36) {
                    yield Issue::block('shift_length', $employee->id, sprintf(
                        '%s: plantão de %s; no 12x36 o máximo é %s.',
                        Fmt::day($shift->date), Fmt::hours($shift->spanMinutes()), Fmt::hours(Limits::SHIFT_MAX_12X36),
                    ), [$shift->date]);
                }
            }
        }
    }
}

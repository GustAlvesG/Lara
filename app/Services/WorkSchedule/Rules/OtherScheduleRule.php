<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/** O mesmo funcionário marcado no mesmo dia na escala de outro setor. */
final class OtherScheduleRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            $others = [];

            foreach ($context->shiftsOf($employee->id) as $shift) {
                if (!$shift->own) {
                    $others[$shift->date] = $shift->source;
                }
            }

            $bySource = [];

            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                if (isset($others[$shift->date])) {
                    $bySource[$others[$shift->date]][] = $shift->date;
                }
            }

            foreach ($bySource as $source => $dates) {
                yield Issue::block('other_schedule', $employee->id,
                    'Já está na escala de ' . ($source ?: 'outro setor') . ' em ' . Fmt::days($dates) . '.', $dates);
            }
        }
    }
}

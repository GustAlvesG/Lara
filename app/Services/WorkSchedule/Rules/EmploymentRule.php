<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/** Dia marcado antes da admissão, a partir da rescisão ou de cadastro excluído. */
final class EmploymentRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            $byReason = [];

            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                $reason = $employee->notEmployedReason($shift->date);

                if ($reason !== null) {
                    $byReason[$reason][] = $shift->date;
                }
            }

            foreach ($byReason as $reason => $dates) {
                yield Issue::block('not_employed', $employee->id,
                    'Escalado(a) em ' . Fmt::days($dates) . ", mas {$reason}.", $dates);
            }
        }
    }
}

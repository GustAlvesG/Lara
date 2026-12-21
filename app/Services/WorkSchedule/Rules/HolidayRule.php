<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * 5x2 trabalhando em feriado: aviso (pagar em dobro ou dar folga
 * compensatória — Lei 605/1949, Súmula 146 do TST). No 12x36 o feriado já é
 * compensado (CLT art. 59-A), então não avisa.
 */
final class HolidayRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is5x2()) {
                continue;
            }

            $dates = [];

            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                if (isset($context->holidays[$shift->date])) {
                    $dates[] = $shift->date;
                }
            }

            if ($dates !== []) {
                $names = implode(', ', array_unique(array_map(fn ($d) => $context->holidays[$d], $dates)));

                yield Issue::warn('holiday', $employee->id,
                    'Trabalha no feriado ' . Fmt::days($dates) . " ({$names}): pague em dobro ou dê folga compensatória.", $dates);
            }
        }
    }
}

<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\Limits;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * Funcionária: 2 domingos de folga no mês do calendário (decisão de
 * 21/12/2026, na linha da CLT art. 386). Vale para 5x2 e 12x36. Domingo de
 * folga = o dia inteiro sem trabalho.
 */
final class FemaleSundayRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->isFemale() || $context->ownShiftsOf($employee->id) === []) {
                continue;
            }

            $busy = $context->busyDates($employee->id);
            $off = 0;
            $worked = [];

            for ($day = $context->monthStart; $day->lte($context->monthEnd()); $day = $day->addDay()) {
                if (!$day->isSunday()) {
                    continue;
                }

                if (isset($busy[$day->toDateString()])) {
                    $worked[] = $day->toDateString();
                } else {
                    $off++;
                }
            }

            if ($off < Limits::FEMALE_SUNDAYS_OFF) {
                yield Issue::block('female_sundays', $employee->id, sprintf(
                    '%d domingo(s) de folga no mês; funcionária precisa de %d.', $off, Limits::FEMALE_SUNDAYS_OFF,
                ), $worked);
            }
        }
    }
}

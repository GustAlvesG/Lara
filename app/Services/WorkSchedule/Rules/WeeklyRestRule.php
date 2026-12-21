<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * 5x2: folgas na semana de segunda a domingo (EC 141/2026: 2 repousos). Folga
 * é o dia inteiro sem trabalho — turno da noite que passa da meia-noite ocupa
 * o dia seguinte também.
 */
final class WeeklyRestRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is5x2() || $context->ownShiftsOf($employee->id) === []) {
                continue;
            }

            $busy = $context->busyDates($employee->id);

            foreach ($context->weeks() as [$monday, $sunday]) {
                $rest = 0;
                $worked = [];

                for ($day = $monday; $day->lte($sunday); $day = $day->addDay()) {
                    $date = $day->toDateString();

                    if (isset($busy[$date])) {
                        if ($context->inMonth($date)) {
                            $worked[] = $date;
                        }
                    } else {
                        $rest++;
                    }
                }

                $required = $context->limitsOn($sunday)->restDaysPerWeek;

                if ($rest < $required && $worked !== []) {
                    yield Issue::block('weekly_rest', $employee->id, sprintf(
                        'Semana de %s a %s: %d folga(s); são precisas %d.',
                        $monday->format('d/m'), $sunday->format('d/m'), $rest, $required,
                    ), $worked);
                }
            }
        }
    }
}

<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\Limits;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * Descanso entre o fim de um turno e o começo do seguinte: 11h no 5x2 (CLT
 * art. 66) e 36h no 12x36. Turnos que se sobrepõem também bloqueiam. Dois
 * turnos no mesmo dia vindos de escalas diferentes ficam com a
 * OtherScheduleRule.
 */
final class RestBetweenShiftsRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if ($employee->workModel === null || $context->ownShiftsOf($employee->id) === []) {
                continue;
            }

            $required = $employee->is12x36() ? Limits::REST_BETWEEN_12X36 : Limits::REST_BETWEEN_5X2;
            $shifts = $context->shiftsOf($employee->id);

            for ($i = 1; $i < count($shifts); $i++) {
                $previous = $shifts[$i - 1];
                $next = $shifts[$i];

                $relevant = ($previous->own && $context->inMonth($previous->date))
                    || ($next->own && $context->inMonth($next->date));

                if (!$relevant || ($previous->date === $next->date && $previous->own !== $next->own)) {
                    continue;
                }

                $gap = (int) $previous->end->diffInMinutes($next->start, false);
                $dates = array_values(array_filter([$previous->date, $next->date], fn ($d) => $context->inMonth($d)));

                if ($gap < 0) {
                    yield Issue::block('overlap', $employee->id, sprintf(
                        'Os turnos de %s e %s se sobrepõem.', Fmt::day($previous->date), Fmt::day($next->date),
                    ), array_unique($dates));
                } elseif ($gap < $required) {
                    yield Issue::block('rest_between', $employee->id, sprintf(
                        'Descanso de %s entre %s e %s; o mínimo no %s é %s.',
                        Fmt::hours($gap), Fmt::day($previous->date), Fmt::day($next->date),
                        $employee->workModel, Fmt::hours($required),
                    ), array_unique($dates));
                }
            }
        }
    }
}

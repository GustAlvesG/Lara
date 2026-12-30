<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * 5x2: trabalho do dia acima do limite vigente (8h24), sem contar o intervalo.
 *
 * Com compensação semanal (do setor, marcada pelo RH em Regras da Escala, ou só
 * da pessoa, marcada na ficha — ScheduleContext::compensates), o dia pode passar do limite até o extra da regra (2h): 4 dias de 8h30 e 1 de
 * 8h00 fecham as 42h. A semana continua na WeeklyLimitRule.
 */
final class DailyLimitRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is5x2()) {
                continue;
            }

            $compensation = $context->compensates($employee);

            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                $limits = $context->limitsOn($shift->date);
                $cap = $limits->dailyCap($compensation);

                if ($shift->workMinutes <= $cap) {
                    continue;
                }

                if ($compensation) {
                    $message = sprintf(
                        '%s: %s de trabalho; com a compensação semanal o limite é %s por dia (%s + %s), mais %s de intervalo.',
                        Fmt::day($shift->date), Fmt::hours($shift->workMinutes), Fmt::hours($cap),
                        Fmt::hours($limits->dailyMinutes), Fmt::hours($limits->compensationExtraMinutes), Fmt::hours($limits->breakMinutes),
                    );
                } else {
                    $message = sprintf(
                        '%s: %s de trabalho; o limite é %s por dia, mais %s de intervalo.',
                        Fmt::day($shift->date), Fmt::hours($shift->workMinutes),
                        Fmt::hours($limits->dailyMinutes), Fmt::hours($limits->breakMinutes),
                    );

                    if ($limits->compensationExtraMinutes > 0 && $shift->workMinutes <= $limits->dailyCap(true)) {
                        $message .= ' Se há acordo de compensação semanal, peça ao RH para marcá-lo: do setor, em Regras da Escala; só desta pessoa, na ficha.';
                    }
                }

                yield Issue::block('daily_limit', $employee->id, $message, [$shift->date]);
            }
        }
    }
}

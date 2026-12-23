<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\Limits;
use App\Services\WorkSchedule\ScheduleContext;
use Carbon\CarbonImmutable;

/**
 * No máximo `Limits::MAX_CONSECUTIVE_DAYS` (5) dias seguidos de trabalho —
 * política do clube desde 23/12/2026, mais rígida que a CLT (repouso depois do
 * 7º dia é pago em dobro, OJ 410 do TST). Conta pelo dia em que o turno começa
 * e atravessa a borda do mês e a semana (sexta a terça seguidas também conta).
 */
final class ConsecutiveDaysRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if ($context->ownShiftsOf($employee->id) === []) {
                continue;
            }

            $dates = array_keys($context->workedDates($employee->id));
            sort($dates);

            $run = [];

            foreach ($dates as $date) {
                $previous = end($run);

                if ($previous !== false && CarbonImmutable::parse($previous)->addDay()->toDateString() !== $date) {
                    yield from $this->report($context, $employee->id, $run);
                    $run = [];
                }

                $run[] = $date;
            }

            yield from $this->report($context, $employee->id, $run);
        }
    }

    private function report(ScheduleContext $context, int $employeeId, array $run): iterable
    {
        if (count($run) <= Limits::MAX_CONSECUTIVE_DAYS) {
            return;
        }

        $excess = array_values(array_filter(
            array_slice($run, Limits::MAX_CONSECUTIVE_DAYS),
            fn (string $date) => $context->inMonth($date),
        ));

        if ($excess === []) {
            return;
        }

        yield Issue::block('consecutive_days', $employeeId, sprintf(
            '%d dias seguidos de trabalho (%s a %s); o máximo é %d.',
            count($run), Fmt::day($run[0]), Fmt::day(end($run)), Limits::MAX_CONSECUTIVE_DAYS,
        ), $excess);
    }
}

<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\EmployeeProfile;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;
use Carbon\CarbonImmutable;

/**
 * 5x2: folgas a mais na semana de segunda a domingo. Só AVISA (29/12/2026;
 * no dia 28/12 bloqueava) — o mínimo é da WeeklyRestRule, que bloqueia.
 *
 * Só se confere a semana com pelo menos um dia de trabalho marcado: semana em
 * branco é escala ainda não montada, não folga. Não contam como folga a mais:
 * férias e afastamento, dia fora do contrato, feriado sem trabalho, folga
 * concedida pelo clube (GrantedDayOff) e os dias do mês vizinho enquanto o
 * funcionário não tem nada marcado nele.
 */
final class WeeklyRestMaxRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is5x2()) {
                continue;
            }

            foreach ($this->weeksOverLimit($context, $employee) as [$monday, $sunday, $rest, $max, $dates]) {
                yield Issue::warn('weekly_rest_max', $employee->id, sprintf(
                    'Semana de %s a %s: %d folgas; o máximo é %d.',
                    $monday->format('d/m'), $sunday->format('d/m'), $rest, $max,
                ), $dates);
            }
        }
    }

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: int, 3: int, 4: list<string>}> */
    private function weeksOverLimit(ScheduleContext $context, EmployeeProfile $employee): array
    {
        $busy = $context->busyDates($employee->id);
        $worked = $context->workedDates($employee->id);
        // Meses em que há algo marcado: no vizinho sem nada, folga não se conta.
        $knownMonths = [$context->monthStart->format('Y-m') => true];

        foreach (array_keys($worked) as $date) {
            $knownMonths[substr($date, 0, 7)] = true;
        }

        $weeks = [];

        foreach ($context->weeks() as [$monday, $sunday]) {
            $rest = 0;
            $dates = [];
            $filled = false;

            for ($day = $monday; $day->lte($sunday); $day = $day->addDay()) {
                $date = $day->toDateString();
                $filled = $filled || isset($worked[$date]);

                if (isset($busy[$date]) || !isset($knownMonths[substr($date, 0, 7)])
                    || $context->isRestFree($date)
                    || $employee->notEmployedReason($date) !== null || $employee->absenceOn($date) !== null) {
                    continue;
                }

                $rest++;

                if ($context->inMonth($date)) {
                    $dates[] = $date;
                }
            }

            $max = $context->limitsOn($sunday)->restDaysPerWeek;

            // Só com folga neste mês: a do vizinho se corrige na escala de lá.
            if ($filled && $rest > $max && $dates !== []) {
                $weeks[] = [$monday, $sunday, $rest, $max, $dates];
            }
        }

        return $weeks;
    }
}

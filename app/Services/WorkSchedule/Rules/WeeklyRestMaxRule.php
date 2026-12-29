<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\EmployeeProfile;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;
use Carbon\CarbonImmutable;

/**
 * 5x2: as folgas da semana de segunda a domingo são exatamente as da regra
 * (decisão de 28/12/2026) — o mínimo é da WeeklyRestRule; aqui, o máximo.
 *
 * Não contam como folga a mais: férias e afastamento, dia fora do contrato,
 * feriado sem trabalho, e os dias do mês vizinho enquanto o funcionário não
 * tem nada marcado nele (a escala de lá ainda não foi montada). Quem está com
 * o mês inteiro sem dia marcado ganha um bloqueio só, e não um por semana.
 */
final class WeeklyRestMaxRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if (!$employee->is5x2()) {
                continue;
            }

            $excess = $this->weeksOverLimit($context, $employee);

            if ($excess === []) {
                continue;
            }

            if ($context->ownShiftsOf($employee->id) === []) {
                yield Issue::block('weekly_rest_max', $employee->id,
                    'Nenhum dia de trabalho marcado no mês. Se tem cargo de confiança, o RH marca no cadastro e a pessoa sai da escala.');

                continue;
            }

            foreach ($excess as [$monday, $sunday, $rest, $max, $dates]) {
                yield Issue::block('weekly_rest_max', $employee->id, sprintf(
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
        // Meses em que há algo marcado: no vizinho sem nada, folga não se conta.
        $knownMonths = [$context->monthStart->format('Y-m') => true];

        foreach (array_keys($context->workedDates($employee->id)) as $date) {
            $knownMonths[substr($date, 0, 7)] = true;
        }

        $weeks = [];

        foreach ($context->weeks() as [$monday, $sunday]) {
            $rest = 0;
            $dates = [];

            for ($day = $monday; $day->lte($sunday); $day = $day->addDay()) {
                $date = $day->toDateString();

                if (isset($busy[$date]) || !isset($knownMonths[substr($date, 0, 7)])
                    || isset($context->holidays[$date])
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
            if ($rest > $max && $dates !== []) {
                $weeks[] = [$monday, $sunday, $rest, $max, $dates];
            }
        }

        return $weeks;
    }
}

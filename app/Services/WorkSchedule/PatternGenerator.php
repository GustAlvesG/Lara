<?php

namespace App\Services\WorkSchedule;

use Carbon\CarbonImmutable;

/**
 * Os dias de trabalho de um padrão no mês, sem banco. Quem chama tira os dias
 * fora do contrato e os de férias/afastamento (WorkScheduleService).
 */
final class PatternGenerator
{
    /**
     * 5x2: trabalha todo dia, menos os dias da semana de folga.
     *
     * @param  list<int>  $offWeekdays  ISO: 1 = segunda … 7 = domingo
     * @return list<string>
     */
    public static function fiveByTwo(CarbonImmutable $monthStart, array $offWeekdays): array
    {
        $dates = [];

        foreach (self::days($monthStart) as $day) {
            if (!in_array($day->dayOfWeekIso, $offWeekdays, true)) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    /**
     * 12x36: um plantão a cada dois dias, contando a partir de um dia do mês
     * (para trás também).
     *
     * @return list<string>
     */
    public static function twelveByThirtySix(CarbonImmutable $monthStart, CarbonImmutable $firstDay): array
    {
        $dates = [];

        foreach (self::days($monthStart) as $day) {
            if (abs((int) $firstDay->startOfDay()->diffInDays($day)) % 2 === 0) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    /** @return list<CarbonImmutable> */
    private static function days(CarbonImmutable $monthStart): array
    {
        $days = [];
        $end = $monthStart->endOfMonth()->startOfDay();

        for ($day = $monthStart->startOfMonth(); $day->lte($end); $day = $day->addDay()) {
            $days[] = $day;
        }

        return $days;
    }
}

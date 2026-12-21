<?php

namespace App\Services\WorkSchedule;

use Carbon\CarbonImmutable;

/**
 * Os limites de uma linha de `work_schedule_rules`, sem banco (o motor de
 * regras é puro). Minutos.
 */
final class Limits
{
    public function __construct(
        public readonly CarbonImmutable $validFrom,
        public readonly int $weeklyMinutes,
        public readonly int $dailyMinutes,
        public readonly int $breakMinutes,
        public readonly int $restDaysPerWeek,
    ) {
    }

    /** 5x2 e 12x36 descansam 11h e 36h entre um turno e o outro. */
    public const REST_BETWEEN_5X2 = 11 * 60;
    public const REST_BETWEEN_12X36 = 36 * 60;
    public const SHIFT_MAX_12X36 = 12 * 60;
    public const MAX_CONSECUTIVE_DAYS = 6;
    public const FEMALE_SUNDAYS_OFF = 2;
}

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
        /** Quanto o dia pode passar do limite diário no setor com compensação semanal. */
        public readonly int $compensationExtraMinutes = 0,
    ) {
    }

    /** O teto do dia no 5x2: com compensação semanal, o limite mais o extra. */
    public function dailyCap(bool $weeklyCompensation): int
    {
        return $this->dailyMinutes + ($weeklyCompensation ? $this->compensationExtraMinutes : 0);
    }

    /**
     * Os mesmos limites com o intervalo do setor (`sectors.work_schedule_break_minutes`).
     * Nunca abaixo do intervalo da regra: o setor só alonga o intervalo.
     */
    public function withSectorBreak(?int $minutes): self
    {
        if ($minutes === null || $minutes <= $this->breakMinutes) {
            return $this;
        }

        return new self(
            $this->validFrom, $this->weeklyMinutes, $this->dailyMinutes, min($minutes, self::BREAK_MAX),
            $this->restDaysPerWeek, $this->compensationExtraMinutes,
        );
    }

    /**
     * Os mesmos limites com as horas do setor (`sectors.work_schedule_daily_minutes`
     * e `work_schedule_weekly_minutes`). Nunca acima da regra: o setor só reduz,
     * e uma regra nova mais baixa vale na hora.
     */
    public function withSectorHours(?int $daily, ?int $weekly): self
    {
        if ($daily === null && $weekly === null) {
            return $this;
        }

        return new self(
            $this->validFrom,
            min($weekly ?? $this->weeklyMinutes, $this->weeklyMinutes),
            min($daily ?? $this->dailyMinutes, $this->dailyMinutes),
            $this->breakMinutes, $this->restDaysPerWeek, $this->compensationExtraMinutes,
        );
    }

    /** CLT art. 71: acima de 6h, o intervalo vai de 1h (o da regra) a 2h, no máximo. */
    public const BREAK_MAX = 2 * 60;

    /** 5x2 e 12x36 descansam 11h e 36h entre um turno e o outro. */
    public const REST_BETWEEN_5X2 = 11 * 60;
    public const REST_BETWEEN_12X36 = 36 * 60;
    public const SHIFT_MAX_12X36 = 12 * 60;
    /** Política do clube (23/12/2026): no máximo 6 dias seguidos — o teto da CLT (OJ 410 do TST). Foi 5 por algumas horas no mesmo dia. */
    public const MAX_CONSECUTIVE_DAYS = 6;
    public const FEMALE_SUNDAYS_OFF = 2;
}

<?php

namespace App\Services\WorkSchedule;

use App\Models\WorkSchedule\WorkScheduleRule;
use Carbon\CarbonImmutable;

/** Formatação das mensagens da escala. */
final class Fmt
{
    /** '2027-01-05' → '05/01'. */
    public static function day(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d/m');
    }

    /** Lista curta de dias: "05/01, 06/01 e 07/01". */
    public static function days(array $dates): string
    {
        $labels = array_map([self::class, 'day'], array_values($dates));

        if (count($labels) <= 1) {
            return $labels[0] ?? '';
        }

        $last = array_pop($labels);

        return implode(', ', $labels) . ' e ' . $last;
    }

    public static function hours(int $minutes): string
    {
        return WorkScheduleRule::formatMinutes($minutes);
    }
}

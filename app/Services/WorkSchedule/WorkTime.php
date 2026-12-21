<?php

namespace App\Services\WorkSchedule;

/**
 * Conta de horas da escala. O intervalo não é marcado na escala: é descontado
 * aqui, pela CLT art. 71 — acima de 6h de permanência, o intervalo da regra
 * vigente (1h); de 4h a 6h, 15 minutos; até 4h, nenhum.
 *
 * Um turno 07:00–16:24 tem 9h24 de permanência e 8h24 de trabalho.
 */
final class WorkTime
{
    /** Minutos entre entrada e saída; saída antes ou igual à entrada = dia seguinte. */
    public static function spanMinutes(string $start, string $end): int
    {
        $span = self::toMinutes($end) - self::toMinutes($start);

        return $span <= 0 ? $span + 24 * 60 : $span;
    }

    public static function workMinutes(int $spanMinutes, int $breakMinutes): int
    {
        return max(0, $spanMinutes - self::breakFor($spanMinutes, $breakMinutes));
    }

    public static function breakFor(int $spanMinutes, int $breakMinutes): int
    {
        if ($spanMinutes > 6 * 60) {
            return $breakMinutes;
        }

        return $spanMinutes > 4 * 60 ? 15 : 0;
    }

    /** "17:24" + 6 → "17:30"; passa da meia-noite dando a volta ("23:50" + 20 → "00:10"). */
    public static function addMinutes(string $time, int $minutes): string
    {
        $total = ((self::toMinutes($time) + $minutes) % 1440 + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    public static function isValidTime(string $value): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
    }

    private static function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time) + [0, 0]);

        return $hours * 60 + $minutes;
    }
}

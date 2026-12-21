<?php

namespace App\Services\WorkSchedule;

use Carbon\CarbonImmutable;

/**
 * Um turno marcado para o funcionário. `own` = desta escala (o que se valida);
 * os outros vêm de outras escalas dele (meses vizinhos ou outro setor) e só
 * entram nas contas que atravessam a borda do mês.
 */
final class WorkedShift
{
    public function __construct(
        public readonly int $employeeId,
        public readonly string $date,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly int $workMinutes,
        public readonly bool $own = true,
        public readonly string $source = '',
    ) {
    }

    public function spanMinutes(): int
    {
        return (int) $this->start->diffInMinutes($this->end);
    }

    /**
     * Dias de calendário em que o turno toca ('Y-m-d'). Turno que termina à
     * meia-noite em ponto não toca o dia seguinte.
     *
     * @return list<string>
     */
    public function touchedDates(): array
    {
        $dates = [];
        $day = $this->start->startOfDay();

        while ($day < $this->end) {
            $dates[] = $day->toDateString();
            $day = $day->addDay();
        }

        return $dates;
    }
}

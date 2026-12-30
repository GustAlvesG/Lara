<?php

namespace App\Services\WorkSchedule;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Tudo o que as regras precisam para validar a escala de um mês, sem banco:
 * os funcionários, os turnos deles (desta escala e, para as contas que
 * atravessam a borda do mês, das outras), os limites com vigência e os
 * feriados. Montado pelo ScheduleContextBuilder; nos testes, à mão.
 */
final class ScheduleContext
{
    /** @var array<int, list<WorkedShift>> */
    private array $shifts = [];

    /** @var list<Limits> */
    private array $limits;

    /**
     * @param  array<int, EmployeeProfile>  $employees  por id
     * @param  list<WorkedShift>  $shifts
     * @param  list<Limits>  $limits
     * @param  array<string, string>  $holidays  'Y-m-d' => nome
     * @param  bool  $weeklyCompensation  o setor tem acordo de compensação semanal (o dia pode passar do limite; a semana, não)
     * @param  int|null  $sectorBreakMinutes  intervalo do setor (nulo = o da regra); nunca abaixo do da regra
     * @param  int|null  $sectorDailyMinutes  limite do dia no setor (nulo = o da regra); nunca acima do da regra
     * @param  int|null  $sectorWeeklyMinutes  limite da semana no setor (nulo = o da regra); nunca acima do da regra
     * @param  array<string, string>  $grantedDaysOff  folgas concedidas pelo clube: 'Y-m-d' => nome
     */
    public function __construct(
        public readonly CarbonImmutable $monthStart,
        public readonly array $employees,
        array $shifts,
        array $limits,
        public readonly array $holidays = [],
        public readonly bool $weeklyCompensation = false,
        public readonly ?int $sectorBreakMinutes = null,
        public readonly ?int $sectorDailyMinutes = null,
        public readonly ?int $sectorWeeklyMinutes = null,
        public readonly array $grantedDaysOff = [],
    ) {
        if ($limits === []) {
            throw new InvalidArgumentException('Nenhuma regra de jornada cadastrada.');
        }

        usort($limits, fn (Limits $a, Limits $b) => $a->validFrom <=> $b->validFrom);
        $this->limits = $limits;

        foreach ($shifts as $shift) {
            $this->shifts[$shift->employeeId][] = $shift;
        }

        foreach ($this->shifts as &$list) {
            usort($list, fn (WorkedShift $a, WorkedShift $b) => $a->start <=> $b->start);
        }
    }

    public function monthEnd(): CarbonImmutable
    {
        return $this->monthStart->endOfMonth()->startOfDay();
    }

    public function inMonth(string $date): bool
    {
        return $date >= $this->monthStart->toDateString() && $date <= $this->monthEnd()->toDateString();
    }

    /** Folgar neste dia não conta no máximo de folgas da semana: feriado ou folga concedida pelo clube. */
    public function isRestFree(string $date): bool
    {
        return isset($this->holidays[$date]) || isset($this->grantedDaysOff[$date]);
    }

    /** O dia pode passar do limite: o acordo é do setor ou só desta pessoa (30/12/2026). */
    public function compensates(EmployeeProfile $employee): bool
    {
        return $this->weeklyCompensation || $employee->weeklyCompensation;
    }

    /** A regra vigente no dia, com o intervalo e os limites de horas do setor desta escala. */
    public function limitsOn(CarbonInterface|string $date): Limits
    {
        return $this->ruleLimitsOn($date)
            ->withSectorBreak($this->sectorBreakMinutes)
            ->withSectorHours($this->sectorDailyMinutes, $this->sectorWeeklyMinutes);
    }

    /** A regra vigente no dia, como cadastrada (sem o setor); antes da primeira, a primeira. */
    public function ruleLimitsOn(CarbonInterface|string $date): Limits
    {
        $day = is_string($date) ? CarbonImmutable::parse($date) : CarbonImmutable::instance($date);
        $current = $this->limits[0];

        foreach ($this->limits as $limits) {
            if ($limits->validFrom->lte($day)) {
                $current = $limits;
            }
        }

        return $current;
    }

    /** @return list<WorkedShift> todos os turnos do funcionário, em ordem */
    public function shiftsOf(int $employeeId): array
    {
        return $this->shifts[$employeeId] ?? [];
    }

    /** @return list<WorkedShift> só os desta escala, dentro do mês */
    public function ownShiftsOf(int $employeeId): array
    {
        return array_values(array_filter(
            $this->shiftsOf($employeeId),
            fn (WorkedShift $s) => $s->own && $this->inMonth($s->date),
        ));
    }

    /** @return array<string, true> dias em que o funcionário tem trabalho em alguma hora */
    public function busyDates(int $employeeId): array
    {
        $dates = [];

        foreach ($this->shiftsOf($employeeId) as $shift) {
            foreach ($shift->touchedDates() as $date) {
                $dates[$date] = true;
            }
        }

        return $dates;
    }

    /** @return array<string, true> dias em que começa um turno */
    public function workedDates(int $employeeId): array
    {
        $dates = [];

        foreach ($this->shiftsOf($employeeId) as $shift) {
            $dates[$shift->date] = true;
        }

        return $dates;
    }

    /**
     * Semanas de segunda a domingo que tocam o mês.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>  [segunda, domingo]
     */
    public function weeks(): array
    {
        $weeks = [];
        $monday = $this->monthStart->startOfWeek(CarbonInterface::MONDAY);

        while ($monday->lte($this->monthEnd())) {
            $weeks[] = [$monday, $monday->addDays(6)];
            $monday = $monday->addWeek();
        }

        return $weeks;
    }
}

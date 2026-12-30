<?php

namespace App\Services\WorkSchedule;

use App\Models\Employee;
use App\Models\EmployeeAbsence;

/**
 * O que o motor de regras precisa saber do funcionário, sem banco.
 *
 * absences: list<array{type: string, label: string, start: string, end: ?string}> (datas 'Y-m-d').
 */
final class EmployeeProfile
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?string $workModel,
        public readonly ?string $sex,
        public readonly ?string $admission = null,
        public readonly ?string $termination = null,
        public readonly bool $trashed = false,
        public readonly array $absences = [],
        /** Acordo de compensação semanal só desta pessoa (30/12/2026); soma-se à marca do setor. */
        public readonly bool $weeklyCompensation = false,
    ) {
    }

    public static function fromEmployee(Employee $employee): self
    {
        return new self(
            id: $employee->id,
            name: $employee->name,
            workModel: $employee->work_model,
            sex: $employee->sex,
            admission: $employee->admission_date?->toDateString(),
            termination: $employee->termination_date?->toDateString(),
            trashed: $employee->trashed(),
            absences: $employee->absences->map(fn (EmployeeAbsence $a) => [
                'type' => $a->type,
                'label' => $a->type_label,
                'start' => $a->start_date->toDateString(),
                'end' => $a->end_date?->toDateString(),
            ])->all(),
            weeklyCompensation: (bool) $employee->work_schedule_compensation,
        );
    }

    public function is5x2(): bool
    {
        return $this->workModel === Employee::MODEL_5X2;
    }

    public function is12x36(): bool
    {
        return $this->workModel === Employee::MODEL_12X36;
    }

    public function isFemale(): bool
    {
        return $this->sex === Employee::SEX_FEMALE;
    }

    /** Férias ou afastamento que cobre o dia ('Y-m-d'), ou null. */
    public function absenceOn(string $date): ?array
    {
        foreach ($this->absences as $absence) {
            if ($absence['start'] <= $date && ($absence['end'] === null || $absence['end'] >= $date)) {
                return $absence;
            }
        }

        return null;
    }

    /**
     * Por que o dia sem trabalho não é uma folga (30/12/2026): 'out' (fora do
     * contrato), 'vacation' ou 'leave'; null = folga de verdade. É o que a
     * versão publicada guarda em `day_status` para as telas e o PDF.
     */
    public function dayStatus(string $date): ?string
    {
        if ($this->notEmployedReason($date) !== null) {
            return 'out';
        }

        return $this->absenceOn($date)['type'] ?? null;
    }

    /** Fora do contrato no dia: antes da admissão, a partir da rescisão ou excluído. */
    public function notEmployedReason(string $date): ?string
    {
        if ($this->trashed) {
            return 'o cadastro foi excluído';
        }

        if ($this->admission !== null && $date < $this->admission) {
            return 'é antes da admissão (' . Fmt::day($this->admission) . ')';
        }

        if ($this->termination !== null && $date >= $this->termination) {
            return 'é a partir da rescisão (' . Fmt::day($this->termination) . ')';
        }

        return null;
    }
}

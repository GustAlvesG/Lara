<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * Férias e afastamento só AVISAM (decisão de 21/12/2026): quem lança é o RH e
 * quem monta a escala é o setor — o setor vê e decide.
 */
final class AbsenceRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            $byLabel = [];

            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                $absence = $employee->absenceOn($shift->date);

                if ($absence !== null) {
                    $byLabel[mb_strtolower($absence['label'])][] = $shift->date;
                }
            }

            foreach ($byLabel as $label => $dates) {
                yield Issue::warn('absence', $employee->id,
                    'Escalado(a) em ' . Fmt::days($dates) . ", que caem em {$label} registrado(a) pelo RH.", $dates);
            }
        }
    }
}

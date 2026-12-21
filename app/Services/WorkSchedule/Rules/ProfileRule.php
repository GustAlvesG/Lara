<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * Sem modelo de trabalho ou sem sexo no cadastro não há como saber quais
 * travas valem: quem tem dia marcado e falta um dos dois bloqueia.
 */
final class ProfileRule implements ScheduleRule
{
    public function check(ScheduleContext $context): iterable
    {
        foreach ($context->employees as $employee) {
            if ($context->ownShiftsOf($employee->id) === []) {
                continue;
            }

            if ($employee->workModel === null) {
                yield Issue::block('profile_work_model', $employee->id,
                    'Falta o modelo de trabalho (5x2 ou 12x36) no cadastro do funcionário.');
            }

            if ($employee->sex === null) {
                yield Issue::block('profile_sex', $employee->id, 'Falta o sexo no cadastro do funcionário.');
            }
        }
    }
}

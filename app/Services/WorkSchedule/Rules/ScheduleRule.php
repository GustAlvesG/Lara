<?php

namespace App\Services\WorkSchedule\Rules;

use App\Services\WorkSchedule\Issue;
use App\Services\WorkSchedule\ScheduleContext;

/**
 * Uma trava da escala. Pura: recebe o contexto montado e devolve os
 * problemas. Nova regra entra no ScheduleValidator::rules() e ganha teste em
 * tests/Unit/WorkSchedule.
 */
interface ScheduleRule
{
    /** @return iterable<Issue> */
    public function check(ScheduleContext $context): iterable;
}

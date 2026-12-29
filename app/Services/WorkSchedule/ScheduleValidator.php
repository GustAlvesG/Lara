<?php

namespace App\Services\WorkSchedule;

/**
 * Roda todas as travas da escala. A lista é a fonte única do que se confere —
 * a tela (validação enquanto monta) e a publicação usam esta mesma classe.
 * Ver docs/funcionalidades/escala-funcionarios.md.
 */
final class ScheduleValidator
{
    /** @return list<Rules\ScheduleRule> */
    public static function rules(): array
    {
        return [
            new Rules\ProfileRule(),
            new Rules\EmploymentRule(),
            new Rules\OtherScheduleRule(),
            new Rules\DailyLimitRule(),
            new Rules\WeeklyLimitRule(),
            new Rules\WeeklyRestRule(),
            new Rules\WeeklyRestMaxRule(),
            new Rules\ShiftLengthRule(),
            new Rules\RestBetweenShiftsRule(),
            new Rules\ConsecutiveDaysRule(),
            new Rules\FemaleSundayRule(),
            new Rules\AbsenceRule(),
            new Rules\HolidayRule(),
        ];
    }

    public function validate(ScheduleContext $context): ValidationResult
    {
        $issues = [];

        foreach (self::rules() as $rule) {
            foreach ($rule->check($context) as $issue) {
                $issues[] = $issue;
            }
        }

        return new ValidationResult($issues);
    }
}

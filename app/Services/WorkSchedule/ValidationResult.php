<?php

namespace App\Services\WorkSchedule;

/** Os problemas de uma escala: bloqueios (não publica) e avisos (publica com justificativa). */
final class ValidationResult
{
    /** @param list<Issue> $issues */
    public function __construct(public readonly array $issues)
    {
    }

    /** @return list<Issue> */
    public function blocks(): array
    {
        return array_values(array_filter($this->issues, fn (Issue $i) => $i->isBlocking()));
    }

    /** @return list<Issue> */
    public function warnings(): array
    {
        return array_values(array_filter($this->issues, fn (Issue $i) => !$i->isBlocking()));
    }

    public function canPublish(): bool
    {
        return $this->blocks() === [];
    }

    /** @return list<Issue> */
    public function forEmployee(int $employeeId): array
    {
        return array_values(array_filter($this->issues, fn (Issue $i) => $i->employeeId === $employeeId));
    }

    /** @return list<string> códigos achados (para testes e logs) */
    public function codes(): array
    {
        return array_values(array_unique(array_map(fn (Issue $i) => $i->code, $this->issues)));
    }

    /**
     * Pior gravidade de cada dia da grade: [employee_id][Y-m-d] => block|warn.
     *
     * @return array<int, array<string, string>>
     */
    public function cellFlags(): array
    {
        $flags = [];

        foreach ($this->issues as $issue) {
            foreach ($issue->dates as $date) {
                $current = $flags[$issue->employeeId][$date] ?? null;

                if ($current !== Issue::BLOCK) {
                    $flags[$issue->employeeId][$date] = $issue->severity;
                }
            }
        }

        return $flags;
    }

    public function toArray(): array
    {
        return [
            'can_publish' => $this->canPublish(),
            'blocks' => count($this->blocks()),
            'warnings' => count($this->warnings()),
            'issues' => array_map(fn (Issue $i) => $i->toArray(), $this->issues),
            'cells' => $this->cellFlags(),
        ];
    }
}

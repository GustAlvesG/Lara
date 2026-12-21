<?php

namespace App\Services\WorkSchedule;

/**
 * Um problema achado na escala. `block` impede publicar; `warn` publica com
 * justificativa registrada. `dates` são os dias da grade a destacar.
 */
final class Issue
{
    public const BLOCK = 'block';
    public const WARN = 'warn';

    /** @param list<string> $dates */
    public function __construct(
        public readonly string $severity,
        public readonly string $code,
        public readonly int $employeeId,
        public readonly string $message,
        public readonly array $dates = [],
    ) {
    }

    public static function block(string $code, int $employeeId, string $message, array $dates = []): self
    {
        return new self(self::BLOCK, $code, $employeeId, $message, array_values($dates));
    }

    public static function warn(string $code, int $employeeId, string $message, array $dates = []): self
    {
        return new self(self::WARN, $code, $employeeId, $message, array_values($dates));
    }

    public function isBlocking(): bool
    {
        return $this->severity === self::BLOCK;
    }

    public function toArray(): array
    {
        return [
            'severity' => $this->severity,
            'code' => $this->code,
            'employee_id' => $this->employeeId,
            'message' => $this->message,
            'dates' => $this->dates,
        ];
    }
}

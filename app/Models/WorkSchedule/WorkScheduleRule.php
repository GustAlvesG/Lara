<?php

namespace App\Models\WorkSchedule;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Limites da lei para a escala, com data de vigência (EC 141/2026: 42h desde
 * 16/12/2026, 40h desde 16/12/2027). Vale a linha mais recente com
 * `valid_from` até o dia consultado; antes da primeira, vale a primeira.
 *
 * Minutos, não horas: 8h24 = 504. Editados em Funcionários › Regras da Escala
 * (permissão `funcionarios.escala.regras`) — nenhum desses números mora no
 * código.
 */
class WorkScheduleRule extends Model
{
    protected $fillable = [
        'valid_from',
        'weekly_minutes',
        'daily_minutes',
        'break_minutes',
        'rest_days_per_week',
        'notes',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'weekly_minutes' => 'integer',
        'daily_minutes' => 'integer',
        'break_minutes' => 'integer',
        'rest_days_per_week' => 'integer',
    ];

    /** "8h24", "42h", "1h". */
    public static function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest === 0 ? "{$hours}h" : sprintf('%dh%02d', $hours, $rest);
    }

    public static function effectiveOn(CarbonInterface $date): ?self
    {
        return static::whereDate('valid_from', '<=', $date->toDateString())->orderByDesc('valid_from')->first()
            ?? static::orderBy('valid_from')->first();
    }
}

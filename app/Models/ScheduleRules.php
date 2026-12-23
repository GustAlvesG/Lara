<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Place;
use App\Models\Weekday;

/**
 * Regra de locação das quadras (e dos espaços sociais): `include` abre
 * horários fora da grade do grupo, `exclude` bloqueia. Sem horário = o dia
 * inteiro. Gravar só pelo `App\Services\ScheduleRuleWriter`, que também cuida
 * do agendamento de luz do Home Assistant amarrado ao bloqueio.
 *
 * `status_id` existe na tabela, mas a grade de horários não o lê: a regra vale
 * pelas datas. Por isso a tela mostra Vigente / Agendada / Encerrada (phase()).
 */
class ScheduleRules extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const TYPE_INCLUDE = 'include';
    public const TYPE_EXCLUDE = 'exclude';

    /** Ids da tabela weekdays (1 = domingo … 7 = sábado). */
    public const WEEKDAY_SHORT = [1 => 'Dom', 2 => 'Seg', 3 => 'Ter', 4 => 'Qua', 5 => 'Qui', 6 => 'Sex', 7 => 'Sáb'];

    public const PHASE_ACTIVE = 'vigente';
    public const PHASE_UPCOMING = 'agendada';
    public const PHASE_ENDED = 'encerrada';

    protected $fillable = [
        'name',
        'status_id',
        'type',
        'start_time',
        'end_time',
        'start_date',
        'end_date',
    ];

    protected $with = [
        'weekdays'
    ];


    public function places()
    {
        return $this->belongsToMany(Place::class, 'place_schedule_rule', 'schedule_rule_id', 'place_id')
            ->withPivot('id')
            ->withTimestamps();
    }

    public function weekdays()
    {
        return $this->belongsToMany(Weekday::class, 'week_days_schedule_rule', 'schedule_rule_id', 'weekday_id')
            ->withPivot('id')
            ->withTimestamps();
    }

    /** Agendamento de luz criado junto com o bloqueio (pode não existir). */
    public function lightingOverride()
    {
        return $this->hasOne(HomeAssistantOverride::class, 'schedule_rule_id');
    }

    public function isExclude(): bool
    {
        return $this->type === self::TYPE_EXCLUDE;
    }

    public function isAllDay(): bool
    {
        return blank($this->start_time) && blank($this->end_time);
    }

    /** @return list<int> */
    public function weekdayIds(): array
    {
        return $this->weekdays->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    /** "Todos os dias", "Seg a sex", "Sáb e dom" ou a lista ("Seg, qua e sex"). */
    public function weekdaysLabel(): string
    {
        return self::describeWeekdays($this->weekdayIds());
    }

    /** @param list<int> $ids */
    public static function describeWeekdays(array $ids): string
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        if ($ids === []) {
            return 'Nenhum dia';
        }
        if ($ids === [1, 2, 3, 4, 5, 6, 7]) {
            return 'Todos os dias';
        }
        if ($ids === [2, 3, 4, 5, 6]) {
            return 'Seg a sex';
        }
        if ($ids === [1, 7]) {
            return 'Sáb e dom';
        }

        // Domingo por último, como se lê a semana no clube.
        usort($ids, fn ($a, $b) => (($a + 5) % 7) <=> (($b + 5) % 7));
        $names = array_map(fn ($id) => mb_strtolower(self::WEEKDAY_SHORT[$id] ?? '?'), $ids);
        $names[0] = mb_convert_case($names[0], MB_CASE_TITLE);
        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names) . ' e ' . $last;
    }

    /** "O dia inteiro" ou "18:00 às 22:00". */
    public function timeLabel(): string
    {
        if ($this->isAllDay()) {
            return 'O dia inteiro';
        }

        return substr((string) $this->start_time, 0, 5) . ' às ' . substr((string) $this->end_time, 0, 5);
    }

    /** "Em 24/12/2026", "De 24/12/2026 a 31/12/2026" ou "A partir de 24/12/2026". */
    public function periodLabel(): string
    {
        $start = $this->start_date ? Carbon::parse($this->start_date)->format('d/m/Y') : null;
        $end = $this->end_date ? Carbon::parse($this->end_date)->format('d/m/Y') : null;

        return match (true) {
            $start && $end && $start === $end => "Em {$start}",
            $start && $end => "De {$start} a {$end}",
            (bool) $start => "A partir de {$start}",
            (bool) $end => "Até {$end}",
            default => 'Sem data definida',
        };
    }

    /** Vigente, agendada (começa depois de hoje) ou encerrada (terminou antes de hoje). */
    public function phase(?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        if ($this->end_date && Carbon::parse($this->end_date)->startOfDay()->lt($today)) {
            return self::PHASE_ENDED;
        }
        if ($this->start_date && Carbon::parse($this->start_date)->startOfDay()->gt($today)) {
            return self::PHASE_UPCOMING;
        }

        return self::PHASE_ACTIVE;
    }
}

<?php

namespace App\Models\WorkSchedule;

use App\Models\Sector;
use App\Services\WorkSchedule\WorkTime;
use Illuminate\Database\Eloquent\Model;

/**
 * Turno de um setor: entrada e saída ("07:00"–"15:24"). Saída antes ou igual
 * à entrada = o turno passa da meia-noite. O intervalo não é cadastrado: é
 * descontado sozinho no cálculo (WorkTime).
 *
 * A escala copia os horários para o dia (work_schedule_entries), então mudar o
 * turno depois não mexe em escala já montada. Turno usado não se exclui,
 * desativa.
 */
class WorkShift extends Model
{
    protected $fillable = ['sector_id', 'name', 'code', 'start_time', 'end_time', 'active'];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function entries()
    {
        return $this->hasMany(WorkScheduleEntry::class);
    }

    public function spanMinutes(): int
    {
        return WorkTime::spanMinutes($this->start_time, $this->end_time);
    }

    /** "07:00–15:24 (8h24 de trabalho)". */
    public function describe(int $breakMinutes = 60): string
    {
        $work = WorkTime::workMinutes($this->spanMinutes(), $breakMinutes);

        return "{$this->start_time}–{$this->end_time} (" . WorkScheduleRule::formatMinutes($work) . ' de trabalho)';
    }
}

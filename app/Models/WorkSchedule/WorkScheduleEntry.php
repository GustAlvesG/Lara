<?php

namespace App\Models\WorkSchedule;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;

/**
 * Um dia de trabalho no rascunho da escala. Dia sem linha é folga. Os
 * horários são copiados do turno no momento em que o dia é marcado.
 *
 * `compensation_minutes` (21/12/2026): o dia foi marcado como compensação na
 * grade e a saída andou esse tanto sobre o turno (+6 = sai 6 min depois,
 * -24 = sai 24 min antes). O `end_time` já vem ajustado.
 */
class WorkScheduleEntry extends Model
{
    protected $fillable = ['work_schedule_id', 'employee_id', 'date', 'work_shift_id', 'start_time', 'end_time', 'compensation_minutes'];

    protected $casts = [
        'date' => 'date',
        'compensation_minutes' => 'integer',
    ];

    public function schedule()
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function shift()
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
    }
}

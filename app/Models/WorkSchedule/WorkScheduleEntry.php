<?php

namespace App\Models\WorkSchedule;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;

/**
 * Um dia de trabalho no rascunho da escala. Dia sem linha é folga. Os
 * horários são copiados do turno no momento em que o dia é marcado.
 */
class WorkScheduleEntry extends Model
{
    protected $fillable = ['work_schedule_id', 'employee_id', 'date', 'work_shift_id', 'start_time', 'end_time'];

    protected $casts = [
        'date' => 'date',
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

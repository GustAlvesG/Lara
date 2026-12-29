<?php

namespace App\Models\WorkSchedule;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Rascunho guardado: uma cópia da grade, com nome (28/12/2026). `entries` é
 * uma lista de {employee_id, date, shift_id, start, end, compensation}, com os
 * horários como estavam. É do setor: todos que montam a escala veem.
 *
 * `is_backup`: a grade que estava em uso quando alguém abriu um rascunho —
 * uma por escala, trocada a cada abertura.
 *
 * Gravar só pelo App\Services\WorkSchedule\WorkScheduleService.
 */
class WorkScheduleDraft extends Model
{
    /** Quantos rascunhos com nome cada escala guarda. */
    public const MAX_PER_SCHEDULE = 20;

    public const BACKUP_NAME = 'Grade anterior (cópia automática)';

    protected $fillable = ['work_schedule_id', 'name', 'entries', 'is_backup', 'created_by', 'updated_by'];

    protected $casts = [
        'entries' => 'array',
        'is_backup' => 'boolean',
    ];

    public function schedule()
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

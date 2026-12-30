<?php

namespace App\Models\WorkSchedule;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma publicação da escala, congelada: `snapshot` guarda funcionários, dias,
 * horários e os avisos aceitos. Desde 23/12/2026 nasce da aprovação do RH:
 * `submitted_by` enviou, `published_by` aprovou. Nunca é editada nem apagada — mudar a escala
 * publicada gera a versão seguinte, com motivo (`change_reason`). É o
 * histórico que a fiscalização pede (CLT art. 67, parágrafo único).
 *
 * snapshot = {
 *   sector: string, month: 'Y-m-01',
 *   employees: [{id, name, code, work_model, sex}],
 *   entries: [{employee_id, date, start, end, code, shift, compensation, work_minutes}],
 *   day_status: [{employee_id, date, status}],  // desde 30/12/2026: vacation, leave ou out (fora do contrato)
 *   warnings: [{employee_id, date, message}],
 * }
 */
class WorkScheduleVersion extends Model
{
    protected $fillable = [
        'work_schedule_id', 'version', 'snapshot', 'justification', 'change_reason', 'published_by', 'published_at',
        'submitted_by', 'submitted_at',
    ];

    protected $casts = [
        'snapshot' => 'array',
        'published_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    /** Quem enviou ao RH (desde 23/12/2026; antes, nulo). `publisher` é quem aprovou. */
    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function schedule()
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** Dias sem trabalho que não são folga: 'Y-m-d' => vacation|leave|out. Vazio nas versões até 29/12/2026. */
    public function statusesFor(int $employeeId): array
    {
        return collect($this->snapshot['day_status'] ?? [])
            ->where('employee_id', $employeeId)->pluck('status', 'date')->all();
    }

    /** Dias de um funcionário nesta versão, por data 'Y-m-d'. */
    public function entriesFor(int $employeeId): array
    {
        $entries = [];

        foreach ($this->snapshot['entries'] ?? [] as $entry) {
            if ((int) $entry['employee_id'] === $employeeId) {
                $entries[$entry['date']] = $entry;
            }
        }

        ksort($entries);

        return $entries;
    }
}

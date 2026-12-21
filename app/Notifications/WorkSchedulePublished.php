<?php

namespace App\Notifications;

use App\Models\WorkSchedule\WorkSchedule;
use App\Models\WorkSchedule\WorkScheduleVersion;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Escala publicada (Funcionários › Escalas), no sino e no navegador — o mesmo
 * caminho dos avisos (canal `database`). Vai para o usuário de mesma
 * matrícula de cada funcionário da escala, e leva à "Minha escala".
 */
class WorkSchedulePublished extends Notification
{
    use Queueable;

    public function __construct(
        public WorkSchedule $schedule,
        public WorkScheduleVersion $version,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $month = $this->schedule->monthLabel();
        $sector = $this->schedule->sector?->name;
        $changed = $this->version->version > 1;

        return [
            'type' => 'work_schedule_published',
            'work_schedule_id' => $this->schedule->id,
            'title' => $changed ? "Escala de {$month} alterada" : "Escala de {$month} publicada",
            'message' => $changed
                ? "A escala de {$sector} mudou: " . $this->version->change_reason
                : "A escala de {$sector} para {$month} está publicada. Confira seus dias.",
            'url' => route('work-schedules.mine', ['mes' => $this->schedule->monthStart()->format('Y-m')], false),
        ];
    }
}

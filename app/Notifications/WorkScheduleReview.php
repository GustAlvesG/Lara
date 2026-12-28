<?php

namespace App\Notifications;

use App\Models\WorkSchedule\WorkSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Envio da escala ao RH e a resposta do RH (28/12/2026), no sino, no
 * navegador e no pop-up da tela (`popup: true`: o layout abre uma janela
 * dentro do Lara, mesmo sem a permissão de notificação do navegador).
 *
 * `kind` (WorkScheduleNotifier::KINDS): submitted (para o RH), approved e
 * returned (para quem enviou).
 */
class WorkScheduleReview extends Notification
{
    use Queueable;

    public function __construct(
        public WorkSchedule $schedule,
        public string $kind,
        public string $title,
        public string $message,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'work_schedule_' . $this->kind,
            'work_schedule_id' => $this->schedule->id,
            'title' => $this->title,
            'message' => $this->message,
            'url' => route('work-schedules.show', $this->schedule, false),
            'popup' => true,
            'popup_action' => 'Abrir a escala',
        ];
    }
}

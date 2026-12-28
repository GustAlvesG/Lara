<?php

namespace App\Services\WorkSchedule;

use App\Authorization\AccessResolver;
use App\Authorization\Permissions as P;
use App\Models\User;
use App\Models\WorkSchedule\WorkSchedule;
use App\Models\WorkSchedule\WorkScheduleVersion;
use App\Notifications\WorkScheduleReview;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Avisos da aprovação da escala (28/12/2026), no sino, no navegador e no
 * pop-up da tela:
 *
 *  - Enviada ao RH: quem tem `funcionarios.escala.aprovar` (por setor ou
 *    individualmente — AccessResolver::holderIds, o acesso total não conta)
 *    e alcança o setor da escala (ScheduleAccess).
 *  - Aprovada ou devolvida: quem enviou, com o nome de quem respondeu (e o
 *    motivo, na devolução).
 *
 * Respondida ou retirada, o aviso de "enviada" que o RH ainda não abriu sai
 * do pop-up (fica lido): não há mais o que aprovar. Quem fez a movimentação
 * não recebe aviso dela. Falha aqui nunca derruba o fluxo: registra no log e
 * segue — a escala já está gravada.
 */
class WorkScheduleNotifier
{
    public const KINDS = ['submitted', 'approved', 'returned'];

    public function __construct(private readonly AccessResolver $access)
    {
    }

    public function submitted(WorkSchedule $schedule, User $actor): void
    {
        $this->guard($schedule, 'submitted', function () use ($schedule, $actor) {
            $hr = User::whereIn('id', $this->access->holderIds(P::FUNCIONARIOS_ESCALA_APROVAR))
                ->where('id', '!=', $actor->id)
                ->get()
                ->filter(fn (User $u) => ScheduleAccess::reaches($u, (int) $schedule->sector_id));

            if ($hr->isEmpty()) {
                return;
            }

            $again = $schedule->current_version > 0 ? ' (alteração da escala publicada)' : '';

            Notification::send($hr, new WorkScheduleReview(
                $schedule,
                'submitted',
                'Escala para aprovar',
                "{$actor->name} enviou a escala de {$this->label($schedule)}{$again}. Confira e aprove ou devolva.",
            ));
        });
    }

    public function approved(WorkSchedule $schedule, WorkScheduleVersion $version, User $actor, ?int $submitterId): void
    {
        $this->settle($schedule);

        $this->toSubmitter($schedule, 'approved', $actor, $submitterId, 'Escala aprovada pelo RH',
            "{$actor->name} aprovou a escala de {$this->label($schedule)}. Ela está publicada (versão {$version->version}).");
    }

    public function returned(WorkSchedule $schedule, User $actor, ?int $submitterId, string $reason): void
    {
        $this->settle($schedule);

        $this->toSubmitter($schedule, 'returned', $actor, $submitterId, 'Escala devolvida pelo RH',
            "{$actor->name} devolveu a escala de {$this->label($schedule)}: {$reason}");
    }

    /** O setor retirou o envio: o RH não tem mais o que aprovar. */
    public function recalled(WorkSchedule $schedule): void
    {
        $this->settle($schedule);
    }

    private function toSubmitter(WorkSchedule $schedule, string $kind, User $actor, ?int $submitterId, string $title, string $message): void
    {
        $this->guard($schedule, $kind, function () use ($schedule, $kind, $actor, $submitterId, $title, $message) {
            if ($submitterId === null || $submitterId === (int) $actor->id) {
                return;
            }

            User::find($submitterId)?->notify(new WorkScheduleReview($schedule, $kind, $title, $message));
        });
    }

    /** Os avisos de "enviada" desta escala que ainda estão abertos viram lidos. */
    private function settle(WorkSchedule $schedule): void
    {
        $this->guard($schedule, 'settle', fn () => DatabaseNotification::query()
            ->where('type', WorkScheduleReview::class)
            ->whereNull('read_at')
            ->where('data->type', 'work_schedule_submitted')
            ->where('data->work_schedule_id', $schedule->id)
            ->update(['read_at' => now()]));
    }

    /** "Portaria — janeiro de 2027" */
    private function label(WorkSchedule $schedule): string
    {
        return trim(($schedule->sector?->name ?? 'setor') . ' — ' . $schedule->monthLabel());
    }

    private function guard(WorkSchedule $schedule, string $kind, callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            Log::warning('Escala: notificação não enviada.', ['escala' => $schedule->id, 'tipo' => $kind, 'erro' => $e->getMessage()]);
        }
    }
}

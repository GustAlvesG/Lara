<?php

namespace App\Services\WorkSchedule;

use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule\WorkSchedule;
use App\Models\WorkSchedule\WorkScheduleDraft;
use App\Models\WorkSchedule\WorkScheduleEntry;
use App\Models\WorkSchedule\WorkScheduleVersion;
use App\Models\WorkSchedule\WorkShift;
use App\Notifications\WorkSchedulePublished;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Único caminho de gravação da escala: abrir, salvar a grade, aplicar padrão,
 * guardar e abrir rascunhos,
 * enviar ao RH, retirar o envio, aprovar (publicar) e devolver. Desde
 * 23/12/2026 só o RH publica: o setor envia (status pending, grade travada) e
 * o RH aprova ou devolve com motivo. A versão publicada é congelada
 * (WorkScheduleVersion) — mudar depois gera a versão seguinte, com motivo.
 */
final class WorkScheduleService
{
    /**
     * Avisar os funcionários (usuários de mesma matrícula) ao publicar.
     * Desligado em 21/12/2026 a pedido, "por enquanto": a publicação não manda
     * notificação. Para religar, volte para true (o `notify` e a
     * `WorkSchedulePublished` continuam prontos) e ajuste docs e guia.
     */
    public const NOTIFY_ON_PUBLISH = false;

    /**
     * Teto do ajuste de compensação que a grade aceita (minutos, para mais ou
     * para menos). É só sanidade da entrada: quem diz até onde o dia pode ir é
     * a DailyLimitRule, pela regra vigente.
     */
    public const COMPENSATION_INPUT_MAX = 240;

    public function __construct(
        private readonly ScheduleContextBuilder $builder,
        private readonly ScheduleValidator $validator,
        // Envio ao RH e resposta do RH no sino e no pop-up (28/12/2026).
        private readonly WorkScheduleNotifier $notifier,
    ) {
    }

    public function open(int $sectorId, CarbonImmutable $month, User $user): WorkSchedule
    {
        return WorkSchedule::firstOrCreate(
            ['sector_id' => $sectorId, 'month' => $month->startOfMonth()->toDateString()],
            ['status' => WorkSchedule::STATUS_DRAFT, 'created_by' => $user->id, 'updated_by' => $user->id],
        );
    }

    public function validate(WorkSchedule $schedule, ?array $cells = null): ValidationResult
    {
        $employees = $schedule->employees();
        $grid = $cells === null ? null : $this->gridFromCells($schedule, $employees, $cells);

        return $this->validator->validate($this->builder->build($schedule, $employees, $grid));
    }

    /**
     * Grava a grade inteira: cells[employee_id][Y-m-d] = id do turno ('' = folga),
     * ou "id@ajuste" no dia marcado como compensação ("12@6", "12@-24": a saída
     * anda esse tanto de minutos sobre o turno), ou "HH:MM-HH:MM" no dia de
     * horário digitado (método manual: sem turno, work_shift_id nulo).
     */
    public function saveGrid(WorkSchedule $schedule, array $cells, User $user): void
    {
        $this->assertEditable($schedule);
        $employees = $schedule->employees();
        $grid = $this->gridFromCells($schedule, $employees, $cells);

        DB::transaction(function () use ($schedule, $grid, $employees, $user) {
            $before = $this->signature($schedule);

            $schedule->entries()->whereIn('employee_id', $employees->pluck('id'))->delete();
            $this->insert($schedule, $grid);

            $this->touch($schedule, $user, $before);
        });
    }

    /**
     * Aplica um padrão ao funcionário no mês inteiro, trocando os dias dele.
     * Dias fora do contrato e de férias/afastamento ficam de folga.
     *
     * @param  array{off_weekdays?: list<int>, first_day?: string}  $options
     */
    public function applyPattern(WorkSchedule $schedule, Employee $employee, string $pattern, WorkShift $shift, array $options, User $user): int
    {
        $this->assertEditable($schedule);
        $dates = $this->previewPattern($schedule, collect([$employee]), $pattern, $shift, $options)[$employee->id];

        DB::transaction(function () use ($schedule, $employee, $shift, $dates, $user) {
            $before = $this->signature($schedule);

            $schedule->entries()->where('employee_id', $employee->id)->delete();
            $this->insert($schedule, [$employee->id => array_fill_keys($dates, [
                'start' => $shift->start_time, 'end' => $shift->end_time, 'shift_id' => $shift->id,
            ])]);

            $this->touch($schedule, $user, $before);
        });

        return count($dates);
    }

    /**
     * Os dias de trabalho de um padrão para vários funcionários, sem gravar: a
     * tela põe na grade e o salvamento automático grava. Dias fora do contrato
     * e de férias/afastamento ficam de folga.
     *
     * @param  iterable<Employee>  $employees
     * @param  array{off_weekdays?: list<int>, first_day?: string}  $options
     * @return array<int, list<string>>  employee_id => datas
     */
    public function previewPattern(WorkSchedule $schedule, iterable $employees, string $pattern, WorkShift $shift, array $options): array
    {
        $this->assertShiftOfSector($schedule, $shift);

        $dates = match ($pattern) {
            Employee::MODEL_5X2 => PatternGenerator::fiveByTwo(
                $schedule->monthStart(),
                array_map('intval', $options['off_weekdays'] ?? []),
            ),
            Employee::MODEL_12X36 => PatternGenerator::twelveByThirtySix(
                $schedule->monthStart(),
                CarbonImmutable::parse($options['first_day'] ?? $schedule->monthStart()),
            ),
            default => throw new WorkScheduleException('Padrão desconhecido.'),
        };

        $members = $schedule->employees()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $result = [];

        foreach ($employees as $employee) {
            if (!in_array((int) $employee->id, $members, true)) {
                throw new WorkScheduleException('Este funcionário não está na escala deste setor.');
            }

            $profile = EmployeeProfile::fromEmployee($employee->loadMissing('absences'));
            $result[(int) $employee->id] = array_values(array_filter(
                $dates,
                fn (string $date) => $profile->notEmployedReason($date) === null && $profile->absenceOn($date) === null,
            ));
        }

        return $result;
    }

    /**
     * Guarda a grade gravada como um rascunho novo, com nome (28/12/2026). A
     * grade em uso não muda.
     */
    public function saveDraft(WorkSchedule $schedule, string $name, User $user): WorkScheduleDraft
    {
        $this->assertEditable($schedule);

        if ($schedule->drafts()->where('is_backup', false)->count() >= WorkScheduleDraft::MAX_PER_SCHEDULE) {
            throw new WorkScheduleException(sprintf(
                'A escala já tem %d rascunhos guardados. Exclua um para guardar outro.', WorkScheduleDraft::MAX_PER_SCHEDULE,
            ));
        }

        return $schedule->drafts()->create([
            'name' => trim($name),
            'entries' => $this->draftEntries($schedule),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }

    /** Troca o conteúdo de um rascunho guardado pela grade em uso. */
    public function updateDraft(WorkSchedule $schedule, WorkScheduleDraft $draft, User $user): void
    {
        $this->assertEditable($schedule);
        $this->assertNamed($draft);

        $draft->update(['entries' => $this->draftEntries($schedule), 'updated_by' => $user->id]);
    }

    public function deleteDraft(WorkSchedule $schedule, WorkScheduleDraft $draft): void
    {
        $this->assertEditable($schedule);
        $draft->delete();
    }

    /**
     * Põe um rascunho guardado na grade em uso. A grade que estava lá vira a
     * cópia automática (a não ser que esteja vazia ou já guardada igual), para
     * nada se perder. Quem saiu da escala desde então fica de fora; turno
     * excluído vira horário digitado.
     *
     * @return int  dias do rascunho que ficaram de fora
     */
    public function loadDraft(WorkSchedule $schedule, WorkScheduleDraft $draft, User $user): int
    {
        $this->assertEditable($schedule);

        $employeeIds = $schedule->employees()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $shiftIds = WorkShift::where('sector_id', $schedule->sector_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $grid = [];
        $skipped = 0;

        foreach ($draft->entries as $entry) {
            if (!in_array((int) $entry['employee_id'], $employeeIds, true)) {
                $skipped++;
                continue;
            }

            $hasShift = in_array((int) $entry['shift_id'], $shiftIds, true);
            $grid[(int) $entry['employee_id']][$entry['date']] = [
                'start' => $entry['start'],
                'end' => $entry['end'],
                'shift_id' => $hasShift ? (int) $entry['shift_id'] : null,
                'compensation' => $hasShift ? (int) $entry['compensation'] : 0,
            ];
        }

        DB::transaction(function () use ($schedule, $grid, $employeeIds, $user) {
            $before = $this->signature($schedule);
            $current = $this->draftEntries($schedule);

            $schedule->entries()->whereIn('employee_id', $employeeIds)->delete();
            $this->insert($schedule, $grid);
            $this->touch($schedule, $user, $before);

            // Compara em PHP: o MySQL reordena as chaves do JSON gravado.
            $alreadyKept = $schedule->drafts()->where('is_backup', false)->get()
                ->contains(fn (WorkScheduleDraft $d) => $d->entries == $current);

            if ($current !== [] && !$alreadyKept) {
                $schedule->drafts()->updateOrCreate(['is_backup' => true], [
                    'name' => WorkScheduleDraft::BACKUP_NAME,
                    'entries' => $current,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
            }
        });

        return $skipped;
    }

    /** @return list<array{employee_id: int, date: string, shift_id: ?int, start: string, end: string, compensation: int}> */
    private function draftEntries(WorkSchedule $schedule): array
    {
        return $schedule->entries()
            ->whereIn('employee_id', $schedule->employees()->pluck('id'))
            ->orderBy('employee_id')->orderBy('date')->get()
            ->map(fn (WorkScheduleEntry $e) => [
                'employee_id' => (int) $e->employee_id,
                'date' => $e->date->toDateString(),
                'shift_id' => $e->work_shift_id === null ? null : (int) $e->work_shift_id,
                'start' => $e->start_time,
                'end' => $e->end_time,
                'compensation' => (int) $e->compensation_minutes,
            ])->all();
    }

    private function assertNamed(WorkScheduleDraft $draft): void
    {
        if ($draft->is_backup) {
            throw new WorkScheduleException('A cópia automática não se atualiza: guarde um rascunho com nome.');
        }
    }

    /**
     * A grade em uso no mesmo formato da versão publicada, sem gravar nada: é
     * a prévia do PDF, antes do envio ou da aprovação (28/12/2026).
     *
     * @return array{snapshot: array, blocks: int, warnings: int}
     */
    public function preview(WorkSchedule $schedule): array
    {
        $employees = $schedule->employees();
        $context = $this->builder->build($schedule, $employees);
        $result = $this->validator->validate($context);

        return [
            'snapshot' => $this->snapshot($schedule, $employees, $context, $result),
            'blocks' => count($result->blocks()),
            'warnings' => count($result->warnings()),
        ];
    }

    /**
     * O setor envia a escala ao RH (23/12/2026): só então ela pode ser
     * publicada. Bloqueio impede; aviso exige justificativa; escala já
     * publicada exige o motivo da alteração. Enviada, a grade trava
     * (status pending) até o RH aprovar ou devolver, ou o setor retirar.
     */
    public function submit(WorkSchedule $schedule, User $user, ?string $justification, ?string $reason): void
    {
        if ($schedule->isPending()) {
            throw new WorkScheduleException('Esta escala já está com o RH para aprovação.');
        }

        $result = $this->validator->validate($this->builder->build($schedule, $schedule->employees()));

        if (!$result->canPublish()) {
            throw new WorkScheduleException(sprintf(
                'A escala tem %d bloqueio(s). Corrija os dias marcados em vermelho antes de enviar ao RH.', count($result->blocks()),
            ));
        }

        if ($result->warnings() !== [] && blank($justification)) {
            throw new WorkScheduleException('A escala tem avisos: escreva a justificativa para enviar ao RH.');
        }

        if ($schedule->current_version > 0 && $schedule->status === WorkSchedule::STATUS_PUBLISHED) {
            throw new WorkScheduleException('Nada mudou desde a última publicação.');
        }

        if ($schedule->current_version > 0 && blank($reason)) {
            throw new WorkScheduleException('Esta escala já foi publicada: escreva o motivo da alteração.');
        }

        $schedule->update([
            'status' => WorkSchedule::STATUS_PENDING,
            'submitted_by' => $user->id,
            'submitted_at' => now(),
            'submit_justification' => $result->warnings() === [] ? null : trim((string) $justification),
            'submit_change_reason' => $schedule->current_version > 0 ? trim((string) $reason) : null,
            'returned_by' => null,
            'returned_at' => null,
            'return_reason' => null,
            'updated_by' => $user->id,
        ]);

        $this->notifier->submitted($schedule, $user);
    }

    /** O setor retira o envio para voltar a mexer na grade. */
    public function recall(WorkSchedule $schedule, User $user): void
    {
        $this->assertPending($schedule);

        $schedule->update($this->unsubmitted($schedule) + ['updated_by' => $user->id]);

        $this->notifier->recalled($schedule);
    }

    /**
     * O RH aprova: o rascunho enviado vira a versão publicada. Confere de novo
     * (as regras, o cadastro ou a escala vizinha podem ter mudado depois do
     * envio): com bloqueio, ou com aviso novo sem justificativa, não aprova —
     * o RH devolve ao setor.
     */
    public function approve(WorkSchedule $schedule, User $user): WorkScheduleVersion
    {
        $this->assertPending($schedule);

        $employees = $schedule->employees();
        $context = $this->builder->build($schedule, $employees);
        $result = $this->validator->validate($context);

        if (!$result->canPublish()) {
            throw new WorkScheduleException(sprintf(
                'Desde o envio, a escala passou a ter %d bloqueio(s) (mudou uma regra, um cadastro ou a escala vizinha). Devolva ao setor para corrigir.',
                count($result->blocks()),
            ));
        }

        if ($result->warnings() !== [] && blank($schedule->submit_justification)) {
            throw new WorkScheduleException('Desde o envio, a escala passou a ter avisos sem justificativa. Devolva ao setor para justificar.');
        }

        $submitterId = $schedule->submitted_by ? (int) $schedule->submitted_by : null;

        $version = DB::transaction(function () use ($schedule, $user, $employees, $context, $result) {
            $number = $schedule->current_version + 1;

            $version = $schedule->versions()->create([
                'version' => $number,
                'snapshot' => $this->snapshot($schedule, $employees, $context, $result),
                'justification' => $result->warnings() === [] ? null : $schedule->submit_justification,
                'change_reason' => $number > 1 ? $schedule->submit_change_reason : null,
                'submitted_by' => $schedule->submitted_by,
                'submitted_at' => $schedule->submitted_at,
                'published_by' => $user->id,
                'published_at' => now(),
            ]);

            $schedule->update([
                'status' => WorkSchedule::STATUS_PUBLISHED,
                'current_version' => $number,
                'submitted_by' => null,
                'submitted_at' => null,
                'submit_justification' => null,
                'submit_change_reason' => null,
                'updated_by' => $user->id,
            ]);

            return $version;
        });

        if (self::NOTIFY_ON_PUBLISH) {
            $this->notify($schedule, $version);
        }

        // Retorno a quem enviou (não depende do NOTIFY_ON_PUBLISH, que é o aviso aos funcionários).
        $this->notifier->approved($schedule, $version, $user, $submitterId);

        return $version;
    }

    /** O RH devolve ao setor, com motivo; a grade destrava. */
    public function returnToSector(WorkSchedule $schedule, User $user, ?string $reason): void
    {
        $this->assertPending($schedule);

        if (blank($reason)) {
            throw new WorkScheduleException('Escreva o motivo da devolução: é ele que o setor vai ler.');
        }

        $submitterId = $schedule->submitted_by ? (int) $schedule->submitted_by : null;

        $schedule->update($this->unsubmitted($schedule) + [
            'returned_by' => $user->id,
            'returned_at' => now(),
            'return_reason' => trim($reason),
            'updated_by' => $user->id,
        ]);

        $this->notifier->returned($schedule, $user, $submitterId, trim($reason));
    }

    private function assertPending(WorkSchedule $schedule): void
    {
        if (!$schedule->isPending()) {
            throw new WorkScheduleException('Esta escala não está com o RH para aprovação. Recarregue a tela.');
        }
    }

    /** Enquanto está com o RH, ninguém mexe na grade. */
    private function assertEditable(WorkSchedule $schedule): void
    {
        if ($schedule->fresh()?->isPending()) {
            throw new WorkScheduleException('A escala está com o RH para aprovação. Retire o envio para alterar.');
        }
    }

    /** Volta ao rascunho (ou "alterada", se já tem versão), sem o envio. */
    private function unsubmitted(WorkSchedule $schedule): array
    {
        return [
            'status' => $schedule->current_version > 0 ? WorkSchedule::STATUS_CHANGED : WorkSchedule::STATUS_DRAFT,
            'submitted_by' => null,
            'submitted_at' => null,
            'submit_justification' => null,
            'submit_change_reason' => null,
        ];
    }

    /**
     * Converte e confere a grade da tela: só funcionários desta escala, só dias
     * do mês, só turnos do setor. Dia que já tinha o mesmo turno (e o mesmo
     * ajuste de compensação) mantém os horários gravados (mudar o turno depois
     * não mexe no que já foi montado). Dia digitado ("07:00-16:24") grava os
     * horários como vieram, sem turno.
     *
     * @return array<int, array<string, array{start: string, end: string, shift_id: ?int, compensation: int}>>
     */
    private function gridFromCells(WorkSchedule $schedule, Collection $employees, array $cells): array
    {
        $shifts = WorkShift::where('sector_id', $schedule->sector_id)->get()->keyBy('id');
        $allowed = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $start = $schedule->monthStart()->toDateString();
        $end = $schedule->monthEnd()->toDateString();

        $existing = [];
        foreach ($schedule->entries()->get() as $entry) {
            $existing[$entry->employee_id][$entry->date->toDateString()] = $entry;
        }

        $grid = [];

        foreach ($cells as $employeeId => $days) {
            $employeeId = (int) $employeeId;

            if (!in_array($employeeId, $allowed, true)) {
                throw new WorkScheduleException('A grade tem um funcionário que não é desta escala. Recarregue a tela.');
            }

            foreach ((array) $days as $date => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) || $date < $start || $date > $end) {
                    throw new WorkScheduleException('A grade tem um dia fora do mês. Recarregue a tela.');
                }

                if ($manual = self::parseManual($value, (string) $date)) {
                    $grid[$employeeId][$date] = $manual + ['shift_id' => null, 'compensation' => 0];
                    continue;
                }

                [$shiftId, $compensation] = self::parseCell($value);

                $shift = $shifts->get($shiftId);

                if ($shift === null) {
                    throw new WorkScheduleException('A grade tem um turno que não é deste setor. Recarregue a tela.');
                }

                if ($compensation !== 0 && $shift->spanMinutes() + $compensation <= 0) {
                    throw new WorkScheduleException(sprintf(
                        'A compensação de %s em %s apaga o turno %s inteiro.', Fmt::hours(abs($compensation)), Fmt::day($date), $shift->code,
                    ));
                }

                $kept = $existing[$employeeId][$date] ?? null;

                $grid[$employeeId][$date] = $kept && (int) $kept->work_shift_id === $shift->id && (int) $kept->compensation_minutes === $compensation
                    ? ['start' => $kept->start_time, 'end' => $kept->end_time, 'shift_id' => $shift->id, 'compensation' => $compensation]
                    : [
                        'start' => $shift->start_time,
                        'end' => WorkTime::addMinutes($shift->end_time, $compensation),
                        'shift_id' => $shift->id,
                        'compensation' => $compensation,
                    ];
            }
        }

        return $grid;
    }

    /**
     * Dia digitado (método manual): "07:00-16:24" → ['start' => '07:00', 'end' => '16:24'].
     * Saída antes da entrada é turno que passa da meia-noite. Não é horário
     * digitado (é turno): null.
     *
     * @return array{start: string, end: string}|null
     */
    public static function parseManual(mixed $value, string $date = ''): ?array
    {
        if (!preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', trim((string) $value), $m)) {
            return null;
        }

        $times = [];
        foreach ([$m[1], $m[2]] as $time) {
            [$h, $i] = array_map('intval', explode(':', $time));
            if ($h > 23 || $i > 59) {
                throw new WorkScheduleException(sprintf('O horário %s%s não existe.', $time, $date !== '' ? ' em ' . Fmt::day($date) : ''));
            }
            $times[] = sprintf('%02d:%02d', $h, $i);
        }

        if ($times[0] === $times[1]) {
            throw new WorkScheduleException(sprintf('A entrada e a saída%s são iguais (%s).', $date !== '' ? ' de ' . Fmt::day($date) : '', $times[0]));
        }

        return ['start' => $times[0], 'end' => $times[1]];
    }

    /**
     * "12" → [12, 0]; "12@6" → [12, 6]; "12@-24" → [12, -24].
     *
     * @return array{0: int, 1: int}
     */
    public static function parseCell(mixed $value): array
    {
        if (!preg_match('/^(\d+)(?:@([+-]?\d+))?$/', trim((string) $value), $m)) {
            throw new WorkScheduleException('A grade tem um dia em formato desconhecido. Recarregue a tela.');
        }

        $compensation = (int) ($m[2] ?? 0);

        if (abs($compensation) > self::COMPENSATION_INPUT_MAX) {
            throw new WorkScheduleException(sprintf(
                'A compensação de um dia vai até %s para mais ou para menos.', Fmt::hours(self::COMPENSATION_INPUT_MAX),
            ));
        }

        return [(int) $m[1], $compensation];
    }

    private function insert(WorkSchedule $schedule, array $grid): void
    {
        $now = now();
        $rows = [];

        foreach ($grid as $employeeId => $days) {
            foreach ($days as $date => $times) {
                $rows[] = [
                    'work_schedule_id' => $schedule->id,
                    'employee_id' => $employeeId,
                    'date' => $date,
                    'work_shift_id' => $times['shift_id'] ?? null,
                    'start_time' => $times['start'],
                    'end_time' => $times['end'],
                    'compensation_minutes' => (int) ($times['compensation'] ?? 0),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            WorkScheduleEntry::insert($chunk);
        }
    }

    /** Impressão do rascunho, para saber se algo mudou. */
    private function signature(WorkSchedule $schedule): string
    {
        return $schedule->entries()->orderBy('employee_id')->orderBy('date')->get()
            ->map(fn (WorkScheduleEntry $e) => "{$e->employee_id}|{$e->date->toDateString()}|{$e->start_time}|{$e->end_time}")
            ->implode(';');
    }

    private function touch(WorkSchedule $schedule, User $user, string $before): void
    {
        if ($this->signature($schedule) === $before) {
            return;
        }

        $schedule->update([
            'status' => $schedule->current_version > 0 ? WorkSchedule::STATUS_CHANGED : WorkSchedule::STATUS_DRAFT,
            'updated_by' => $user->id,
        ]);
    }

    private function assertShiftOfSector(WorkSchedule $schedule, WorkShift $shift): void
    {
        if ((int) $shift->sector_id !== (int) $schedule->sector_id) {
            throw new WorkScheduleException('Este turno não é do setor da escala.');
        }
    }

    private function snapshot(WorkSchedule $schedule, Collection $employees, ScheduleContext $context, ValidationResult $result): array
    {
        $shifts = WorkShift::where('sector_id', $schedule->sector_id)->get(['id', 'code', 'name'])->keyBy('id');
        $entries = [];
        $worked = [];

        // Só de quem está na escala: cargo de confiança pode ter dias antigos no banco.
        foreach ($schedule->entries()->whereIn('employee_id', $employees->pluck('id'))->orderBy('date')->get() as $entry) {
            $shift = ScheduleContextBuilder::shift(
                $context, $entry->employee_id, $entry->date->toDateString(), $entry->start_time, $entry->end_time, true,
            );

            $worked[$entry->employee_id][$entry->date->toDateString()] = true;
            $entries[] = [
                'employee_id' => $entry->employee_id,
                'date' => $entry->date->toDateString(),
                'start' => $entry->start_time,
                'end' => $entry->end_time,
                'code' => $shifts->get($entry->work_shift_id)?->code ?? '',
                'shift' => $shifts->get($entry->work_shift_id)?->name ?? '',
                'compensation' => (int) $entry->compensation_minutes,
                'work_minutes' => $shift->workMinutes,
            ];
        }

        // Dia sem trabalho que não é folga: férias, afastamento (sem o motivo) ou fora do contrato.
        $dayStatus = [];
        foreach ($context->employees as $profile) {
            for ($day = $schedule->monthStart(); $day->lte($schedule->monthEnd()); $day = $day->addDay()) {
                $date = $day->toDateString();
                $status = isset($worked[$profile->id][$date]) ? null : $profile->dayStatus($date);

                if ($status !== null) {
                    $dayStatus[] = ['employee_id' => $profile->id, 'date' => $date, 'status' => $status];
                }
            }
        }

        return [
            'sector' => $schedule->sector?->name,
            'month' => $schedule->monthStart()->toDateString(),
            'employees' => $employees->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'code' => $e->employee_code,
                'work_model' => $e->work_model,
                'sex' => $e->sex,
            ])->values()->all(),
            'entries' => $entries,
            'day_status' => $dayStatus,
            'warnings' => array_map(fn (Issue $i) => [
                'employee_id' => $i->employeeId,
                'dates' => $i->dates,
                'message' => $i->message,
            ], $result->warnings()),
        ];
    }

    /**
     * Desligado por NOTIFY_ON_PUBLISH (21/12/2026).
     *
     * Avisa, no sino e no navegador, os usuários do Lara de mesma matrícula
     * dos funcionários da escala (o vínculo funcionário ↔ usuário é só esse).
     */
    private function notify(WorkSchedule $schedule, WorkScheduleVersion $version): void
    {
        $codes = collect($version->snapshot['employees'] ?? [])->pluck('code')->filter()->all();

        if ($codes === []) {
            return;
        }

        $users = User::whereIn('matricula', $codes)->get();

        if ($users->isNotEmpty()) {
            Notification::send($users, new WorkSchedulePublished($schedule, $version));
        }
    }
}

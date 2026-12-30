<?php

namespace App\Http\Controllers\WorkSchedule;

use App\Authorization\Permissions as P;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Sector;
use App\Models\WorkSchedule\Holiday;
use App\Models\WorkSchedule\WorkSchedule;
use App\Models\WorkSchedule\WorkScheduleDraft;
use App\Models\WorkSchedule\WorkScheduleEntry;
use App\Models\WorkSchedule\WorkScheduleVersion;
use App\Models\WorkSchedule\WorkShift;
use App\Services\WorkSchedule\Fmt;
use App\Services\WorkSchedule\ScheduleAccess;
use App\Services\WorkSchedule\ScheduleContext;
use App\Services\WorkSchedule\ScheduleContextBuilder;
use App\Services\WorkSchedule\ScheduleSheet;
use App\Services\WorkSchedule\ScheduleValidator;
use App\Services\WorkSchedule\WorkScheduleException;
use App\Services\WorkSchedule\WorkScheduleService;
use App\Services\WorkSchedule\WorkTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Funcionários › Escalas: a escala de um setor num mês. Quem monta é o próprio
 * setor (régua em ScheduleAccess); as travas são do ScheduleValidator e a
 * gravação, do WorkScheduleService. Ver docs/funcionalidades/escala-funcionarios.md.
 */
class WorkScheduleController extends Controller
{
    public function __construct(
        private readonly WorkScheduleService $service,
        private readonly ScheduleContextBuilder $builder,
        private readonly ScheduleValidator $validator,
    ) {
    }

    public function index(Request $request)
    {
        $month = $this->month($request->query('mes')) ?? CarbonImmutable::now()->addMonth()->startOfMonth();
        $sectorIds = ScheduleAccess::sectorIds($request->user());

        $sectors = Sector::query()
            ->when($sectorIds !== null, fn ($q) => $q->whereIn('id', $sectorIds))
            ->withCount(['employees' => fn ($q) => $q->onSchedules()->where(fn ($w) => $w->whereNull('termination_date')->orWhereDate('termination_date', '>', $month->toDateString()))])
            ->orderBy('name')
            ->get();

        $schedules = WorkSchedule::forSectors($sectorIds)
            ->whereDate('month', $month->toDateString())
            // A versão publicada mais recente abre no botão "Visualizar" (nova guia).
            ->with(['versions' => fn ($q) => $q->select('id', 'work_schedule_id', 'version')])
            ->get()
            ->keyBy('sector_id');

        // Para o RH: tudo o que está aguardando aprovação, de qualquer mês.
        $pending = $request->user()->can(P::FUNCIONARIOS_ESCALA_APROVAR)
            ? WorkSchedule::forSectors($sectorIds)->where('status', WorkSchedule::STATUS_PENDING)
                ->with(['sector:id,name', 'submitter:id,name'])->orderBy('submitted_at')->get()
            : collect();

        return view('work-schedules.index', [
            'month' => $month,
            'sectors' => $sectors->filter(fn (Sector $s) => $s->employees_count > 0 || $schedules->has($s->id))->values(),
            'schedules' => $schedules,
            'pending' => $pending,
        ]);
    }

    public function open(Request $request)
    {
        $data = $request->validate([
            'sector_id' => ['required', 'integer', 'exists:sectors,id'],
            'month' => ['required', 'date_format:Y-m'],
        ], [], ['sector_id' => 'setor', 'month' => 'mês']);

        abort_unless(ScheduleAccess::reaches($request->user(), (int) $data['sector_id']), 403);

        $schedule = $this->service->open((int) $data['sector_id'], $this->month($data['month']), $request->user());

        return redirect()->route('work-schedules.show', $schedule);
    }

    public function show(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);
        $schedule->load(['sector', 'submitter:id,name', 'returner:id,name']);

        $employees = $schedule->employees();
        $context = $this->builder->build($schedule, $employees);
        $result = $this->validator->validate($context);

        $entries = [];
        foreach ($schedule->entries()->get() as $entry) {
            $entries[$entry->employee_id][$entry->date->toDateString()] = $entry;
        }

        $usedShiftIds = $schedule->entries()->whereNotNull('work_shift_id')->distinct()->pluck('work_shift_id')->all();
        $shifts = WorkShift::where('sector_id', $schedule->sector_id)
            ->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $usedShiftIds))
            ->orderBy('start_time')
            ->get();

        // Só o coordenador do setor e o RH: null tira a coluna Mês da grade.
        $totals = ScheduleAccess::seesTotals($request->user(), $schedule->sector) ? $this->totals($context, $employees) : null;
        [$edgeBefore, $edgeAfter] = $this->edgeDays($schedule);

        return view('work-schedules.show', [
            'schedule' => $schedule,
            'employees' => $employees,
            'entries' => $entries,
            'shifts' => $shifts,
            'result' => $result,
            'totals' => $totals,
            'days' => $this->days($schedule),
            'edgeBefore' => $edgeBefore,
            'edgeAfter' => $edgeAfter,
            'edgeEntries' => $this->edgeEntries($context, $employees, $edgeBefore, $edgeAfter),
            'holidays' => Holiday::whereDate('date', '>=', $schedule->monthStart()->toDateString())
                ->whereDate('date', '<=', $schedule->monthEnd()->toDateString())->get()
                ->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => $h->name])->all(),
            'grantedDaysOff' => $context->grantedDaysOff,
            // Dias em que folgar não conta no máximo da semana (inclui os do mês vizinho).
            'restFree' => $context->holidays + $context->grantedDaysOff,
            'limits' => $context->limitsOn($schedule->monthStart()),
            'drafts' => $schedule->drafts()->with('updater:id,name')->get(),
            'versions' => $schedule->versions()->with(['publisher:id,name', 'submitter:id,name'])->get(),
            // Enquanto está com o RH, a grade fica só para leitura (para todos).
            'canEdit' => $request->user()->can(P::FUNCIONARIOS_ESCALA_EDITAR) && !$schedule->isPending(),
            'canPublish' => $request->user()->can(P::FUNCIONARIOS_ESCALA_PUBLICAR),
            'canApprove' => $request->user()->can(P::FUNCIONARIOS_ESCALA_APROVAR),
        ]);
    }

    public function save(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        try {
            $this->service->saveGrid($schedule, (array) $request->input('cells', []), $request->user());
        } catch (WorkScheduleException $e) {
            return $request->wantsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        if (!$request->wantsJson()) {
            return redirect()->route('work-schedules.show', $schedule)->with('success', 'Escala salva.');
        }

        // Salvamento automático da grade: volta a conferência, os totais e o
        // estado, para a tela se atualizar sem recarregar.
        $schedule->refresh();
        $employees = $schedule->employees();
        $context = $this->builder->build($schedule, $employees);
        $result = $this->validator->validate($context);

        return response()->json($result->toArray() + [
            'saved_at' => now()->format('H:i'),
            'status' => $schedule->status,
            'status_label' => $schedule->statusLabel(),
        ] + (ScheduleAccess::seesTotals($request->user(), $schedule->sector) ? [
            'totals' => array_map(fn (array $t) => $t + ['label' => Fmt::hours($t['minutes'])], $this->totals($context, $employees)),
        ] : []));
    }

    /** Validação enquanto monta: a grade da tela, sem gravar. */
    public function validateGrid(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        try {
            $result = $this->service->validate($schedule, (array) $request->input('cells', []));
        } catch (WorkScheduleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result->toArray());
    }

    public function pattern(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        // A grade manda vários de uma vez (employee_ids) e recebe os dias em
        // JSON, sem gravar; employee_id sozinho grava direto (sem JavaScript).
        $data = $request->validate([
            'employee_id' => ['required_without:employee_ids', 'integer'],
            'employee_ids' => ['required_without:employee_id', 'array', 'max:500'],
            'employee_ids.*' => ['integer'],
            'pattern' => ['required', Rule::in(array_keys(Employee::WORK_MODELS))],
            'work_shift_id' => ['required', 'integer'],
            'off_weekdays' => ['required_if:pattern,' . Employee::MODEL_5X2, 'array', 'size:2'],
            'off_weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'first_day' => [
                'required_if:pattern,' . Employee::MODEL_12X36, 'nullable', 'date',
                'after_or_equal:' . $schedule->monthStart()->toDateString(),
                'before_or_equal:' . $schedule->monthEnd()->toDateString(),
            ],
        ], [
            'off_weekdays.size' => 'Marque exatamente 2 dias de folga na semana.',
            'off_weekdays.required_if' => 'Marque os 2 dias de folga na semana.',
            'first_day.required_if' => 'Informe o dia do primeiro plantão.',
        ], [
            'work_shift_id' => 'turno', 'first_day' => 'primeiro plantão', 'pattern' => 'padrão',
        ]);

        $shift = WorkShift::findOrFail($data['work_shift_id']);

        if ($request->wantsJson()) {
            $ids = array_map('intval', $data['employee_ids'] ?? [$data['employee_id']]);
            $employees = $schedule->employees()->whereIn('id', $ids);

            if ($employees->count() !== count(array_unique($ids))) {
                return response()->json(['message' => 'Algum funcionário escolhido não está na escala deste setor. Recarregue a tela.'], 422);
            }

            try {
                $dates = $this->service->previewPattern($schedule, $employees, $data['pattern'], $shift, $data);
            } catch (WorkScheduleException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return response()->json(['shift_id' => $shift->id, 'dates' => $dates]);
        }

        $employee = Employee::withTrashed()->findOrFail($data['employee_id']);

        try {
            $count = $this->service->applyPattern($schedule, $employee, $data['pattern'], $shift, $data, $request->user());
        } catch (WorkScheduleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('work-schedules.show', $schedule)
            ->with('success', "Padrão {$data['pattern']} aplicado a {$employee->name}: {$count} dia(s) de trabalho. Dias de férias, afastamento e fora do contrato ficaram de folga.");
    }

    /** Guarda a grade como rascunho novo (28/12/2026); a grade em uso não muda. */
    public function storeDraft(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        $data = $request->validate(['draft_name' => ['required', 'string', 'max:80']], [], ['draft_name' => 'nome do rascunho']);

        return $this->draftAction($schedule, function () use ($schedule, $data, $request) {
            $draft = $this->service->saveDraft($schedule, $data['draft_name'], $request->user());

            return "Rascunho “{$draft->name}” guardado.";
        });
    }

    public function updateDraft(Request $request, WorkSchedule $schedule, WorkScheduleDraft $draft)
    {
        $this->authorizeDraft($request, $schedule, $draft);

        return $this->draftAction($schedule, function () use ($schedule, $draft, $request) {
            $this->service->updateDraft($schedule, $draft, $request->user());

            return "Rascunho “{$draft->name}” atualizado com a grade de agora.";
        });
    }

    public function loadDraft(Request $request, WorkSchedule $schedule, WorkScheduleDraft $draft)
    {
        $this->authorizeDraft($request, $schedule, $draft);

        return $this->draftAction($schedule, function () use ($schedule, $draft, $request) {
            $skipped = $this->service->loadDraft($schedule, $draft, $request->user());

            return "Rascunho “{$draft->name}” aberto na grade."
                . ($skipped ? " {$skipped} dia(s) de quem não está mais nesta escala ficaram de fora." : '');
        });
    }

    public function destroyDraft(Request $request, WorkSchedule $schedule, WorkScheduleDraft $draft)
    {
        $this->authorizeDraft($request, $schedule, $draft);

        return $this->draftAction($schedule, function () use ($schedule, $draft) {
            $this->service->deleteDraft($schedule, $draft);

            return "Rascunho “{$draft->name}” excluído. A grade não mudou.";
        });
    }

    /** @param  callable(): string  $action  devolve a mensagem de sucesso */
    private function draftAction(WorkSchedule $schedule, callable $action)
    {
        try {
            $message = $action();
        } catch (WorkScheduleException $e) {
            return redirect()->route('work-schedules.show', $schedule)->with('error', $e->getMessage());
        }

        return redirect()->route('work-schedules.show', $schedule)->with('success', $message);
    }

    /** O setor envia ao RH (23/12/2026): só o RH publica. */
    public function submit(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        $data = $request->validate([
            'justification' => ['nullable', 'string', 'max:2000'],
            'change_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->service->submit($schedule, $request->user(), $data['justification'] ?? null, $data['change_reason'] ?? null);
        } catch (WorkScheduleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('work-schedules.show', $schedule)
            ->with('success', 'Escala enviada ao RH. Ela fica travada até o RH aprovar (aí é publicada) ou devolver.');
    }

    public function recall(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        try {
            $this->service->recall($schedule, $request->user());
        } catch (WorkScheduleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('work-schedules.show', $schedule)
            ->with('success', 'Envio retirado. A escala voltou a ser editável; envie ao RH de novo quando terminar.');
    }

    public function approve(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        try {
            $version = $this->service->approve($schedule, $request->user());
        } catch (WorkScheduleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('work-schedules.show', $schedule)
            ->with('success', "Escala aprovada e publicada (versão {$version->version}).");
    }

    public function sendBack(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        $data = $request->validate(['return_reason' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->service->returnToSector($schedule, $request->user(), $data['return_reason'] ?? null);
        } catch (WorkScheduleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('work-schedules.show', $schedule)
            ->with('success', 'Escala devolvida ao setor, com o motivo. A grade voltou a ser editável para eles.');
    }

    public function version(Request $request, WorkSchedule $schedule, WorkScheduleVersion $version)
    {
        $this->authorizeVersion($request, $schedule, $version);

        // Por semana (segunda a domingo, como o PDF) é o padrão da tela desde 28/12/2026.
        return view('work-schedules.version', $this->versionData($schedule, $version) + [
            'weeks' => $this->weeks($schedule),
            'seesTotals' => ScheduleAccess::seesTotals($request->user(), $schedule->sector),
        ]);
    }

    /**
     * PDF da versão. `formato` (30/12/2026) é um dos ScheduleSheet::FORMATS;
     * sem ele, ou desconhecido, sai o semanal, que é o do mural.
     * `funcionarios[]` tira o PDF só de quem foi escolhido; sem ele, sai todo
     * mundo da versão. Nenhum formato leva total por pessoa: isso fica na tela.
     */
    public function pdf(Request $request, WorkSchedule $schedule, WorkScheduleVersion $version)
    {
        $this->authorizeVersion($request, $schedule, $version);

        return $this->renderPdf($request, $schedule, $this->versionData($schedule, $version), 'v' . $version->version);
    }

    /**
     * Prévia (28/12/2026): a grade gravada no mesmo PDF da versão publicada,
     * antes do envio ao RH ou da aprovação, nos mesmos formatos (`formato`).
     * Abre no navegador, com a tarja de prévia; nada é gravado.
     */
    public function preview(Request $request, WorkSchedule $schedule)
    {
        $this->authorizeSector($request, $schedule);

        $preview = $this->service->preview($schedule);

        return $this->renderPdf(
            $request, $schedule,
            $this->snapshotData($schedule, $preview['snapshot']) + ['version' => null, 'preview' => $preview],
            'previa', inline: true,
        );
    }

    private function renderPdf(Request $request, WorkSchedule $schedule, array $data, string $suffix, bool $inline = false)
    {
        $total = count($data['employees']);
        $only = collect((array) $request->query('funcionarios', []))
            ->filter(fn ($id) => is_scalar($id) && ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        if ($only !== []) {
            $data['employees'] = array_values(array_filter($data['employees'], fn (array $e) => in_array((int) $e['id'], $only, true)));

            if ($data['employees'] === []) {
                return back()->with('error', 'Nenhum dos funcionários escolhidos está nesta escala.');
            }
        }

        $format = $request->query('formato');
        $format = is_string($format) && isset(ScheduleSheet::FORMATS[$format]) ? $format : ScheduleSheet::WEEKLY;

        $data['total'] = $total;
        $data['weeks'] = $this->weeks($schedule);
        $data['format'] = $format;

        $name = sprintf('escala-%s-%s-%s%s%s.pdf',
            str($schedule->sector?->name)->slug(), $schedule->monthStart()->format('Y-m'), $suffix,
            $format === ScheduleSheet::WEEKLY ? '' : '-' . $format,
            count($data['employees']) < $total ? '-parcial' : '');

        // O dompdf guarda o documento inteiro na memória: 60 folhas individuais passam dos 128 MB padrão.
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }

        $pdf = Pdf::loadView('work-schedules.pdf', $data)
            ->setPaper('a4', $format === ScheduleSheet::MONTH ? 'landscape' : 'portrait');
        $this->pdfFooter($pdf, $schedule, $data['version']?->version, $format);

        return $inline ? $pdf->stream($name) : $pdf->download($name);
    }

    /** Rodapé de toda página: de qual escala e versão é a folha. A folha individual vai solta, sem número de página. */
    private function pdfFooter(\Barryvdh\DomPDF\PDF $pdf, WorkSchedule $schedule, ?int $version, string $format): void
    {
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('Carlito');
        $y = $canvas->get_height() - 26;
        $grey = [.35, .29, .31];

        $canvas->page_text(28.3, $y, 'Escala · ' . $schedule->sector?->name . ' · ' . $schedule->monthLabel() . ' · '
            . ($version === null ? 'PRÉVIA' : 'Versão ' . $version), $font, 8, $grey);

        if ($format !== ScheduleSheet::INDIVIDUAL) {
            $canvas->page_text($canvas->get_width() - 88, $y, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, $grey);
        }
    }

    /**
     * Semanas do PDF, de segunda a domingo (a mesma semana das regras, desde
     * 23/12/2026; antes era domingo a sábado), cobrindo o mês. Dia de fora do
     * mês fica null (célula vazia).
     *
     * @return list<list<CarbonImmutable|null>>
     */
    private function weeks(WorkSchedule $schedule): array
    {
        $start = $schedule->monthStart();
        $end = $schedule->monthEnd();
        $day = $start->subDays($start->dayOfWeekIso - 1); // dayOfWeekIso: 1 = segunda
        $weeks = [];

        while ($day->lte($end)) {
            $week = [];
            for ($i = 0; $i < 7; $i++, $day = $day->addDay()) {
                $week[] = $day->month === $start->month ? $day : null;
            }
            $weeks[] = $week;
        }

        return $weeks;
    }

    private function versionData(WorkSchedule $schedule, WorkScheduleVersion $version): array
    {
        $version->load(['publisher:id,name', 'submitter:id,name']);

        return $this->snapshotData($schedule, $version->snapshot) + ['version' => $version];
    }

    private function snapshotData(WorkSchedule $schedule, array $snapshot): array
    {
        $schedule->load('sector');

        $entries = [];
        foreach ($snapshot['entries'] ?? [] as $entry) {
            $entries[$entry['employee_id']][$entry['date']] = $entry;
        }

        $statuses = [];
        foreach ($snapshot['day_status'] ?? [] as $row) {
            $statuses[$row['employee_id']][$row['date']] = $row['status'];
        }

        return [
            'schedule' => $schedule,
            'employees' => $snapshot['employees'] ?? [],
            'entries' => $entries,
            'statuses' => $statuses,
            // Versão até 29/12/2026 não guardava férias e afastamento: saem como folga.
            'hasStatuses' => array_key_exists('day_status', $snapshot),
            'days' => $this->days($schedule),
            'holidays' => Holiday::whereDate('date', '>=', $schedule->monthStart()->toDateString())
                ->whereDate('date', '<=', $schedule->monthEnd()->toDateString())->get()
                ->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => $h->name])->all(),
        ];
    }

    /**
     * Horas, dias de trabalho, folgas e domingos do mês de cada um (só desta escala).
     *
     * @return array<int, array{minutes: int, days: int, offs: int, sundays: int}>
     */
    private function totals(\App\Services\WorkSchedule\ScheduleContext $context, iterable $employees): array
    {
        $totals = [];

        foreach ($employees as $employee) {
            $minutes = [];
            foreach ($context->ownShiftsOf($employee->id) as $shift) {
                $minutes[$shift->date] = $shift->workMinutes;
            }

            $profile = $context->employees[$employee->id] ?? null;
            $totals[$employee->id] = ScheduleSheet::totals(
                $context->monthStart, $minutes, fn (string $date) => $profile?->dayStatus($date),
            );
        }

        return $totals;
    }

    /** @return list<CarbonImmutable> */
    private function days(WorkSchedule $schedule): array
    {
        $days = [];

        for ($day = $schedule->monthStart(); $day->lte($schedule->monthEnd()); $day = $day->addDay()) {
            $days[] = $day;
        }

        return $days;
    }

    /**
     * Os dias do mês vizinho que fecham a primeira e a última semana (segunda a
     * domingo). Janeiro/2027 começa numa sexta: 28 a 31/12 entram na conta da
     * semana de 28/12 a 03/01 e aparecem na grade só para leitura.
     *
     * @return array{0: list<CarbonImmutable>, 1: list<CarbonImmutable>}
     */
    private function edgeDays(WorkSchedule $schedule): array
    {
        $before = [];
        for ($day = $schedule->monthStart()->startOfWeek(CarbonInterface::MONDAY); $day->lt($schedule->monthStart()); $day = $day->addDay()) {
            $before[] = $day;
        }

        $after = [];
        $lastSunday = $schedule->monthEnd()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();
        for ($day = $schedule->monthEnd()->addDay(); $day->lte($lastSunday); $day = $day->addDay()) {
            $after[] = $day;
        }

        return [$before, $after];
    }

    /**
     * O que o funcionário tem nesses dias em qualquer outra escala (de outro
     * setor também): são os mesmos turnos que o ScheduleValidator soma na semana.
     *
     * @param  list<CarbonImmutable>  $before
     * @param  list<CarbonImmutable>  $after
     * @return array<int, array<string, array{code: string, time: string, sector: string, minutes: int}>>
     */
    private function edgeEntries(ScheduleContext $context, $employees, array $before, array $after): array
    {
        $ranges = array_values(array_filter([$before, $after]));
        if ($ranges === []) {
            return [];
        }

        $entries = WorkScheduleEntry::query()
            ->with(['shift:id,code', 'schedule.sector:id,name,work_schedule_break_minutes'])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->where(function ($q) use ($ranges) {
                foreach ($ranges as $range) {
                    $q->orWhere(fn ($r) => $r
                        ->whereDate('date', '>=', $range[0]->toDateString())
                        ->whereDate('date', '<=', end($range)->toDateString()));
                }
            })
            ->get();

        $edge = [];
        foreach ($entries as $entry) {
            $date = $entry->date->toDateString();
            $edge[$entry->employee_id][$date] = [
                'code' => (string) ($entry->shift?->code ?? '✎'),
                'time' => $entry->start_time . ' a ' . $entry->end_time,
                'sector' => (string) ($entry->schedule?->sector?->name ?? ''),
                'minutes' => WorkTime::workMinutes(
                    WorkTime::spanMinutes($entry->start_time, $entry->end_time),
                    $context->ruleLimitsOn($date)->withSectorBreak($entry->schedule?->sector?->work_schedule_break_minutes)->breakMinutes,
                ),
            ];
        }

        return $edge;
    }

    private function month(?string $value): ?CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}$/', $value)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth();
    }

    private function authorizeSector(Request $request, WorkSchedule $schedule): void
    {
        abort_unless(ScheduleAccess::reaches($request->user(), (int) $schedule->sector_id), 403);
    }

    private function authorizeDraft(Request $request, WorkSchedule $schedule, WorkScheduleDraft $draft): void
    {
        $this->authorizeSector($request, $schedule);
        abort_unless((int) $draft->work_schedule_id === (int) $schedule->id, 404);
    }

    private function authorizeVersion(Request $request, WorkSchedule $schedule, WorkScheduleVersion $version): void
    {
        $this->authorizeSector($request, $schedule);
        abort_unless((int) $version->work_schedule_id === (int) $schedule->id, 404);
    }
}

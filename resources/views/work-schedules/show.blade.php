{{--
    A escala de um setor num mês: grade funcionário × dia. Desde 21/12/2026 a
    grade é um quadro de pintar (antes era um select por célula):

    - escolhe-se um turno no "pincel" e clica ou arrasta pelos dias; clicar num
      dia que já tem o turno do pincel o devolve à folga;
    - teclado: setas andam, 1–9 põem o turno N e 0 (ou Delete) a folga;
      Shift+clique preenche do último dia clicado até ali; Ctrl+Z desfaz;
    - "Preencher com padrão" aplica 5x2 ou 12x36 a vários funcionários de uma
      vez (work-schedules.pattern em JSON, que não grava: só devolve os dias);
    - cada linha tem "Repetir a 1ª semana", "Copiar de…" e "Limpar o mês";
    - salvamento automático (work-schedules.save em JSON), que devolve a
      conferência (ScheduleValidator), os totais e o estado da escala.

    Filtros (21/12/2026): por função (cargo, `employees.position`, várias de
    uma vez) e por modalidade (5x2/12x36). Só escondem linhas, no navegador;
    nada muda na escala. O rodapé conta só quem está visível, "marcar todos" e
    o padrão em lote alcançam só os visíveis, e o filtro fica guardado no
    navegador por setor (localStorage).
    Busca por nome ou matrícula (28/12/2026): campo digitado (#ws-f-text), sem
    acento e sem caixa, cada palavra no nome ou na matrícula (data-search da
    linha); soma com os outros filtros e não fica guardada.

    Visualizar, largura e rolagem (28/12/2026): "Visualizar" (no alto e no fim
    da tela, data-ws-view) abre a versão publicada mais recente numa nova
    guia. A célula ficou mais estreita e há o modo "Siglas" (#ws-density,
    .ws-compact, .ws-k; guardado em localStorage 'ws-density'). A grade não
    rola mais na vertical (a roda do mouse rola a página): o cabeçalho desce
    junto abaixo da barra do Lara (--ws-head-y, lido de --split-top) e o rodapé
    fica preso embaixo da tela (--ws-foot-y), pelo JS de rolagem.

    Compensação (21/12/2026): o pincel "Compensação" marca o dia de trabalho
    com um ajuste da saída (+6 min, −24 min...) sem cadastrar turno especial.
    Na grade o valor do dia vira "id@ajuste" ("12@6"); o WorkScheduleService
    grava o ajuste em compensation_minutes e a saída já ajustada em end_time.
    "Limpar a escala (N)" põe folga no mês inteiro de quem está marcado na
    caixa ao lado do nome (dá para desfazer).

    Método manual (22/12/2026): "Digitar horários" (na barra e no ⋯ da linha)
    abre a folha #ws-sheet de um funcionário, um dia por linha com entrada e
    saída (digitou a entrada, sugere a saída: turno do setor com essa entrada,
    senão limite do dia + intervalo no 5x2 ou 12h no 12x36). O dia completo vira "07:00-16:24" na grade (sem turno; ✎ no canto),
    entra no desfazer e no salvamento automático. O intervalo sai sozinho. As
    contas da folha (minutesOf, mesma régua do WorkTime) são prévia; quem
    decide é a conferência do servidor. Sem turno cadastrado a grade já é
    editável.

    Semana que atravessa o mês (21/12/2026): a semana é de segunda a domingo,
    então a grade mostra antes do dia 1 e depois do último dia, só para
    leitura, os dias do mês vizinho que fecham essas semanas (janeiro/2027: 28
    a 31/12), com o que o funcionário tem em qualquer escala. São os mesmos
    dias que o ScheduleValidator soma nas horas e folgas da semana. Essas
    células não têm data-e/data-d: o pincel e o teclado não as alcançam.

    Horário e semana na grade (22/12/2026): a célula mostra entrada em cima e
    saída embaixo em letra miúda (.ws-t; a cor diz o turno, a sigla fica no
    title; o dia digitado ganha um ✎ pequeno no canto). Depois de cada
    domingo, a coluna "Sem." (.ws-wk, data-week="func|segunda") soma a semana
    de segunda a domingo com o mês vizinho; vermelha no 5x2 acima do limite
    semanal. É prévia (drawWeeks, mesma régua do minutesOf): decide a
    conferência.

    Folga e bloqueios na folha (22/12/2026): a folga aparece escrita na grade
    (.ws-off) e tem botão próprio na folha (data-off, "Folga nesses dias"). A
    folha mostra no alto os bloqueios e avisos da conferência daquele
    funcionário (#ws-sheet-issues, evento ws:validated) e marca o dia.

    Aprovação do RH (23/12/2026): o setor não publica; "Enviar ao RH"
    (work-schedules.submit) põe a escala em pending e a grade vira só leitura
    ($canEdit falso no controller) para todos. Quem tem
    funcionarios.escala.aprovar vê o cartão #ws-review (aprovar = publicar a
    versão; devolver pede motivo). Quem enviou pode "Retirar o envio". A
    devolução aparece no alto (#ws-returned-note) até o próximo envio.

    Rascunhos e prévia (28/12/2026): "Rascunhos" (partials/drafts) guarda
    cópias da grade com nome (work-schedules.drafts.*); a grade em uso continua
    sendo a do salvamento automático. "Prévia em PDF" (data-ws-preview) abre a
    grade gravada num dos formatos do PDF (partials/preview-picker), sem publicar. Os dois esperam o salvamento
    terminar (whenSaved).

    Folgas: no 5x2, a menos bloqueia e a mais só avisa (29/12/2026) — a folha
    conta as folgas a mais como a WeeklyRestMaxRule (prévia): semana sem nenhum
    dia marcado não conta, nem feriado e folga concedida (B.restFree).

    Coluna Mês (total por pessoa): só o coordenador do setor e o RH
    (ScheduleAccess::seesTotals, 30/12/2026); para os demais $totals é null.

    Dias fora do contrato não se pintam; férias e afastamento se pintam (só
    avisam), mas os preenchimentos em lote os deixam de folga.
--}}
@php
    use App\Models\Employee;
    use App\Services\WorkSchedule\EmployeeProfile;
    use App\Services\WorkSchedule\Fmt;
    use App\Services\WorkSchedule\WorkTime;
    use App\Models\WorkSchedule\WorkSchedule;
    use Carbon\CarbonImmutable;

    $weekdays = ['', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
    $weekdayNames = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];
    // Semana recolhível (28/12/2026): toda célula de dia leva data-wk = a segunda da semana dela.
    $wkOf = fn (CarbonImmutable $day) => $day->subDays($day->dayOfWeekIso - 1)->toDateString();
    // Domingo do mês com a ordem ("1º Dom", "2º Dom"...): a regra dos 2 domingos de folga conta assim.
    $dayLabel = fn (CarbonImmutable $day) => $day->dayOfWeekIso === 7
        ? '<span class="ws-nth">' . (intdiv($day->day - 1, 7) + 1) . 'º</span> Dom'
        : e($weekdays[$day->dayOfWeekIso]);
    $statusKind = WorkSchedule::STATUS_KINDS;
    $flags = $result->cellFlags();
    $names = $employees->mapWithKeys(fn ($e) => [$e->id => $e->name])->all();
    $editable = $canEdit; // sem turno cadastrado ainda dá para digitar os horários (método manual)
    $today = now()->toDateString();
    $hues = [215, 150, 30, 275, 190, 335, 95, 55];

    // Turnos: cor pela ordem; número do atalho só para os ativos.
    $shiftData = [];
    $brushNumber = 0;
    foreach ($shifts->values() as $index => $shift) {
        $shiftData[(string) $shift->id] = [
            'id' => (string) $shift->id,
            'code' => $shift->code,
            'name' => $shift->name,
            'time' => $shift->start_time . '–' . $shift->end_time,
            'start' => $shift->start_time,
            'end' => $shift->end_time,
            'minutes' => WorkTime::workMinutes($shift->spanMinutes(), $limits->breakMinutes),
            'hue' => $hues[$index % count($hues)],
            'active' => (bool) $shift->active,
            'key' => $shift->active && $brushNumber < 9 ? (string) ++$brushNumber : null,
        ];
    }

    // O que cada dia é para cada funcionário: turno, ausência do RH, fora do contrato.
    $grid = [];
    $absent = [];
    $outside = [];
    foreach ($employees as $employee) {
        $profile = EmployeeProfile::fromEmployee($employee);
        foreach ($days as $day) {
            $date = $day->toDateString();
            $entry = $entries[$employee->id][$date] ?? null;
            // "12" ou "12@6" (dia de compensação: a saída andou 6 minutos), ou
            // "07:00-16:24" (horário digitado, sem turno: método manual).
            $grid[$employee->id][$date] = match (true) {
                $entry === null => '',
                (bool) $entry->work_shift_id => $entry->work_shift_id . ($entry->compensation_minutes ? '@' . $entry->compensation_minutes : ''),
                default => $entry->start_time . '-' . $entry->end_time,
            };
            if ($reason = $profile->notEmployedReason($date)) {
                $outside[$employee->id][$date] = $reason;
            } elseif ($absence = $profile->absenceOn($date)) {
                $absent[$employee->id][$date] = $absence['label'];
            }
        }
    }

    // Filtros: funções e modalidades presentes, com quantos de cada.
    $positionOf = fn ($e) => trim((string) $e->position);
    $positionCounts = $employees->countBy($positionOf)->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
    if ($positionCounts->has('')) {
        $positionCounts = $positionCounts->except('')->put('', $positionCounts['']); // "Sem função" por último
    }
    $modelCounts = $employees->countBy(fn ($e) => (string) $e->work_model);

    // "+6", "−24", "+1h30": o selo do dia de compensação.
    $compLabel = function (int $minutes): string {
        $sign = $minutes > 0 ? '+' : '−';
        $abs = abs($minutes);
        return $sign . ($abs < 60 ? $abs : Fmt::hours($abs));
    };

    // Entrada em cima, saída embaixo, em letra miúda: a cor do turno continua
    // dizendo qual é; a sigla fica no title (22/12/2026).
    // .ws-k é a sigla do modo "Siglas" (✎ no digitado, • no mês vizinho).
    $timesHtml = fn (?string $start, ?string $end, string $code = '•') => $start && $end
        ? '<span class="ws-t"><span>' . e($start) . '</span><span>' . e($end) . '</span></span><span class="ws-k">' . e($code) . '</span>'
        : '';

    // Dias do mês vizinho que fecham a 1ª e a última semana (segunda a domingo):
    // só leitura, para ver o que entra na conta da semana que atravessa o mês.
    $edgeWeek = function (CarbonImmutable $day) {
        $monday = $day->startOfWeek(\Carbon\CarbonInterface::MONDAY);
        return $monday->format('d/m') . ' a ' . $monday->addDays(6)->format('d/m');
    };
    $edgeTh = function (CarbonImmutable $day) use ($weekdays, $weekdayNames, $edgeWeek, $wkOf) {
        return '<th class="ws-edge" data-wk="' . $wkOf($day) . '" title="' . e($day->format('d/m') . ' · ' . $weekdayNames[$day->dayOfWeekIso] . ' · escala de ' . $day->locale('pt_BR')->translatedFormat('F') . ' (só leitura): conta na semana de ' . $edgeWeek($day)) . '">'
            . '<span class="ws-day"><b>' . $day->format('d') . '</b>' . e($weekdays[$day->dayOfWeekIso]) . '</span></th>';
    };
    $edgeTd = function (int $employeeId, CarbonImmutable $day) use ($edgeEntries, $edgeWeek, $timesHtml, $wkOf) {
        $date = $day->toDateString();
        $entry = $edgeEntries[$employeeId][$date] ?? null;
        $month = $day->locale('pt_BR')->translatedFormat('F');
        $title = $entry
            ? $day->format('d/m') . ' · ' . $entry['time'] . ' (' . Fmt::hours($entry['minutes']) . ') · escala de ' . $month . ($entry['sector'] !== '' ? ' · ' . $entry['sector'] : '') . ' · conta na semana de ' . $edgeWeek($day)
            : $day->format('d/m') . ' · nada na escala de ' . $month;
        return '<td class="ws-edge" data-wk="' . $wkOf($day) . '"><div class="ws-c is-edge' . ($entry ? ' is-edge-work' : '') . '" title="' . e($title) . '">' . ($entry ? $timesHtml(...explode(' a ', $entry['time'])) : '') . '</div></td>';
    };
    $edgeCount = count($edgeBefore) + count($edgeAfter);

    // "Visualizar" (28/12/2026): a versão publicada mais recente, numa nova guia.
    $latestVersion = $versions->first();
    $viewUrl = $latestVersion ? route('work-schedules.versions.show', [$schedule, $latestVersion]) : null;
    // Publicada e sem mudança: a prévia seria igual à versão.
    $canPreview = $employees->isNotEmpty() && $schedule->status !== WorkSchedule::STATUS_PUBLISHED;
    $viewTitle = $latestVersion ? 'Abre a versão publicada ' . $latestVersion->version . ' numa nova guia (de lá sai o PDF)' : null;

    // Total da semana (segunda a domingo), numa coluna depois de cada domingo.
    // Soma o mês vizinho na 1ª e na última semana; o JS refaz a cada mudança.
    $weekCount = collect($days)->concat($edgeAfter)->filter(fn ($d) => $d->dayOfWeekIso === 7)->count();
    $dayMinutes = function (int $employeeId, CarbonImmutable $day) use ($entries, $edgeEntries, $limits): int {
        $date = $day->toDateString();
        if (isset($edgeEntries[$employeeId][$date])) {
            return $edgeEntries[$employeeId][$date]['minutes'];
        }
        $entry = $entries[$employeeId][$date] ?? null;
        return $entry ? WorkTime::workMinutes(WorkTime::spanMinutes($entry->start_time, $entry->end_time), $limits->breakMinutes) : 0;
    };
    // O cabeçalho "Sem." recolhe/abre os 7 dias da semana (o total continua à vista).
    $weekTh = function (CarbonImmutable $sunday) {
        $monday = $sunday->subDays(6);
        $range = $monday->format('d/m') . ' a ' . $sunday->format('d/m');
        return '<th class="ws-wk" data-wk-head="' . $monday->toDateString() . '">'
            . '<button type="button" class="ws-wk-toggle" data-wk-toggle="' . $monday->toDateString() . '" aria-expanded="true"'
            . ' title="' . e('Total da semana de ' . $range . ' (segunda a domingo). Clique para recolher ou abrir os dias dela.') . '"'
            . ' aria-label="' . e('Recolher ou abrir a semana de ' . $range) . '">'
            . '<span class="ws-day"><b>Sem. <span class="ws-wk-arrow" aria-hidden="true">‹</span></b>' . $monday->format('d') . '–' . $sunday->format('d') . '</span></button></th>';
    };
    $weekTd = function ($employee, CarbonImmutable $sunday) use ($dayMinutes, $limits) {
        $monday = $sunday->subDays(6);
        $minutes = 0;
        for ($d = $monday; $d <= $sunday; $d = $d->addDay()) {
            $minutes += $dayMinutes($employee->id, $d);
        }
        $over = $employee->work_model === Employee::MODEL_5X2 && $minutes > $limits->weeklyMinutes;
        return '<td class="ws-wk' . ($over ? ' is-over' : '') . '" data-week="' . $employee->id . '|' . $monday->toDateString() . '"'
            . ' title="' . e('Semana de ' . $monday->format('d/m') . ' a ' . $sunday->format('d/m') . ': ' . Fmt::hours($minutes)) . '">' . e($minutes ? Fmt::hours($minutes) : '—') . '</td>';
    };

    $boot = [
        'saveUrl' => route('work-schedules.save', $schedule),
        'patternUrl' => route('work-schedules.pattern', $schedule),
        'names' => (object) $names,
        'models' => (object) $employees->mapWithKeys(fn ($e) => [$e->id => $e->work_model])->all(),
        // Quem tem a compensação só na ficha (a do setor já está no dailyCap).
        'compensates' => (object) $employees->filter(fn ($e) => $e->work_schedule_compensation)->mapWithKeys(fn ($e) => [$e->id => true])->all(),
        'days' => array_map(fn ($d) => $d->toDateString(), $days),
        'shifts' => (object) $shiftData,
        'grid' => (object) array_map(fn ($row) => (object) $row, $grid),
        'absent' => (object) $absent,
        'outside' => (object) $outside,
        'status' => $schedule->status,
        'result' => $result->toArray(),
        'compMax' => \App\Services\WorkSchedule\WorkScheduleService::COMPENSATION_INPUT_MAX,
        // Para a folha "Digitar horários" estimar na hora (quem decide é a conferência do servidor).
        'limits' => [
            'break' => $limits->breakMinutes,
            'daily' => $limits->dailyMinutes,
            'dailyCap' => $limits->dailyCap((bool) $schedule->sector?->work_schedule_compensation),
            'compCap' => $limits->dailyCap(true),
            'shift12x36' => \App\Services\WorkSchedule\Limits::SHIFT_MAX_12X36,
            'weekly' => $limits->weeklyMinutes,
            'rest' => $limits->restDaysPerWeek,
        ],
        'restFree' => (object) $restFree,
        'edge' => (object) array_map(fn ($row) => (object) array_map(fn ($x) => $x['minutes'], $row), $edgeEntries),
        'weeks' => collect($edgeBefore)->concat($days)->concat($edgeAfter)
            ->map(fn ($d) => $d->toDateString())->chunk(7)->map(fn ($w) => $w->values())->values(),
        'monthNames' => [
            'before' => $edgeBefore ? $edgeBefore[0]->locale('pt_BR')->translatedFormat('F') : '',
            'after' => $edgeAfter ? $edgeAfter[0]->locale('pt_BR')->translatedFormat('F') : '',
        ],
    ];
@endphp

<x-app-layout :bootstrap-grid="false">
    <style>
        /* Rolagem (28/12/2026): a grade não rola na vertical (a roda do mouse rola a página);
           só na horizontal. O cabeçalho e o rodapé acompanham a página pelo JS (--ws-head-y, --ws-foot-y). */
        .ws-wrap { overflow-x: auto; overflow-y: hidden; }
        .ws-grid { border-collapse: separate; border-spacing: 0; font-size: 13px; }
        .ws-grid th, .ws-grid td { white-space: nowrap; padding: 2px 1px; background: rgb(var(--surface)); }
        .ws-grid thead th { position: relative; z-index: 2; transform: translateY(var(--ws-head-y, 0px)); border-bottom: 1px solid rgb(var(--line)); padding-top: 8px; padding-bottom: 6px; }
        .ws-grid tfoot td { position: relative; z-index: 2; transform: translateY(var(--ws-foot-y, 0px)); border-top: 1px solid rgb(var(--line)); padding-top: 6px; padding-bottom: 6px; }
        .ws-wrap.is-head-moved thead th { box-shadow: 0 3px 6px -3px rgb(0 0 0 / .18); }
        .ws-grid .ws-name { position: sticky; left: 0; z-index: 1; min-width: 11rem; max-width: 14rem; padding: 4px 8px 4px 12px; border-right: 1px solid rgb(var(--line)); }
        .ws-grid .ws-total { position: sticky; right: 0; z-index: 1; padding: 4px 10px; border-left: 1px solid rgb(var(--line)); text-align: right; }
        .ws-grid thead .ws-name, .ws-grid thead .ws-total, .ws-grid tfoot .ws-name, .ws-grid tfoot .ws-total { z-index: 3; }
        .ws-grid tbody tr:hover > td { background: rgb(var(--subtle)); }
        .ws-grid .ws-weekend { background: rgb(var(--subtle)); }
        .ws-grid .ws-holiday { background: rgb(var(--warn-soft)); }
        .ws-grid .ws-week { padding-left: 4px; }
        .ws-grid .ws-edge { opacity: .6; }
        .ws-grid th.ws-edge + th:not(.ws-edge), .ws-grid td.ws-edge + td:not(.ws-edge) { padding-left: 6px; }
        .ws-c.is-edge { cursor: default !important; transform: none !important; }
        .ws-off { font-size: 9px; font-weight: 600; letter-spacing: .01em; color: rgb(var(--ink-3)); text-transform: lowercase; }
        .ws-t { display: grid; font-size: 9.5px; line-height: 1.1; font-weight: 600; letter-spacing: -.03em; font-variant-numeric: tabular-nums; }
        /* Modo "Siglas" (28/12/2026): a célula mostra só a sigla do turno e fica estreita. */
        .ws-k { display: none; }
        .ws-compact .ws-t, .ws-compact .ws-off { display: none; }
        .ws-compact .ws-k { display: block; font-size: 11px; font-weight: 800; letter-spacing: 0; }
        .ws-compact .ws-c { width: 1.55rem; }
        .ws-compact .ws-c.is-manual::before { display: none; }
        .ws-compact .ws-c.is-manual .ws-k { font-size: 12px; }
        .ws-c.is-manual::before { content: '✎'; position: absolute; top: -1px; left: 2px; font-size: 8px; line-height: 1; color: rgb(var(--ink-3)); }
        .ws-grid .ws-wk { padding: 2px 4px; text-align: center; font-size: 10.5px; font-weight: 700; color: rgb(var(--ink-3)); font-variant-numeric: tabular-nums;
                          background: rgb(var(--subtle)); border-left: 1px solid rgb(var(--line)); border-right: 1px solid rgb(var(--line)); }
        .ws-grid tbody tr:hover > td.ws-wk { background: rgb(var(--line)); }
        .ws-grid td.ws-wk.is-over { color: rgb(var(--danger)); }
        .ws-grid th.ws-wk .ws-day b { font-size: 11px; color: rgb(var(--ink-2)); }
        /* Semana recolhível (28/12/2026): o "Sem." é o botão; recolhida, a coluna fica grená e os 7 dias somem. */
        .ws-wk-toggle { display: block; width: 100%; border-radius: .5rem; padding: 2px 2px; cursor: pointer; }
        .ws-wk-toggle:hover { background: rgb(var(--line)); }
        .ws-wk-toggle:focus-visible { outline: 3px solid rgb(var(--grena)); outline-offset: 1px; }
        .ws-wk-arrow { display: inline-block; font-weight: 800; transition: transform .12s; }
        .ws-grid th.ws-wk.is-collapsed { background: rgb(var(--grena-tint)); }
        .ws-grid th.ws-wk.is-collapsed .ws-day, .ws-grid th.ws-wk.is-collapsed .ws-day b { color: rgb(var(--grena-ink)); }
        .ws-grid th.ws-wk.is-collapsed .ws-wk-arrow { transform: rotate(180deg); }
        .ws-grid td.ws-wk.is-collapsed { box-shadow: inset 3px 0 0 rgb(var(--grena)); }
        .ws-nth { color: rgb(var(--grena-ink)); }
        .ws-c.is-edge-work { border: 1px solid rgb(var(--line-strong)); background: rgb(var(--subtle)); color: rgb(var(--ink-2)); }
        .ws-day { display: grid; line-height: 1.15; text-align: center; font-size: 11px; color: rgb(var(--ink-3)); font-weight: 700; }
        .ws-day b { font-size: 13px; color: rgb(var(--ink)); justify-self: center; }
        .ws-day.is-today b { color: #fff; background: rgb(var(--grena)); border-radius: 9999px; padding: 0 5px; }
        .ws-day .ws-hol { width: 6px; height: 6px; border-radius: 9999px; background: rgb(var(--warn)); margin: 2px auto 0; }
        .ws-day .ws-hol.is-granted { background: rgb(var(--ok)); }

        .ws-c { width: 2.05rem; height: 2rem; display: grid; place-items: center; border-radius: .5rem; font-size: 12px; font-weight: 800;
                letter-spacing: .02em; border: 1px dashed rgb(var(--line-strong)); color: rgb(var(--ink-3)); user-select: none; transition: background .08s, transform .08s; }
        .ws-c { position: relative; scroll-margin: 9rem 5rem 4rem 12rem; } /* setas: a célula não some sob a barra, o cabeçalho, o nome ou o rodapé */
        .ws-c[data-comp]::after { content: attr(data-comp); position: absolute; top: -7px; right: -7px; z-index: 1; padding: 1px 3px; border-radius: 9999px;
                font-size: 9px; line-height: 1.1; font-weight: 800; letter-spacing: 0; background: rgb(var(--grena)); color: #fff; box-shadow: 0 0 0 2px rgb(var(--surface)); }
        .ws-editable .ws-c { cursor: pointer; touch-action: manipulation; }
        .ws-editable .ws-c:hover { transform: scale(1.07); }
        .ws-c:focus { outline: none; }
        .ws-c:focus-visible { outline: 3px solid rgb(var(--grena)); outline-offset: 1px; }
        .ws-c.is-work { border: 1px solid hsl(var(--h) 45% 72%); background: hsl(var(--h) 85% 92%); color: hsl(var(--h) 60% 26%); }
        .ws-c.is-manual { border: 1px solid rgb(var(--ink-3)); background: rgb(var(--surface)); color: rgb(var(--ink)); font-size: 14px; }
        .dark .ws-c.is-work { border-color: hsl(var(--h) 35% 38%); background: hsl(var(--h) 35% 24%); color: hsl(var(--h) 85% 85%); }
        .dark .ws-c.is-manual { border-color: rgb(var(--ink-3)); background: rgb(var(--surface)); color: rgb(var(--ink)); }
        .ws-c.is-outside { border: 0; cursor: not-allowed !important; transform: none !important;
                background: repeating-linear-gradient(45deg, rgb(var(--line)), rgb(var(--line)) 3px, transparent 3px, transparent 7px); }
        .ws-c.is-absent { box-shadow: inset 0 -4px 0 rgb(var(--warn)); }
        .ws-c.is-block { outline: 2px solid rgb(var(--danger)); outline-offset: 1px; }
        .ws-c.is-warn { outline: 2px solid rgb(var(--warn)); outline-offset: 1px; }
        .ws-c.is-pulse { animation: ws-pulse 1.2s ease-out 2; }
        @keyframes ws-pulse { 0% { box-shadow: 0 0 0 0 rgb(var(--grena) / .7); } 100% { box-shadow: 0 0 0 12px rgb(var(--grena) / 0); } }

        .ws-chip { display: inline-flex; align-items: center; gap: .5rem; padding: .3rem .75rem .3rem .35rem; border-radius: 9999px; border: 1px solid rgb(var(--line-strong));
                   background: rgb(var(--surface)); font-size: 13px; color: rgb(var(--ink-2)); cursor: pointer; transition: box-shadow .1s, border-color .1s; }
        .ws-chip:hover { border-color: rgb(var(--ink-3)); }
        .ws-chip[aria-pressed="true"] { border-color: rgb(var(--grena)); box-shadow: 0 0 0 3px rgb(var(--grena-tint)); color: rgb(var(--ink)); }
        .ws-chip .ws-c { width: 2rem; height: 1.7rem; cursor: inherit; }
        .ws-chip kbd { font: 700 10px/1 ui-monospace, monospace; color: rgb(var(--ink-3)); border: 1px solid rgb(var(--line-strong)); border-radius: 4px; padding: 2px 4px; }

        .ws-seg { display: inline-flex; border: 1px solid rgb(var(--line-strong)); border-radius: 9999px; overflow: hidden; background: rgb(var(--surface)); }
        .ws-seg button { padding: .3rem .75rem; font-size: 13px; font-weight: 700; color: rgb(var(--ink-2)); }
        .ws-seg button + button { border-left: 1px solid rgb(var(--line-strong)); }
        .ws-seg button[aria-pressed="true"] { background: rgb(var(--grena)); color: #fff; }
        .ws-seg button:disabled { opacity: .45; cursor: not-allowed; }

        .ws-sheet { width: min(46rem, calc(100vw - 1.5rem)); max-height: calc(100vh - 2rem); padding: 0; border: 1px solid rgb(var(--line)); border-radius: 1.25rem;
                    background: rgb(var(--surface)); color: rgb(var(--ink)); box-shadow: var(--shadow-pop); }
        .ws-sheet[open] { display: flex; flex-direction: column; }
        .ws-sheet::backdrop { background: rgb(0 0 0 / .45); }
        .ws-sheet table { border-collapse: separate; border-spacing: 0; width: 100%; font-size: 13px; }
        .ws-sheet thead th { position: sticky; top: 0; z-index: 1; background: rgb(var(--surface)); border-bottom: 1px solid rgb(var(--line)); padding: 6px 8px; text-align: left; font-size: 11px; color: rgb(var(--ink-3)); }
        .ws-sheet tbody td, .ws-sheet tbody th { padding: 3px 8px; border-bottom: 1px solid rgb(var(--line) / .6); text-align: left; font-weight: 400; }
        .ws-sheet tr.is-weekend > * { background: rgb(var(--subtle)); }
        .ws-sheet tr.is-off { color: rgb(var(--ink-3)); }
        .ws-sheet tr.ws-week-sum > td { background: rgb(var(--subtle)); font-size: 12px; font-weight: 700; color: rgb(var(--ink-2)); padding: 6px 8px; border-bottom: 2px solid rgb(var(--line)); }
        .ws-sheet input[type="time"] { height: 2rem; border-radius: .6rem; border: 1px solid rgb(var(--line-strong)); background: rgb(var(--surface)); padding: 0 .4rem;
                    font: 600 13px/1 ui-monospace, monospace; color: rgb(var(--ink)); }
        .ws-sheet input[type="time"]:disabled { opacity: .45; }
        .ws-sheet input[type="time"].is-suggested { color: rgb(var(--ink-3)); font-style: italic; border-style: dashed; }
        .ws-sheet .is-bad { color: rgb(var(--danger)); font-weight: 700; }
        .ws-sheet .is-many { color: rgb(var(--warn)); font-weight: 700; }
        .ws-sheet .is-ok { color: rgb(var(--ok)); font-weight: 700; }
        .ws-sheet tr.is-blocked > th { box-shadow: inset 3px 0 0 rgb(var(--danger)); }
        .ws-sheet tr.is-warned > th { box-shadow: inset 3px 0 0 rgb(var(--warn)); }
        .ws-sheet .ws-iss { color: rgb(var(--danger)); font-weight: 700; }
        .ws-sheet .ws-iss.is-warn { color: rgb(var(--warn)); }
        .ws-sheet .ws-off-btn { height: 1.75rem; padding: 0 .6rem; border-radius: 9999px; border: 1px solid rgb(var(--line-strong)); font-size: 12px; font-weight: 700; color: rgb(var(--ink-2)); background: rgb(var(--surface)); }
        .ws-sheet .ws-off-btn:hover:not(:disabled) { border-color: rgb(var(--ink-3)); }
        .ws-sheet .ws-off-btn[aria-pressed="true"] { background: rgb(var(--subtle)); color: rgb(var(--ink)); border-color: rgb(var(--ink-3)); }
        .ws-sheet .ws-off-btn:disabled { opacity: .35; }
        .ws-sheet .ws-off-pill { display: inline-block; padding: 1px 8px; border-radius: 9999px; background: rgb(var(--subtle)); border: 1px solid rgb(var(--line-strong)); font-size: 11px; font-weight: 700; color: rgb(var(--ink-2)); }
        #ws-sheet-issues li { cursor: pointer; }
        #ws-sheet-issues li:hover { text-decoration: underline; }
        .ws-sheet .ws-nav { width: 2.25rem; height: 2.25rem; border-radius: 9999px; display: grid; place-items: center; font-size: 1.25rem; color: rgb(var(--ink-2)); }
        .ws-sheet .ws-nav:hover:not(:disabled) { background: rgb(var(--subtle)); }
        .ws-sheet .ws-nav:disabled { opacity: .3; }
        .ws-menu { position: fixed; z-index: 50; min-width: 15rem; border-radius: 1rem; border: 1px solid rgb(var(--line)); background: rgb(var(--surface)); box-shadow: var(--shadow-pop); padding: .4rem; }
        .ws-menu button { display: block; width: 100%; text-align: left; padding: .5rem .75rem; border-radius: .6rem; font-size: 13px; color: rgb(var(--ink)); }
        .ws-menu button:hover { background: rgb(var(--subtle)); }
        .ws-menu select { width: 100%; font-size: 13px; color: rgb(var(--ink)); }
        .ws-save { display: inline-flex; align-items: center; gap: .45rem; font-size: 13px; color: rgb(var(--ink-3)); }
        .ws-save::before { content: ''; width: 8px; height: 8px; border-radius: 9999px; background: rgb(var(--ok)); }
        .ws-save[data-state="dirty"]::before, .ws-save[data-state="saving"]::before { background: rgb(var(--warn)); }
        .ws-save[data-state="error"] { color: rgb(var(--danger)); cursor: pointer; font-weight: 700; }
        .ws-save[data-state="error"]::before { background: rgb(var(--danger)); }
        .ws-dd { position: relative; }
        .ws-dd > summary { list-style: none; }
        .ws-dd > summary::-webkit-details-marker { display: none; }
        .ws-dd[open] > summary { border-color: rgb(var(--grena)); box-shadow: 0 0 0 3px rgb(var(--grena-tint)); }
        .ws-dd.is-on > summary { border-color: rgb(var(--grena)); color: rgb(var(--ink)); font-weight: 700; }
        .ws-dd-panel { position: absolute; z-index: 40; top: calc(100% + .4rem); left: 0; min-width: 16rem; max-width: 22rem; border-radius: 1rem; border: 1px solid rgb(var(--line));
                       background: rgb(var(--surface)); box-shadow: var(--shadow-pop); padding: .5rem; }
        .ws-dd-panel label { display: flex; align-items: center; gap: .6rem; padding: .4rem .55rem; border-radius: .6rem; font-size: 13px; color: rgb(var(--ink)); cursor: pointer; }
        .ws-dd-panel label:hover { background: rgb(var(--subtle)); }
        .ws-dd-panel .ws-dd-list { max-height: 16rem; overflow: auto; }
        .ws-count { margin-left: auto; font-size: 12px; color: rgb(var(--ink-3)); font-variant-numeric: tabular-nums; }
        .ws-tag { display: inline-flex; align-items: center; gap: .3rem; padding: .15rem .3rem .15rem .6rem; border-radius: 9999px; background: rgb(var(--grena-tint)); color: rgb(var(--grena-ink)); font-size: 12.5px; font-weight: 700; }
        .ws-tag button { display: grid; place-items: center; width: 1.2rem; height: 1.2rem; border-radius: 9999px; }
        .ws-tag button:hover { background: rgb(var(--grena) / .15); }
        .ws-issue { cursor: pointer; border-radius: .6rem; padding: .35rem .6rem; margin: 0 -.6rem; }
        .ws-issue:hover { background: rgb(var(--subtle)); }
    </style>

    <x-page wide>
        <x-page-title :title="'Escala — ' . $schedule->sector->name" :back="route('work-schedules.index', ['mes' => $schedule->monthStart()->format('Y-m')])">
            {{ $schedule->monthLabel() }} ·
            <span id="ws-status">
                @foreach ($statusKind as $value => $kind)
                    <span data-status="{{ $value }}" @if ($schedule->status !== $value) hidden @endif><x-pill :kind="$kind">{{ WorkSchedule::STATUSES[$value] ?? $value }}</x-pill></span>
                @endforeach
            </span>
            @if ($schedule->sector->work_schedule_compensation)
                <x-pill kind="info" title="O dia pode passar do limite até {{ Fmt::hours($limits->dailyCap(true)) }}; a semana continua em {{ Fmt::hours($limits->weeklyMinutes) }}.">Compensação semanal</x-pill>
            @endif
            @if ($schedule->sector->work_schedule_daily_minutes || $schedule->sector->work_schedule_weekly_minutes)
                <x-pill kind="info" title="Este setor tem limite de horas próprio (Regras da Escala), menor que o da regra.">Limite {{ Fmt::hours($limits->dailyMinutes) }} por dia, {{ Fmt::hours($limits->weeklyMinutes) }} na semana</x-pill>
            @endif
            @if ($schedule->sector->work_schedule_break_minutes)
                <x-pill kind="info" title="Este setor tem intervalo próprio (Regras da Escala): a escala desconta {{ Fmt::hours($limits->breakMinutes) }} nos dias acima de 6 horas.">Intervalo {{ Fmt::hours($limits->breakMinutes) }}</x-pill>
            @endif
            @if ($schedule->current_version > 0)
                <span class="text-sm text-ink-3">· versão publicada: {{ $schedule->current_version }}</span>
            @endif
            @if ($canEdit || $latestVersion || $canPreview)
                <x-slot:actions>
                    @if ($canPreview)
                        @include('work-schedules.partials.preview-picker', ['place' => 'top'])
                    @endif
                    @if ($latestVersion)
                        <x-secondary-button-a :href="$viewUrl" target="_blank" rel="noopener" :title="$viewTitle" data-ws-view="top"><x-icon name="eye" /> Visualizar</x-secondary-button-a>
                    @endif
                    @if ($canEdit && $employees->isNotEmpty())
                        @include('work-schedules.partials.drafts')
                    @endif
                    @if ($canEdit)
                        <x-secondary-button-a href="{{ route('work-schedules.shifts.index', ['sector_id' => $schedule->sector_id, 'voltar' => route('work-schedules.show', $schedule, false)]) }}"><x-icon name="clock" /> Turnos do setor</x-secondary-button-a>
                    @endif
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')

        @if ($schedule->isPending())
            <div class="rounded-card border border-grena/30 bg-grena-tint p-4 text-sm text-grena-ink sm:px-5" id="ws-pending-note">
                <strong>Com o RH para aprovação</strong> desde {{ $schedule->submitted_at?->format('d/m/Y H:i') }}, enviada por {{ $schedule->submitter?->name ?? '—' }}.
                A grade fica travada até o RH aprovar (aí a escala é publicada) ou devolver.
                @if ($canPublish && !$canApprove)
                    Para mexer antes disso, use <strong>Retirar o envio</strong>, mais abaixo.
                @endif
            </div>
        @elseif ($schedule->isReturned())
            <div class="rounded-card border border-danger/30 bg-danger-soft p-4 text-sm text-ink sm:px-5" id="ws-returned-note">
                <strong class="text-danger">Devolvida pelo RH</strong>
                em {{ $schedule->returned_at?->format('d/m/Y H:i') }} por {{ $schedule->returner?->name ?? '—' }}:
                <span class="whitespace-pre-line">{{ $schedule->return_reason }}</span>
                <span class="block text-ink-2">Corrija e envie ao RH de novo.</span>
            </div>
        @endif

        @if ($shifts->isEmpty())
            <x-empty-state icon="clock">
                Este setor ainda não tem turnos. Cadastre a entrada e a saída de cada turno para pintar a grade, ou digite os horários de cada funcionário em <strong>Digitar horários</strong>.
                @if ($canEdit)
                    <a href="{{ route('work-schedules.shifts.index', ['sector_id' => $schedule->sector_id, 'voltar' => route('work-schedules.show', $schedule, false)]) }}" class="font-bold text-grena-ink hover:underline">Cadastrar turnos</a>.
                @endif
            </x-empty-state>
        @endif

        @if ($employees->isEmpty())
            <x-empty-state icon="users">Nenhum funcionário deste setor está empregado neste mês.</x-empty-state>
        @else
            <section class="overflow-hidden rounded-card bg-surface shadow-card">
                {{-- Barra: pincel, padrão, desfazer e o estado do salvamento. --}}
                <div class="flex flex-col gap-3 border-b border-line p-4 sm:px-5">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($editable)
                            <span class="mr-1 text-xs font-bold uppercase tracking-wide text-ink-3">Pincel</span>
                            @foreach ($shiftData as $shift)
                                @continue(!$shift['active'])
                                <button type="button" class="ws-chip" data-brush="{{ $shift['id'] }}" aria-pressed="false" title="{{ $shift['name'] }} · {{ $shift['time'] }} · {{ Fmt::hours($shift['minutes']) }} de trabalho">
                                    <span class="ws-c is-work" style="--h: {{ $shift['hue'] }}">{{ $shift['code'] }}</span>
                                    <span><span class="font-bold text-ink">{{ $shift['name'] }}</span> <span class="text-ink-3">{{ $shift['time'] }}</span></span>
                                    @if ($shift['key'])<kbd>{{ $shift['key'] }}</kbd>@endif
                                </button>
                            @endforeach
                            <button type="button" class="ws-chip" data-brush="" aria-pressed="false" title="Folga">
                                <span class="ws-c"></span><span class="font-bold text-ink">Folga</span><kbd>0</kbd>
                            </button>
                            <button type="button" class="ws-chip" data-brush="comp" aria-pressed="false"
                                    title="Compensação: marque os dias de trabalho em que a saída muda (ex.: +6 min em 4 dias e −24 min em 1). Clicar de novo tira a marca.">
                                <span class="ws-c is-work" style="--h: 0" data-comp="±">C</span><span class="font-bold text-ink">Compensação</span><kbd>C</kbd>
                            </button>
                            <span id="ws-comp-opts" class="inline-flex flex-wrap items-center gap-2 rounded-full bg-grena-tint py-1 pl-3 pr-1 text-sm text-grena-ink" hidden>
                                <span class="font-bold">Saída</span>
                                <span class="ws-seg" id="ws-comp-sign" role="group" aria-label="Sai mais tarde ou mais cedo">
                                    <button type="button" data-sign="1" aria-pressed="true">mais tarde</button>
                                    <button type="button" data-sign="-1" aria-pressed="false">mais cedo</button>
                                </span>
                                <input type="text" id="ws-comp-time" value="00:06" inputmode="numeric" maxlength="5" aria-label="Quanto (horas:minutos)"
                                       class="h-8 w-[4.5rem] rounded-full border border-line-strong bg-surface px-3 text-center font-mono text-sm text-ink">
                            </span>
                        @else
                            <span class="mr-1 text-xs font-bold uppercase tracking-wide text-ink-3">Turnos</span>
                            @foreach ($shiftData as $shift)
                                <span class="ws-chip" style="cursor: default">
                                    <span class="ws-c is-work" style="--h: {{ $shift['hue'] }}">{{ $shift['code'] }}</span>
                                    <span><span class="font-bold text-ink">{{ $shift['name'] }}</span> <span class="text-ink-3">{{ $shift['time'] }}</span></span>
                                </span>
                            @endforeach
                        @endif
                    </div>

                    @if ($editable)
                        <div class="flex flex-wrap items-center gap-2">
                            <x-secondary-button size="sm" id="ws-pattern-toggle" aria-expanded="false" aria-controls="ws-pattern">
                                <x-icon name="bolt" /> Preencher com padrão
                            </x-secondary-button>
                            <x-secondary-button size="sm" id="ws-type-open" title="Digitar a entrada e a saída de cada dia (método manual): de quem está marcado ou, sem ninguém marcado, do primeiro da lista">
                                <x-icon name="pencil" /> Digitar horários
                            </x-secondary-button>
                            <x-secondary-button size="sm" id="ws-undo" disabled title="Desfazer (Ctrl+Z)"><x-icon name="undo" /> Desfazer</x-secondary-button>
                            <x-secondary-button size="sm" id="ws-redo" disabled title="Refazer (Ctrl+Y)"><x-icon name="redo" /> Refazer</x-secondary-button>
                            <x-secondary-button size="sm" id="ws-clear-checked" style="display: none" class="!text-danger" title="Deixa de folga o mês inteiro de quem está marcado (dá para desfazer)"><x-icon name="trash" /> <span>Limpar a escala</span></x-secondary-button>
                            <span class="ws-save ml-auto" id="ws-save" data-state="saved" aria-live="polite">Tudo salvo</span>
                        </div>

                        {{-- Padrão para vários de uma vez. --}}
                        <div id="ws-pattern" hidden class="grid gap-4 rounded-2xl border border-line bg-subtle p-4 text-sm text-ink-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-ink">Para quem:</span>
                                <span id="ws-pattern-who">marque na grade (caixa ao lado do nome)</span>
                                <span class="text-ink-3">· marcar</span>
                                <button type="button" class="font-bold text-grena-ink hover:underline" data-select="all">todos os visíveis</button>
                                <button type="button" class="font-bold text-grena-ink hover:underline" data-select="5x2">os 5x2</button>
                                <button type="button" class="font-bold text-grena-ink hover:underline" data-select="12x36">os 12x36</button>
                                <button type="button" class="font-bold text-grena-ink hover:underline" data-select="none">ninguém</button>
                            </div>
                            <div class="flex flex-wrap items-end gap-5">
                                <div class="grid gap-1">
                                    <span class="text-xs font-bold text-ink-3">Padrão</span>
                                    <div class="ws-seg" id="ws-pattern-model">
                                        @foreach (Employee::WORK_MODELS as $value => $label)
                                            <button type="button" data-model="{{ $value }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                </div>
                                <label class="grid gap-1">
                                    <span class="text-xs font-bold text-ink-3">Turno</span>
                                    <select id="ws-pattern-shift" class="h-9 rounded-full border border-line-strong bg-surface px-3 text-sm text-ink">
                                        @foreach ($shiftData as $shift)
                                            @continue(!$shift['active'])
                                            <option value="{{ $shift['id'] }}">{{ $shift['code'] }} — {{ $shift['name'] }} ({{ $shift['time'] }})</option>
                                        @endforeach
                                    </select>
                                </label>
                                <div class="grid gap-1" data-part="5x2">
                                    <span class="text-xs font-bold text-ink-3">Folgas da semana (2)</span>
                                    <div class="ws-seg" id="ws-pattern-off">
                                        @foreach ($weekdayNames as $iso => $label)
                                            <button type="button" data-iso="{{ $iso }}" aria-pressed="{{ in_array($iso, [6, 7], true) ? 'true' : 'false' }}">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="grid gap-1" data-part="12x36" hidden>
                                    <span class="text-xs font-bold text-ink-3">Primeiro plantão</span>
                                    <div class="flex items-center gap-2">
                                        <div class="ws-seg" id="ws-pattern-start">
                                            <button type="button" data-first="{{ $schedule->monthStart()->toDateString() }}" aria-pressed="true">Dia 1</button>
                                            <button type="button" data-first="{{ $schedule->monthStart()->addDay()->toDateString() }}" aria-pressed="false">Dia 2</button>
                                        </div>
                                        <input type="date" id="ws-pattern-first" class="h-9 rounded-full border border-line-strong bg-surface px-3 text-sm text-ink"
                                               min="{{ $schedule->monthStart()->toDateString() }}" max="{{ $schedule->monthEnd()->toDateString() }}"
                                               value="{{ $schedule->monthStart()->toDateString() }}" aria-label="Dia do primeiro plantão">
                                    </div>
                                </div>
                                <x-primary-button type="button" id="ws-pattern-apply">Preencher</x-primary-button>
                            </div>
                            <p class="text-xs text-ink-3">Troca o mês inteiro de quem estiver marcado. Férias, afastamento e dias fora do contrato ficam de folga. Dá para desfazer.</p>
                            <p id="ws-pattern-error" class="text-sm font-bold text-danger" hidden></p>
                        </div>
                    @endif
                </div>

                {{-- Filtros: nome/matrícula (digitado), função (várias) e modalidade. Só escondem linhas. --}}
                <div class="flex flex-wrap items-center gap-2 border-b border-line bg-subtle px-4 py-2.5 sm:px-5" id="ws-filters">
                    <span class="mr-1 inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-ink-3"><x-icon name="filter" class="h-3.5 w-3.5" /> Filtrar</span>

                    <input type="search" id="ws-f-text" placeholder="Nome ou matrícula…" aria-label="Buscar por nome ou matrícula" autocomplete="off"
                           class="h-9 w-56 rounded-full border border-line-strong bg-surface px-3 text-sm text-ink">

                    <details class="ws-dd" id="ws-f-position">
                        <summary class="ws-chip !py-1.5 !pl-3"><span data-f-label>Todas as funções</span> <x-icon name="chevron-down" class="h-3.5 w-3.5" /></summary>
                        <div class="ws-dd-panel">
                            @if ($positionCounts->count() > 8)
                                <input type="search" data-f-search placeholder="Buscar função…" aria-label="Buscar função"
                                       class="mb-1 h-9 w-full rounded-full border border-line-strong bg-surface px-3 text-sm text-ink">
                            @endif
                            <div class="ws-dd-list">
                                @foreach ($positionCounts as $position => $count)
                                    <label data-f-item="{{ mb_strtolower($position) }}">
                                        <input type="checkbox" value="{{ $position }}" class="h-4 w-4 rounded border-line-strong text-grena-ink">
                                        <span class="{{ $position === '' ? 'italic text-ink-3' : '' }}">{{ $position === '' ? 'Sem função' : $position }}</span>
                                        <span class="ws-count">{{ $count }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="mt-1 flex justify-between border-t border-line px-2 pt-2 text-xs">
                                <button type="button" class="font-bold text-grena-ink hover:underline" data-f-pos="all">Marcar todas</button>
                                <button type="button" class="font-bold text-grena-ink hover:underline" data-f-pos="none">Limpar</button>
                            </div>
                        </div>
                    </details>

                    <div class="ws-seg" id="ws-f-model" role="group" aria-label="Modalidade de trabalho">
                        <button type="button" data-f-model="" aria-pressed="true">Todas as modalidades</button>
                        @foreach (Employee::WORK_MODELS as $value => $label)
                            <button type="button" data-f-model="{{ $value }}" aria-pressed="false" @disabled(!$modelCounts->has($value))>{{ $label }} <span class="font-normal opacity-70">{{ $modelCounts[$value] ?? 0 }}</span></button>
                        @endforeach
                        @if ($modelCounts->has(''))
                            <button type="button" data-f-model="none" aria-pressed="false">Sem modelo <span class="font-normal opacity-70">{{ $modelCounts[''] }}</span></button>
                        @endif
                    </div>

                    <div class="ws-seg" id="ws-density" role="group" aria-label="O que a célula mostra" title="Siglas deixa a grade estreita: a célula mostra só a sigla do turno (o horário fica ao passar o mouse)">
                        <button type="button" data-density="times" aria-pressed="true">Horários</button>
                        <button type="button" data-density="codes" aria-pressed="false">Siglas</button>
                    </div>

                    <button type="button" id="ws-wk-open-all" class="text-sm font-bold text-grena-ink hover:underline" hidden title="Mostra de novo os dias das semanas recolhidas">Abrir todas as semanas</button>

                    <span id="ws-f-tags" class="flex flex-wrap gap-1.5"></span>
                    <span class="ml-auto text-sm text-ink-3" id="ws-f-count" aria-live="polite">{{ $employees->count() }} funcionário(s)</span>
                    <button type="button" id="ws-f-clear" class="text-sm font-bold text-grena-ink hover:underline" hidden>Limpar filtros</button>
                </div>

                <div class="ws-wrap {{ $editable ? 'ws-editable' : '' }}" id="ws-wrap">
                    <table class="ws-grid min-w-full" id="ws-grid">
                        <thead>
                            <tr>
                                <th class="ws-name text-left text-xs font-bold text-ink-3">
                                    @if ($editable)
                                        <label class="inline-flex items-center gap-2"><input type="checkbox" id="ws-check-all" class="rounded border-line-strong text-grena" aria-label="Marcar todos"> Funcionário</label>
                                    @else
                                        Funcionário
                                    @endif
                                </th>
                                @foreach ($edgeBefore as $day){!! $edgeTh($day) !!}@endforeach
                                @foreach ($days as $day)
                                    @php $date = $day->toDateString(); @endphp
                                    <th class="{{ isset($holidays[$date]) ? 'ws-holiday' : ($day->isWeekend() ? 'ws-weekend' : '') }} {{ $day->dayOfWeekIso === 1 && !$loop->first ? 'ws-week' : '' }}" data-wk="{{ $wkOf($day) }}"
                                        title="{{ $day->format('d/m') }} · {{ $day->dayOfWeekIso === 7 ? (intdiv($day->day - 1, 7) + 1) . 'º domingo do mês' : $weekdayNames[$day->dayOfWeekIso] }}{{ isset($holidays[$date]) ? ' · ' . $holidays[$date] : '' }}{{ isset($grantedDaysOff[$date]) ? ' · Folga concedida: ' . $grantedDaysOff[$date] : '' }}">
                                        <span class="ws-day {{ $date === $today ? 'is-today' : '' }}">
                                            <b>{{ $day->format('d') }}</b><span>{!! $dayLabel($day) !!}</span>
                                            @isset($holidays[$date])<span class="ws-hol"></span>@endisset
                                            @isset($grantedDaysOff[$date])<span class="ws-hol is-granted"></span>@endisset
                                        </span>
                                    </th>
                                    @if ($day->dayOfWeekIso === 7){!! $weekTh($day) !!}@endif
                                @endforeach
                                @foreach ($edgeAfter as $day){!! $edgeTh($day) !!}@if ($day->dayOfWeekIso === 7){!! $weekTh($day) !!}@endif @endforeach
                                @if ($totals !== null)<th class="ws-total text-xs font-bold text-ink-3">Mês</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($employees as $employee)
                                <tr data-row="{{ $employee->id }}" data-position="{{ $positionOf($employee) }}" data-model="{{ $employee->work_model ?: 'none' }}"
                                    data-search="{{ $employee->name }} {{ $employee->employee_code }}">
                                    <td class="ws-name">
                                        <div class="flex items-center gap-2">
                                            @if ($editable)
                                                <input type="checkbox" class="rounded border-line-strong text-grena" data-check="{{ $employee->id }}" aria-label="Marcar {{ $employee->name }}">
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <div class="truncate font-semibold text-ink" title="{{ $employee->name }}">{{ $employee->name }}</div>
                                                @php
                                                    $sexLabel = Employee::SEXES[$employee->sex] ?? null;
                                                    $position = $positionOf($employee);
                                                @endphp
                                                {{-- Uma linha só: o fixo primeiro e a função por último, cortada com "…" (inteira no title). --}}
                                                <div class="flex min-w-0 items-baseline gap-1 text-xs text-ink-3"
                                                     title="{{ implode(' · ', array_filter([$employee->employee_code, $position, Employee::WORK_MODELS[$employee->work_model] ?? 'sem modelo', $sexLabel ?? 'sem sexo'])) }}">
                                                    <span class="shrink-0 whitespace-nowrap">
                                                        <span class="font-mono">{{ $employee->employee_code }}</span> ·
                                                        <span class="{{ $employee->work_model ? '' : 'font-bold text-danger' }}">{{ Employee::WORK_MODELS[$employee->work_model] ?? 'sem modelo' }}</span> ·
                                                        <span class="{{ $sexLabel ? '' : 'font-bold text-danger' }}">{{ $sexLabel ? mb_substr($sexLabel, 0, 1) : 'sem sexo' }}</span>@if ($employee->work_schedule_compensation && $employee->work_model === Employee::MODEL_5X2) · <span class="font-bold text-grena-ink" title="Compensação semanal: o dia pode ir até {{ Fmt::hours($limits->dailyCap(true)) }}; a semana continua em {{ Fmt::hours($limits->weeklyMinutes) }}.">comp.</span>@endif @if ($position !== '') ·@endif
                                                    </span>
                                                    @if ($position !== '')
                                                        <span class="min-w-0 truncate">{{ $position }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                            @if ($editable)
                                                <button type="button" class="grid h-7 w-7 place-items-center rounded-full text-lg leading-none text-ink-3 hover:bg-subtle hover:text-ink" data-row-menu="{{ $employee->id }}"
                                                        aria-label="Mais ações para {{ $employee->name }}" title="Repetir semana, copiar, limpar">⋯</button>
                                            @endif
                                        </div>
                                    </td>
                                    @foreach ($edgeBefore as $day){!! $edgeTd($employee->id, $day) !!}@endforeach
                                    @foreach ($days as $day)
                                        @php
                                            $date = $day->toDateString();
                                            [$shiftId, $comp] = array_pad(explode('@', $grid[$employee->id][$date]), 2, 0);
                                            $comp = (int) $comp;
                                            $shift = $shiftId !== '' ? ($shiftData[$shiftId] ?? null) : null;
                                            $entry = $entries[$employee->id][$date] ?? null;
                                            $manual = !$shift && $entry !== null;
                                            $classes = ['ws-c'];
                                            if ($shift) { $classes[] = 'is-work'; }
                                            if ($manual) { $classes[] = 'is-work'; $classes[] = 'is-manual'; }
                                            if (isset($outside[$employee->id][$date])) { $classes[] = 'is-outside'; }
                                            if (isset($absent[$employee->id][$date])) { $classes[] = 'is-absent'; }
                                            if ($flag = $flags[$employee->id][$date] ?? null) { $classes[] = 'is-' . $flag; }
                                        @endphp
                                        <td class="{{ isset($holidays[$date]) ? 'ws-holiday' : ($day->isWeekend() ? 'ws-weekend' : '') }} {{ $day->dayOfWeekIso === 1 && !$loop->first ? 'ws-week' : '' }}" data-wk="{{ $wkOf($day) }}">
                                            <div class="{{ implode(' ', $classes) }}" data-e="{{ $employee->id }}" data-d="{{ $date }}" @if ($editable) tabindex="-1" @endif
                                                 @if ($shift) style="--h: {{ $shift['hue'] }}" @endif
                                                 @if ($shift && $comp) data-comp="{{ $compLabel($comp) }}" @endif
                                                 title="{{ $employee->name }} · {{ $day->format('d/m') }} · {{ $shift ? $shift['name'] . ' ' . $entry?->start_time . ' a ' . $entry?->end_time . ($comp ? ' (compensação ' . $compLabel($comp) . ' min)' : '') : ($manual ? 'Digitado ' . $entry->start_time . ' a ' . $entry->end_time : 'Folga') }}{{ isset($absent[$employee->id][$date]) ? ' · ' . $absent[$employee->id][$date] . ' (RH)' : '' }}{{ isset($outside[$employee->id][$date]) ? ' · ' . $outside[$employee->id][$date] : '' }}">{!! $entry ? $timesHtml($entry->start_time, $entry->end_time, $shift ? $shift['code'] : '✎') : (isset($outside[$employee->id][$date]) ? '' : '<span class="ws-off">folga</span>') !!}</div>
                                        </td>
                                        @if ($day->dayOfWeekIso === 7){!! $weekTd($employee, $day) !!}@endif
                                    @endforeach
                                    @foreach ($edgeAfter as $day){!! $edgeTd($employee->id, $day) !!}@if ($day->dayOfWeekIso === 7){!! $weekTd($employee, $day) !!}@endif @endforeach
                                    @if ($totals !== null)
                                    <td class="ws-total">
                                        <div class="font-bold text-ink" data-total-hours="{{ $employee->id }}">{{ Fmt::hours($totals[$employee->id]['minutes']) }}</div>
                                        <div class="text-xs text-ink-3"><span data-total-days="{{ $employee->id }}">{{ $totals[$employee->id]['days'] }}</span> dia(s)</div>
                                        {{-- Folgas e domingos (30/12/2026): só na tela; o PDF do mural não leva total por pessoa. --}}
                                        <div class="text-xs text-ink-3" data-total-rest="{{ $employee->id }}" title="Folgas do mês (sem férias nem afastamento) e domingos trabalhados">{{ $totals[$employee->id]['offs'] }} folga(s) · {{ $totals[$employee->id]['sundays'] }} dom.</div>
                                    </td>
                                    @endif
                                </tr>
                            @endforeach
                            <tr id="ws-f-empty" hidden>
                                <td class="ws-name text-sm text-ink-3" colspan="{{ count($days) + $edgeCount + $weekCount + ($totals !== null ? 2 : 1) }}" style="position: static">
                                    Ninguém com esses filtros. <button type="button" class="font-bold text-grena-ink hover:underline" data-f-clear>Limpar filtros</button>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="ws-name text-xs font-bold text-ink-3">Trabalhando no dia <span id="ws-cover-note" class="font-normal" hidden>(só os filtrados)</span></td>
                                @foreach ($edgeBefore as $day)<td class="ws-edge" data-wk="{{ $wkOf($day) }}"></td>@endforeach
                                @foreach ($days as $day)
                                    @php $date = $day->toDateString(); @endphp
                                    <td class="text-center text-xs font-bold text-ink-2 {{ $day->dayOfWeekIso === 1 && !$loop->first ? 'ws-week' : '' }}" data-wk="{{ $wkOf($day) }}" data-cover="{{ $date }}">{{ collect($grid)->filter(fn ($row) => $row[$date] !== '')->count() }}</td>
                                    @if ($day->dayOfWeekIso === 7)<td class="ws-wk"></td>@endif
                                @endforeach
                                @foreach ($edgeAfter as $day)<td class="ws-edge" data-wk="{{ $wkOf($day) }}"></td>@if ($day->dayOfWeekIso === 7)<td class="ws-wk"></td>@endif @endforeach
                                @if ($totals !== null)<td class="ws-total"></td>@endif
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line px-4 py-3 text-xs text-ink-3 sm:px-5">
                    <span><span class="inline-block h-2.5 w-2.5 rounded-sm border border-dashed border-line-strong align-middle"></span> Folga</span>
                    <span><span class="inline-block h-2.5 w-2.5 rounded-sm align-middle" style="outline: 2px solid rgb(var(--danger))"></span> Bloqueio: não publica</span>
                    <span><span class="inline-block h-2.5 w-2.5 rounded-sm align-middle" style="outline: 2px solid rgb(var(--warn))"></span> Aviso: publica com justificativa</span>
                    <span><span class="inline-block h-2.5 w-2.5 rounded-sm align-middle" style="box-shadow: inset 0 -3px 0 rgb(var(--warn))"></span> Férias ou afastamento (RH)</span>
                    <span><span class="inline-block h-2.5 w-2.5 rounded-sm align-middle" style="background: repeating-linear-gradient(45deg, rgb(var(--line-strong)), rgb(var(--line-strong)) 2px, transparent 2px, transparent 4px)"></span> Fora do contrato</span>
                    <span><span class="inline-block h-2 w-2 rounded-full align-middle" style="background: rgb(var(--warn))"></span> Feriado</span>
                    @if ($grantedDaysOff)
                        <span title="Quem está de folga nesse dia não o tem contado no máximo de folgas da semana."><span class="inline-block h-2 w-2 rounded-full align-middle" style="background: rgb(var(--ok))"></span> Folga concedida pelo clube</span>
                    @endif
                    <span><b class="text-ink-2">✎</b> Horário digitado</span>
                    <span title="Segunda a domingo, com os dias do mês vizinho. No 5x2 fica vermelho acima do limite da semana."><b class="text-ink-2">Sem.</b> Total da semana (seg a dom)</span>
                    @if ($edgeCount)
                        <span title="A semana vai de segunda a domingo: os dias do mês vizinho entram na conta das horas e das folgas dela."><span class="inline-block h-2.5 w-2.5 rounded-sm border border-line-strong align-middle" style="background: rgb(var(--subtle)); opacity: .6"></span> Mês vizinho (só leitura, conta na semana)</span>
                    @endif
                    <span><span class="inline-block rounded-full px-1 align-middle text-[9px] font-extrabold text-white" style="background: rgb(var(--grena))">+6</span> Compensação: a saída do dia mudou (minutos)</span>
                    @if ($editable)
                        <span class="sm:ml-auto">Clique ou arraste para pintar · Shift+clique preenche o trecho · setas, 1–9, 0 e C no teclado · Ctrl+Z desfaz</span>
                    @endif
                </div>
            </section>
        @endif

        <div class="grid items-start gap-5 lg:grid-cols-2">
            <section class="rounded-card bg-surface p-5 shadow-card sm:px-6" id="ws-issues" aria-live="polite">
                @include('work-schedules.partials.issues', ['result' => $result, 'names' => $names])
            </section>

            <div class="grid gap-5">
                @if ($schedule->isPending() && ($canApprove || $canPublish))
                    {{-- Com o RH (23/12/2026): quem aprova aprova ou devolve; quem enviou pode retirar. --}}
                    <section class="rounded-card bg-surface p-5 shadow-card sm:px-6" id="ws-review">
                        <h3 class="font-display text-base font-semibold text-ink">{{ $canApprove ? 'Aprovação do RH' : 'Enviada ao RH' }}</h3>
                        <p class="mt-1 text-sm text-ink-2">
                            Enviada {{ $schedule->submitted_at?->format('d/m/Y H:i') }} por {{ $schedule->submitter?->name ?? '—' }}.
                            @if ($canApprove)
                                Aprovar congela esta escala numa versão publicada (com PDF). Se algo não estiver certo, devolva ao setor com o motivo.
                            @endif
                        </p>
                        @if ($schedule->submit_change_reason)
                            <p class="mt-3 text-sm"><strong class="text-ink">Motivo da alteração:</strong> <span class="whitespace-pre-line text-ink-2">{{ $schedule->submit_change_reason }}</span></p>
                        @endif
                        @if ($schedule->submit_justification)
                            <p class="mt-2 text-sm"><strong class="text-ink">Justificativa dos avisos:</strong> <span class="whitespace-pre-line text-ink-2">{{ $schedule->submit_justification }}</span></p>
                        @endif

                        @if ($canApprove)
                            <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                                @if (!$result->canPublish())
                                    <span class="text-sm text-danger">A escala tem bloqueio agora: devolva ao setor.</span>
                                @endif
                                <form method="POST" action="{{ route('work-schedules.approve', $schedule) }}">
                                    @csrf
                                    <x-primary-button id="ws-approve-button" :disabled="!$result->canPublish()"><x-icon name="check" /> Aprovar e publicar</x-primary-button>
                                </form>
                            </div>
                            <form method="POST" action="{{ route('work-schedules.return', $schedule) }}" class="mt-4 border-t border-line pt-4">
                                @csrf
                                <x-input-label for="return_reason" class="mb-1.5">Devolver ao setor <span class="text-danger">*</span></x-input-label>
                                <textarea name="return_reason" id="return_reason" rows="2" maxlength="2000" required class="w-full rounded-xl border border-line-strong bg-surface p-3 text-ink"
                                          placeholder="O que o setor precisa corrigir (ex.: a Ana está sem folga no domingo 17).">{{ old('return_reason') }}</textarea>
                                <div class="mt-2 flex justify-end">
                                    <x-secondary-button type="submit"><x-icon name="undo" /> Devolver ao setor</x-secondary-button>
                                </div>
                            </form>
                        @endif

                        @if ($canPublish)
                            <form method="POST" action="{{ route('work-schedules.recall', $schedule) }}" class="mt-4 flex flex-wrap items-center justify-end gap-3 {{ $canApprove ? 'border-t border-line pt-4' : '' }}">
                                @csrf
                                <span class="text-sm text-ink-3">Precisa mexer antes do RH decidir?</span>
                                <x-secondary-button type="submit">Retirar o envio</x-secondary-button>
                            </form>
                        @endif
                    </section>
                @elseif ($canPublish && !$schedule->isPending() && $employees->isNotEmpty())
                    <form method="POST" action="{{ route('work-schedules.submit', $schedule) }}" class="rounded-card bg-surface p-5 shadow-card sm:px-6" id="ws-publish">
                        @csrf
                        <h3 class="font-display text-base font-semibold text-ink">Enviar ao RH</h3>
                        <p class="mt-1 text-sm text-ink-2">
                            A escala só é publicada depois que o RH aprova. Enviada, a grade fica travada até o RH aprovar ou devolver. Com bloqueio, não envia.
                        </p>

                        <div class="mt-4" id="ws-justification" @if ($result->warnings() === []) hidden @endif>
                            <x-input-label for="justification" class="mb-1.5">Justificativa dos avisos <span class="text-danger">*</span></x-input-label>
                            <textarea name="justification" id="justification" rows="2" maxlength="2000" class="w-full rounded-xl border border-line-strong bg-surface p-3 text-ink"
                                      placeholder="Por que a escala segue assim (ex.: férias remarcadas com o RH; feriado será pago em dobro).">{{ old('justification') }}</textarea>
                        </div>

                        @if ($schedule->current_version > 0)
                            <div class="mt-4">
                                <x-input-label for="change_reason" class="mb-1.5">Motivo da alteração <span class="text-danger">*</span></x-input-label>
                                <textarea name="change_reason" id="change_reason" rows="2" maxlength="2000" class="w-full rounded-xl border border-line-strong bg-surface p-3 text-ink"
                                          placeholder="O que mudou desde a versão {{ $schedule->current_version }} e por quê.">{{ old('change_reason') }}</textarea>
                            </div>
                        @endif

                        <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                            @if ($canPreview)
                                @include('work-schedules.partials.preview-picker', ['place' => 'submit'])
                            @endif
                            <span class="text-sm text-ink-3" id="ws-publish-note">
                                @if (!$result->canPublish())
                                    Corrija os bloqueios para enviar.
                                @elseif ($schedule->status === WorkSchedule::STATUS_PUBLISHED)
                                    Nada mudou desde a última publicação.
                                @endif
                            </span>
                            <x-primary-button id="ws-publish-button" :disabled="!$result->canPublish() || $schedule->status === WorkSchedule::STATUS_PUBLISHED">
                                <x-icon name="arrow-right" /> Enviar ao RH
                            </x-primary-button>
                        </div>
                    </form>
                @endif

                <details class="rounded-card bg-surface p-5 text-sm text-ink-2 shadow-card sm:px-6">
                    <summary class="cursor-pointer font-display text-base font-semibold text-ink">Regras que a escala confere</summary>
                    <p class="mt-3">
                        <strong class="text-ink">5x2:</strong> até {{ Fmt::hours($limits->dailyMinutes) }} de trabalho por dia (mais {{ Fmt::hours($limits->breakMinutes) }} de intervalo, descontado sozinho),
                        até {{ Fmt::hours($limits->weeklyMinutes) }} de segunda a domingo e {{ $limits->restDaysPerWeek }} folgas em cada semana (segunda a domingo): menos bloqueia, mais só avisa. Semana sem nenhum dia marcado não é conferida. Férias, afastamento, feriado sem trabalho e folga concedida pelo clube não contam como folga a mais.
                    </p>
                    @if ($schedule->sector->work_schedule_compensation)
                        <p class="mt-2">
                            <strong class="text-ink">Compensação semanal:</strong> este setor tem acordo de compensação, então o dia pode ir até
                            {{ Fmt::hours($limits->dailyCap(true)) }} ({{ Fmt::hours($limits->dailyMinutes) }} + {{ Fmt::hours($limits->compensationExtraMinutes) }}),
                            desde que a semana não passe de {{ Fmt::hours($limits->weeklyMinutes) }}. Exemplo: 4 dias de 8h30 e 1 de 8h00.
                        </p>
                    @endif
                    @if (!$schedule->sector->work_schedule_compensation && $employees->contains(fn ($e) => $e->work_schedule_compensation && $e->work_model === Employee::MODEL_5X2))
                        <p class="mt-2">
                            <strong class="text-ink">Compensação semanal:</strong> quem tem <strong>comp.</strong> ao lado do nome pode ir até
                            {{ Fmt::hours($limits->dailyCap(true)) }} no dia, desde que a semana não passe de {{ Fmt::hours($limits->weeklyMinutes) }}. Exemplo: 4 dias de 8h30 e 1 de 8h00.
                        </p>
                    @endif
                    <p class="mt-2"><strong class="text-ink">12x36:</strong> plantão de até 12h e 36h de descanso depois dele.</p>
                    <p class="mt-2"><strong class="text-ink">Todos:</strong> 11h de descanso entre um dia e outro, no máximo {{ \App\Services\WorkSchedule\Limits::MAX_CONSECUTIVE_DAYS }} dias seguidos (mesmo virando a semana) e, para funcionárias, 2 domingos de folga no mês.</p>
                    <p class="mt-2 text-xs text-ink-3">Férias, afastamento, feriado trabalhado e folga a mais na semana só avisam.</p>
                </details>

                @if ($versions->isNotEmpty())
                    {{-- Sem overflow-hidden: o menu do PDF abre para fora do cartão. --}}
                    <section class="rounded-card bg-surface shadow-card">
                        <h3 class="border-b border-line p-5 font-display text-base font-semibold text-ink sm:px-6">Versões publicadas</h3>
                        <ul class="divide-y divide-line text-sm">
                            @foreach ($versions as $version)
                                <li class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-6">
                                    <div>
                                        <span class="font-bold text-ink">Versão {{ $version->version }}</span>
                                        @if ($version->submitter)
                                            <span class="text-ink-2">· enviada por {{ $version->submitter->name }}, aprovada {{ $version->published_at->format('d/m/Y H:i') }} por {{ $version->publisher?->name ?? '—' }}</span>
                                        @else
                                            <span class="text-ink-2">· {{ $version->published_at->format('d/m/Y H:i') }} por {{ $version->publisher?->name ?? '—' }}</span>
                                        @endif
                                        @if ($version->change_reason)
                                            <p class="text-ink-2">Motivo: {{ $version->change_reason }}</p>
                                        @endif
                                        @if ($version->justification)
                                            <p class="text-ink-3">Justificativa dos avisos: {{ $version->justification }}</p>
                                        @endif
                                    </div>
                                    <div class="flex gap-2">
                                        <x-secondary-button-a size="sm" href="{{ route('work-schedules.versions.show', [$schedule, $version]) }}"><x-icon name="eye" /> Ver</x-secondary-button-a>
                                        @include('work-schedules.partials.pdf-picker', ['size' => 'sm'])
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </div>

        @if ($latestVersion)
            {{-- O mesmo "Visualizar" do alto, para quem chegou ao fim da tela. --}}
            <div class="flex justify-end">
                <x-secondary-button-a :href="$viewUrl" target="_blank" rel="noopener" :title="$viewTitle" data-ws-view="bottom"><x-icon name="eye" /> Visualizar</x-secondary-button-a>
            </div>
        @endif
    </x-page>

    @if ($employees->isNotEmpty())
        <script>
        // Filtros da grade (função e modalidade). Só escondem linhas; o editor
        // abaixo lê `tr.hidden` e escuta o evento "ws:filtered".
        (function () {
            const KEY = 'ws-filter-{{ $schedule->sector_id }}';
            const $ = (s, r = document) => r.querySelector(s);
            const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
            const rows = $$('#ws-grid tbody tr[data-row]');
            const posBox = $('#ws-f-position');
            const posChecks = $$('input[type="checkbox"]', posBox);
            const modelButtons = $$('#ws-f-model [data-f-model]');
            const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            const posLabel = (p) => p === '' ? 'Sem função' : p;
            // Busca digitada: sem acento e sem caixa; cada palavra precisa aparecer
            // no nome ou na matrícula ("maria 0123" acha a Maria de matrícula 00123).
            const norm = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            const textBox = $('#ws-f-text');
            rows.forEach((r) => { r._search = norm(r.dataset.search || ''); });

            let positions = new Set();
            let model = '';
            let words = [];
            try {
                const saved = JSON.parse(localStorage.getItem(KEY) || '{}');
                const known = new Set(posChecks.map((c) => c.value));
                positions = new Set((saved.positions || []).filter((p) => known.has(p)));
                if (modelButtons.some((b) => b.dataset.fModel === saved.model && !b.disabled)) model = saved.model || '';
            } catch (e) { /* filtro guardado inválido: começa limpo */ }

            // Recontagem do rodapé pelo que está desenhado (vale para o editor também).
            window.wsCover = function (date) {
                const visible = rows.filter((r) => !r.hidden);
                $$(date ? '[data-cover="' + date + '"]' : '[data-cover]').forEach((td) => {
                    const d = td.dataset.cover;
                    td.textContent = visible.filter((r) => r.querySelector('[data-d="' + d + '"]').classList.contains('is-work')).length;
                });
            };

            function apply(save = true) {
                let shown = 0;
                rows.forEach((r) => {
                    const ok = (!positions.size || positions.has(r.dataset.position)) && (!model || r.dataset.model === model)
                        && words.every((w) => r._search.includes(w));
                    r.hidden = !ok;
                    if (ok) shown++;
                });
                posChecks.forEach((c) => { c.checked = positions.has(c.value); });
                modelButtons.forEach((b) => b.setAttribute('aria-pressed', b.dataset.fModel === model ? 'true' : 'false'));

                const list = [...positions];
                $('[data-f-label]', posBox).textContent = !list.length ? 'Todas as funções'
                    : (list.length <= 2 ? list.map(posLabel).join(', ') : list.length + ' funções');
                posBox.classList.toggle('is-on', list.length > 0);
                $('#ws-f-tags').innerHTML = list.length > 2 ? list.map((p) =>
                    `<span class="ws-tag">${esc(posLabel(p))}<button type="button" data-f-untag="${esc(p)}" aria-label="Tirar ${esc(posLabel(p))} do filtro">×</button></span>`).join('') : '';

                const filtered = list.length > 0 || model !== '' || words.length > 0;
                $('#ws-f-count').textContent = filtered ? `Mostrando ${shown} de ${rows.length}` : `${rows.length} funcionário(s)`;
                $('#ws-f-clear').hidden = !filtered;
                $('#ws-f-empty').hidden = shown > 0;
                $('#ws-cover-note').hidden = !filtered;
                window.wsCover();

                if (save) { try { localStorage.setItem(KEY, JSON.stringify({ positions: list, model })); } catch (e) { /* sem espaço: segue sem guardar */ } }
                document.dispatchEvent(new CustomEvent('ws:filtered'));
            }

            window.wsClearFilters = () => { positions.clear(); model = ''; words = []; textBox.value = ''; apply(); };

            // A busca digitada não fica guardada: vale só enquanto a tela está aberta.
            let typing;
            textBox.addEventListener('input', () => {
                clearTimeout(typing);
                typing = setTimeout(() => { words = norm(textBox.value).split(/\s+/).filter(Boolean); apply(); }, 120);
            });
            textBox.addEventListener('keydown', (ev) => {
                if (ev.key === 'Escape' && textBox.value !== '') { ev.stopPropagation(); textBox.value = ''; words = []; apply(); }
            });

            posChecks.forEach((c) => c.addEventListener('change', () => {
                if (c.checked) positions.add(c.value); else positions.delete(c.value);
                apply();
            }));
            $$('[data-f-pos]', posBox).forEach((b) => b.addEventListener('click', () => {
                positions = b.dataset.fPos === 'all' ? new Set(posChecks.map((c) => c.value)) : new Set();
                apply();
            }));
            const search = $('[data-f-search]', posBox);
            if (search) search.addEventListener('input', () => {
                const q = search.value.trim().toLowerCase();
                $$('[data-f-item]', posBox).forEach((l) => { l.hidden = q !== '' && !l.dataset.fItem.includes(q); });
            });
            modelButtons.forEach((b) => b.addEventListener('click', () => { model = b.dataset.fModel; apply(); }));
            $('#ws-f-tags').addEventListener('click', (ev) => {
                const b = ev.target.closest('[data-f-untag]');
                if (b) { positions.delete(b.dataset.fUntag); apply(); }
            });
            $$('#ws-f-clear, [data-f-clear]').forEach((b) => b.addEventListener('click', window.wsClearFilters));
            document.addEventListener('click', (ev) => { if (posBox.open && !posBox.contains(ev.target)) posBox.open = false; });
            document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && posBox.open) { posBox.open = false; $('summary', posBox).focus(); } });

            apply(false);
        })();

        // Horários × Siglas (28/12/2026): só muda o desenho; guardado neste navegador.
        (function () {
            const wrap = document.getElementById('ws-wrap');
            const buttons = Array.from(document.querySelectorAll('#ws-density [data-density]'));
            const set = (mode, save = true) => {
                wrap.classList.toggle('ws-compact', mode === 'codes');
                buttons.forEach((b) => b.setAttribute('aria-pressed', b.dataset.density === mode ? 'true' : 'false'));
                if (save) { try { localStorage.setItem('ws-density', mode); } catch (e) { /* segue sem guardar */ } }
                window.dispatchEvent(new Event('ws:layout'));
            };
            buttons.forEach((b) => b.addEventListener('click', () => set(b.dataset.density)));
            let saved = 'times';
            try { saved = localStorage.getItem('ws-density') === 'codes' ? 'codes' : 'times'; } catch (e) { /* sem acesso */ }
            set(saved, false);
        })();

        // Semana recolhível (28/12/2026): o "Sem." esconde os 7 dias da semana (por
        // uma regra CSS em [data-wk]); o total da semana continua à vista. Só muda o
        // desenho; fica guardado neste navegador por escala.
        (function () {
            const KEY = 'ws-collapsed-{{ $schedule->id }}';
            const style = document.createElement('style');
            document.head.appendChild(style);
            const heads = Array.from(document.querySelectorAll('#ws-grid th[data-wk-head]'));
            const known = new Set(heads.map((th) => th.dataset.wkHead));
            const allBtn = document.getElementById('ws-wk-open-all');
            let closed = new Set();
            try { closed = new Set((JSON.parse(localStorage.getItem(KEY) || '[]')).filter((w) => known.has(w))); } catch (e) { /* começa aberto */ }

            const pad = (n) => String(n).padStart(2, '0');
            // Segunda-feira da semana de uma data "AAAA-MM-DD".
            const mondayOf = (d) => {
                const [y, m, dd] = d.split('-').map(Number);
                const dt = new Date(y, m - 1, dd);
                dt.setDate(dt.getDate() - ((dt.getDay() + 6) % 7));
                return dt.getFullYear() + '-' + pad(dt.getMonth() + 1) + '-' + pad(dt.getDate());
            };

            function draw(save = true) {
                style.textContent = [...closed].map((w) => `#ws-grid [data-wk="${w}"] { display: none; }`).join('\n');
                heads.forEach((th) => {
                    const off = closed.has(th.dataset.wkHead);
                    th.classList.toggle('is-collapsed', off);
                    th.querySelector('[data-wk-toggle]').setAttribute('aria-expanded', off ? 'false' : 'true');
                });
                document.querySelectorAll('#ws-grid td.ws-wk[data-week]').forEach((td) => {
                    td.classList.toggle('is-collapsed', closed.has(td.dataset.week.split('|')[1]));
                });
                if (allBtn) allBtn.hidden = closed.size === 0;
                if (save) { try { localStorage.setItem(KEY, JSON.stringify([...closed])); } catch (e) { /* segue sem guardar */ } }
                window.dispatchEvent(new Event('ws:layout'));
            }

            window.wsWeekHidden = (d) => closed.has(mondayOf(d));
            // Abre as semanas destas datas (ex.: clicar num item da conferência num dia recolhido).
            window.wsOpenWeeksOf = (dates) => {
                const before = closed.size;
                dates.forEach((d) => closed.delete(mondayOf(d)));
                if (closed.size !== before) draw();
            };

            document.getElementById('ws-grid').addEventListener('click', (ev) => {
                const b = ev.target.closest('[data-wk-toggle]');
                if (!b) return;
                const w = b.dataset.wkToggle;
                if (closed.has(w)) closed.delete(w); else closed.add(w);
                draw();
            });
            if (allBtn) allBtn.addEventListener('click', () => { closed.clear(); draw(); });
            draw(false);
        })();

        // Rolagem (28/12/2026): a grade não tem rolagem vertical própria, para a roda
        // do mouse rolar a página. O cabeçalho (dias) desce junto, logo abaixo da barra
        // do Lara (--split-top), e o rodapé "Trabalhando no dia" fica preso embaixo da
        // tela enquanto a grade estiver à vista.
        (function () {
            const wrap = document.getElementById('ws-wrap');
            const table = document.getElementById('ws-grid');
            const head = table.tHead, foot = table.tFoot;
            let ticking = false;
            function place() {
                ticking = false;
                const top = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--split-top')) || 0;
                const r = table.getBoundingClientRect();
                const hh = head.offsetHeight, fh = foot ? foot.offsetHeight : 0;
                const room = Math.max(0, r.height - hh - fh); // quanto o cabeçalho/rodapé pode andar
                const headY = Math.min(Math.max(0, top - r.top), room);
                const footY = Math.max(Math.min(0, window.innerHeight - r.bottom), -room);
                table.style.setProperty('--ws-head-y', headY + 'px');
                table.style.setProperty('--ws-foot-y', footY + 'px');
                wrap.classList.toggle('is-head-moved', headY > 0);
            }
            const ask = () => { if (!ticking) { ticking = true; requestAnimationFrame(place); } };
            window.addEventListener('scroll', ask, { passive: true });
            window.addEventListener('resize', ask, { passive: true });
            window.addEventListener('ws:layout', ask);
            document.addEventListener('ws:filtered', ask);
            place();
        })();
        </script>
    @endif

    @if ($editable && $employees->isNotEmpty())
        <div class="ws-menu" id="ws-menu" hidden role="menu">
            <button type="button" data-action="type" role="menuitem">Digitar horários (entrada e saída)</button>
            <button type="button" data-action="repeat-week" role="menuitem">Repetir a 1ª semana no mês</button>
            <button type="button" data-action="copy" role="menuitem">Copiar a escala de…</button>
            <div id="ws-menu-copy" hidden class="px-2 pb-2">
                <select class="mt-1 rounded-xl border border-line-strong bg-surface" aria-label="Copiar de quem">
                    <option value="">Escolha o funcionário</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" data-action="clear" role="menuitem" class="text-danger">Limpar o mês (tudo folga)</button>
        </div>

        {{-- Método manual: a folha de um funcionário, um dia por linha, com entrada e saída digitadas. --}}
        <dialog class="ws-sheet" id="ws-sheet" aria-labelledby="ws-sheet-title">
            <div class="flex items-center gap-2 border-b border-line px-4 py-3">
                <button type="button" class="ws-nav" data-sheet-nav="-1" aria-label="Funcionário anterior" title="Anterior">‹</button>
                <div class="min-w-0 flex-1">
                    <h2 id="ws-sheet-title" class="truncate font-display text-lg font-semibold text-ink"></h2>
                    <p id="ws-sheet-sub" class="text-xs text-ink-3"></p>
                </div>
                <button type="button" class="ws-nav" data-sheet-nav="1" aria-label="Próximo funcionário" title="Próximo">›</button>
                <button type="button" class="ws-nav" data-sheet-close aria-label="Fechar" title="Fechar (Esc)">×</button>
            </div>
            <div class="flex flex-wrap items-end gap-2 border-b border-line bg-subtle px-4 py-3 text-sm text-ink-2">
                <label class="grid gap-1 text-xs font-bold text-ink-3">Entrada <input type="time" step="60" id="ws-qf-in"></label>
                <label class="grid gap-1 text-xs font-bold text-ink-3">Saída <input type="time" step="60" id="ws-qf-out"></label>
                <span class="ws-seg" id="ws-qf-days" role="group" aria-label="Em quais dias da semana">
                    @foreach ($weekdayNames as $iso => $label)
                        <button type="button" data-iso="{{ $iso }}" aria-pressed="{{ $iso <= 5 ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </span>
                <x-secondary-button size="sm" id="ws-qf-apply">Preencher esses dias</x-secondary-button>
                <x-secondary-button size="sm" id="ws-qf-off" title="Marca folga nos dias da semana escolhidos">Folga nesses dias</x-secondary-button>
                <p id="ws-qf-error" class="w-full text-xs font-bold text-danger" hidden></p>
            </div>
            {{-- Bloqueios e avisos da Conferência só deste funcionário (atualiza a cada salvamento). --}}
            <div id="ws-sheet-issues" class="border-b border-line px-4 py-2 text-sm" aria-live="polite"></div>
            <div class="min-h-0 flex-1 overflow-y-auto">
                <table>
                    <thead><tr><th>Dia</th><th>Entrada</th><th>Saída</th><th></th><th>Trabalho</th><th></th></tr></thead>
                    <tbody id="ws-sheet-body"></tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center gap-3 border-t border-line px-4 py-3 text-xs text-ink-3">
                <p class="min-w-0 flex-1">
                    Ao digitar a entrada, o Lara sugere a saída (em cinza): é só trocar se for outra.
                    <strong>Folga</strong> marca o dia de folga (ou deixe entrada e saída vazias). Os bloqueios da Conferência aparecem no alto e no dia. O intervalo ({{ Fmt::hours($limits->breakMinutes) }}) sai sozinho. Cada dia vai para a grade e salva na hora;
                    as contas aqui são uma prévia: quem decide é a <strong>Conferência</strong>. Ctrl+Z na grade desfaz.
                </p>
                <x-primary-button size="sm" type="button" data-sheet-close>Pronto</x-primary-button>
            </div>
        </dialog>

        <script>
        (function () {
            const B = {{ \Illuminate\Support\Js::from($boot) }};
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const grid = B.grid;
            const empIds = Object.keys(grid);
            const days = B.days;
            const shifts = B.shifts;
            const $ = (sel, root = document) => root.querySelector(sel);
            const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
            const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

            // Mapa das células, para achar sem varrer o DOM.
            const cell = {};
            $$('#ws-grid [data-e]').forEach((el) => { (cell[el.dataset.e] ??= {})[el.dataset.d] = el; });
            const isOutside = (e, d) => !!(B.outside[e] && B.outside[e][d]);
            const isAbsent = (e, d) => !!(B.absent[e] && B.absent[e][d]);
            const rowOf = {};
            $$('#ws-grid tbody tr[data-row]').forEach((tr) => { rowOf[tr.dataset.row] = tr; });
            const isShown = (e) => !(rowOf[e] && rowOf[e].hidden);
            const shownIds = () => empIds.filter(isShown);

            // ---------- desenho ----------
            // Valor do dia: '' (folga), "12" (turno), "12@6" (turno com a saída
            // ajustada em +6 min: compensação marcada na grade) ou "07:00-16:24"
            // (horário digitado, sem turno: método manual).
            let flags = B.result.cells || {};
            const sid = (v) => String(v).split('@')[0];
            const adjOf = (v) => Number(String(v).split('@')[1] || 0);
            const fmtHours = (min) => { const h = Math.floor(min / 60), m = min % 60; return m ? h + 'h' + String(m).padStart(2, '0') : h + 'h'; };
            const compLabel = (m) => (m > 0 ? '+' : '−') + (Math.abs(m) < 60 ? Math.abs(m) : fmtHours(Math.abs(m)));
            const isManual = (v) => /^\d{2}:\d{2}-\d{2}:\d{2}$/.test(String(v));
            const toMin = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };
            // Mesmas contas do WorkTime: saída antes da entrada passa da meia-noite;
            // mais de 6h desconta o intervalo da regra, de 4h a 6h 15 min, até 4h nada.
            const spanOf = (a, b) => { const x = toMin(b) - toMin(a); return x <= 0 ? x + 1440 : x; };
            const workOf = (span) => Math.max(0, span - (span > 360 ? B.limits.break : (span > 240 ? 15 : 0)));
            function minutesOf(v) {
                if (v === '') return 0;
                if (isManual(v)) { const [a, b] = v.split('-'); return workOf(spanOf(a, b)); }
                const s = shifts[sid(v)];
                return s ? s.minutes + adjOf(v) : 0;
            }
            const addMin = (t, m) => {
                const [h, mi] = t.split(':').map(Number);
                const x = ((h * 60 + mi + m) % 1440 + 1440) % 1440;
                return String(Math.floor(x / 60)).padStart(2, '0') + ':' + String(x % 60).padStart(2, '0');
            };

            function draw(e, d) {
                const el = cell[e][d];
                const v = grid[e][d];
                const manual = isManual(v);
                const s = v !== '' && !manual ? shifts[sid(v)] : null;
                const adj = s ? adjOf(v) : 0;
                const [ta, tb] = manual ? v.split('-') : (s ? [s.start, addMin(s.end, adj)] : ['', '']);
                el.innerHTML = ta ? `<span class="ws-t"><span>${ta}</span><span>${tb}</span></span><span class="ws-k">${manual ? '✎' : esc(s.code)}</span>` : (isOutside(e, d) ? '' : '<span class="ws-off">folga</span>');
                el.classList.toggle('is-work', !!s || manual);
                el.classList.toggle('is-manual', manual);
                if (s) el.style.setProperty('--h', s.hue); else el.style.removeProperty('--h');
                if (adj) el.dataset.comp = compLabel(adj); else delete el.dataset.comp;
                const flag = (flags[e] || {})[d];
                el.classList.toggle('is-block', flag === 'block');
                el.classList.toggle('is-warn', flag === 'warn');
                const [, m, dd] = d.split('-');
                el.title = B.names[e] + ' · ' + dd + '/' + m + ' · '
                    + (manual ? 'Digitado ' + v.replace('-', ' a ') : (s ? s.name + ' (' + s.code + ') ' + s.start + ' a ' + addMin(s.end, adj) + (adj ? ' (compensação ' + compLabel(adj) + ' min)' : '') : 'Folga'))
                    + (isAbsent(e, d) ? ' · ' + B.absent[e][d] + ' (RH)' : '')
                    + (isOutside(e, d) ? ' · ' + B.outside[e][d] : '');
            }

            // Estimativa imediata; o salvamento troca pelos números do servidor.
            function drawTotals(e) {
                let min = 0, n = 0;
                days.forEach((d) => { const v = grid[e][d]; if (v !== '') { min += minutesOf(v); n++; } });
                const h = $('[data-total-hours="' + e + '"]'); // só o coordenador e o RH têm a coluna Mês
                if (h) {
                    h.textContent = fmtHours(min);
                    $('[data-total-days="' + e + '"]').textContent = n;
                }
                drawWeeks(e);
            }
            // Coluna "Sem." depois de cada domingo: segunda a domingo, com o mês vizinho.
            function drawWeeks(e) {
                B.weeks.forEach((week) => {
                    const td = $('[data-week="' + e + '|' + week[0] + '"]');
                    if (!td) return;
                    const min = week.reduce((sum, d) => sum + (d in grid[e] ? minutesOf(grid[e][d]) : ((B.edge[e] && B.edge[e][d]) || 0)), 0);
                    td.textContent = min ? fmtHours(min) : '—';
                    td.classList.toggle('is-over', B.models[e] === '5x2' && min > B.limits.weekly);
                    const dm2 = (d) => d.slice(8, 10) + '/' + d.slice(5, 7);
                    td.title = 'Semana de ' + dm2(week[0]) + ' a ' + dm2(week[6]) + ': ' + fmtHours(min)
                        + (B.models[e] === '5x2' ? ' de ' + fmtHours(B.limits.weekly) : '');
                });
            }
            const drawCover = (d) => window.wsCover(d); // conta só as linhas visíveis (filtro)

            // ---------- histórico (desfazer/refazer) ----------
            const undo = [], redo = [];
            let pending = null; // "e|d" => valor anterior, da ação em curso

            const begin = () => { pending = {}; };
            function set(e, d, v) {
                v = String(v);
                if (isOutside(e, d) || grid[e][d] === v) return;
                const k = e + '|' + d;
                if (pending && !(k in pending)) pending[k] = grid[e][d];
                grid[e][d] = v;
                draw(e, d);
            }
            function commit() {
                const changes = pending; pending = null;
                if (!changes || !Object.keys(changes).length) return;
                undo.push(changes); if (undo.length > 100) undo.shift();
                redo.length = 0;
                changed(changes);
            }
            function swap(from, to) {
                const changes = from.pop(); if (!changes) return;
                const back = {};
                Object.entries(changes).forEach(([k, v]) => { const [e, d] = k.split('|'); back[k] = grid[e][d]; grid[e][d] = v; draw(e, d); });
                to.push(back);
                changed(changes);
                document.dispatchEvent(new Event('ws:swapped')); // a folha aberta se redesenha
            }
            function changed(changes) {
                const es = new Set(), ds = new Set();
                Object.keys(changes).forEach((k) => { const [e, d] = k.split('|'); es.add(e); ds.add(d); });
                es.forEach(drawTotals); ds.forEach(drawCover);
                $('#ws-undo').disabled = !undo.length;
                $('#ws-redo').disabled = !redo.length;
                scheduleSave();
            }
            $('#ws-undo').addEventListener('click', () => swap(undo, redo));
            $('#ws-redo').addEventListener('click', () => swap(redo, undo));

            // ---------- pincel ----------
            const firstActive = Object.values(shifts).find((s) => s.active);
            let brush = firstActive ? firstActive.id : '';
            function setBrush(v) {
                brush = String(v);
                $$('[data-brush]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.brush === brush ? 'true' : 'false'));
                $('#ws-comp-opts').hidden = brush !== 'comp';
            }
            $$('[data-brush]').forEach((b) => b.addEventListener('click', () => setBrush(b.dataset.brush)));
            setBrush(brush);
            const byKey = {};
            Object.values(shifts).forEach((s) => { if (s.key) byKey[s.key] = s.id; });

            // ---------- compensação ----------
            // O pincel "comp" não troca o turno: põe (ou tira) o ajuste da saída
            // nos dias de trabalho. Folga não recebe compensação.
            let compSign = 1;
            const compInput = $('#ws-comp-time');
            $$('#ws-comp-sign [data-sign]').forEach((b) => b.addEventListener('click', () => {
                compSign = Number(b.dataset.sign);
                $$('#ws-comp-sign [data-sign]').forEach((x) => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
            }));
            compInput.addEventListener('input', () => compInput.setCustomValidity(''));
            function compAmount() {
                const raw = compInput.value.trim();
                const hm = raw.match(/^(\d{1,2}):([0-5]\d)$/);
                const min = /^\d{1,3}$/.test(raw) ? Number(raw) : (hm ? Number(hm[1]) * 60 + Number(hm[2]) : NaN);
                if (!(min > 0) || min > B.compMax) {
                    compInput.setCustomValidity('Informe quanto a saída muda, de 00:01 a ' + fmtHours(B.compMax) + ' (ex.: 00:06).');
                    compInput.reportValidity();
                    return null;
                }
                compInput.setCustomValidity('');
                return min * compSign;
            }
            // Valor do dia com a compensação posta (on) ou tirada.
            function compValue(e, d, on, amount) {
                const v = grid[e][d];
                if (v === '' || isManual(v)) return v; // horário digitado já é o horário exato
                return on && amount ? sid(v) + '@' + amount : sid(v);
            }
            // O que o pincel põe neste dia (o arrasto guarda {comp, amount}).
            const target = (e, d, p) => (p !== null && typeof p === 'object') ? compValue(e, d, p.comp, p.amount) : p;

            // ---------- pintar com o mouse ----------
            let painting = null; // valor que o arrasto está pondo
            let last = null;     // último dia clicado, para o Shift+clique

            $('#ws-grid').addEventListener('pointerdown', (ev) => {
                const el = ev.target.closest('[data-e]');
                if (!el || ev.button !== 0) return;
                ev.preventDefault();
                const e = el.dataset.e, d = el.dataset.d;
                focusCell(e, d, false);
                if (isOutside(e, d)) return;
                let amount = null;
                if (brush === 'comp' && (amount = compAmount()) === null) return;
                begin();
                if (ev.shiftKey && last && last.e === e) {
                    const a = days.indexOf(last.d), b = days.indexOf(d);
                    const p = brush === 'comp' ? { comp: true, amount } : brush;
                    // Semana recolhida fica de fora do trecho: só se pinta o que se vê.
                    days.slice(Math.min(a, b), Math.max(a, b) + 1).filter((x) => !window.wsWeekHidden?.(x)).forEach((x) => set(e, x, target(e, x, p)));
                    commit();
                } else {
                    // Clicar no que o pincel já pôs desfaz: turno igual volta à folga; compensação igual sai.
                    const p = brush === 'comp'
                        ? { comp: adjOf(grid[e][d]) !== amount, amount }
                        : (sid(grid[e][d]) === brush ? '' : brush);
                    set(e, d, target(e, d, p));
                    if (ev.pointerType === 'touch') commit(); else painting = p;
                }
                last = { e, d };
            });
            document.addEventListener('pointermove', (ev) => {
                if (painting === null) return;
                const hit = document.elementFromPoint(ev.clientX, ev.clientY);
                const el = hit && hit.closest ? hit.closest('#ws-grid [data-e]') : null;
                if (el) set(el.dataset.e, el.dataset.d, target(el.dataset.e, el.dataset.d, painting));
            });
            const stop = () => { if (painting !== null) { painting = null; commit(); } };
            document.addEventListener('pointerup', stop);
            document.addEventListener('pointercancel', stop);

            // ---------- teclado ----------
            let focus = null;
            const shownDays = () => days.filter((d) => !(window.wsWeekHidden && window.wsWeekHidden(d)));
            function focusCell(e, d, scroll = true) {
                if (focus) cell[focus.e][focus.d].tabIndex = -1;
                focus = { e, d };
                const el = cell[e][d];
                el.tabIndex = 0;
                el.focus({ preventScroll: !scroll });
                if (scroll) el.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
            function resetTabStop() {
                if (focus && (!isShown(focus.e) || window.wsWeekHidden?.(focus.d))) { cell[focus.e][focus.d].tabIndex = -1; focus = null; }
                if (focus) return;
                empIds.forEach((e) => days.forEach((d) => { cell[e][d].tabIndex = -1; }));
                const firstShown = shownIds()[0];
                const firstDay = shownDays()[0];
                if (firstShown && firstDay) cell[firstShown][firstDay].tabIndex = 0;
            }
            resetTabStop();
            window.addEventListener('ws:layout', resetTabStop); // semana recolhida/aberta

            $('#ws-grid').addEventListener('keydown', (ev) => {
                const el = ev.target.closest('[data-e]');
                if (!el || ev.ctrlKey || ev.metaKey || ev.altKey) return;
                const e = el.dataset.e, d = el.dataset.d;
                const ids = shownIds(); // setas pulam quem o filtro escondeu
                const vdays = shownDays(); // e os dias das semanas recolhidas
                const ei = ids.indexOf(e), di = Math.max(vdays.indexOf(d), 0);
                const move = (de, dd) => focusCell(
                    ids[Math.min(Math.max(ei + de, 0), ids.length - 1)],
                    vdays[Math.min(Math.max(di + dd, 0), vdays.length - 1)] || d,
                );
                const put = (v) => { begin(); set(e, d, v); commit(); last = { e, d }; move(0, 1); };

                if (ev.key === 'ArrowRight') move(0, 1);
                else if (ev.key === 'ArrowLeft') move(0, -1);
                else if (ev.key === 'ArrowDown') move(1, 0);
                else if (ev.key === 'ArrowUp') move(-1, 0);
                else if (ev.key === 'Home') move(0, -vdays.length);
                else if (ev.key === 'End') move(0, vdays.length);
                else if ((ev.key === ' ' || ev.key === 'Enter') && brush === 'comp') { const a = compAmount(); if (a !== null) put(compValue(e, d, adjOf(grid[e][d]) !== a, a)); }
                else if (ev.key === ' ' || ev.key === 'Enter') put(sid(grid[e][d]) === brush ? '' : brush);
                else if (ev.key === 'c' || ev.key === 'C') { setBrush('comp'); const a = compAmount(); if (a !== null) put(compValue(e, d, adjOf(grid[e][d]) !== a, a)); }
                else if (ev.key === 'Delete' || ev.key === 'Backspace' || ev.key === '0') put('');
                else if (byKey[ev.key]) { setBrush(byKey[ev.key]); put(byKey[ev.key]); }
                else return;
                ev.preventDefault();
            });

            document.addEventListener('keydown', (ev) => {
                if (ev.target.closest('input, textarea, select, [contenteditable], #ws-sheet')) return;
                const k = ev.key.toLowerCase();
                if ((ev.ctrlKey || ev.metaKey) && k === 'z' && !ev.shiftKey) { ev.preventDefault(); swap(undo, redo); }
                else if ((ev.ctrlKey || ev.metaKey) && (k === 'y' || (k === 'z' && ev.shiftKey))) { ev.preventDefault(); swap(redo, undo); }
                else if (!ev.target.closest('[data-e]') && !ev.ctrlKey && !ev.metaKey && !ev.altKey) {
                    if (byKey[ev.key]) setBrush(byKey[ev.key]);
                    else if (ev.key === '0') setBrush('');
                    else if (k === 'c') setBrush('comp');
                }
            });

            // ---------- ações da linha ----------
            const menu = $('#ws-menu');
            const copyBox = $('#ws-menu-copy');
            const copySelect = $('select', copyBox);
            let menuFor = null;
            const closeMenu = () => { menu.hidden = true; copyBox.hidden = true; menuFor = null; };
            $$('[data-row-menu]').forEach((btn) => btn.addEventListener('click', (ev) => {
                ev.stopPropagation();
                if (menuFor === btn.dataset.rowMenu) { closeMenu(); return; }
                menuFor = btn.dataset.rowMenu;
                menu.hidden = false; copyBox.hidden = true;
                const r = btn.getBoundingClientRect();
                menu.style.left = Math.max(8, Math.min(r.left, window.innerWidth - menu.offsetWidth - 8)) + 'px';
                menu.style.top = Math.max(8, Math.min(r.bottom + 4, window.innerHeight - menu.offsetHeight - 8)) + 'px';
                Array.from(copySelect.options).forEach((o) => { o.hidden = o.value === menuFor; });
                copySelect.value = '';
            }));
            document.addEventListener('click', (ev) => { if (!menu.hidden && !menu.contains(ev.target)) closeMenu(); });
            document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') closeMenu(); });
            $('#ws-wrap').addEventListener('scroll', closeMenu, { passive: true });

            // Preenchimento em lote deixa de folga férias/afastamento (e fora do contrato, pelo set).
            const fill = (e, d, v) => set(e, d, v !== '' && isAbsent(e, d) ? '' : v);

            menu.addEventListener('click', (ev) => {
                const action = ev.target.closest('[data-action]')?.dataset.action;
                const e = menuFor;
                if (!action || !e) return;
                if (action === 'copy') { copyBox.hidden = false; copySelect.focus(); return; }
                if (action === 'type') { closeMenu(); openSheet(e, shownIds()); return; }
                begin();
                if (action === 'repeat-week') days.forEach((d, i) => { if (i >= 7) fill(e, d, grid[e][days[i % 7]]); });
                if (action === 'clear') days.forEach((d) => set(e, d, ''));
                commit();
                closeMenu();
            });
            copySelect.addEventListener('change', () => {
                const from = copySelect.value, e = menuFor;
                if (!from || !e) return;
                begin();
                days.forEach((d) => fill(e, d, grid[from][d]));
                commit();
                closeMenu();
            });

            // ---------- marcar funcionários ----------
            // Só os visíveis: o filtro desmarca quem ele esconde, e "todos" é
            // "todos os que aparecem".
            const checks = $$('[data-check]');
            const checkAll = $('#ws-check-all');
            const shownChecks = () => checks.filter((c) => isShown(c.dataset.check));
            const checkedIds = () => checks.filter((c) => c.checked).map((c) => c.dataset.check);
            window.wsCheckedIds = checkedIds; // o menu do PDF abre com os marcados
            // Limpar a escala dos marcados: o mês inteiro vira folga (Ctrl+Z desfaz).
            const clearChecked = $('#ws-clear-checked');
            clearChecked.addEventListener('click', () => {
                const ids = checkedIds();
                if (!ids.length) return;
                const who = ids.length === 1 ? B.names[ids[0]] : ids.length + ' funcionários marcados';
                if (!confirm('Deixar de folga o mês inteiro de ' + who + '? Dá para desfazer com Ctrl+Z.')) return;
                begin();
                ids.forEach((e) => days.forEach((d) => set(e, d, '')));
                commit();
            });
            function drawWho() {
                const n = checkedIds().length, total = shownChecks().length;
                clearChecked.style.display = n ? '' : 'none';
                $('span', clearChecked).textContent = 'Limpar a escala (' + n + ')';
                $('#ws-pattern-who').textContent = n ? (n === 1 ? '1 funcionário marcado' : n + ' funcionários marcados') : 'marque na grade (caixa ao lado do nome)';
                $('#ws-pattern-apply').textContent = n ? 'Preencher ' + (n === 1 ? '1 funcionário' : n + ' funcionários') : 'Preencher';
                checkAll.checked = n > 0 && n === total;
                checkAll.indeterminate = n > 0 && n < total;
            }
            checks.forEach((c) => c.addEventListener('change', () => { autoModel(); drawWho(); }));
            checkAll.addEventListener('change', () => { shownChecks().forEach((c) => { c.checked = checkAll.checked; }); autoModel(); drawWho(); });
            $$('[data-select]').forEach((b) => b.addEventListener('click', () => {
                const which = b.dataset.select;
                checks.forEach((c) => { c.checked = isShown(c.dataset.check) && (which === 'all' || B.models[c.dataset.check] === which); });
                autoModel();
                drawWho();
            }));
            document.addEventListener('ws:filtered', () => {
                checks.forEach((c) => { if (!isShown(c.dataset.check)) c.checked = false; });
                drawWho();
                resetTabStop();
                closeMenu();
            });

            // ---------- padrão ----------
            const panel = $('#ws-pattern');
            $('#ws-pattern-toggle').addEventListener('click', (ev) => {
                panel.hidden = !panel.hidden;
                ev.currentTarget.setAttribute('aria-expanded', String(!panel.hidden));
            });
            let model = $('#ws-pattern-model [aria-pressed="true"]').dataset.model;
            function setModel(m) {
                model = m;
                $$('#ws-pattern-model [data-model]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.model === m ? 'true' : 'false'));
                $$('#ws-pattern [data-part]').forEach((p) => { p.hidden = p.dataset.part !== m; });
            }
            // Marcou só gente de um modelo: o padrão acompanha.
            function autoModel() {
                const ms = new Set(checkedIds().map((id) => B.models[id]).filter(Boolean));
                if (ms.size === 1) setModel([...ms][0]);
            }
            $$('#ws-pattern-model [data-model]').forEach((b) => b.addEventListener('click', () => setModel(b.dataset.model)));
            $$('#ws-pattern-off [data-iso]').forEach((b) => b.addEventListener('click', () => {
                if (b.getAttribute('aria-pressed') === 'true') { b.setAttribute('aria-pressed', 'false'); return; }
                const on = $$('#ws-pattern-off [aria-pressed="true"]');
                if (on.length >= 2) on[0].setAttribute('aria-pressed', 'false');
                b.setAttribute('aria-pressed', 'true');
            }));
            const first = $('#ws-pattern-first');
            const syncFirst = () => $$('#ws-pattern-start [data-first]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.first === first.value ? 'true' : 'false'));
            $$('#ws-pattern-start [data-first]').forEach((b) => b.addEventListener('click', () => { first.value = b.dataset.first; syncFirst(); }));
            first.addEventListener('change', syncFirst);

            const patternError = $('#ws-pattern-error');
            const showPatternError = (text) => { patternError.textContent = text; patternError.hidden = false; };
            $('#ws-pattern-apply').addEventListener('click', async (ev) => {
                const ids = checkedIds();
                patternError.hidden = true;
                if (!ids.length) return showPatternError('Marque na grade quem vai receber o padrão (caixa ao lado do nome).');
                const body = { employee_ids: ids.map(Number), pattern: model, work_shift_id: Number($('#ws-pattern-shift').value) };
                if (model === '5x2') body.off_weekdays = $$('#ws-pattern-off [aria-pressed="true"]').map((b) => Number(b.dataset.iso));
                else body.first_day = first.value;

                const button = ev.currentTarget;
                button.disabled = true;
                try {
                    const res = await fetch(B.patternUrl, { method: 'POST', body: JSON.stringify(body),
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) return showPatternError(data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Não foi possível aplicar o padrão.'));
                    begin();
                    Object.entries(data.dates).forEach(([e, dates]) => {
                        const on = new Set(dates);
                        days.forEach((d) => set(e, d, on.has(d) ? data.shift_id : ''));
                    });
                    commit();
                } catch (e) {
                    showPatternError('Não foi possível aplicar o padrão agora. Tente de novo.');
                } finally {
                    button.disabled = false;
                }
            });

            // ---------- método manual: digitar entrada e saída ----------
            // Uma folha por funcionário, um dia por linha. Cada dia completo vai
            // para a grade na hora ("07:00-16:24", sem turno) e entra no
            // desfazer e no salvamento automático. As contas aqui são prévia: a
            // conferência do servidor (ScheduleValidator) é quem decide.
            const sheet = $('#ws-sheet');
            const sheetBody = $('#ws-sheet-body');
            const WD = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
            const dateOf = (d) => { const [y, m, dd] = d.split('-').map(Number); return new Date(Date.UTC(y, m - 1, dd)); };
            const ymd = (dt) => dt.toISOString().slice(0, 10);
            const isoDay = (d) => dateOf(d).getUTCDay() || 7; // 1 = segunda … 7 = domingo
            const dm = (d) => d.slice(8, 10) + '/' + d.slice(5, 7);
            let sheetList = [], sheetAt = 0;
            const sheetE = () => sheetList[sheetAt];

            // Horários que a linha mostra para o valor da grade.
            function timesOf(v) {
                if (v === '') return ['', ''];
                if (isManual(v)) return v.split('-');
                const s = shifts[sid(v)];
                return s ? [s.start, addMin(s.end, adjOf(v))] : ['', ''];
            }
            // Semanas de segunda a domingo que tocam o mês (com os dias do mês vizinho).
            function sheetWeeks() {
                const weeks = [];
                let monday = dateOf(days[0]);
                monday.setUTCDate(monday.getUTCDate() - (isoDay(days[0]) - 1));
                while (ymd(monday) <= days[days.length - 1]) {
                    const w = [];
                    for (let i = 0; i < 7; i++) { const x = new Date(monday); x.setUTCDate(x.getUTCDate() + i); w.push(ymd(x)); }
                    weeks.push(w);
                    monday.setUTCDate(monday.getUTCDate() + 7);
                }
                return weeks;
            }

            function openSheet(e, list) {
                sheetList = list.length ? list : [e];
                sheetAt = Math.max(0, sheetList.indexOf(String(e)));
                $('#ws-qf-error').hidden = true;
                renderSheet();
                if (!sheet.open) sheet.showModal();
                const firstInput = $('input[data-in]:not(:disabled)', sheetBody);
                if (firstInput) firstInput.focus();
            }
            $('#ws-type-open').addEventListener('click', () => {
                const checked = checkedIds();
                const list = checked.length ? checked : shownIds();
                if (list.length) openSheet(list[0], list);
            });
            $$('[data-sheet-close]', sheet).forEach((b) => b.addEventListener('click', () => sheet.close()));
            sheet.addEventListener('click', (ev) => { if (ev.target === sheet) sheet.close(); }); // clique fora
            $$('[data-sheet-nav]', sheet).forEach((b) => b.addEventListener('click', () => {
                sheetAt = Math.min(Math.max(sheetAt + Number(b.dataset.sheetNav), 0), sheetList.length - 1);
                renderSheet();
            }));
            document.addEventListener('ws:swapped', () => { if (sheet.open) renderSheet(); });

            function renderSheet() {
                const e = sheetE();
                $('#ws-sheet-title').textContent = 'Digitar horários — ' + B.names[e];
                $('#ws-sheet-sub').textContent = (B.models[e] || 'sem modelo') + (sheetList.length > 1 ? ' · ' + (sheetAt + 1) + ' de ' + sheetList.length : '');
                $('[data-sheet-nav="-1"]', sheet).disabled = sheetAt === 0;
                $('[data-sheet-nav="1"]', sheet).disabled = sheetAt >= sheetList.length - 1;
                let html = '';
                sheetWeeks().forEach((week, wi) => {
                    week.forEach((d) => {
                        if (!days.includes(d)) return;
                        const v = grid[e][d];
                        const [tin, tout] = timesOf(v);
                        const s = v !== '' && !isManual(v) ? shifts[sid(v)] : null;
                        const out = isOutside(e, d);
                        const tag = out ? B.outside[e][d] : [s ? 'turno ' + s.code : '', isAbsent(e, d) ? B.absent[e][d] + ' (RH)' : ''].filter(Boolean).join(' · ');
                        const iso = isoDay(d);
                        html += `<tr data-sd="${d}" class="${iso >= 6 ? 'is-weekend' : ''} ${v === '' ? 'is-off' : ''}">`
                            + `<th><b class="text-ink">${WD[iso % 7]}</b> ${dm(d)}${tag ? `<div class="text-[11px] text-ink-3">${esc(tag)}</div>` : ''}</th>`
                            + `<td><input type="time" step="60" data-in value="${tin}" ${out ? 'disabled' : ''} aria-label="Entrada em ${dm(d)}"></td>`
                            + `<td><input type="time" step="60" data-out value="${tout}" ${out ? 'disabled' : ''} aria-label="Saída em ${dm(d)}"></td>`
                            + `<td><button type="button" class="ws-off-btn" data-off aria-pressed="${v === '' ? 'true' : 'false'}" ${out ? 'disabled' : ''} title="Folga em ${dm(d)}">Folga</button></td>`
                            + `<td data-work class="font-mono"></td><td data-note class="text-xs"></td></tr>`;
                    });
                    html += `<tr class="ws-week-sum" data-week="${wi}"><td colspan="6"></td></tr>`;
                });
                sheetBody.innerHTML = html;
                sheetTotals();
            }

            // Teto do dia: com o acordo só da pessoa (ficha), o da compensação.
            function capOf(e) { return B.compensates[e] ? B.limits.compCap : B.limits.dailyCap; }

            // Trabalho de cada dia, avisos e o total de cada semana (com o mês vizinho).
            function sheetTotals() {
                const e = sheetE();
                const is5x2 = B.models[e] === '5x2';
                $$('tr[data-sd]', sheetBody).forEach((tr) => {
                    const d = tr.dataset.sd, v = grid[e][d], min = minutesOf(v);
                    const tin = $('[data-in]', tr).value, tout = $('[data-out]', tr).value;
                    const work = $('[data-work]', tr), note = $('[data-note]', tr);
                    tr.classList.toggle('is-off', v === '');
                    $('[data-off]', tr).setAttribute('aria-pressed', v === '' ? 'true' : 'false');
                    note.className = 'text-xs';
                    if ((tin === '') !== (tout === '')) { work.textContent = ''; note.textContent = tin === '' ? 'falta a entrada' : 'falta a saída'; note.classList.add('is-bad'); return; }
                    if (tin !== '' && tin === tout) { work.textContent = ''; note.textContent = 'entrada e saída iguais'; note.classList.add('is-bad'); return; }
                    if (v === '') work.innerHTML = '<span class="ws-off-pill">Folga</span>'; else work.textContent = fmtHours(min);
                    note.textContent = '';
                    if (v !== '' && is5x2 && min > capOf(e)) { note.textContent = 'passa de ' + fmtHours(capOf(e)); note.classList.add('is-bad'); }
                    else if (v !== '' && is5x2 && min > B.limits.daily) { note.textContent = 'compensação: acima de ' + fmtHours(B.limits.daily); }
                });
                sheetWeeks().forEach((week, wi) => {
                    let min = 0, off = 0, edge = 0, extra = 0;
                    const knowsEdge = Object.keys(B.edge[e] || {}).length > 0; // mês vizinho já montado
                    week.forEach((d) => {
                        let m;
                        if (days.includes(d)) m = minutesOf(grid[e][d]);
                        else { m = (B.edge[e] && B.edge[e][d]) || 0; edge += m; }
                        min += m; if (!m) off++;
                        // Folga que conta no máximo (mesma régua da WeeklyRestMaxRule).
                        if (!m && !isAbsent(e, d) && !isOutside(e, d) && !(d in B.restFree) && (days.includes(d) || knowsEdge)) extra++;
                    });
                    const cell = $(`tr[data-week="${wi}"] td`, sheetBody);
                    const over = is5x2 && min > B.limits.weekly;
                    const fewOff = is5x2 && off < B.limits.rest; // bloqueia
                    const manyOff = is5x2 && min > 0 && extra > B.limits.rest; // só avisa; semana em branco não conta
                    const neighbor = edge ? ` (com ${fmtHours(edge)} de ${week[0] < days[0] ? B.monthNames.before : B.monthNames.after})` : '';
                    cell.innerHTML = `Semana ${dm(week[0])} a ${dm(week[6])}: <span class="${over ? 'is-bad' : (is5x2 ? 'is-ok' : '')}">${fmtHours(min)}</span>`
                        + (is5x2 ? ` de ${fmtHours(B.limits.weekly)}` : '') + esc(neighbor)
                        + ` · <span class="${fewOff ? 'is-bad' : (manyOff ? 'is-many' : '')}">${off} folga(s)</span>${manyOff ? ' · o máximo é ' + B.limits.rest : ''}`;
                });
                sheetIssues();
            }

            // Bloqueios e avisos da Conferência deste funcionário: no alto da folha
            // e marcados no dia. Vêm do último salvamento; enquanto o próximo não
            // volta, aparece "Conferindo…".
            let lastIssues = (B.result && B.result.issues) || [];
            let sheetChecking = false;
            function sheetIssues() {
                const e = sheetE(), box = $('#ws-sheet-issues');
                const mine = lastIssues.filter((i) => String(i.employee_id) === String(e));
                const blocks = mine.filter((i) => i.severity === 'block'), warns = mine.filter((i) => i.severity === 'warn');
                const byDay = {};
                mine.forEach((i) => (i.dates || []).forEach((d) => (byDay[d] ??= []).push(i)));
                $$('tr[data-sd]', sheetBody).forEach((tr) => {
                    const list = byDay[tr.dataset.sd] || [];
                    const hasBlock = list.some((i) => i.severity === 'block');
                    tr.classList.toggle('is-blocked', hasBlock);
                    tr.classList.toggle('is-warned', !hasBlock && list.length > 0);
                    tr.title = list.map((i) => (i.severity === 'block' ? 'Bloqueio: ' : 'Aviso: ') + i.message).join('\n');
                    const note = $('[data-note]', tr);
                    if (list.length && note.textContent === '') {
                        note.innerHTML = `<span class="ws-iss ${hasBlock ? '' : 'is-warn'}">${hasBlock ? 'bloqueio' : 'aviso'}${list.length > 1 ? ' (' + list.length + ')' : ''}</span>`;
                    }
                });
                const li = (i) => `<li data-goto="${esc((i.dates || [])[0] || '')}">${esc(i.message)}</li>`;
                let html = sheetChecking ? '<p class="text-xs text-ink-3">Conferindo…</p>' : '';
                if (blocks.length) html += `<p class="font-bold text-danger">${blocks.length} bloqueio(s) — não publica</p><ul class="mt-1 list-disc pl-5 text-ink-2">${blocks.map(li).join('')}</ul>`;
                if (warns.length) html += `<p class="mt-1 font-bold text-warn">${warns.length} aviso(s)</p><ul class="mt-1 list-disc pl-5 text-ink-2">${warns.map(li).join('')}</ul>`;
                if (!mine.length && !sheetChecking) html += '<p class="text-ok">Nenhum bloqueio nem aviso para ' + esc(B.names[e]) + '.</p>';
                box.innerHTML = html;
            }
            $('#ws-sheet-issues').addEventListener('click', (ev) => {
                const li = ev.target.closest('[data-goto]');
                const tr = li && li.dataset.goto ? $(`tr[data-sd="${li.dataset.goto}"]`, sheetBody) : null;
                if (tr) { tr.scrollIntoView({ behavior: 'smooth', block: 'center' }); $('[data-in]', tr)?.focus(); }
            });
            document.addEventListener('ws:dirty', () => { sheetChecking = true; if (sheet.open) sheetIssues(); });
            document.addEventListener('ws:validated', (ev) => {
                lastIssues = ev.detail || [];
                sheetChecking = false;
                if (sheet.open) sheetTotals();
            });

            // Botão Folga do dia: limpa entrada e saída e grava a folga.
            sheetBody.addEventListener('click', (ev) => {
                const b = ev.target.closest('[data-off]');
                if (!b || b.disabled) return;
                const tr = b.closest('tr[data-sd]'), e = sheetE(), d = tr.dataset.sd;
                $('[data-in]', tr).value = ''; $('[data-out]', tr).value = '';
                keepTyped($('[data-out]', tr));
                if (grid[e][d] !== '') { begin(); set(e, d, ''); commit(); }
                sheetTotals();
            });

            // Digitou entrada e saída: o dia vai para a grade. Igual ao turno que já
            // estava, fica o turno; as duas vazias, folga; só uma, espera a outra.
            // Saída sugerida para a entrada digitada: o turno do setor que começa
            // nessa hora e cabe no modelo; senão, 5x2 = limite do dia + intervalo
            // (07:00 → 16:24) e 12x36 = plantão de 12h (07:00 → 19:00).
            function suggestOut(e, tin) {
                const is12 = B.models[e] === '12x36';
                const fits = (x) => x.active && x.start === tin && (is12 ? x.minutes > B.limits.daily : x.minutes <= capOf(e));
                const s = Object.values(shifts).find(fits);
                if (s) return s.end;
                if (is12) return addMin(tin, B.limits.shift12x36);
                const d = B.limits.daily;
                return addMin(tin, d + (d + B.limits.break > 360 ? B.limits.break : (d + 15 > 240 ? 15 : 0)));
            }
            // Só preenche a saída vazia ou a que ainda é sugestão; digitou a saída, ela fica.
            function suggestInto(e, inEl, outEl) {
                if (outEl.value !== '' && outEl.dataset.suggested !== '1') return;
                const next = inEl.value === '' ? '' : suggestOut(e, inEl.value);
                outEl.value = next;
                outEl.classList.toggle('is-suggested', next !== '');
                outEl.dataset.suggested = next === '' ? '' : '1';
            }
            function keepTyped(outEl) { outEl.dataset.suggested = ''; outEl.classList.remove('is-suggested'); }

            sheetBody.addEventListener('change', (ev) => {
                const tr = ev.target.closest('tr[data-sd]');
                if (!tr) return;
                if (ev.target.matches('[data-in]')) suggestInto(sheetE(), ev.target, $('[data-out]', tr));
                else if (ev.target.matches('[data-out]')) keepTyped(ev.target);
                const e = sheetE(), d = tr.dataset.sd, v = grid[e][d];
                const tin = $('[data-in]', tr).value, tout = $('[data-out]', tr).value;
                let next = null;
                if (tin === '' && tout === '') next = '';
                else if (tin !== '' && tout !== '' && tin !== tout) {
                    const [a, b] = timesOf(v);
                    next = (v !== '' && a === tin && b === tout) ? v : tin + '-' + tout;
                }
                if (next !== null && next !== v) { begin(); set(e, d, next); commit(); }
                sheetTotals();
            });

            // Preencher de uma vez os dias da semana escolhidos (férias, afastamento e fora do contrato ficam de folga).
            $('#ws-qf-in').addEventListener('change', () => suggestInto(sheetE(), $('#ws-qf-in'), $('#ws-qf-out')));
            $('#ws-qf-out').addEventListener('change', () => keepTyped($('#ws-qf-out')));
            $$('#ws-qf-days [data-iso]').forEach((b) => b.addEventListener('click', () => b.setAttribute('aria-pressed', b.getAttribute('aria-pressed') === 'true' ? 'false' : 'true')));
            $('#ws-qf-off').addEventListener('click', () => {
                const isos = $$('#ws-qf-days [aria-pressed="true"]').map((b) => Number(b.dataset.iso)), err = $('#ws-qf-error');
                err.hidden = true;
                if (!isos.length) { err.textContent = 'Escolha ao menos um dia da semana.'; err.hidden = false; return; }
                const e = sheetE();
                begin();
                days.forEach((d) => { if (isos.includes(isoDay(d))) set(e, d, ''); });
                commit();
                renderSheet();
            });
            $('#ws-qf-apply').addEventListener('click', () => {
                const tin = $('#ws-qf-in').value, tout = $('#ws-qf-out').value, err = $('#ws-qf-error');
                const isos = $$('#ws-qf-days [aria-pressed="true"]').map((b) => Number(b.dataset.iso));
                err.hidden = true;
                const fail = (t) => { err.textContent = t; err.hidden = false; };
                if (!tin || !tout) return fail('Digite a entrada e a saída.');
                if (tin === tout) return fail('A entrada e a saída são iguais.');
                if (!isos.length) return fail('Escolha ao menos um dia da semana.');
                const e = sheetE();
                begin();
                days.forEach((d) => { if (isos.includes(isoDay(d))) fill(e, d, tin + '-' + tout); });
                commit();
                renderSheet();
            });

            // ---------- salvamento automático ----------
            const saveEl = $('#ws-save');
            let timer = null, saving = false, again = false, dirty = false;
            const saveState = (state, text) => { saveEl.dataset.state = state; saveEl.textContent = text; };
            function scheduleSave() {
                document.dispatchEvent(new Event('ws:dirty'));
                dirty = true;
                saveState('dirty', 'Mudanças ainda não salvas…');
                lockPublish();
                clearTimeout(timer);
                timer = setTimeout(save, 900);
            }
            async function save() {
                if (saving) { again = true; return; }
                saving = true; again = false; dirty = false;
                saveState('saving', 'Salvando…');
                const cells = {};
                empIds.forEach((e) => days.forEach((d) => { if (grid[e][d] !== '') (cells[e] ??= {})[d] = grid[e][d]; }));
                try {
                    const res = await fetch(B.saveUrl, { method: 'PUT', body: JSON.stringify({ cells }),
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || 'Não foi possível salvar.');
                    if (!again && !dirty) {
                        apply(data);
                        saveState('saved', 'Tudo salvo às ' + data.saved_at);
                    }
                } catch (err) {
                    dirty = true;
                    saveState('error', err.message + ' Clique aqui para tentar de novo.');
                } finally {
                    saving = false;
                    if (again) save();
                }
            }
            // Prévia e rascunhos leem a grade gravada: esperam o salvamento terminar.
            async function whenSaved() {
                clearTimeout(timer);
                if (dirty && !saving) save();
                while (saving) await new Promise((r) => setTimeout(r, 100));
                if (dirty) throw new Error('A grade não foi salva.');
            }
            $$('[data-ws-preview]').forEach((a) => a.addEventListener('click', async (ev) => {
                if (!dirty && !saving) return; // tudo salvo: o link abre sozinho
                ev.preventDefault();
                const tab = window.open('', '_blank'); // já no clique, senão o navegador bloqueia
                try { await whenSaved(); if (tab) tab.location = a.href; else window.location = a.href; }
                catch (e) { if (tab) tab.close(); }
            }));
            $$('form[data-ws-draft]').forEach((form) => form.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                if (form.dataset.confirm && !confirm(form.dataset.confirm)) return;
                try { await whenSaved(); form.submit(); } catch (e) { alert('A última mudança da grade não foi salva. Tente de novo.'); }
            }));

            saveEl.addEventListener('click', () => { if (saveEl.dataset.state === 'error') save(); });

            window.addEventListener('beforeunload', (ev) => {
                if (dirty || saving) { ev.preventDefault(); ev.returnValue = ''; }
            });

            // ---------- conferência e publicação ----------
            const issuesBox = $('#ws-issues');

            function apply(data) {
                flags = data.cells || {};
                empIds.forEach((e) => days.forEach((d) => draw(e, d)));
                Object.entries(data.totals || {}).forEach(([e, t]) => {
                    const h = $('[data-total-hours="' + e + '"]');
                    if (!h) return;
                    h.textContent = t.label;
                    $('[data-total-days="' + e + '"]').textContent = t.days;
                    $('[data-total-rest="' + e + '"]').textContent = t.offs + ' folga(s) · ' + t.sundays + ' dom.';
                });
                drawIssues(data);
                document.dispatchEvent(new CustomEvent('ws:validated', { detail: data.issues || [] }));
                $$('#ws-status [data-status]').forEach((p) => { p.hidden = p.dataset.status !== data.status; });
                unlockPublish(data);
            }

            function drawIssues(data) {
                const blocks = data.issues.filter((i) => i.severity === 'block');
                const warns = data.issues.filter((i) => i.severity === 'warn');
                const list = (items) => items.map((i) =>
                    `<li class="ws-issue" data-issue-e="${esc(i.employee_id)}" data-issue-d="${esc((i.dates || []).join(','))}" title="Mostrar na grade"><strong class="text-ink">${esc(B.names[i.employee_id] || '')}</strong>: ${esc(i.message)}</li>`).join('');
                let html = '<h3 class="font-display text-base font-semibold text-ink">Conferência</h3>';
                if (!data.issues.length) html += '<p class="mt-2 text-sm text-ok">Nenhum bloqueio nem aviso. A escala pode ser enviada ao RH.</p>';
                if (blocks.length) html += `<p class="mt-3 text-sm font-bold text-danger">${blocks.length} bloqueio(s) — não publica</p><ul class="mt-1 text-sm text-ink-2">${list(blocks)}</ul>`;
                if (warns.length) html += `<p class="mt-3 text-sm font-bold text-warn">${warns.length} aviso(s) — publica com justificativa</p><ul class="mt-1 text-sm text-ink-2">${list(warns)}</ul>`;
                if (data.issues.length) html += '<p class="mt-3 text-xs text-ink-3">Clique num item para ver os dias na grade.</p>';
                issuesBox.innerHTML = html;
                const just = $('#ws-justification');
                if (just) just.hidden = warns.length === 0;
            }

            // Clicar num problema mostra os dias na grade.
            issuesBox.addEventListener('click', (ev) => {
                const li = ev.target.closest('[data-issue-e]');
                if (!li || !cell[li.dataset.issueE]) return;
                if (!isShown(li.dataset.issueE)) window.wsClearFilters(); // a linha estava escondida pelo filtro
                const row = cell[li.dataset.issueE];
                const els = (li.dataset.issueD ? li.dataset.issueD.split(',') : []).map((d) => row[d]).filter(Boolean);
                if (!els.length) els.push(row[days[0]]);
                window.wsOpenWeeksOf?.(els.map((el) => el.dataset.d)); // o dia estava numa semana recolhida
                els.forEach((el) => { el.classList.remove('is-pulse'); void el.offsetWidth; el.classList.add('is-pulse'); });
                els[0].scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
            });
            drawIssues(B.result); // os itens vindos do servidor também ficam clicáveis

            const publishButton = $('#ws-publish-button');
            const publishNote = $('#ws-publish-note');
            function lockPublish() {
                if (!publishButton) return;
                publishButton.disabled = true;
                publishNote.textContent = 'Aguarde o salvamento para enviar.';
            }
            function unlockPublish(data) {
                if (!publishButton) return;
                const published = data.status === 'published';
                publishButton.disabled = !data.can_publish || published;
                publishNote.textContent = !data.can_publish ? 'Corrija os bloqueios para enviar.' : (published ? 'Nada mudou desde a última publicação.' : '');
            }
        })();
        </script>
    @endif
</x-app-layout>

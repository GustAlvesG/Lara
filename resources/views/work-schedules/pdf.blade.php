{{--
    PDF da escala (versão publicada ou prévia). A casca: CSS, cabeçalho e o
    formato escolhido (30/12/2026), um arquivo por formato em pdf/:
    semanal (padrão, o do mural), mes, individual e turno. O rodapé é do
    WorkScheduleController::pdfFooter.

    Nenhum formato leva total por pessoa (decisão de 30/12/2026): no mural,
    folga a mais ou a menos vira intriga. Os totais ficam na tela da versão.

    "Só alguns" (funcionarios[]): o controller já filtrou $employees; $total é
    quantos a escala tem. Prévia (28/12/2026): $version nulo e $preview com os
    totais da conferência. CSS próprio: o dompdf não lê o Tailwind. Largura de
    coluna só em % (em mm o dompdf ignora com table-layout fixed).
--}}
@php
    use App\Services\WorkSchedule\Fmt;
    use App\Services\WorkSchedule\ScheduleSheet;

    $format = $format ?? ScheduleSheet::WEEKLY;
    $sectorName = $version?->snapshot['sector'] ?? $schedule->sector?->name;
    $dayNames = ['SEG', 'TER', 'QUA', 'QUI', 'SEX', 'SÁB', 'DOM'];
    $shade = fn ($day) => isset($holidays[$day->toDateString()]) ? 'hol' : ($day->isWeekend() ? 'we' : '');
    $entryOn = fn ($employee, $day) => $entries[$employee['id']][$day->toDateString()] ?? null;
    $statusOn = fn ($employee, $day) => $statuses[$employee['id']][$day->toDateString()] ?? null;
    $restClass = fn ($status) => match ($status) { null => 'fo', 'out' => 'x', default => 'ab' };
    $compLabel = fn ($entry) => ($entry['compensation'] > 0 ? '+' : '−') . Fmt::hours(abs($entry['compensation']));
    // Equipe que cabe numa página: a semana não se parte. Maior: cada semana começa em folha nova.
    // A primeira vem sempre logo abaixo do cabeçalho, senão a página 1 sairia vazia.
    $weekStyle = fn (bool $first) => $first ? '' : (count($employees) <= 24 ? 'page-break-inside: avoid' : 'page-break-before: always');
    $hasCompensation = collect($entries)->contains(fn ($own) => collect($own)->contains(fn ($e) => !empty($e['compensation'])));
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Escala</title>
    <style>
        {{-- Carlito (resources/fonts/carlito): estreita, deixa a letra maior na mesma coluna. --}}
        @foreach (['normal' => 'Regular', 'bold' => 'Bold'] as $weight => $file)
        @font-face { font-family: 'Carlito'; font-weight: {{ $weight }}; font-style: normal; src: url('{{ str_replace('\\', '/', resource_path("fonts/carlito/Carlito-{$file}.ttf")) }}') format('truetype'); }
        @endforeach
        @page { margin: 10mm 10mm 14mm; }
        body { font-family: Carlito, DejaVu Sans, sans-serif; font-size: 9pt; color: #1E1215; margin: 0; }
        p { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        td, th { text-align: center; vertical-align: middle; line-height: 1; }

        .top { border-bottom: 2pt solid #8A1538; margin-bottom: 7pt; }
        .top td { text-align: left; padding: 0 0 5pt; }
        .top h1 { font-size: 19pt; line-height: 1; margin: 0; color: #8A1538; }
        .top .sub { font-size: 12pt; margin-top: 2pt; }
        .top td.r { text-align: right; font-size: 8.5pt; line-height: 1.2; color: #5A4A4E; }
        .preview { border: 1pt solid #8A1538; color: #8A1538; padding: 3pt 6pt; margin-bottom: 7pt; font-weight: bold; }
        .note { margin-bottom: 6pt; color: #5A4A4E; }

        /* Semana: ver $weekStyle. A que passa da página quebra e repete o cabeçalho. */
        .week { margin-bottom: 9pt; }
        .wt { font-size: 10.5pt; font-weight: bold; margin-bottom: 3pt; color: #8A1538; }
        .g th { background: #EEEAEA; padding: 3pt 1pt; border-bottom: 1pt solid #8A1538; }
        .g th .dn { font-size: 7.5pt; font-weight: normal; color: #5A4A4E; }
        .g th .dd { font-size: 12.5pt; }
        .g th .hn { font-size: 6.5pt; font-weight: normal; }
        .g th.we { background: #DDD5D7; }
        .g th.hol { background: #F7DC9A; }
        .g td { line-height: .8; padding: 2pt 1pt; border-bottom: .5pt solid #D0C7C9; border-left: .5pt solid #E3DDDE; font-size: 9.5pt; }
        .g th.n, .g td.n { text-align: left; padding-left: 4pt; border-left: 0; font-weight: bold; }
        .g .n small { font-weight: normal; color: #5A4A4E; font-size: 7.5pt; }
        .g .z td { background: #FAF7F8; }
        .g td.on { font-weight: bold; }
        .g td .out { font-weight: normal; }
        .g td.fo { background: #E3E8EE; color: #33485E; font-size: 8.5pt; font-weight: bold; }
        .g td.ab { background: #FBEFD8; color: #7A4800; font-size: 8.5pt; font-weight: bold; }
        .g td.x { background: #F1EFEF; color: #8C7C80; }
        .cp { font-size: 7pt; color: #8A1538; font-weight: bold; }
        .lg { font-size: 8pt; color: #5A4A4E; margin-top: 4pt; line-height: 1.2; }
        .sw { padding: 1pt 5pt; }
    </style>
</head>
<body>
    @if ($format !== ScheduleSheet::INDIVIDUAL)
        @include('work-schedules.pdf.top', ['title' => $sectorName, 'subtitle' => 'Escala de ' . $schedule->monthLabel(), 'extra' => null])
        @if (count($employees) < $total)
            <p class="note"><strong>{{ count($employees) }} de {{ $total }} funcionário(s)</strong> desta escala.</p>
        @endif
    @endif

    @include('work-schedules.pdf.' . $format)
</body>
</html>

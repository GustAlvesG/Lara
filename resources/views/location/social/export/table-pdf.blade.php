{{-- Agenda dos espaços sociais em tabela (dompdf: CSS simples, sem Tailwind),
     no formato da planilha da secretaria: faixa vermelha, Requisição em duas
     colunas (Consumo no bar / Abastecimento) e mesas e cadeiras em
     Informações gerais. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 22px 24px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .band { background: #C0504D; color: #fff; font-size: 13px; font-weight: bold; text-align: center; padding: 8px; }
        th, td { border: 1px solid #555; padding: 5px 6px; }
        th { background: #fff; font-weight: bold; text-align: center; }
        tr.spacer td { background: #C0504D; border-color: #C0504D; height: 6px; padding: 0; }
        td.x { text-align: center; font-weight: bold; }
        .empty { padding: 18px; text-align: center; color: #555; }
        .foot { margin-top: 8px; font-size: 8.5px; color: #555; }
    </style>
</head>
<body>
    <table>
        <tr><td class="band" colspan="{{ $withStage ? 9 : 8 }}">{{ $title }}</td></tr>
        <tr>
            <th rowspan="2" style="width: 7%">Data</th>
            <th rowspan="2" style="width: 12%">Horário</th>
            <th rowspan="2" style="width: 15%">Local</th>
            <th rowspan="2" style="width: 13%">Evento</th>
            <th rowspan="2">Responsável</th>
            <th colspan="2">Requisição</th>
            <th rowspan="2" style="width: 15%">Informações gerais</th>
            @if ($withStage)<th rowspan="2" style="width: 11%">Situação</th>@endif
        </tr>
        <tr>
            <th style="width: 7%">Consumo no bar</th>
            <th style="width: 8%">Abastecimento</th>
        </tr>
        @forelse ($rows as $row)
            <tr>
                <td>{{ $row['date'] }}</td>
                <td>{{ $row['time'] }}</td>
                <td>{{ $row['place'] }}</td>
                <td>{{ $row['event'] }}</td>
                <td>{{ $row['member'] }}</td>
                <td class="x">{{ $row['bar'] ? 'X' : '' }}</td>
                <td class="x">{{ $row['supply'] ? 'X' : '' }}</td>
                <td>{{ $row['info'] }}</td>
                @if ($withStage)<td>{{ $row['stage'] }}</td>@endif
            </tr>
        @empty
            <tr><td class="empty" colspan="{{ $withStage ? 9 : 8 }}">Nenhuma reserva no período.</td></tr>
        @endforelse
        <tr class="spacer"><td colspan="{{ $withStage ? 9 : 8 }}"></td></tr>
    </table>
    <p class="foot">{{ count($rows) }} reserva(s) · gerado em {{ now()->format('d/m/Y H:i') }} · O Lara</p>
</body>
</html>

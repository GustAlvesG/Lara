{{-- Cabeçalho do PDF: logo, título e a versão (ou a tarja de prévia). Recebe $title, $subtitle e $extra. --}}
<table class="top">
    <tr>
        <td style="width: {{ $format === \App\Services\WorkSchedule\ScheduleSheet::MONTH ? 6 : 9 }}%"><img src="{{ str_replace('\\', '/', public_path('images/logo.png')) }}" style="height: 13mm"></td>
        <td><h1>{{ $title }}</h1><div class="sub">{{ $subtitle }}</div></td>
        <td class="r" style="width: 36%">
            @if ($extra){{ $extra }}<br>@endif
            @if ($version)
                Versão {{ $version->version }} · publicada em {{ $version->published_at->format('d/m/Y H:i') }}<br>por {{ $version->publisher?->name ?? '—' }}
                @if ($version->change_reason)<br>Motivo da alteração: {{ $version->change_reason }}@endif
            @else
                Gerada em {{ now()->format('d/m/Y H:i') }}
            @endif
        </td>
    </tr>
</table>
@if ($version === null)
    <p class="preview">PRÉVIA — escala ainda não publicada.
        @if ($preview['blocks'] || $preview['warnings'])
            Na conferência: {{ $preview['blocks'] }} bloqueio(s) e {{ $preview['warnings'] }} aviso(s).
        @endif
    </p>
@endif

{{--
    Conferência da escala (bloqueios e avisos do ScheduleValidator). O script
    da grade redesenha este bloco a cada mudança, com o mesmo texto.
--}}
@php
    $blocks = $result->blocks();
    $warns = $result->warnings();
@endphp

<h3 class="font-display text-base font-semibold text-ink">Conferência</h3>

@if ($result->issues === [])
    <p class="mt-2 text-sm text-ok">Nenhum bloqueio nem aviso. A escala pode ser enviada ao RH.</p>
@endif

@if ($blocks !== [])
    <p class="mt-3 text-sm font-bold text-danger">{{ count($blocks) }} bloqueio(s) — não publica</p>
    <ul class="mt-1 text-sm text-ink-2">
        @foreach ($blocks as $issue)
            <li class="py-1"><strong class="text-ink">{{ $names[$issue->employeeId] ?? '' }}</strong>: {{ $issue->message }}</li>
        @endforeach
    </ul>
@endif

@if ($warns !== [])
    <p class="mt-3 text-sm font-bold text-warn">{{ count($warns) }} aviso(s) — publica com justificativa</p>
    <ul class="mt-1 text-sm text-ink-2">
        @foreach ($warns as $issue)
            <li class="py-1"><strong class="text-ink">{{ $names[$issue->employeeId] ?? '' }}</strong>: {{ $issue->message }}</li>
        @endforeach
    </ul>
@endif

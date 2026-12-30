{{-- Cabeçalho de uma semana (segunda a domingo). Recebe $week, $first (rótulo da 1ª coluna) e $width (%). --}}
<thead>
    <tr>
        <th class="n" style="width: {{ $width }}%">{{ $first }}</th>
        @foreach ($week as $i => $day)
            @if ($day === null)
                <th></th>
            @else
                <th class="{{ $shade($day) }}">
                    {{-- Domingo com a ordem no mês ("1º DOM"), desde 28/12/2026. --}}
                    <div class="dn">{{ $i === 6 ? (intdiv($day->day - 1, 7) + 1) . 'º ' : '' }}{{ $dayNames[$i] }}</div>
                    <div class="dd">{{ $day->format('d') }}</div>
                    @isset($holidays[$day->toDateString()])<div class="hn">{{ $holidays[$day->toDateString()] }}</div>@endisset
                </th>
            @endif
        @endforeach
    </tr>
</thead>

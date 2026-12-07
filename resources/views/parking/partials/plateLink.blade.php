{{--
    Atalho para a busca de placa a partir das buscas por pessoa e por horário
    (07/12/2026). A busca de placa é POST (a placa não vai para a URL), então
    um formulário só, escondido, é preenchido e enviado numa aba nova — o
    resultado da busca atual continua aberto.

    Uso: @include('parking.partials.plateLink', ['plate' => 'ABC1D23', 'date' => '2026-12-07'])
--}}
@once
    <form id="siv-plate-open" action="{{ route('parking.show') }}" method="POST" target="_blank" class="hidden" aria-hidden="true">
        @csrf
        <input type="hidden" name="plate">
        <input type="hidden" name="datetime">
    </form>
    <script>
        window.sivOpenPlate = function (plate, date) {
            var form = document.getElementById('siv-plate-open');
            form.elements.plate.value = plate;
            form.elements.datetime.value = date;
            form.submit();
        };
    </script>
@endonce

<button type="button" onclick="sivOpenPlate(@js($plate), @js($date))"
        class="inline-flex items-center gap-1 text-sm font-bold text-grena-ink hover:underline"
        title="Abrir a busca da placa {{ $plate }} em {{ \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') }} numa aba nova">
    Ver placa <x-icon name="arrow-right" class="h-3.5 w-3.5" />
</button>

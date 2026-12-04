{{-- Mesas vendidas por fora de um mapa (04/12/2026): o lugar vendido antes de
     o evento estar no Lara (ou por outro canal), só com o nome de quem ficou
     com ele e se é sócio. Sai da venda no site e no balcão e aparece com o
     nome na ocupação e no "De quem é esta mesa?". Não gera ingresso. --}}
@php
    use App\Services\Ticket\TicketSeatHoldService;

    $select = 'mt-1 h-11 w-full rounded-xl border border-line-strong bg-surface px-3 text-ink';
    $th = 'px-4 py-3 text-left text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3';
    $dayLabel = fn (int $key) => $key === 0 ? null : $event->days->firstWhere('id', $key)?->label();
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title :title="'Vendidas por fora — ' . $map->name" :back="route('tickets.show', $event)">
            {{ $event->title }}. Guarde aqui as mesas que já foram vendidas fora do Lara: elas saem da venda no site e no balcão e aparecem com o nome na ocupação e no QR "De quem é esta mesa?". Não geram ingresso nem entram no financeiro.
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('tickets.maps.occupancy', [$event, $map]) }}"><x-icon name="eye" /> Ocupação</x-secondary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')
        @if ($errors->any())
            <div class="rounded-2xl bg-danger-soft px-5 py-4 text-sm text-danger" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <section class="rounded-card bg-surface p-5 shadow-card">
            <h2 class="mb-4 text-sm font-black uppercase tracking-widest text-ink-3">Guardar mesa vendida por fora</h2>
            <form method="POST" action="{{ route('tickets.maps.holds.store', [$event, $map]) }}" class="grid grid-cols-1 gap-4 sm:grid-cols-6 sm:items-end">
                @csrf
                <div class="sm:col-span-2">
                    <x-input-label for="hold-seats" value="Lugares" />
                    <x-text-input id="hold-seats" name="seats" class="mt-1 w-full" required maxlength="2000" :value="old('seats')" placeholder="M12, M13" list="hold-seat-labels" autocomplete="off" />
                    <datalist id="hold-seat-labels">
                        @foreach ($labels as $label)<option value="{{ $label }}">@endforeach
                    </datalist>
                </div>
                <div class="sm:col-span-2"><x-input-label for="hold-name" value="Nome de quem ficou com a mesa" /><x-text-input id="hold-name" name="holder_name" class="mt-1 w-full" required maxlength="120" :value="old('holder_name')" /></div>
                <div>
                    <x-input-label for="hold-member" value="É sócio?" />
                    <select id="hold-member" name="member" class="{{ $select }}" required>
                        <option value="1" @selected(old('member') === '1')>Sócio</option>
                        <option value="0" @selected(old('member', '0') === '0')>Não sócio</option>
                    </select>
                </div>
                @if ($event->days->isNotEmpty())
                    <div>
                        <x-input-label for="hold-day" value="Dia" />
                        <select id="hold-day" name="day" class="{{ $select }}" required>
                            <option value="{{ TicketSeatHoldService::ALL_DAYS }}" @selected(old('day') === TicketSeatHoldService::ALL_DAYS)>Todos os dias</option>
                            @foreach ($event->days as $day)
                                <option value="{{ $day->id }}" @selected((string) old('day') === (string) $day->id)>{{ $day->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="sm:col-span-5"><x-input-label for="hold-note" value="Observação (opcional)" /><x-text-input id="hold-note" name="note" class="mt-1 w-full" maxlength="255" :value="old('note')" placeholder="Ex.: pago na secretaria em 20/11" /></div>
                <div class="sm:text-right"><x-primary-button>Guardar</x-primary-button></div>
                <p class="text-xs text-ink-3 sm:col-span-6">Separe os lugares por vírgula. Vale o rótulo do desenho (M12) ou só o número (12), quando só um lugar tem esse número. Lugar que já tem ingresso no Lara não pode ser guardado.</p>
            </form>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="font-display text-lg font-semibold tracking-tight text-ink">Vendidas por fora neste mapa ({{ $holds->count() }})</h2>
            @if ($holds->isEmpty())
                <x-empty-state icon="ticket">Nenhuma mesa vendida por fora neste mapa.</x-empty-state>
            @else
                <div class="overflow-x-auto rounded-card bg-surface shadow-card">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-line bg-subtle"><th class="{{ $th }}">Lugar</th>@if ($event->days->isNotEmpty())<th class="{{ $th }}">Dia</th>@endif<th class="{{ $th }}">Nome</th><th class="{{ $th }}">Sócio</th><th class="{{ $th }}">Observação</th><th class="{{ $th }}">Guardada por</th><th class="{{ $th }}"></th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($holds as $hold)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-ink">{{ $hold->seat->label }}@if ($hold->seat->category) <span class="text-xs font-normal text-ink-3">· {{ $hold->seat->category }}</span>@endif</td>
                                    @if ($event->days->isNotEmpty())<td class="px-4 py-3 text-ink-2">{{ $dayLabel($hold->day_key) ?? '—' }}</td>@endif
                                    <td class="px-4 py-3 text-ink">{{ $hold->holder_name }}</td>
                                    <td class="px-4 py-3"><x-pill :kind="$hold->member ? 'ok' : 'off'">{{ $hold->member ? 'Sócio' : 'Não sócio' }}</x-pill></td>
                                    <td class="px-4 py-3 text-ink-2">{{ $hold->note ?? '—' }}</td>
                                    <td class="px-4 py-3 text-xs text-ink-3">{{ $hold->created_by_name ?? '—' }}<br>{{ $hold->created_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('tickets.maps.holds.destroy', [$event, $map, $hold]) }}" onsubmit="return confirm('Tirar a reserva de {{ addslashes($hold->seat->label) }}? O lugar volta à venda.')">
                                            @csrf @method('DELETE')
                                            <x-secondary-button type="submit" size="sm">Tirar</x-secondary-button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </x-page>
</x-app-layout>

{{--
    Espaços Sociais › Agenda (26/11/2026): o mês em calendário, com as reservas
    de cada dia, e o dia escolhido com todos os espaços — quem reservou, o que
    está livre (atalho para pré-reservar), bloqueado ou fora da janela.

    Sem JavaScript: mês (`mes`), dia (`dia`) e grupo (`grupo`) vão na URL. Só
    aparecem as reservas que ocupam a data (em análise, aguardando pagamento e
    confirmada); recusadas, canceladas e expiradas ficam na lista.
--}}
@php
    use App\Services\Social\SocialAvailabilityService as A;

    $chip = [
        'ok' => 'bg-ok-soft text-ok',
        'warn' => 'bg-warn-soft text-warn',
        'info' => 'bg-grena-tint text-grena-ink',
        'off' => 'bg-subtle text-ink-3',
        'danger' => 'bg-danger-soft text-danger',
    ];
    $statusLabel = [
        A::AVAILABLE => ['Livre', 'ok'],
        A::RESERVED => ['Ocupado', 'danger'],
        A::BLOCKED => ['Bloqueado', 'warn'],
        A::OUT_OF_WINDOW => ['Fora da janela', 'off'],
    ];
    $link = fn (array $q) => route('social-booking.calendar', array_filter(array_merge(['mes' => $month->format('Y-m'), 'grupo' => $groupId], $q)));
    $first = $month->copy()->startOfMonth();
    $offset = $first->dayOfWeek; // 0 = domingo
    $daysInMonth = $first->daysInMonth;
    $totalPlaces = $places->count();
    $monthButton = 'grid h-11 w-11 place-items-center rounded-full text-white/80 transition hover:bg-white/15 hover:text-white focus:outline-none focus-visible:ring-4 focus-visible:ring-white/30';
    $chipLink = 'inline-flex h-9 items-center rounded-full px-4 text-sm font-bold no-underline transition';
    $selected = $day ? \Illuminate\Support\Carbon::parse($day) : null;
@endphp
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Agenda dos espaços sociais">
            O mês com as reservas de cada dia. Escolha um dia para ver todos os espaços.
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('social-booking.index') }}"><x-icon name="list" /> Lista</x-secondary-button-a>
                <x-primary-button-a href="{{ route('social-booking.create') }}"><x-icon name="plus" /> Nova pré-reserva</x-primary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')

        {{-- Capa: o mês em letra grande, troca de mês e o que o mês já tem. --}}
        <section class="res-court overflow-hidden rounded-[28px] shadow-card" aria-labelledby="agenda-mes">
            <div class="auth-enter flex flex-col gap-6 p-6 sm:p-8">
                <div class="flex flex-wrap items-end justify-between gap-6">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/65">Agenda do mês</p>
                        <h2 id="agenda-mes" class="mt-2 font-display text-[28px] font-semibold leading-[1.05] tracking-tight first-letter:uppercase sm:text-[40px]">
                            {{ $month->translatedFormat('F') }} <span class="text-white/70">{{ $month->format('Y') }}</span>
                        </h2>
                    </div>
                    <div class="flex items-center gap-1 rounded-full bg-black/20 p-1 ring-1 ring-white/15">
                        <a href="{{ $link(['mes' => $prevMonth]) }}" class="{{ $monthButton }}" aria-label="Mês anterior">
                            <x-icon name="arrow-right" class="h-4 w-4 rotate-180" />
                        </a>
                        <a href="{{ $link(['mes' => substr($today, 0, 7), 'dia' => $today]) }}" class="inline-flex h-11 items-center rounded-full px-4 text-sm font-bold text-white no-underline hover:bg-white/15">Hoje</a>
                        <a href="{{ $link(['mes' => $nextMonth]) }}" class="{{ $monthButton }}" aria-label="Próximo mês">
                            <x-icon name="arrow-right" class="h-4 w-4" />
                        </a>
                    </div>
                </div>

                <dl class="grid grid-cols-3 gap-px overflow-hidden rounded-2xl bg-white/10">
                    @foreach ([['confirmed', 'confirmadas'], ['awaiting_payment', 'aguardando pagamento'], ['requested', 'em análise']] as [$stage, $label])
                        <div class="bg-[rgb(var(--res-court))] px-4 py-3">
                            <dt class="text-xs text-white/75">{{ $label }}</dt>
                            <dd class="font-mono text-[26px] font-semibold leading-tight">{{ (int) ($monthCounts[$stage] ?? 0) }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if ($groups->count() > 1)
                    <nav class="flex flex-wrap gap-2" aria-label="Filtrar por grupo">
                        <a href="{{ $link(['grupo' => null, 'dia' => $day]) }}" class="{{ $chipLink }} {{ $groupId ? 'bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20' : 'bg-white text-ink' }}" @if (! $groupId) aria-current="true" @endif>Todos</a>
                        @foreach ($groups as $group)
                            <a href="{{ $link(['grupo' => $group->id, 'dia' => $day]) }}" class="{{ $chipLink }} {{ $groupId === $group->id ? 'bg-white text-ink' : 'bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20' }}" @if ($groupId === $group->id) aria-current="true" @endif>{{ $group->name }}</a>
                        @endforeach
                    </nav>
                @endif
            </div>
        </section>

        @if ($places->isEmpty())
            <x-empty-state icon="calendar">
                Nenhum espaço social ativo{{ $groupId ? ' neste grupo' : '' }}. Os espaços são cadastrados em Espaços Sociais › Locais e Grupos.
            </x-empty-state>
        @else
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                {{-- O mês. --}}
                <section class="rounded-card bg-surface p-3 shadow-card sm:p-5 xl:col-span-2" aria-label="Calendário do mês">
                    <div class="grid grid-cols-7 gap-1 sm:gap-2" role="grid">
                        @foreach (['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $weekday)
                            <div class="pb-1 text-center text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3" role="columnheader">{{ $weekday }}</div>
                        @endforeach

                        @for ($i = 0; $i < $offset; $i++)
                            <div aria-hidden="true"></div>
                        @endfor

                        @for ($n = 1; $n <= $daysInMonth; $n++)
                            @php
                                $date = $first->copy()->day($n)->toDateString();
                                $dayBookings = $byDate[$date] ?? collect();
                                $free = collect($statuses)->filter(fn ($s) => ($s[$date] ?? null) === A::AVAILABLE)->count();
                                $isPast = $date < $today;
                                $isSelected = $date === $day;
                            @endphp
                            <a href="{{ $link(['dia' => $date]) }}" data-date="{{ $date }}"
                               class="group flex min-h-[64px] flex-col gap-1 rounded-xl border p-1.5 text-left no-underline transition hover:border-grena sm:min-h-[112px] sm:p-2 {{ $isSelected ? 'border-grena ring-2 ring-grena-tint' : 'border-line' }} {{ $isPast ? 'bg-subtle' : 'bg-surface' }}"
                               @if ($isSelected) aria-current="date" @endif
                               aria-label="{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('d \d\e F') }}: {{ $dayBookings->count() }} reserva(s), {{ $free }} de {{ $totalPlaces }} espaço(s) livre(s)">
                                <span class="flex items-center justify-between gap-1">
                                    <span class="font-mono text-sm font-bold {{ $date === $today ? 'grid h-6 w-6 place-items-center rounded-full bg-grena text-white' : ($isPast ? 'text-ink-3' : 'text-ink') }}">{{ $n }}</span>
                                    @if (! $isPast && $free > 0)
                                        <span class="hidden text-[11px] font-bold text-ok sm:inline">{{ $free }} livre{{ $free > 1 ? 's' : '' }}</span>
                                    @endif
                                </span>

                                {{-- Celular: um ponto por reserva. Tela larga: espaço e sócio. --}}
                                @if ($dayBookings->isNotEmpty())
                                    <span class="flex flex-wrap gap-0.5 sm:hidden" aria-hidden="true">
                                        @foreach ($dayBookings->take(6) as $booking)
                                            <span class="h-1.5 w-1.5 rounded-full {{ ['ok' => 'bg-ok', 'warn' => 'bg-warn', 'info' => 'bg-grena'][$booking->stageKind()] ?? 'bg-ink-3' }}"></span>
                                        @endforeach
                                    </span>
                                    <span class="hidden flex-col gap-0.5 sm:flex">
                                        @foreach ($dayBookings->take(3) as $booking)
                                            <span class="truncate rounded-md px-1.5 py-0.5 text-[11px] font-bold {{ $chip[$booking->stageKind()] ?? $chip['off'] }}" title="{{ optional($booking->place)->name }} · {{ optional($booking->member)->name }} · {{ $booking->stageLabel() }}">
                                                {{ optional($booking->place)->name ?? 'Espaço' }}
                                            </span>
                                        @endforeach
                                        @if ($dayBookings->count() > 3)
                                            <span class="text-[11px] font-bold text-ink-3">+ {{ $dayBookings->count() - 3 }}</span>
                                        @endif
                                    </span>
                                @endif
                            </a>
                        @endfor
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2 text-xs">
                        <x-pill kind="ok" :icon="false">Confirmada</x-pill>
                        <x-pill kind="warn" :icon="false">Aguardando pagamento</x-pill>
                        <x-pill kind="info" :icon="false">Em análise</x-pill>
                    </div>
                </section>

                {{-- O dia escolhido: todos os espaços. --}}
                <section class="rounded-card bg-surface p-5 shadow-card" aria-labelledby="dia-escolhido">
                    @if (! $selected)
                        <p class="py-8 text-center text-sm text-ink-3">Escolha um dia no calendário para ver os espaços.</p>
                    @else
                        <p class="text-xs font-bold uppercase tracking-[0.12em] text-ink-3">{{ $selected->translatedFormat('l') }}{{ $day === $today ? ' · hoje' : '' }}</p>
                        <h2 id="dia-escolhido" class="mt-1 font-display text-2xl font-semibold tracking-tight text-ink">{{ $selected->translatedFormat('d \d\e F') }}</h2>
                        @php $freeToday = $dayRows->where('status', A::AVAILABLE)->count(); @endphp
                        <p class="mt-1 text-sm text-ink-3">{{ $freeToday }} de {{ $totalPlaces }} espaço(s) livre(s).</p>

                        <ul class="mt-4 divide-y divide-line" id="espacos-do-dia">
                            @foreach ($dayRows as $row)
                                @php
                                    $place = $row['place'];
                                    $booking = $row['booking'];
                                    [$label, $kind] = $statusLabel[$row['status']] ?? $statusLabel[A::OUT_OF_WINDOW];
                                @endphp
                                <li class="flex flex-col gap-2 py-3" data-place="{{ $place->id }}" data-status="{{ $row['status'] }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-ink">{{ $place->name }}</p>
                                            <p class="text-xs text-ink-3">{{ optional($place->group)->name }} · R$ {{ number_format((float) $place->price, 2, ',', '.') }}</p>
                                        </div>
                                        @if ($booking)
                                            <x-pill :kind="$booking->stageKind()">{{ $booking->stageLabel() }}</x-pill>
                                        @else
                                            <x-pill :kind="$kind">{{ $label }}</x-pill>
                                        @endif
                                    </div>

                                    @if ($booking)
                                        <div class="flex items-center justify-between gap-3 rounded-xl bg-subtle px-3 py-2">
                                            <div class="min-w-0 text-sm">
                                                <p class="truncate font-semibold text-ink">{{ optional($booking->member)->name ?? 'Sócio não identificado' }}</p>
                                                <p class="text-xs text-ink-3">{{ $booking->event_type }}{{ $booking->start_time ? ' · ' . substr($booking->start_time, 0, 5) : '' }} · #{{ $booking->id }}</p>
                                            </div>
                                            <x-secondary-button-a size="sm" href="{{ route('social-booking.show', $booking) }}">Abrir</x-secondary-button-a>
                                        </div>
                                    @elseif ($row['status'] === A::AVAILABLE)
                                        <div>
                                            <x-secondary-button-a size="sm" href="{{ route('social-booking.create', ['place_id' => $place->id, 'date' => $day]) }}"><x-icon name="plus" /> Pré-reservar</x-secondary-button-a>
                                        </div>
                                    @elseif ($row['status'] === A::RESERVED)
                                        <p class="text-xs text-ink-3">Ocupado por uma reserva num espaço ligado a este.</p>
                                    @elseif ($row['status'] === A::BLOCKED)
                                        <p class="text-xs text-ink-3">Uma regra de bloqueio vale para este dia.</p>
                                    @else
                                        <p class="text-xs text-ink-3">Data passada, fora da antecedência do grupo ou dia da semana fechado.</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>
        @endif
    </x-page>
</x-app-layout>

{{--
    Funcionários › Escalas: os setores que a pessoa alcança (os próprios; o RH,
    todos) e a situação da escala de cada um no mês escolhido. Para quem
    aprova (RH, desde 23/12/2026), no alto, as escalas enviadas e ainda não
    aprovadas, de qualquer mês.
--}}
@php
    $th = 'px-4 py-3 text-left text-xs font-bold text-ink-3';
    $td = 'px-4 py-3';
    $canEdit = auth()->user()->can(\App\Authorization\Permissions::FUNCIONARIOS_ESCALA_EDITAR);
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Escalas">
            A escala de trabalho de cada setor, mês a mês. Quem monta é o próprio setor e envia ao RH; o Lara confere as regras da jornada, e a escala só é publicada quando o RH aprova.
            @if ($canEdit)
                <x-slot:actions>
                    <x-secondary-button-a href="{{ route('work-schedules.shifts.index') }}"><x-icon name="clock" /> Turnos</x-secondary-button-a>
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')

        @if ($pending->isNotEmpty())
            <section class="overflow-hidden rounded-card bg-surface shadow-card" id="ws-pending">
                <h2 class="border-b border-line p-5 font-display text-base font-semibold text-ink sm:px-6">
                    Aguardando a aprovação do RH <span class="text-ink-3">({{ $pending->count() }})</span>
                </h2>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($pending as $item)
                        <li class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-6">
                            <div>
                                <span class="font-bold text-ink">{{ $item->sector?->name }}</span>
                                <span class="text-ink-2">· {{ $item->monthLabel() }}</span>
                                @if ($item->current_version > 0)
                                    <span class="text-xs text-ink-3">· alteração da versão {{ $item->current_version }}</span>
                                @endif
                                <p class="text-ink-3">Enviada {{ $item->submitted_at?->format('d/m/Y H:i') }} por {{ $item->submitter?->name ?? '—' }}</p>
                            </div>
                            <x-primary-button-a size="sm" href="{{ route('work-schedules.show', $item) }}"><x-icon name="eye" /> Conferir</x-primary-button-a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <form method="GET" action="{{ route('work-schedules.index') }}" class="flex flex-wrap items-end gap-3 rounded-card bg-surface p-5 shadow-card">
            <div>
                <x-input-label for="mes" value="Mês" class="mb-1.5" />
                <x-text-input type="month" name="mes" id="mes" value="{{ $month->format('Y-m') }}" />
            </div>
            <x-primary-button><x-icon name="search" /> Ver</x-primary-button>
        </form>

        @if ($sectors->isEmpty())
            <x-empty-state icon="calendar">
                Nenhum setor seu tem funcionários cadastrados. A escala lista os funcionários do setor — o RH cadastra em Funcionários.
            </x-empty-state>
        @else
            <div class="overflow-hidden rounded-card bg-surface shadow-card">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-line">
                                <th class="{{ $th }}">Setor</th>
                                <th class="{{ $th }}">Funcionários</th>
                                <th class="{{ $th }}">Escala de {{ mb_strtolower(ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y'))) }}</th>
                                <th class="{{ $th }} text-right">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sectors as $sector)
                                @php $schedule = $schedules->get($sector->id); @endphp
                                <tr class="border-b border-line last:border-0 hover:bg-subtle">
                                    <td class="{{ $td }} font-semibold text-ink">{{ $sector->name }}</td>
                                    <td class="{{ $td }} text-ink-2">{{ $sector->employees_count }}</td>
                                    <td class="{{ $td }}">
                                        @if ($schedule)
                                            <x-pill :kind="$schedule->statusKind()">{{ $schedule->statusLabel() }}</x-pill>
                                            @if ($schedule->isReturned())
                                                <x-pill kind="danger" title="{{ $schedule->return_reason }}">Devolvida pelo RH</x-pill>
                                            @endif
                                            @if ($schedule->current_version > 0)
                                                <span class="ml-1 text-xs text-ink-3">versão {{ $schedule->current_version }}</span>
                                            @endif
                                        @else
                                            <span class="text-ink-3">Ainda não montada</span>
                                        @endif
                                    </td>
                                    <td class="{{ $td }} whitespace-nowrap text-right">
                                        @if ($schedule)
                                            {{-- Num flex: lado a lado, o botão com ícone alinhava pela linha de base e subia. --}}
                                            <div class="inline-flex items-center gap-2">
                                                @if ($latest = $schedule->versions->first())
                                                    <x-secondary-button-a size="sm" href="{{ route('work-schedules.versions.show', [$schedule, $latest]) }}" target="_blank" rel="noopener"
                                                                          title="Abre a versão publicada {{ $latest->version }} numa nova guia (de lá sai o PDF)"><x-icon name="eye" /> Visualizar</x-secondary-button-a>
                                                @endif
                                                <x-secondary-button-a size="sm" href="{{ route('work-schedules.show', $schedule) }}">Abrir</x-secondary-button-a>
                                            </div>
                                        @elseif ($canEdit)
                                            <form method="POST" action="{{ route('work-schedules.open') }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="sector_id" value="{{ $sector->id }}">
                                                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                                                <x-primary-button size="sm"><x-icon name="plus" /> Montar</x-primary-button>
                                            </form>
                                        @else
                                            <span class="text-xs text-ink-3">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </x-page>
</x-app-layout>

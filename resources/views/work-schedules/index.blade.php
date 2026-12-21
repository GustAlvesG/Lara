{{--
    Funcionários › Escalas: os setores que a pessoa alcança (os próprios; o RH,
    todos) e a situação da escala de cada um no mês escolhido.
--}}
@php
    $th = 'px-4 py-3 text-left text-xs font-bold text-ink-3';
    $td = 'px-4 py-3';
    $canEdit = auth()->user()->can(\App\Authorization\Permissions::FUNCIONARIOS_ESCALA_EDITAR);
    $statusKind = ['draft' => 'off', 'published' => 'ok', 'changed' => 'warn'];
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Escalas">
            A escala de trabalho de cada setor, mês a mês. Quem monta é o próprio setor; o Lara confere as regras da jornada antes de publicar.
            @if ($canEdit)
                <x-slot:actions>
                    <x-secondary-button-a href="{{ route('work-schedules.shifts.index') }}"><x-icon name="clock" /> Turnos</x-secondary-button-a>
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')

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
                                            <x-pill :kind="$statusKind[$schedule->status] ?? 'off'">{{ $schedule->statusLabel() }}</x-pill>
                                            @if ($schedule->current_version > 0)
                                                <span class="ml-1 text-xs text-ink-3">versão {{ $schedule->current_version }}</span>
                                            @endif
                                        @else
                                            <span class="text-ink-3">Ainda não montada</span>
                                        @endif
                                    </td>
                                    <td class="{{ $td }} whitespace-nowrap text-right">
                                        @if ($schedule)
                                            <x-secondary-button-a size="sm" href="{{ route('work-schedules.show', $schedule) }}">Abrir</x-secondary-button-a>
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

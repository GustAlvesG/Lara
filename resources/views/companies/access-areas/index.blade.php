<x-app-layout>

    <div class="max-w-5xl mx-auto py-8 px-4">

        <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <a href="{{ route('company.access.monitor') }}" class="p-2 bg-surface rounded-xl shadow-card text-ink-3 hover:text-grena-ink border border-line transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                </a>
                <div>
                    <h1 class="text-2xl font-extrabold text-ink">Locais de Acesso</h1>
                    <p class="text-sm text-ink-2">Onde a portaria registra entradas. Cada liberação diz em quais locais vale.</p>
                </div>
            </div>
            <a href="{{ route('company.access-areas.create') }}"
               class="px-4 py-2 bg-grena text-white rounded-lg font-bold text-sm shadow-card hover:bg-grena-hover transition">
                Novo Local
            </a>
        </div>

        @include('partials.alerts')

        <div class="bg-surface rounded-2xl shadow-pop border border-line overflow-hidden">
            <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-sm">
                <thead>
                    <tr class="border-b border-line bg-subtle">
                        <th class="px-5 py-3.5 text-left text-[11px] font-black text-ink-3 uppercase tracking-wider">Local</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-black text-ink-3 uppercase tracking-wider">Inclui</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-black text-ink-3 uppercase tracking-wider">Ingresso</th>
                        <th class="px-5 py-3.5 text-center text-[11px] font-black text-ink-3 uppercase tracking-wider">Liberações</th>
                        <th class="px-5 py-3.5 text-center text-[11px] font-black text-ink-3 uppercase tracking-wider">Status</th>
                        <th class="px-5 py-3.5"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach($areas as $area)
                        <tr class="hover:bg-subtle transition align-top">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-ink">{{ $area->name }}</p>
                                <p class="font-mono text-xs text-ink-3">{{ $area->code }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-ink-2">{{ $includesLabel($area) ?: '—' }}</td>
                            <td class="px-5 py-3.5 text-ink-2">
                                {{ $area->single_entry ? 'Uma entrada por dia' : 'Entra e sai' }}
                            </td>
                            <td class="px-5 py-3.5 text-center text-ink-2">
                                {{ $grants[$area->id] ?? 0 }}
                            </td>
                            <td class="px-5 py-3.5 text-center">
                                @if($area->active)
                                    <span class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black uppercase bg-ok-soft text-ok">Ativo</span>
                                @else
                                    <span class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black uppercase bg-subtle text-ink-2">Inativo</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <a href="{{ route('company.access-areas.edit', $area) }}"
                                   class="px-3 py-1.5 bg-surface border border-line text-ink-2 rounded-lg text-xs font-bold hover:bg-subtle transition">
                                    Editar
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>

        <p class="mt-4 text-xs text-ink-3">
            "Liberações" conta as regras, contratos de freelancer, liberações pontuais, eventos e tipos de ingresso
            que marcaram o local. Terceirizado, freelancer e liberação pontual sempre entram e saem; a coluna
            "Ingresso" só vale para ingressos de eventos.
        </p>
    </div>

</x-app-layout>

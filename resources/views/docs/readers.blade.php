{{-- Quem leu (só quem gerencia): leitura é acompanhamento, ninguém é obrigado. --}}
@php
    use App\Models\Docs\DocRead;
    $th = 'px-4 py-3 text-left text-xs font-bold text-ink-3';
    $td = 'px-4 py-3';
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Quem leu" :back="route('club-docs.show', $doc)">
            {{ $doc->title }} — {{ $reads->whereNotNull('completed_at')->count() }} concluíram, {{ $reads->whereNull('completed_at')->count() }} abriram e não concluíram.
        </x-page-title>

        @if ($reads->isEmpty())
            <x-empty-state icon="users">Ninguém abriu esta documentação ainda.</x-empty-state>
        @else
            <x-search-bar mode="client" target="#leitores" placeholder="Buscar pelo nome" />

            <div class="overflow-hidden rounded-card bg-surface shadow-card">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-line">
                                <th class="{{ $th }}">Pessoa</th>
                                <th class="{{ $th }}">Situação</th>
                                <th class="{{ $th }}">Lido</th>
                                <th class="{{ $th }}">Abriu em</th>
                                <th class="{{ $th }}">Concluiu em</th>
                            </tr>
                        </thead>
                        <tbody id="leitores">
                            @foreach ($reads as $read)
                                @php
                                    $state = DocRead::stateFor($doc, $read);
                                    $name = $users->get($read->user_id)?->name ?? 'Usuário #' . $read->user_id;
                                @endphp
                                <tr class="border-b border-line last:border-0" data-search="{{ $name }}">
                                    <td class="{{ $td }} font-semibold text-ink">{{ $name }}</td>
                                    <td class="{{ $td }}"><x-pill :kind="DocRead::pill($state)" :icon="false">{{ DocRead::STATES[$state] }}</x-pill></td>
                                    <td class="{{ $td }} font-mono text-ink-2">{{ $read->percent }}%</td>
                                    <td class="{{ $td }} text-ink-2">{{ $read->opened_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="{{ $td }} text-ink-2">{{ $read->completed_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </x-page>
</x-app-layout>

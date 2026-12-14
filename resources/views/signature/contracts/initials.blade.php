{{--
    Contratos → Meu visto (11/12/2026). O gerente envia o PNG do próprio visto uma vez; o Lara
    o carimba em todas as páginas dos contratos que ele aprovar, no computador e no tablet.
    Sem visto, não aprova. Só no computador (o tablet entra só pela matrícula).
    ContractInitialsController / ContractApprovalInitials.
--}}
<x-app-layout :bootstrap-grid="false">
    <x-page>
        <x-page-title title="Meu visto">
            O visto da Gerência vai no pé de todas as páginas dos contratos que você aprovar. Envie uma imagem PNG,
            de preferência com fundo transparente: as bordas vazias são cortadas sozinhas.
            <x-slot:actions>
                <x-secondary-button-a href="{{ route('contracts.index') }}">Voltar aos contratos</x-secondary-button-a>
            </x-slot:actions>
        </x-page-title>

        @include('partials.alerts')

        <div class="grid gap-5 lg:grid-cols-2">
            <div class="rounded-card bg-surface p-5 shadow-card">
                <p class="mb-3 text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3">Visto atual</p>
                @if($has)
                    <div class="flex min-h-28 items-center justify-center rounded-xl border border-line bg-white p-4">
                        <img src="{{ route('contracts.initials.image') }}?v={{ $updatedAt?->timestamp }}" alt="Seu visto" class="max-h-24 max-w-full">
                    </div>
                    <p class="mt-2 text-xs text-ink-2">Enviado em {{ $updatedAt?->format('d/m/Y H:i') }}. Trocar o visto não muda os contratos já aprovados.</p>
                    <form method="POST" action="{{ route('contracts.initials.destroy') }}" class="mt-3"
                          onsubmit="return confirm('Remover o seu visto? Sem ele você não aprova contratos.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm font-bold text-danger hover:underline">Remover o visto</button>
                    </form>
                @else
                    <p class="rounded-xl bg-warn-soft px-3 py-2 text-sm text-ink">
                        Você ainda não enviou o seu visto. Sem ele, o botão <b>Aprovar</b> fica desligado, no computador e no tablet.
                    </p>
                @endif
            </div>

            <form method="POST" action="{{ route('contracts.initials.update') }}" enctype="multipart/form-data" class="rounded-card bg-surface p-5 shadow-card">
                @csrf
                <p class="mb-3 text-[11px] font-bold uppercase tracking-[0.08em] text-ink-3">{{ $has ? 'Trocar o visto' : 'Enviar o visto' }}</p>
                <label for="initials" class="mb-1 block text-xs font-bold text-ink-2">Arquivo PNG (até {{ $maxKb }} KB)</label>
                <input type="file" id="initials" name="initials" accept="image/png" required
                       class="block w-full text-sm text-ink file:mr-3 file:rounded-full file:border-0 file:bg-subtle file:px-4 file:py-2 file:text-sm file:font-bold file:text-ink hover:file:bg-line">
                @error('initials')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-ink-2">Dica: faça o visto num papel branco, fotografe, recorte e salve em PNG — ou peça à TI para tirar o fundo.</p>
                <div class="mt-4 flex justify-end">
                    <x-primary-button>Salvar visto</x-primary-button>
                </div>
            </form>
        </div>
    </x-page>
</x-app-layout>

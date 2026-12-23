@php
    $canManage = auth()->user()?->can(\App\Authorization\Permissions::SIV_MOTOS_ELETRICAS_CADASTRAR);
    $dt = 'text-xs font-bold text-ink-3';
    $dd = 'mt-0.5 text-[15px] text-ink';
@endphp

<x-app-layout :bootstrap-grid="false">
    <x-page x-data="{ retiring: {{ $errors->has('reason') ? 'true' : 'false' }} }">
        <x-page-title :title="$vehicle->label()" :back="route('electric-vehicles.index')">
            {{ $vehicle->member_name }} · matrícula {{ $vehicle->title_code }}

            @if ($canManage)
                <x-slot:actions>
                    @if ($vehicle->isActive())
                        <x-secondary-button x-on:click="retiring = !retiring" x-bind:aria-expanded="retiring"><x-icon name="ban" /> Dar baixa</x-secondary-button>
                        <x-primary-button-a href="{{ route('electric-vehicles.edit', $vehicle) }}"><x-icon name="pencil" /> Editar</x-primary-button-a>
                    @else
                        <form method="POST" action="{{ route('electric-vehicles.reactivate', $vehicle) }}" onsubmit="return confirm('Reativar este cadastro? A moto volta a aparecer para a portaria.')">
                            @csrf
                            @method('PUT')
                            <x-secondary-button type="submit"><x-icon name="undo" /> Reativar</x-secondary-button>
                        </form>
                    @endif
                </x-slot:actions>
            @endif
        </x-page-title>

        @include('partials.alerts')
        {{-- Chassi já usado em outro cadastro, ao reativar. --}}
        <x-input-error :messages="$errors->get('chassis')" class="rounded-2xl bg-danger-soft px-5 py-4" />

        @if ($canManage && $vehicle->isActive())
            <form method="POST" action="{{ route('electric-vehicles.retire', $vehicle) }}" x-show="retiring" @unless ($errors->has('reason')) x-cloak @endunless
                  class="rounded-card bg-surface p-5 shadow-card sm:p-6">
                @csrf
                @method('PUT')
                <x-input-label for="reason" class="mb-1.5">Motivo da baixa <span class="text-danger">*</span></x-input-label>
                <x-text-input type="text" name="reason" id="reason" required minlength="3" maxlength="255" value="{{ old('reason') }}" placeholder="Ex.: vendeu a moto" />
                <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                <p class="mt-1.5 text-xs text-ink-3">A moto sai da busca da portaria e a identificação fica livre para outro sócio. O cadastro continua guardado e pode ser reativado.</p>
                <div class="mt-4 flex flex-wrap justify-end gap-2.5">
                    <x-secondary-button x-on:click="retiring = false">Cancelar</x-secondary-button>
                    <x-primary-button><x-icon name="check" /> Confirmar baixa</x-primary-button>
                </div>
            </form>
        @endif

        @unless ($vehicle->isActive())
            <div class="rounded-2xl bg-warn-soft px-5 py-4 text-sm text-warn" role="status">
                <p class="font-bold">Cadastro com baixa desde {{ $vehicle->retired_at->format('d/m/Y H:i') }}{{ $vehicle->retired_by_name ? ', por ' . $vehicle->retired_by_name : '' }}.</p>
                <p class="mt-1 text-ink-2">Motivo: {{ $vehicle->retired_reason }}</p>
            </div>
        @endunless

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2" aria-label="Fotos do veículo">
                @foreach ($vehicle->photos as $photo)
                    <a href="{{ route('electric-vehicles.photo', [$vehicle, $photo]) }}" target="_blank" rel="noopener" title="Abrir a foto inteira numa aba nova"
                       class="block overflow-hidden rounded-card bg-subtle shadow-card focus:outline-none focus-visible:ring-4 focus-visible:ring-grena-tint {{ $loop->first ? 'sm:col-span-2' : '' }}">
                        <img src="{{ route('electric-vehicles.photo', [$vehicle, $photo]) }}" alt="Foto {{ $loop->iteration }} de {{ $vehicle->label() }}"
                             class="w-full {{ $loop->first ? 'max-h-[560px] object-contain' : 'aspect-[4/3] object-cover' }}">
                    </a>
                @endforeach
            </section>

            <section class="rounded-card bg-surface p-5 shadow-card sm:p-6" aria-label="Dados do cadastro">
                <dl class="flex flex-col gap-4">
                    <div>
                        <dt class="{{ $dt }}">Identificação</dt>
                        @if ($vehicle->chassis)
                            <dd class="mt-0.5 break-all font-mono text-xl font-semibold text-ink">{{ $vehicle->chassis }}</dd>
                        @else
                            <dd class="mt-1"><x-pill kind="warn" :icon="false">Sem identificação / ilegível</x-pill></dd>
                            <dd class="mt-1.5 text-sm text-ink-2">{{ $vehicle->no_chassis_reason }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="{{ $dt }}">Sócio</dt>
                        <dd class="{{ $dd }} font-bold">{{ $vehicle->member_name }}</dd>
                        <dd class="text-sm text-ink-2">Matrícula <span class="font-mono">{{ $vehicle->title_code }}</span> · {{ $vehicle->member_titular ? 'Titular' : 'Dependente' }}</dd>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <dt class="{{ $dt }}">Marca e modelo</dt>
                            <dd class="{{ $dd }}">{{ $vehicle->brand_model ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="{{ $dt }}">Cor</dt>
                            <dd class="{{ $dd }}">{{ $vehicle->color ?: '—' }}</dd>
                        </div>
                    </div>
                    @if ($vehicle->notes)
                        <div>
                            <dt class="{{ $dt }}">Observação</dt>
                            <dd class="{{ $dd }} whitespace-pre-line">{{ $vehicle->notes }}</dd>
                        </div>
                    @endif
                </dl>
                <p class="mt-5 border-t border-line pt-4 text-xs text-ink-3">
                    Cadastrada em {{ $vehicle->created_at->format('d/m/Y H:i') }}{{ $vehicle->created_by_name ? ' por ' . $vehicle->created_by_name : '' }}.
                    @if ($vehicle->updated_by_name)
                        Última alteração por {{ $vehicle->updated_by_name }}, em {{ $vehicle->updated_at->format('d/m/Y H:i') }}.
                    @endif
                </p>
            </section>
        </div>

        @if ($siblings->isNotEmpty())
            <section aria-labelledby="ev-titulo">
                <h3 id="ev-titulo" class="font-display text-lg font-semibold tracking-tight text-ink">Outras motos elétricas da matrícula {{ $vehicle->title_code }}</h3>
                <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($siblings as $sibling)
                        @include('parking.electric.partials.card', ['vehicle' => $sibling])
                    @endforeach
                </div>
            </section>
        @endif
    </x-page>
</x-app-layout>

{{--
    Os anexos do contrato como parte do documento (16/12/2026, decisão do
    usuário): depois do texto, na leitura e na validação da Gerência, na
    ordem em que entram no PDF de assinatura. Imagem aparece inteira; PDF tem
    as páginas desenhadas pelo pdf.js (partials/annexes-script), e sem
    JavaScript fica o link para abrir.

    Recebe: $annexes = [{label, mime, initials, url}].
--}}
@if(!empty($annexes))
    <div class="ct-annexes">
        @foreach($annexes as $k => $anexo)
            <section class="ct-sheet ct-annex" id="ct-annex-{{ $k + 1 }}">
                <header class="ct-annex-head">
                    <b>{{ $anexo['label'] }}</b>
                    <span class="ct-annex-tag {{ $anexo['initials'] ? 'is-on' : '' }}">{{ $anexo['initials'] ? 'Com visto em todas as páginas' : 'Sem visto de página' }}</span>
                </header>
                @if(str_starts_with((string) $anexo['mime'], 'image/'))
                    <img src="{{ $anexo['url'] }}" alt="{{ $anexo['label'] }}" class="ct-annex-img" loading="lazy">
                @else
                    <div class="ct-annex-pdf" data-ct-pdf="{{ $anexo['url'] }}">
                        <a href="{{ $anexo['url'] }}" target="_blank" rel="noopener">Abrir o PDF do anexo</a>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
    @include('signature.contracts.partials.annexes-script')
@endif

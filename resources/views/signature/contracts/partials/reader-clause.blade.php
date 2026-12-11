{{--
    Título de uma cláusula no leitor (partials/reader) e o que vem logo abaixo
    dele: marca "nova"/"mudou", o que a Conferência acusa nela, as observações
    da Gerência em aberto e, para quem valida, o campo "+ Observação" — que
    pertence ao formulário da validação (form="ctDecide").
--}}
<div class="ct-chead">
    {!! $heading !!}
    @if($change)
        <a href="#ct-diff" class="ct-ctag {{ $change === 'added' ? 'is-new' : 'is-changed' }}" title="Ver o que mudou">
            {{ $change === 'added' ? 'nova' : 'mudou' }}{{ $diffVersion ? ' desde a v' . $diffVersion->version : '' }}
        </a>
    @endif
</div>
@foreach($problems as $p)
    <p class="ct-cprob {{ $p['level'] === 'error' ? 'is-error' : 'is-warn' }}">{{ $p['message'] }}</p>
@endforeach
@foreach($comments as $comentario)
    @include('signature.contracts.partials.reader-note', ['comment' => $comentario, 'podeGerir' => $podeGerir, 'contract' => $contract, 'geral' => false])
@endforeach
@if($podeDecidir)
    @php $antes = old('comments.' . $uid); @endphp
    <details class="ct-cnote-new" @if(filled($antes)) open @endif>
        <summary>+ Observação nesta cláusula</summary>
        <textarea form="ctDecide" name="comments[{{ $uid }}]" id="cm-{{ $uid }}" rows="2" maxlength="3000"
                  placeholder="O que precisa mudar aqui. Vai junto quando você devolver.">{{ $antes }}</textarea>
    </details>
@endif

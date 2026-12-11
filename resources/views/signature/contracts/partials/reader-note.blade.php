{{-- Observação da Gerência em aberto, dentro da folha do leitor (partials/reader). --}}
<div class="ct-cnote">
    <div class="min-w-0">
        <b>{{ $geral ? 'Observação geral' : 'Observação da Gerência' }} · {{ $comment->author_name }} · {{ $comment->created_at?->format('d/m H:i') }}</b>
        <span class="whitespace-pre-line">{{ $comment->body }}</span>
    </div>
    @if($podeGerir)
        <form method="POST" action="{{ route('contracts.comments.resolve', [$contract, $comment]) }}">
            @csrf
            <input type="hidden" name="resolved" value="1">
            <button type="submit">Resolvida</button>
        </form>
    @endif
</div>

{{--
    Aviso pós-salvamento do SecretScanner: algo com cara de senha ou token no
    texto. Só avisa (não bloqueia) e nunca repete o trecho — só a linha.
--}}
@if (session('doc_warnings'))
    <div class="rounded-2xl bg-warn-soft px-5 py-4 text-warn" role="alert">
        <p class="font-bold">Confira se não ficou senha no texto</p>
        <p class="mt-1 text-sm text-ink-2">
            A documentação foi salva, mas estes trechos parecem conter uma credencial:
            @foreach (session('doc_warnings') as $warning)
                {{ $warning['kind'] }} na linha {{ $warning['line'] }}@if (! $loop->last), @else.@endif
            @endforeach
            Senha de verdade fica no cofre de senhas, não na documentação. Se era um exemplo, pode ignorar; se não era, edite e troque por <span class="font-mono">********</span> — e lembre que a versão salva continua no histórico: troque a senha também.
        </p>
    </div>
@endif

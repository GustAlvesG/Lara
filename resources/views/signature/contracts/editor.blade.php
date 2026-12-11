{{--
    Editor do contrato em tela cheia — "um Word com as ferramentas do Lara"
    (10/12/2026, pedido do usuário; protótipo avaliado antes). Página própria,
    fora do layout: a escrita ocupa a tela inteira.

      - no alto, a faixa de edição em abas (Página inicial, Inserir, Revisão, Exibir);
      - à esquerda, a navegação pelas cláusulas (clicar põe em foco; arrastar reordena);
      - no meio, a página: o cabeçalho, a qualificação, o fecho e as assinaturas são
        do Lara (ContractRenderer::editorFrame); considerandos, títulos e itens se
        editam no próprio papel;
      - à direita, as ferramentas do Lara: Variáveis, Biblioteca, Partes, Conferência,
        Claude e, se o contrato nasceu de um Word, Importação;
      - variável aparece com o nome e o valor real ao lado; digitar 5 letras iguais ao
        nome de uma variável abre a sugestão.

    O comportamento está em resources/js/contract-editor.js (e o visual em
    resources/css/contract-editor.css). Grava pelo mesmo salvar automático com
    revisão (contracts.autosave) e envia à Gerência / pede a análise do Claude
    pelo formulário escondido #ctForm (o conteúdo vai inteiro em content_json).
    O editor anterior, em passos, continua em ?classico=1.
--}}
@php
    $comClaude = $aiEnabled && auth()->user()->can('aiReview', $contract);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ ($contract->number ? $contract->number . ' — ' : '') . $contract->title }} · Contratos · {{ config('app.name', 'Lara') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon" />
    @include('partials.theme-script')
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700|unbounded:500,600,700|jetbrains-mono:500,600&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/css/contract-editor.css', 'resources/js/contract-editor.js'])
</head>
<body class="font-sans antialiased">
    <div id="ce" class="ce" data-loading>
        <noscript><p style="padding:2rem">O editor precisa do JavaScript ligado. <a href="{{ route('contracts.edit', ['signatureContract' => $contract, 'classico' => 1]) }}">Abrir o editor anterior</a>.</p></noscript>
    </div>

    {{-- Enviar à Gerência e "Salvar e analisar" (Claude) vão por aqui: o controller salva e segue. --}}
    <form id="ctForm" method="POST" action="{{ route('contracts.update', $contract) }}" hidden>
        @csrf
        @method('PUT')
        <input type="hidden" name="next" value="" data-next>
        <input type="hidden" name="revision" value="{{ (int) $contract->content_revision }}" data-revision>
        <input type="hidden" name="content_json" value="" data-content-json>
        <input type="hidden" name="note" value="" data-note>
    </form>

    {{-- A revisão do Claude: o mesmo cartão do editor anterior, levado para a aba Claude pelo JS. --}}
    @if($comClaude)
        <div id="ceClaudeSource" hidden>
            @include('signature.contracts.partials.ai-review', ['podeDecidir' => false, 'noEditor' => true, 'aberto' => true])
        </div>
    @endif

    <script>
        window.CT_EDITOR = {{ \Illuminate\Support\Js::from($editorConfig + [
            'claude' => $comClaude,
            'flash' => $flash ? ['kind' => $flashKind, 'text' => $flash] : null,
            'refusedProblems' => $contractProblems,
        ]) }};
    </script>
</body>
</html>

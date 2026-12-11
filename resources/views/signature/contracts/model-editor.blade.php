{{--
    Modelo de contrato do setor no editor em tela cheia (11/12/2026) — o mesmo
    editor do contrato (resources/js/contract-editor.js), com CT_EDITOR.mode =
    'model' (ContractLibraryController::modelEditorConfig):

      - sem dados de pessoa: das partes, só papel, tipo, termo e o texto da
        qualificação; de quem assina, o papel, o cargo e o diretor; variáveis
        com nome e tipo, sem preenchimento; vigência só em meses;
      - sem salvar automático (decisão de 06/11/2026): grava no botão Salvar
        (ou Ctrl+S) e avisa ao sair com alteração não salva;
      - sem envio à Gerência, Word, Claude e observações;
      - a Conferência é a do modelo (ContractRenderer::problems com $model).

    Gravar muda só o modelo: os contratos feitos com ele têm a própria cópia.
    O editor em passos continua em ?classico=1 (model-edit.blade.php).
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Modelo — {{ $model->name }} · Contratos · {{ config('app.name', 'Lara') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon" />
    @include('partials.theme-script')
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700|unbounded:500,600,700|jetbrains-mono:500,600&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/css/contract-editor.css', 'resources/js/contract-editor.js'])
</head>
<body class="font-sans antialiased">
    <div id="ce" class="ce" data-loading>
        <noscript><p style="padding:2rem">O editor precisa do JavaScript ligado. <a href="{{ route('contract-library.models.edit', ['signatureContractModel' => $model, 'classico' => 1]) }}">Abrir o editor anterior</a>.</p></noscript>
    </div>

    <script>
        window.CT_EDITOR = {{ \Illuminate\Support\Js::from($editorConfig + [
            'flash' => $flash ? ['kind' => 'success', 'text' => $flash] : null,
            'refusedProblems' => null,
        ]) }};
    </script>
</body>
</html>

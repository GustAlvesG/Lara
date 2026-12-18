<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            // `throttle:N,M` contado por rota, e não um contador só por
            // usuário/IP para o sistema inteiro — ver a classe.
            'throttle' => \App\Http\Middleware\ThrottleRequestsPerRoute::class,
            // Sistema externo: `api_token:<escopo>` (token da integração com
            // o escopo, ou o API_TOKEN antigo enquanto ligado). Ver
            // docs/funcionalidades/gestao-tokens.md.
            'api_token' => \App\Http\Middleware\APIToken::class,
            // Rotas que nunca pediram token (company-access): registra e só
            // barra com API_TOKEN_PORTARIA_ENFORCED=true.
            'api_token_portaria' => \App\Http\Middleware\ObserveApiToken::class,
            // Aprovador externo de ordem de compra (site em DMZ). JWT com
            // escopo próprio — não confunde com o token de sócio.
            'approval_token' => \App\Http\Middleware\ApprovalToken::class,
            'login_token' => \App\Http\Middleware\JwtMiddleware::class,
            // Dashboards do site: sócio com perfil `administrador` (depois
            // do `login_token`; o perfil é lido do banco a cada requisição).
            'member_admin' => \App\Http\Middleware\EnsureMemberSiteAdmin::class,
            // Sessão do tablet de assinatura: cookie próprio (`lara_sign`),
            // vinculado a UM documento pela leitura do QR. Não é a sessão web.
            'signature_kiosk' => \App\Http\Middleware\EnsureSignatureKioskSession::class,
            // Tablet de autoatendimento do Termo de Menores: só responde ao
            // aparelho pareado (cookie `lara_minor_device`, 12 h).
            'signature_minor_device' => \App\Http\Middleware\EnsureMinorTermDevice::class,
            // Termo de Menores: o aparelho da entrada do evento, pelo site (18/12/2026).
            'minor_entry_device' => \App\Http\Middleware\EnsureMinorTermEntryDevice::class,
            // Assinatura remota: o servidor do site externo (token próprio +
            // origem) e a sessão aberta pelo link do e-mail (header).
            'signature_remote_api' => \App\Http\Middleware\EnsureSignatureRemoteClient::class,
            'signature_remote_session' => \App\Http\Middleware\EnsureSignatureRemoteSession::class,
            // Aviso de leitura obrigatória pendente desvia a navegação para a
            // tela de ciência (ver o middleware e routes/web.php).
            'avisos_obrigatorios' => \App\Http\Middleware\EnsureMandatoryAvisosAcknowledged::class,
            // Sem os aliases `role`/`permission` do Spatie: o acesso do painel
            // é `can:<permissão do catálogo>` — ver App\Authorization.
            // Sanctum não registra esses aliases automaticamente — usados
            // pela API do Placar Clube (ver routes/api.php).
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Galeria de fotos do espaço social: o envio maior que o post_max_size
        // do PHP chega vazio e virava a página de erro "POST too large". Volta
        // para a galeria com a explicação. A tela normal manda uma foto por vez,
        // já reduzida; isto só pega o envio sem JavaScript.
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, \Illuminate\Http\Request $request) {
            if (preg_match('#^place-group/place/(\d+)/photos$#', $request->path(), $m) !== 1) {
                return null;
            }

            $message = 'O envio passou do limite do servidor ('
                . ini_get('post_max_size') . ' por envio). Envie menos fotos de cada vez.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'errors' => ['photos' => [$message]]], 413);
            }

            return redirect()->to(route('place-group.editPlace', (int) $m[1]) . '#galeria')
                ->withErrors(['photos' => $message]);
        });
    })->create();

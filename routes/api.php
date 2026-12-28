<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeAssistantApiController;
use App\Support\Placar\PlacarAbilities;
use App\Http\Controllers\Placar\Api\ModalidadeController as PlacarModalidadeController;
use App\Http\Controllers\Placar\Api\EquipeController as PlacarEquipeController;
use App\Http\Controllers\Placar\Api\TimeController as PlacarTimeController;
use App\Http\Controllers\Placar\Api\JogoController as PlacarJogoController;
use App\Http\Controllers\Placar\Api\JogadorController as PlacarJogadorController;
use App\Http\Controllers\Placar\Api\EscalacaoController as PlacarEscalacaoController;
use App\Http\Controllers\Placar\Api\JogoEventoController as PlacarJogoEventoController;
use App\Http\Controllers\Placar\Api\ScoutController as PlacarScoutController;
use App\Http\Controllers\Auth\MemberAuthController;
use App\Http\Controllers\Auth\LoginTokenController;
use App\Http\Controllers\Auth\UserAuthController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PlaceGroupController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\ScheduleRulesController;
use App\Http\Controllers\SchedulePaymentController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\Company\CompanyAccessRulesController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\TelegramContactController;
use App\Http\Controllers\FreelancerController;
use App\Http\Controllers\FunctionFreelancerController;
use App\Http\Controllers\FreelancerServiceController;
use App\Http\Controllers\Freelancer\DinnerApiController as FreelancerDinnerApiController;
use App\Http\Controllers\ParkingAuthorizationController;
use App\Http\Controllers\Api\ElectricVehicleApiController;
use App\Http\Controllers\UberAccessRequestWebhookController;
use App\Http\Controllers\InformationSearchController;
use App\Http\Controllers\AvisoSearchController;
use App\Http\Controllers\GuideSearchController;
use App\Http\Controllers\Api\PurchaseApprovalController;
use App\Http\Controllers\Api\MemberLightingController;
use App\Http\Controllers\Api\SocialBookingApiController;
use App\Http\Controllers\Api\SocialShowcaseApiController;
use App\Http\Controllers\Api\RemoteSignatureApiController;
use App\Http\Controllers\Api\MinorTermEntryApiController;
use App\Http\Controllers\Api\MinorTermOnlineApiController;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\SalesDashboardApiController;
use App\Http\Controllers\Api\TicketApiController;
use App\Http\Controllers\Api\TicketSeatLookupController;
use App\Http\Controllers\Api\TicketGuestAccessController;
use App\Http\Controllers\Api\TournamentApiController;
use App\Http\Controllers\Api\TournamentStaffApiController;
use App\Http\Controllers\Fleet\FleetApiController;
use App\Http\Controllers\Replay\Api\CameraController as ReplayApiCameraController;
use App\Http\Controllers\Replay\Api\VideoController as ReplayApiVideoController;
use App\Http\Controllers\Replay\Api\PortalController as ReplayPortalController;
use App\Support\Replay\ReplayAbilities;
use App\Http\Controllers\DocSearchController;
use App\Support\ApiTokens\ApiScopes;
use App\Http\Controllers\Api\SsoApiController;


Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');



Route::get('/ping', function () {
    return response()->json(['message' => 'pong']);
});

/*
|--------------------------------------------------------------------------
| Placar Clube — API para o Node (placar eletrônico ao vivo)
|--------------------------------------------------------------------------
|
| Autenticação própria (Sanctum, token de acesso pessoal do ApiCliente),
| NÃO a sessão/CSRF web. Rate limit generoso porque o Node manda eventos em
| lote, não um a um. Token: `php artisan placar:token {nome}`.
|
| Os endpoints de escrita (ciclo de vida do jogo, eventos, criação em
| campo) e de scout agregado entram nas etapas seguintes. O /ping é só
| diagnóstico, para validar a autenticação sem depender de dado nenhum.
*/
Route::prefix('placar')
    ->middleware(['auth:sanctum', 'abilities:' . PlacarAbilities::OPERAR, 'throttle:300,1'])
    ->group(function () {
        Route::get('/ping', function (Request $request) {
            return response()->json([
                'ok' => true,
                'cliente' => $request->user()?->nome,
            ]);
        })->name('api.placar.ping');

        // Leitura — consumo e seleção pelo Node (modo planejado).
        Route::get('/modalidades', [PlacarModalidadeController::class, 'index'])->name('api.placar.modalidades.index');

        Route::get('/equipes', [PlacarEquipeController::class, 'index'])->name('api.placar.equipes.index');
        Route::post('/equipes/{equipe}/logo', [PlacarEquipeController::class, 'storeLogo'])->name('api.placar.equipes.logo.store');
        Route::delete('/equipes/{equipe}/logo', [PlacarEquipeController::class, 'destroyLogo'])->name('api.placar.equipes.logo.destroy');

        Route::get('/times', [PlacarTimeController::class, 'index'])->name('api.placar.times.index');
        Route::get('/times/{time}/elenco', [PlacarTimeController::class, 'elenco'])->name('api.placar.times.elenco');
        Route::post('/times/{time}/logo', [PlacarTimeController::class, 'storeLogo'])->name('api.placar.times.logo.store');
        Route::delete('/times/{time}/logo', [PlacarTimeController::class, 'destroyLogo'])->name('api.placar.times.logo.destroy');

        Route::post('/jogadores/{jogador}/foto', [PlacarJogadorController::class, 'storeFoto'])->name('api.placar.jogadores.foto.store');
        Route::delete('/jogadores/{jogador}/foto', [PlacarJogadorController::class, 'destroyFoto'])->name('api.placar.jogadores.foto.destroy');
        Route::post('/jogadores/{jogador}/video', [PlacarJogadorController::class, 'storeVideo'])->name('api.placar.jogadores.video.store');
        Route::delete('/jogadores/{jogador}/video', [PlacarJogadorController::class, 'destroyVideo'])->name('api.placar.jogadores.video.destroy');

        Route::get('/jogos', [PlacarJogoController::class, 'index'])->name('api.placar.jogos.index');
        Route::get('/jogos/{jogo}', [PlacarJogoController::class, 'show'])->name('api.placar.jogos.show');
        // Estado de quadra ao vivo: em quadra/banco, tempos técnicos e
        // substituições restantes no período.
        Route::get('/jogos/{jogo}/situacao', [PlacarJogoController::class, 'situacao'])->name('api.placar.jogos.situacao');

        // Escrita — criação em campo (modo avulso): jogo não planejado,
        // cadastro completo em até quatro chamadas. Sempre criado_em_campo = true.
        Route::post('/equipes', [PlacarEquipeController::class, 'store'])->name('api.placar.equipes.store');
        Route::post('/times', [PlacarTimeController::class, 'store'])->name('api.placar.times.store');
        Route::post('/jogadores', [PlacarJogadorController::class, 'store'])->name('api.placar.jogadores.store');
        Route::post('/jogos', [PlacarJogoController::class, 'store'])->name('api.placar.jogos.store');

        // Ciclo de vida do jogo + o endpoint mais importante da API (eventos).
        Route::post('/jogos/{jogo}/iniciar', [PlacarJogoController::class, 'iniciar'])->name('api.placar.jogos.iniciar');
        Route::post('/jogos/{jogo}/escalacao', [PlacarEscalacaoController::class, 'store'])->name('api.placar.jogos.escalacao');
        Route::post('/jogos/{jogo}/eventos', [PlacarJogoEventoController::class, 'store'])->name('api.placar.jogos.eventos');
        Route::post('/jogos/{jogo}/encerrar', [PlacarJogoController::class, 'encerrar'])->name('api.placar.jogos.encerrar');

        // Scout — leitura de jogo_eventos, sempre com a partida como unidade:
        // súmula do jogo, ficha minutada de um jogador nele, e as partidas
        // em que um jogador atuou. Não há ranking de artilharia.
        Route::get('/jogos/{jogo}/sumula', [PlacarScoutController::class, 'sumula'])->name('api.placar.jogos.sumula');
        Route::get('/jogos/{jogo}/jogadores/{jogador}/atuacao', [PlacarScoutController::class, 'atuacao'])->name('api.placar.jogos.atuacao');
        Route::get('/scout/jogadores/{jogador}', [PlacarScoutController::class, 'jogador'])->name('api.placar.scout.jogador');
    });

/*
|--------------------------------------------------------------------------
| Replay — sistema de captura das quadras
|--------------------------------------------------------------------------
|
| Integração por PULL: o sistema de captura consulta a configuração quando
| quer e envia os clipes quando o botão é apertado. O Lara nunca chama o
| outro lado — um push dependeria de o servidor das quadras estar de pé no
| exato momento em que alguém salva uma configuração, e a mudança perdida só
| apareceria no vídeo, depois do jogo.
|
| Autenticação própria (Sanctum, token pessoal do ApiClient), NÃO o
| `api_token` estático: aqui há upload de arquivo, e o token estático é
| compartilhado por todas as integrações da casa. Uma ability só,
| `replay:operate` — é sempre o mesmo sistema falando.
| Token: `php artisan replay:token {nome}`.
|
| Throttle folgado no envio: o botão é apertado em rajada durante um jogo, e
| a fila do outro lado despeja o acumulado de uma vez quando a rede volta.
*/
Route::prefix('replay')
    ->middleware(['auth:sanctum', 'abilities:' . ReplayAbilities::OPERATE])
    ->group(function () {
        Route::get('/ping', function (Request $request) {
            return response()->json([
                'ok' => true,
                'cliente' => $request->user()?->name,
            ]);
        })->middleware('throttle:60,1')->name('api.replay.ping');

        // Leitura da configuração — o que a câmera precisa saber para gravar.
        Route::get('/cameras', [ReplayApiCameraController::class, 'index'])
            ->middleware('throttle:120,1')->name('api.replay.cameras.index');
        Route::get('/cameras/{external_id}', [ReplayApiCameraController::class, 'show'])
            ->middleware('throttle:120,1')->name('api.replay.cameras.show');
        Route::post('/cameras/{external_id}/heartbeat', [ReplayApiCameraController::class, 'heartbeat'])
            ->middleware('throttle:120,1')->name('api.replay.cameras.heartbeat');

        // Envio do clipe.
        Route::post('/cameras/{external_id}/videos', [ReplayApiVideoController::class, 'store'])
            ->middleware('throttle:300,1')->name('api.replay.videos.store');
    });

/*
|--------------------------------------------------------------------------
| Replay — site de locação de espaços
|--------------------------------------------------------------------------
|
| A galeria por quadra é ABERTA a qualquer visitante do site (decisão de quem
| opera: o replay é do jogo, e o jogo aconteceu em espaço coletivo). Nenhum
| dado do sócio sai nessa listagem — só a marca de que o vídeo pertence a uma
| reserva.
|
| `my-videos` é o destino do link do e-mail e exige o login do sócio: fica
| dentro do grupo `login_token` lá embaixo, junto com o resto do portal.
*/
Route::prefix('replay')->middleware('api_token:' . ApiScopes::SITE)->group(function () {
    Route::get('/places', [ReplayPortalController::class, 'places'])->name('api.replay.places');
    Route::get('/places/{place}/videos', [ReplayPortalController::class, 'placeVideos'])->name('api.replay.places.videos');
});

Route::get('/test', [TestController::class, 'index'])->name('api.test');


Route::get('/schedule/generate-pdf', [ScheduleController::class, 'generateDailySchedulePDF'])->name('schedule.generatePDF');

Route::prefix('whatsapp')->group(function () {
    Route::get('/webhook', [WhatsAppController::class, 'verifyWebhook']);
    Route::post('/webhook', [WhatsAppController::class, 'handleWebhook']);
    Route::post('/send-message', [WhatsAppController::class, 'sendMessage']);
});

/*
| Monitor de Acesso (portaria). Até 17/11/2026 sem token nenhum: o
| `api_token_portaria` só registra quem chama (com ou sem token) e passa a
| barrar quando API_TOKEN_PORTARIA_ENFORCED=true — ver ObserveApiToken.
*/
Route::prefix('company-access')->middleware('api_token_portaria:' . ApiScopes::PORTARIA)->group(function () {
    // Locais de acesso (24/12/2026): o seletor do Monitor e do app da guarita.
    Route::get('/areas', [CompanyAccessRulesController::class, 'accessAreas'])->name('company_access.areas');
    Route::post('/validate-access', [CompanyAccessRulesController::class, 'validateCompanyAccess'])->name('company_access.validate');
    Route::post('/register-access', [CompanyAccessRulesController::class, 'registerAccess'])->name('company_access.register');
    Route::post('/register-worker-access', [CompanyAccessRulesController::class, 'registerWorkerAccess'])->name('company_access.register_worker');
    Route::post('/register-freelancer-access', [CompanyAccessRulesController::class, 'registerFreelancerAccess'])->name('company_access.register_freelancer');
    Route::post('/register-one-off-access', [CompanyAccessRulesController::class, 'registerOneOffAccess'])->name('company_access.register_one_off');
    // Ingresso de evento (Ingressos): o registro faz o check-in.
    Route::post('/register-ticket-access', [CompanyAccessRulesController::class, 'registerTicketAccess'])->name('company_access.register_ticket');
    /*
    | Fila "Aguardando acesso do motorista", consumida pelo Monitor de Acesso
    | (a aplicação Python da portaria). Consulta e registro trabalham pelo
    | `id` do pedido, e não pela placa: a placa é o campo que mais chega errado
    | do WhatsApp, e é justamente por ela que o pedido some das consultas.
    */
    Route::get('/uber-waiting', [CompanyAccessRulesController::class, 'uberWaitingList'])->name('company_access.uber_waiting');
    Route::post('/register-uber-request-access', [CompanyAccessRulesController::class, 'registerUberRequestAccess'])->name('company_access.register_uber_request');
    Route::post('/uber-request-plate', [CompanyAccessRulesController::class, 'updateUberRequestPlate'])->name('company_access.uber_request_plate');
});

/*
|--------------------------------------------------------------------------
| Aprovação de Ordem de Compra — site externo (Next.js em DMZ)
|--------------------------------------------------------------------------
|
| Autenticação PRÓPRIA: matrícula + senha de aprovação devolvem um JWT com
| escopo `purchase-approval`. Deliberadamente fora do grupo `api_token` — o
| token estático é compartilhado por todas as integrações, e emprestá-lo para
| aprovar compras faria um vazamento em qualquer uma delas virar aprovação de
| ordem de compra.
|
| O login é o único endpoint aberto do grupo, com throttle apertado: são poucos
| usuários e nenhum deles entra dez vezes por minuto.
|
*/
Route::prefix('aprovacao')->group(function () {
    // O limite fino é POR MATRÍCULA, dentro do controller: as requisições
    // chegam todas do mesmo IP (o servidor em DMZ), e um throttle por IP faria
    // um aprovador trancar os outros. Este aqui é só o teto de inundação.
    Route::post('/login', [PurchaseApprovalController::class, 'login'])
        ->middleware('throttle:60,1')->name('api.aprovacao.login');

    Route::middleware(['approval_token', 'throttle:60,1'])->group(function () {
        Route::get('/ordens', [PurchaseApprovalController::class, 'index'])->name('api.aprovacao.index');
        Route::get('/ordens/{ordem}', [PurchaseApprovalController::class, 'show'])
            ->where('ordem', '[0-9]+')->name('api.aprovacao.show');
        Route::post('/ordens/{ordem}/decidir', [PurchaseApprovalController::class, 'decide'])
            ->where('ordem', '[0-9]+')->name('api.aprovacao.decide');
    });
});

/*
|--------------------------------------------------------------------------
| Assinatura remota — site externo (Next.js em DMZ)
|--------------------------------------------------------------------------
|
| A tela de quem assina, aberta pelo link enviado por e-mail, sem login. Quem
| chama é o SERVIDOR do site, com token PRÓPRIO (`SIGNATURE_REMOTE_API_TOKEN`)
| — fora do grupo `api_token` pelo mesmo motivo da aprovação de compras. O
| site repassa o IP e o navegador de quem assina em `X-Signer-Ip` e
| `X-Signer-User-Agent`. Ver RemoteSignatureApiController.
|
| `link` e `abrir` recebem o token do e-mail no CORPO; o resto pede a sessão
| em `X-Signature-Session`. Os limites são por IP de quem assina + rota
| (`signature-remote*`, AppServiceProvider): tudo chega do mesmo IP do site.
|
*/
Route::prefix('assinatura/remota')
    ->middleware('signature_remote_api')
    ->name('api.assinatura-remota.')
    ->group(function () {
        Route::post('/link', [RemoteSignatureApiController::class, 'link'])
            ->middleware('throttle:signature-remote-open')->name('link');
        Route::post('/abrir', [RemoteSignatureApiController::class, 'open'])
            ->middleware('throttle:signature-remote-open')->name('open');

        Route::middleware(['signature_remote_session', 'throttle:signature-remote'])->group(function () {
            Route::get('/sessao', [RemoteSignatureApiController::class, 'session'])->name('session');
            Route::get('/pdf', [RemoteSignatureApiController::class, 'pdf'])->name('pdf');
            Route::post('/respostas', [RemoteSignatureApiController::class, 'answers'])->name('answers');
            Route::post('/visualizado', [RemoteSignatureApiController::class, 'viewed'])->name('viewed');
            Route::post('/identidade', [RemoteSignatureApiController::class, 'identity'])->name('identity');
            // Anexos pedidos pelo documento: a pessoa envia e apaga os DELA, antes de assinar.
            Route::get('/anexos', [RemoteSignatureApiController::class, 'attachments'])->name('attachments');
            Route::post('/anexos', [RemoteSignatureApiController::class, 'storeAttachment'])->name('attachments.store');
            Route::delete('/anexos/{anexo}', [RemoteSignatureApiController::class, 'destroyAttachment'])
                ->whereNumber('anexo')->name('attachments.destroy');
            Route::post('/assinar', [RemoteSignatureApiController::class, 'sign'])->name('sign');
            Route::post('/recusar', [RemoteSignatureApiController::class, 'refuse'])->name('refuse');
            Route::post('/encerrar', [RemoteSignatureApiController::class, 'leave'])->name('leave');
        });
    });

/*
|--------------------------------------------------------------------------
| Termo de Menores — site externo (Next.js), desde 18/12/2026
|--------------------------------------------------------------------------
|
| O link fixo do evento (`eventos/{codigo}`): o pai ou a mãe preenche de
| casa — sócio com o login do site (`login_token`, header `Session`) ou pelo
| formulário declarado (código no e-mail, documentos anexados). A assinatura
| é a da assinatura remota (`/api/assinatura/remota/*`, com o `sign_token`).
|
| A entrada do evento (`entrada/*`): o aparelho pareado por QR gerado no Lara
| confere os termos e colhe a assinatura do acompanhante. O segredo do
| aparelho vai em `X-Entry-Device`. Ver MinorTermOnlineApiController e
| MinorTermEntryApiController; o IP de quem usa vem em `X-Signer-Ip`.
|
*/
Route::prefix('termo-menores')
    ->middleware('api_token:' . ApiScopes::TERMO_MENORES)
    ->name('api.termo-menores.')
    ->group(function () {
        Route::middleware('throttle:minor-term-online')->group(function () {
            Route::get('/eventos/{codigo}', [MinorTermOnlineApiController::class, 'show'])
                ->where('codigo', '[A-Za-z0-9]{4,16}')->name('show');
            Route::post('/eventos/{codigo}/codigo', [MinorTermOnlineApiController::class, 'sendCode'])
                ->where('codigo', '[A-Za-z0-9]{4,16}')->middleware('throttle:minor-term-online-code')->name('code');
            Route::post('/eventos/{codigo}/declarado', [MinorTermOnlineApiController::class, 'declared'])
                ->where('codigo', '[A-Za-z0-9]{4,16}')->name('declared');

            Route::middleware('login_token')->group(function () {
                Route::get('/eventos/{codigo}/socio', [MinorTermOnlineApiController::class, 'member'])
                    ->where('codigo', '[A-Za-z0-9]{4,16}')->name('member');
                Route::post('/eventos/{codigo}/socio', [MinorTermOnlineApiController::class, 'memberIssue'])
                    ->where('codigo', '[A-Za-z0-9]{4,16}')->name('member.issue');
            });
        });

        Route::prefix('entrada')->name('entry.')->group(function () {
            Route::post('/parear', [MinorTermEntryApiController::class, 'pair'])
                ->middleware('throttle:minor-term-online-code')->name('pair');

            Route::middleware(['minor_entry_device', 'throttle:minor-term-entry'])->group(function () {
                Route::get('/estado', [MinorTermEntryApiController::class, 'state'])->name('state');
                Route::post('/operador', [MinorTermEntryApiController::class, 'operator'])->name('operator');
                Route::get('/buscar', [MinorTermEntryApiController::class, 'search'])->name('search');
                Route::get('/termos/{comprovante}', [MinorTermEntryApiController::class, 'show'])
                    ->where('comprovante', '[A-Za-z0-9]{8}')->name('show');
                Route::get('/termos/{comprovante}/foto/{quem}', [MinorTermEntryApiController::class, 'photo'])
                    ->where('comprovante', '[A-Za-z0-9]{8}')->whereIn('quem', ['responsavel', 'acompanhante'])->name('photo');
                Route::get('/termos/{comprovante}/anexos/{anexo}', [MinorTermEntryApiController::class, 'attachment'])
                    ->where('comprovante', '[A-Za-z0-9]{8}')->whereNumber('anexo')->name('attachment');
                Route::post('/termos/{comprovante}/conferir', [MinorTermEntryApiController::class, 'check'])
                    ->where('comprovante', '[A-Za-z0-9]{8}')->name('check');
                Route::post('/termos/{comprovante}/acompanhante', [MinorTermEntryApiController::class, 'companion'])
                    ->where('comprovante', '[A-Za-z0-9]{8}')->name('companion');
            });
        });
    });

/*
|--------------------------------------------------------------------------
| Freelancers — jantar do turno noturno
|--------------------------------------------------------------------------
|
| Consumida pela COZINHA, para dimensionar quantos pratos preparar. Traz só
| quem respondeu SIM à pergunta feita no tablet depois da assinatura, e pela
| data do JANTAR — que no turno que vira a meia-noite não é a data de início
| do contrato.
|
| SEM `api_token`, por decisão de quem opera: o painel da cozinha consulta sem
| carregar o token. Por isso o CPF NÃO vai no payload — a lista é aberta, e
| identificar quem janta pelo nome basta para servir o prato. Ver
| `DinnerApiController`.
*/
Route::prefix('freelancer')->group(function () {
    Route::get('/dinners', [FreelancerDinnerApiController::class, 'index'])
        ->name('api.freelancer.dinners');
});

/*
|--------------------------------------------------------------------------
| Sistemas externos — token da integração, por escopo
|--------------------------------------------------------------------------
|
| Cada grupo abaixo pede o escopo do sistema que o consome (`api_token:<escopo>`,
| catálogo em App\Support\ApiTokens\ApiScopes). O token é gerado por
| instalação em Administração › Integrações. Enquanto
| API_TOKEN_LEGACY_ENABLED=true, o API_TOKEN antigo do .env passa em todos os
| grupos, como antes, e cada uso dele fica registrado. Inventário rota →
| escopo em docs/funcionalidades/gestao-tokens.md.
*/

/*
| Portaria — câmeras/Monitor de Acesso (placas) e a frota.
*/
Route::middleware('api_token:' . ApiScopes::PORTARIA)->group(function () {
    Route::post('/parking/check', [ParkingAuthorizationController::class, 'checkPlateFromCamera'])
        ->name('api.parking.check.post');

    Route::get('/parking/check/{plate}', [ParkingAuthorizationController::class, 'checkPlate'])
        ->name('api.parking.check');

    Route::get('/parking/authorized', [ParkingAuthorizationController::class, 'listAuthorized'])
        ->name('api.parking.authorized');

    // Motos elétricas dos sócios (não têm placa): só consulta, só as ativas.
    Route::get('/parking/electric-vehicles', [ElectricVehicleApiController::class, 'index'])
        ->name('api.parking.electric-vehicles.index');
    Route::get('/parking/electric-vehicles/{electricVehicle}/photos/{photo}', [ElectricVehicleApiController::class, 'photo'])
        ->whereNumber(['electricVehicle', 'photo'])->name('api.parking.electric-vehicles.photo');

    /*
    |----------------------------------------------------------------------
    | Frota — quilometragem dos veículos da empresa
    |----------------------------------------------------------------------
    |
    | Consumida pelo mesmo sistema da portaria que já registra os acessos.
    | Saída e retorno são as duas metades de uma viagem só: a saída abre o
    | registro e o retorno o fecha, resolvido pelo veículo — o cliente não
    | precisa guardar o id entre as duas chamadas.
    */
    Route::prefix('fleet')->group(function () {
        Route::get('/vehicles', [FleetApiController::class, 'vehicles'])->name('api.fleet.vehicles');
        Route::get('/trips/open', [FleetApiController::class, 'openTrips'])->name('api.fleet.trips.open');
        Route::get('/trips', [FleetApiController::class, 'trips'])->name('api.fleet.trips');
        Route::get('/drivers', [FleetApiController::class, 'drivers'])->name('api.fleet.drivers');
        Route::post('/departure', [FleetApiController::class, 'departure'])->name('api.fleet.departure');
        Route::post('/return', [FleetApiController::class, 'returnTrip'])->name('api.fleet.return');
        Route::post('/trips/{trip}/cancel', [FleetApiController::class, 'cancel'])->name('api.fleet.trips.cancel');
    });
});

/*
| HAL (IA) — consultas que a VM da IA faz ao Lara.
*/
Route::middleware('api_token:' . ApiScopes::IA)->group(function () {
    Route::prefix('information')->group(function () {
        //Busca por palavra-chave em name, description e category do data_info
        Route::get('/search', [InformationSearchController::class, 'index'])
            ->name('api.information.search');
    });

    Route::prefix('avisos')->group(function () {
        // Busca em title, content e tags dos avisos DIRIGIDOS ao user_id
        // informado (privacidade do aviso) — consumida pelo HAL (IA).
        Route::get('/search', [AvisoSearchController::class, 'index'])
            ->name('api.avisos.search');
    });

    Route::prefix('docs')->group(function () {
        // Busca nas documentações do módulo Docs, em nome do user_id: só o
        // que a pessoa leria na tela (geral ou do setor dela) — consumida
        // pelo HAL (IA). Desde 01/12/2026.
        Route::get('/search', [DocSearchController::class, 'index'])
            ->name('api.docs.search');
    });

    Route::prefix('guias')->group(function () {
        // Busca nos guias do usuário (docs/guias), em nome do user_id: diz
        // em cada seção se a pessoa alcança a tarefa — consumida pelo HAL (IA).
        Route::get('/search', [GuideSearchController::class, 'index'])
            ->name('api.guias.search');
    });
});

/*
|--------------------------------------------------------------------------
| Home Assistant — automação e comando manual de iluminação
|--------------------------------------------------------------------------
|
| O HA consulta a automação a cada 30s; o comando manual é a contraparte de
| escrita, chamado pelo HA e pelo bot do Telegram (por isso aceita os dois
| escopos). Fora do grupo `login_token`: quem chama é a automação, com o token
| de integração, e não um sócio logado.
*/
Route::prefix('schedule/home-assistant')->group(function () {
    Route::get('/automation', [ScheduleController::class, 'homeAssistantAutomation'])
        ->middleware('api_token:' . ApiScopes::HOME_ASSISTANT)
        ->name('api.schedule.homeAssistantAutomation');

    Route::post('/contactors/{entity_id}/manual', [HomeAssistantApiController::class, 'manual'])
        ->middleware(['api_token:' . ApiScopes::HOME_ASSISTANT . ',' . ApiScopes::TELEGRAM, 'throttle:30,1'])
        ->name('api.home-assistant.manual');
});

/*
| Webhook da Poli (WhatsApp): bot e pedidos de acesso do Uber.
*/
Route::prefix('webhooks')->middleware('api_token:' . ApiScopes::WEBHOOK_WHATSAPP)->group(function () {
    Route::post('/whatsapp', [UberAccessRequestWebhookController::class, 'handle'])
        ->name('api.webhooks.whatsapp');
});

/*
| Login integrado da Plataforma (Django), desde 28/12/2026: o servidor da
| Plataforma troca o código de uso único que o /sso/entrar entregou e confere
| de tempos em tempos se a sessão ainda vale. Ver
| docs/funcionalidades/sso-plataforma.md.
*/
Route::prefix('sso')->middleware(['api_token:' . ApiScopes::SSO, 'throttle:600,1'])->group(function () {
    Route::post('/exchange', [SsoApiController::class, 'exchange'])->name('api.sso.exchange');
    Route::get('/sessions/{sid}', [SsoApiController::class, 'session'])->name('api.sso.session');
});

/*
| Bot do Telegram: contatos, login por matrícula e freelancers.
*/
Route::middleware('api_token:' . ApiScopes::TELEGRAM)->group(function () {
    Route::prefix('telegram')->group(function () {
        Route::post('/get-contacts', [TelegramContactController::class, 'find'])->name('telegram.findContacts');
        Route::post('/contacts', [TelegramContactController::class, 'store'])->name('telegram.createContact');
        Route::put('/contacts/{id}', [TelegramContactController::class, 'update'])->name('telegram.updateContact');

        //Login do usuário do sistema por matrícula (restrito ao papel comercial)
        Route::post('/user/login', [UserAuthController::class, 'login'])->name('telegram.userLogin');

        Route::prefix('freelancer')->group(function () {
            //Consulta freelancer por CPF (404 quando não existe -> cadastrar)
            Route::get('/freelancer/{cpf}', [FreelancerController::class, 'show']);
            //Cadastra freelancer
            Route::post('/freelancer', [FreelancerController::class, 'store']);
            //Lista funções disponíveis
            Route::get('/functions', [FunctionFreelancerController::class, 'index']);

            //Serviços/contratos do freelancer
            Route::get('/freelancer/{cpf}/services', [FreelancerServiceController::class, 'indexByCpf']);
            Route::post('/service', [FreelancerServiceController::class, 'store']);
            Route::put('/service/{freelancerService}', [FreelancerServiceController::class, 'update']);
            //Assinatura do freelancer
            Route::post('/service/{freelancerService}/sign', [FreelancerServiceController::class, 'sign']);
        });
    });
});

/*
| Site Next.js (o site de locação: reservas, torneios, ingressos, espaços
| sociais, iluminação, dashboards). O login do sócio (`login_token`) vem por
| cima deste token nas rotas da conta.
*/
Route::middleware('api_token:' . ApiScopes::SITE)->group(function () {
    Route::post('/login',[MemberAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/register', [MemberAuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/check-member', [MemberAuthController::class, 'checkMember'])->middleware('throttle:10,1');
    Route::put('/change-password', [MemberAuthController::class, 'changePassword'])->middleware('throttle:5,1');

    Route::post('send-email', [EmailController::class, 'submit']);

    /*
    | Torneios — consulta pelo site sem login (só o `api_token`). Inscrição e
    | pagamento ficam no grupo `login_token`, logo abaixo.
    */
    Route::get('/tournaments', [TournamentApiController::class, 'index'])->name('api.tournaments.index');
    Route::get('/tournaments/{id}', [TournamentApiController::class, 'show'])->whereNumber('id')->name('api.tournaments.show');
    Route::get('/tournaments/{id}/categories/{categoryId}/bracket', [TournamentApiController::class, 'bracket'])->whereNumber(['id', 'categoryId'])->name('api.tournaments.bracket');

    /*
    | Espaços sociais — vitrine sem login (só o `api_token`): nome, descrição,
    | capa e galeria de fotos para o carrossel do site. A reserva continua no
    | grupo `login_token` (/api/social/*). As fotos são arquivo estático em
    | public/images/galeria: o servidor do site busca e serve no domínio dele.
    */
    Route::get('/social-showcase', [SocialShowcaseApiController::class, 'index'])->middleware('throttle:120,1')->name('api.social-showcase.index');
    Route::get('/social-showcase/places/{id}', [SocialShowcaseApiController::class, 'show'])->whereNumber('id')->middleware('throttle:120,1')->name('api.social-showcase.show');

    // Equipe do clube lançando resultado pelo site: código de lançamento do
    // torneio (header `Tournament-Code`), gerado no Lara.
    Route::prefix('/tournaments/{id}/staff')->whereNumber('id')->group(function () {
        Route::post('/check', [TournamentStaffApiController::class, 'check'])->middleware('throttle:10,1')->name('api.tournaments.staff.check');
        Route::get('/matches', [TournamentStaffApiController::class, 'matches'])->middleware('throttle:60,1')->name('api.tournaments.staff.matches');
        Route::put('/matches/{matchId}/result', [TournamentStaffApiController::class, 'record'])->whereNumber('matchId')->middleware('throttle:60,1')->name('api.tournaments.staff.result');
    });

    /*
    | Ingressos — vitrine sem login e a compra do NÃO SÓCIO, sem conta: o
    | pedido é acessado com o token devolvido na criação (header
    | `Ticket-Order-Token`). A compra do sócio fica no grupo `login_token`.
    */
    Route::prefix('tickets')->as('api.tickets.')->group(function () {
        Route::get('/events', [TicketApiController::class, 'index'])->name('events.index');
        Route::get('/events/{id}', [TicketApiController::class, 'show'])->whereNumber('id')->name('events.show');
        // Lugar marcado: o mapa com a situação dos lugares no dia (`?day_id=`).
        Route::get('/events/{id}/maps/{mapId}', [TicketApiController::class, 'map'])->whereNumber(['id', 'mapId'])->middleware('throttle:120,1')->name('events.map');
        Route::post('/events/{id}/coupon-check', [TicketApiController::class, 'checkCoupon'])->whereNumber('id')->middleware('throttle:20,1')->name('coupon.check');
        // "De quem é esta mesa?" (03/12/2026): o QR permanente do salão. Eventos de
        // hoje com lugar marcado → evento, tipo e número → situação e dono abreviado.
        Route::get('/seat-lookup', [TicketSeatLookupController::class, 'index'])->middleware('throttle:60,1')->name('seat-lookup.index');
        Route::get('/seat-lookup/{eventId}', [TicketSeatLookupController::class, 'show'])->whereNumber('eventId')->middleware('throttle:30,1')->name('seat-lookup.show');
        Route::post('/events/{id}/guest-orders', [TicketApiController::class, 'storeGuest'])->whereNumber('id')->middleware('throttle:10,1')->name('guest.store');
        // O total antes de pagar, do não sócio (03/12/2026): o corpo do guest-orders, sem gravar.
        Route::post('/events/{id}/guest-quote', [TicketApiController::class, 'quoteGuest'])->whereNumber('id')->middleware('throttle:30,1')->name('guest.quote');
        Route::post('/guest-orders/resend-link', [TicketApiController::class, 'resendGuestLink'])->middleware('throttle:5,1')->name('guest.resend');
        // "Meus ingressos" do não sócio: código por e-mail → acesso temporário (header `Ticket-Access-Token`).
        Route::prefix('/guest-access')->as('guest-access.')->group(function () {
            Route::post('/code', [TicketGuestAccessController::class, 'requestCode'])->middleware('throttle:5,1')->name('code');
            Route::post('/verify', [TicketGuestAccessController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
            Route::get('/orders', [TicketGuestAccessController::class, 'orders'])->middleware('throttle:60,1')->name('orders');
        });
        Route::prefix('/guest-orders/{id}')->whereNumber('id')->middleware('throttle:60,1')->group(function () {
            Route::get('/', [TicketApiController::class, 'showGuest'])->name('guest.show');
            Route::post('/payment', [TicketApiController::class, 'payGuest'])->name('guest.pay');
            Route::delete('/', [TicketApiController::class, 'withdrawGuest'])->name('guest.withdraw');
            Route::get('/pdf', [TicketApiController::class, 'pdfGuest'])->name('guest.pdf');
        });
    });

    Route::middleware('login_token')->group(function () {
        Route::get('/verify-token', [LoginTokenController::class, 'validate']);

        Route::prefix('/member')->group(function () {
            Route::post('/by-title', [MemberController::class, 'getByTitle'])->name('member.getByTitle')->withoutMiddleware(['login_token']);
            Route::put('/update', [MemberAuthController::class, 'update']);
        });

        //Routes Group places
        Route::prefix('places')->group(function () {
            Route::prefix('group')->group(function () {
                Route::get('/', [PlaceGroupController::class, 'index_api']);
                Route::get('/{category}', [PlaceGroupController::class, 'indexByCategory']);
                Route::get('/rules/{id}', [PlaceGroupController::class, 'scheduleRules']);
            });
            Route::post('/', [PlaceController::class, 'indexByGroup']);
        });

        //Routes Group places
        Route::prefix('place')->group(function () {
            Route::get('/{id}', [PlaceController::class, 'show']);
        });

        /*
        | Replay do sócio logado — destino do link do e-mail. O sócio sai do
        | próprio token (o `username` do JWT é o CPF): com id na URL, trocar o
        | número daria acesso aos vídeos de outro sócio.
        */
        Route::get('/replay/my-videos', [ReplayPortalController::class, 'myVideos'])->name('api.replay.my-videos');

        /*
        | Espaços sociais (churrasqueiras, salões) — pré-reserva pelo app. O
        | sócio sai sempre do JWT; o pagamento é o /schedule/payment de sempre.
        */
        Route::prefix('social')->group(function () {
            Route::get('/groups', [SocialBookingApiController::class, 'groups'])->name('api.social.groups');
            Route::get('/groups/{group}/places', [SocialBookingApiController::class, 'places'])->whereNumber('group')->name('api.social.places');
            Route::get('/availability', [SocialBookingApiController::class, 'availability'])->name('api.social.availability');
            // Calendário › Local (26/11/2026): livres por dia no mês e os espaços de um dia.
            Route::get('/calendar', [SocialBookingApiController::class, 'calendar'])->name('api.social.calendar');
            Route::get('/availability/day', [SocialBookingApiController::class, 'day'])->name('api.social.availability.day');
            Route::get('/beverages', [SocialBookingApiController::class, 'beverages'])->name('api.social.beverages');
            Route::get('/furniture', [SocialBookingApiController::class, 'furniture'])->name('api.social.furniture');
            Route::get('/limits', [SocialBookingApiController::class, 'limits'])->name('api.social.limits');
            Route::get('/bookings', [SocialBookingApiController::class, 'index'])->name('api.social.bookings.index');
            Route::post('/bookings', [SocialBookingApiController::class, 'store'])->middleware('throttle:20,1')->name('api.social.bookings.store');
            Route::get('/bookings/{id}', [SocialBookingApiController::class, 'show'])->whereNumber('id')->name('api.social.bookings.show');
            Route::put('/bookings/{id}', [SocialBookingApiController::class, 'update'])->whereNumber('id')->middleware('throttle:30,1')->name('api.social.bookings.update');
            Route::put('/bookings/{id}/guests', [SocialBookingApiController::class, 'updateGuests'])->whereNumber('id')->middleware('throttle:30,1')->name('api.social.bookings.guests');
            Route::delete('/bookings/{id}', [SocialBookingApiController::class, 'destroy'])->whereNumber('id')->name('api.social.bookings.destroy');
        });

        /*
        | Torneios — inscrição individual do sócio e pagamento eRede. O sócio
        | sai sempre do JWT. Desistir pelo site só antes de pagar.
        */
        Route::prefix('tournaments')->group(function () {
            Route::get('/my-registrations', [TournamentApiController::class, 'mine'])->name('api.tournaments.mine');
            Route::get('/{id}/eligibility', [TournamentApiController::class, 'eligibility'])->whereNumber('id')->name('api.tournaments.eligibility');
            Route::post('/{id}/registrations', [TournamentApiController::class, 'register'])->whereNumber('id')->middleware('throttle:20,1')->name('api.tournaments.register');
            Route::post('/payment', [TournamentApiController::class, 'pay'])->middleware('throttle:20,1')->name('api.tournaments.pay');
            Route::delete('/registrations/{id}', [TournamentApiController::class, 'withdraw'])->whereNumber('id')->name('api.tournaments.withdraw');

            // Times (F4): capitão cria e convida; convidado aceita ou recusa.
            Route::get('/my-teams', [TournamentApiController::class, 'myTeams'])->name('api.tournaments.teams.mine');
            Route::post('/categories/{id}/teams', [TournamentApiController::class, 'createTeam'])->whereNumber('id')->middleware('throttle:20,1')->name('api.tournaments.teams.store');
            Route::get('/member-lookup', [TournamentApiController::class, 'lookup'])->middleware('throttle:30,1')->name('api.tournaments.lookup');
            Route::post('/teams/{id}/invites', [TournamentApiController::class, 'invite'])->whereNumber('id')->middleware('throttle:20,1')->name('api.tournaments.invites.store');
            Route::get('/my-invites', [TournamentApiController::class, 'myInvites'])->name('api.tournaments.invites.mine');
            Route::post('/invites/{id}/accept', [TournamentApiController::class, 'acceptInvite'])->whereNumber('id')->name('api.tournaments.invites.accept');
            Route::post('/invites/{id}/decline', [TournamentApiController::class, 'declineInvite'])->whereNumber('id')->name('api.tournaments.invites.decline');
            Route::delete('/invites/{id}', [TournamentApiController::class, 'cancelInvite'])->whereNumber('id')->name('api.tournaments.invites.destroy');
        });

        /*
        | Ingressos do sócio — para as pessoas do título dele (titular e
        | dependentes), escolhidas pela `ref` de `my-title`. O sócio sai sempre
        | do JWT.
        */
        Route::prefix('tickets')->as('api.tickets.member.')->group(function () {
            Route::get('/my-title', [TicketApiController::class, 'myTitle'])->middleware('throttle:30,1')->name('title');
            // O mapa visto pelo sócio: a mesa cativa da matrícula dele aparece livre.
            Route::get('/events/{id}/maps/{mapId}/member', [TicketApiController::class, 'mapMember'])->whereNumber(['id', 'mapId'])->middleware('throttle:120,1')->name('map');
            Route::post('/events/{id}/orders', [TicketApiController::class, 'storeMember'])->whereNumber('id')->middleware('throttle:20,1')->name('store');
            // O total antes de pagar (03/12/2026): o mesmo corpo do pedido, sem gravar.
            Route::post('/events/{id}/quote', [TicketApiController::class, 'quoteMember'])->whereNumber('id')->middleware('throttle:30,1')->name('quote');
            Route::get('/my-orders', [TicketApiController::class, 'mine'])->name('mine');
            Route::get('/orders/{id}', [TicketApiController::class, 'showMember'])->whereNumber('id')->name('show');
            Route::post('/orders/{id}/payment', [TicketApiController::class, 'payMember'])->whereNumber('id')->middleware('throttle:20,1')->name('pay');
            Route::delete('/orders/{id}', [TicketApiController::class, 'withdrawMember'])->whereNumber('id')->name('withdraw');
            Route::get('/orders/{id}/pdf', [TicketApiController::class, 'pdfMember'])->whereNumber('id')->name('pdf');
        });

        Route::prefix('schedule')->group(function () {

            Route::get('/', [PlaceGroupController::class, 'index_api'])->name('api.schedule.index');
            Route::post('/', [ScheduleController::class, 'store'])->name('api.schedule.store')->withoutMiddleware(['login_token']);

            Route::put('/{id}/update', [ScheduleController::class, 'update']);
            Route::post('/place', [ScheduleController::class, 'indexByPlace']); // False POST, this is a GET REQUEST
            Route::get('/member/{member_id}/', [ScheduleController::class, 'indexByMember']);
            Route::put('/update-status', [ScheduleController::class, 'updateStatus']);
            Route::post('/payment', [SchedulePaymentController::class, 'store']);
            Route::delete('/delete-pending', [ScheduleController::class, 'destroyPending']);

            // A automação do Home Assistant saiu daqui em 17/11/2026: tem
            // escopo próprio, no grupo do Home Assistant acima.

            Route::post('/time-options', [ScheduleRulesController::class, 'getTimeOptions'])->name('api.schedule.getTimeOptions')->withoutMiddleware(['login_token']);
        });

        /*
        |------------------------------------------------------------------
        | Iluminação — autoatendimento do sócio (app de reservas)
        |------------------------------------------------------------------
        |
        | Fim de semana não tem reserva de quadra: o uso é livre, e a luz
        | dependia de alguém do clube. Aqui o próprio sócio acende, dentro da
        | janela de horário e com uma quadra por vez.
        |
        | Dentro do grupo `login_token` de propósito: a cota é por sócio, e
        | sem sessão não há de quem seja. O `api_token` do grupo externo
        | continua valendo — os dois são exigidos.
        |
        | Throttle por rota porque o de escrita é o que importa: a tela
        | consulta a disponibilidade em laço enquanto o contador corre, e um
        | limite único faria a consulta gastar a cota do acionamento.
        */
        Route::prefix('lighting')->group(function () {
            Route::get('/availability', [MemberLightingController::class, 'availability'])
                ->middleware('throttle:120,1')->name('api.lighting.availability');

            Route::get('/groups', [MemberLightingController::class, 'groups'])
                ->middleware('throttle:120,1')->name('api.lighting.groups');

            Route::get('/groups/{group}/places', [MemberLightingController::class, 'places'])
                ->where('group', '[0-9]+')
                ->middleware('throttle:120,1')->name('api.lighting.places');

            Route::get('/activations', [MemberLightingController::class, 'history'])
                ->middleware('throttle:60,1')->name('api.lighting.history');

            Route::post('/places/{place}/activate', [MemberLightingController::class, 'activate'])
                ->where('place', '[0-9]+')
                ->middleware('throttle:20,1')->name('api.lighting.activate');

            Route::post('/release', [MemberLightingController::class, 'release'])
                ->middleware('throttle:20,1')->name('api.lighting.release');
        });

        /*
        |------------------------------------------------------------------
        | Dashboards do site — área /painel do Next, só administrador
        |------------------------------------------------------------------
        |
        | O mesmo login do sócio (`Session`), mais o perfil `administrador`
        | (Reservas › Contas do site), relido do banco a cada requisição pelo
        | `member_admin`. Só números agregados: nenhum dado de comprador.
        | Painéis: Ingressos (`tickets`) e Vendas do MultiVendas (`sales`).
        | Painel novo (MultiClubes) ganha prefixo próprio aqui e entra em
        | DashboardApiController::PANELS.
        */
        Route::prefix('dashboard')->middleware(['member_admin', 'throttle:120,1'])->as('api.dashboard.')->group(function () {
            Route::get('/access', [DashboardApiController::class, 'access'])->name('access');

            Route::prefix('tickets')->as('tickets.')->group(function () {
                Route::get('/events', [DashboardApiController::class, 'ticketEvents'])->name('events');
                Route::prefix('/events/{id}')->whereNumber('id')->group(function () {
                    Route::get('/summary', [DashboardApiController::class, 'ticketSummary'])->name('summary');
                    Route::get('/sales-by-day', [DashboardApiController::class, 'ticketSalesByDay'])->name('sales-by-day');
                    Route::get('/by-lot', [DashboardApiController::class, 'ticketByLot'])->name('by-lot');
                    Route::get('/by-channel', [DashboardApiController::class, 'ticketByChannel'])->name('by-channel');
                    Route::get('/by-method', [DashboardApiController::class, 'ticketByMethod'])->name('by-method');
                });
            });

            // Vendas (MultiVendas, view vw_DashboardVendas): o Grafana "Vendas Hoje" com período.
            Route::prefix('sales')->as('sales.')->group(function () {
                Route::get('/', [SalesDashboardApiController::class, 'index'])->name('index');
                Route::get('/stores', [SalesDashboardApiController::class, 'stores'])->name('stores');
            });
        });
    });
});

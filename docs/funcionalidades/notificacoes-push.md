# Notificação push no computador e pop-up dos avisos

Desde 28/12/2026. Alguns avisos do sino são importantes demais para esperar alguém abrir o Lara.
Hoje são dois: a escala enviada ao RH e a resposta do RH (veja
`docs/funcionalidades/escala-funcionarios.md`). Esses avisos chegam de três jeitos:

1. **No sino**, como todos os outros (canal `database`).
2. **Num pop-up dentro do Lara**: uma janela no meio da tela, em qualquer página. Não depende da
   permissão de notificação do navegador.
3. **Por push no computador**: notificação do Windows pelo Chrome ou pelo Edge, mesmo sem
   nenhuma janela do Lara aberta.

## Como marcar um aviso

O aviso precisa de `popup: true` no `toArray()` da notificação (canal `database`). O
`popup_action` é opcional e define o texto do botão do pop-up (o padrão é "Abrir"). Só isso: o
pop-up e o push saem sozinhos. Ninguém chama o canal de push direto. Exemplo:
`App\Notifications\WorkScheduleReview`.

## Pop-up dentro do Lara

- `NotificationController::unreadJson` devolve, além de `notifications` (as novas, que viram
  aviso do navegador), a lista `popups`. Ela traz as **não lidas** com `popup: true`, não só as
  novas: quem estava fora do Lara vê o pop-up ao entrar. São até 5, com `id`, `title`, `message`,
  `kind` (o `type`), `action` e `open` (`notifications.markRead`).
- O layout (`layouts/app.blade.php`) consulta o endpoint ao carregar a página e depois a cada 30
  segundos. Abre uma janela de cada vez.
  - **Abrir** marca como lida e leva à tela.
  - **Depois**, a tecla Esc ou o clique fora só fecham. O id vai para o `localStorage`
    `lara-popups-dismissed` e a janela não reabre naquele navegador. O aviso continua no sino.
- Estilo próprio, pelas variáveis do tema (`--grena`, `--surface`…). Não depende de classe nova
  no build. Cor do topo por `type`: aprovada em verde, devolvida em âmbar.

## Push no computador

Pacote `laravel-notification-channels/webpush`, que usa por baixo a biblioteca
`minishlink/web-push`. A configuração fica em `config/webpush.php`.

- **Chaves VAPID**: `VAPID_PUBLIC_KEY` e `VAPID_PRIVATE_KEY` no `.env`, geradas **uma vez por
  servidor**.
  - Os scripts `deploy_prod.sh` e `deploy_hml.sh` rodam `php artisan webpush:vapid` só quando a
    chave pública está vazia. Rodam sem `--force`, então nunca sobrescrevem uma chave existente.
  - Trocar as chaves desinscreve todos os computadores.
  - A privada é segredo.
  - `VAPID_SUBJECT` vazio usa o `APP_URL`.
  - **Sem as chaves, o push fica desligado**: o botão não aparece, a inscrição devolve 404 e o
    resto segue igual.
- **Requisitos**:
  - Lara em HTTPS, porque o navegador só aceita service worker e push em site seguro.
  - Saída do servidor para a internet: `fcm.googleapis.com` (Chrome) e `*.notify.windows.com`
    (Edge).
  - A extensão `gmp` do PHP é opcional (deixa o envio mais rápido). Sem ela, a biblioteca usa
    `bcmath`, conferido em 28/12/2026.
- **Quando chega**:
  - Com o Chrome ou o Edge rodando, mesmo minimizado ou com todas as janelas fechadas, porque os
    dois continuam em segundo plano por padrão.
  - Com o navegador encerrado ou o computador desligado, o serviço de push guarda o aviso por até
    3 dias (`BrowserPushMessage::TTL_SECONDS`) e entrega quando o navegador abrir.
  - O Firefox só recebe com o navegador aberto.

### Peças

| Peça | O quê |
| --- | --- |
| `public/sw.js` | Service worker, na raiz para valer para o Lara inteiro. Só mostra a notificação (`push`) e abre a tela no clique (`notificationclick`), reaproveitando uma janela do Lara aberta. Sem cache e sem interceptar requisições. |
| `App\Services\Notifications\BrowserPush` | Liga tudo. O listener `NotificationSent` faz da notificação `database` com `popup: true` um `BrowserPushMessage` para quem tem computador inscrito. Também cuida do `Logout` (tira a inscrição deste navegador), do `NotificationFailed` (registra no log) e do `sendTest`. Registrado no `AppServiceProvider`. |
| `App\Notifications\BrowserPushMessage` | A mensagem de push, em fila (`ShouldQueue`, o worker `lara-queue`). Leva `tag` = id da notificação do sino: o aviso do navegador que a tela aberta mostra usa a mesma tag, e o Windows não mostra dois. `requireInteraction`, `urgency: high`. O clique abre `notifications.markRead`. |
| `App\Http\Controllers\PushSubscriptionController` | `POST /notifications/push` (`notifications.push.store`) inscreve o computador. `DELETE /notifications/push` (`notifications.push.destroy`) tira. Não pede permissão: cada um inscreve o próprio computador para os próprios avisos. |
| Tabela `push_subscriptions` | Um registro por navegador inscrito (morph do User, `endpoint` único). Migration `2026_12_28_100000`, idempotente, na conexão padrão (como a `users`). O model usa a conexão `mysql` do User. |
| `User::routeNotificationForWebPush` | Todos os computadores da pessoa, ou só um, quando a mensagem tem `onlyEndpoint` (o teste de "Receber avisos no computador"). |
| Sino (`partials/notification-bell.blade.php`) | Botão **Receber avisos no computador** / **Desligar avisos neste computador** (`data-push-box`). O script do layout mostra o botão só quando o navegador suporta push e as chaves existem. |

### Regras

- **Só serviços de push conhecidos** (`BrowserPush::ALLOWED_HOSTS`: Google, Microsoft, Mozilla e
  Apple, sempre em `https`). O servidor faz um POST no endpoint que o navegador manda. Sem essa
  lista, um usuário logado poderia apontar o endpoint para um endereço da rede interna.
- O **endpoint é uma credencial**: nunca vai inteiro para o log (`handleFailed` registra só o
  host e o motivo).
- **Inscrição automática**: quem já deu a permissão de notificação ao Lara é inscrito ao abrir
  qualquer tela. A exceção é quem desligou naquele computador (`localStorage` `lara-push-off`).
- **Confirmação a cada sessão**: no primeiro carregamento depois do login, o navegador manda de
  novo a inscrição, e o endpoint vai para a sessão (`push_endpoint`).
  - Computador compartilhado: o mesmo endpoint passa para quem logou
    (`updatePushSubscription`).
  - No logout, sai a inscrição daquele navegador.
- **Inscrição vencida** (o serviço responde 404/410) é apagada pelo pacote.
- **Falha no push nunca derruba quem notificou**: registra no log e segue. O aviso já está no
  sino e no pop-up.

## Testes

- `tests/Feature/Notifications/BrowserPushTest.php` troca o `WebPushChannel` por um falso, então
  nada sai para a internet. Cobre:
  - push só para quem tem computador inscrito;
  - aviso sem popup ou sem chaves não vira push;
  - lista de serviços permitidos;
  - teste só para o computador novo;
  - computador compartilhado;
  - desligar e logout;
  - botão escondido sem as chaves.
- O pop-up e os avisos da escala ficam em `tests/Feature/Employees/WorkScheduleModuleTest.php`
  (`test_envio_avisa_o_rh_e_a_resposta_volta_para_quem_enviou`).

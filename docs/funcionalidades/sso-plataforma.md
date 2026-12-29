# Login integrado com a Plataforma HAL (SSO)

Desde 28/12/2026. A Plataforma **HAL** é um sistema em Python/Django feito pela casa (não confundir
com o HAL (IA), o chat do Lara). Neste documento, "Plataforma" é ela. Quem usa O Lara entra
nela **com o login do Lara**, sem digitar senha na Plataforma, e pelo menu do Lara abre a Plataforma
já logado. Sair de um sai do outro.

## Decisões (28/12/2026)

- **O Lara é quem confere a senha.** A Plataforma nunca recebe nem guarda senha. O botão "Entrar"
  da Plataforma manda o navegador para a tela de login do Lara, que devolve a pessoa logada.
  Por isso não existe API de "login por matrícula e senha" para a Plataforma.
- **Todo mundo logado entra**, sem permissão própria. Ficam de fora os usuários excluídos e os de
  status cancelado (0), suspenso (2), expirado (4) ou excluído (7) (`SsoBroker::BLOCKED_STATUSES`).
- **A Plataforma recebe setores e permissões** e decide sozinha o que cada um vê. Os dados vêm
  atualizados a cada conferência: mudou no Lara, muda na Plataforma em até um minuto.
- **Saída conjunta, nos dois sentidos.** Sair do Lara ou a sessão do Lara vencer derruba a
  Plataforma. Sair pela Plataforma encerra o Lara.
- Desenho próprio (código de uso único), e não OAuth2/OIDC, porque é um sistema só e feito pela
  casa. Se outros sistemas prontos precisarem do login do Lara, o caminho é o Laravel Passport
  com OpenID Connect.

## Fluxo

```
Navegador          O Lara                                   Plataforma (Django)
   │  clica no menu ou em "Entrar com o Lara"
   │──GET /sso/entrar?state=…──▶│ (sem login → tela de login → volta)
   │                            │ cria sid + código (60 s, só o hash)
   │◀─302 SSO_CALLBACK_URL?code=…&state=…
   │──────────────────────────────────────────────────────▶│
   │                            │◀─POST /api/sso/exchange {code}──│ (Bearer token, escopo sso)
   │                            │──{sid, user}────────────────────▶│ abre a sessão Django
   │                            │◀─GET /api/sso/sessions/{sid}────│ a cada ~60 s
   │  sai do Lara               │──POST SSO_BACKCHANNEL_LOGOUT_URL {sid}──▶│ confere e derruba
   │  "Sair" na Plataforma      │                                  │
   │──GET /sso/sair?sid=…──────▶│ desloga o Lara (só se o sid for desta sessão)
```

1. **Entrar** — `GET /sso/entrar` (rota web `sso.enter`, exige login). Aceita `state` opcional
   (até 255 caracteres, `A–Z a–z 0–9 . _ ~ -`), que volta igual no callback. A Plataforma usa o
   `state` contra CSRF e para lembrar a página de destino. O destino é sempre o
   `SSO_CALLBACK_URL`, nunca um endereço vindo da requisição, então não há redirecionamento aberto.
2. **Código** — 64 caracteres aleatórios, válido por `SSO_CODE_TTL_SECONDS` (60 s), de uso único,
   guardado só como SHA-256. Sozinho não serve: só o servidor da Plataforma, com o token, troca o
   código.
3. **Troca** — `POST /api/sso/exchange`. Devolve o `sid`, um identificador de 48 caracteres que
   amarra a sessão Django à sessão do Lara.
4. **Conferência** — `GET /api/sso/sessions/{sid}`. A Plataforma confere a cada requisição, com
   cache de 60 s.
5. **Saída** — ver "Saída conjunta".

## API (escopo `sso`, servidor a servidor)

Header `Authorization: Bearer <token>`, com um token gerado em Administração › Integrações
(sistema "Plataforma HAL", escopo "Plataforma HAL (login integrado)"). Limite: 600 chamadas por minuto
somando os dois endpoints, contadas por IP de origem (o servidor da Plataforma inteiro conta como um).
O token nunca vai para o navegador.

### `POST /api/sso/exchange`

```json
{ "code": "…64 caracteres…" }
```

`200`:

```json
{
  "sid": "…48 caracteres…",
  "user": {
    "id": 42,
    "matricula": "12345",
    "name": "Ana Souza",
    "email": "ana@…",
    "full_access": false,
    "sectors": [
      { "id": 3, "name": "Atendimento", "role": "coordinator", "full_access": false }
    ],
    "permissions": ["siv.busca", "reservas.agendamentos"]
  }
}
```

- `role`: `coordinator` ou `collaborator`.
- `permissions`: as permissões **efetivas**, já sem as negadas à pessoa. Quem tem acesso total
  (`full_access`) recebe o catálogo inteiro. Os nomes são os do catálogo
  `App\Authorization\Permissions`.
- Nunca vêm senha, PIN, CPF, telefone nem senha de aprovação.

`422` `{"message": "Código inválido, vencido ou já usado."}`: código errado, vencido, já trocado,
usuário inativo ou sessão do Lara já encerrada. `401`/`403`: token ausente, inválido ou sem o
escopo.

### `GET /api/sso/sessions/{sid}`

`200` sempre:

```json
{ "active": true, "user": { …o mesmo formato da troca… } }
{ "active": false, "reason": "saiu_do_lara" }
```

| `reason` | Quando |
|---|---|
| `saiu_do_lara` | A pessoa saiu do Lara |
| `saiu_da_plataforma` | A pessoa saiu pela Plataforma (`/sso/sair`) |
| `sessao_do_lara_encerrada` | A sessão do Lara venceu (`SESSION_LIFETIME` sem uso) ou sumiu |
| `usuario_inativo` | Usuário excluído ou com status bloqueado |
| `desconhecida` | `sid` que não existe ou cujo código nunca foi trocado |

Com `active: false`, a Plataforma encerra a sessão Django. O `sid` morto não volta a valer. Para
continuar, a Plataforma manda de novo para `/sso/entrar`: se a pessoa ainda estiver logada no
Lara, volta direto, sem tela de login.

## Permissões do HAL (28/12/2026)

A Plataforma HAL decide o nível do atendente pelas permissões que recebe. Vale a mais
alta: `hal.admin` > `hal.editor` > `hal.atendimento`. Sem nenhuma delas e sem cadastro
prévio na Plataforma, a pessoa não entra lá, mesmo logada no Lara.

| Permissão | Na Plataforma |
|---|---|
| `hal.atendimento` | Entra e atende (Atendente); cria o usuário lá no primeiro acesso |
| `hal.editor` | Atendente que também publica avisos |
| `hal.admin` | Configurações, usuários, fluxos, créditos e relatórios |

Elas estão no catálogo (grupo **HAL**) e nascem sem setor. O Lara não as confere em tela
nenhuma: só as repassa no `user.permissions`. Quem libera é o administrador do Lara, por setor
(tela Setores, para todos do setor ou só para os coordenadores) ou por pessoa (tela Usuários,
permissão individual; a negação individual vence tudo).

**Acesso total entra como Admin (decisão de 28/12/2026):** quem está num setor de acesso total
(Diretoria, Gerência, TI) recebe o catálogo inteiro, e portanto também `hal.admin`. Para alguém
desses setores entrar com nível menor, negue `hal.admin` (e `hal.editor`) individualmente na tela
Usuários.

O setor vem pelo `name`, que pode ser renomeado na tela Setores. O `id` não muda, então para casar
setor com departamento use o `id`.

## Saída conjunta

- **Saiu do Lara** (botão Sair): o listener do evento `Logout` (`SsoBroker::handleLogout`) revoga
  todo `sid` daquela sessão do Lara. Depois que a resposta sai, faz `POST {"sid": "…"}` em
  `SSO_BACKCHANNEL_LOGOUT_URL`, com timeout de 3 s e uma tentativa só. O aviso **não é confiável
  por si só**: a Plataforma confere o `sid` no `GET /api/sso/sessions/{sid}` antes de derrubar,
  então um aviso forjado não derruba ninguém. Se o aviso falhar, a Plataforma descobre na próxima
  conferência.
- O aviso é `POST` com `Content-Type: application/json` e corpo `{"sid": "<48 caracteres>"}`, sem
  autenticação. Sai do servidor do Lara. Só é enviado na saída pelo botão: sessão vencida e usuário
  desativado aparecem só na conferência.
- **A conferência renova a sessão do Lara** (desde 28/12/2026; antes não renovava). Usar a
  Plataforma conta como usar o Lara: a conferência com `active: true` grava `last_activity = agora` na
  linha da tabela `sessions` (`SsoBroker::renewLaraSession`). Só o relógio muda, nunca o payload da
  sessão. Sessão já vencida não ressuscita, porque a conferência verifica primeiro e só depois
  renova. Quem trabalha só na Plataforma não cai depois de `SESSION_LIFETIME` (120 min). Cai quando
  fica esse tempo sem usar nenhum dos dois.
  - **Regra para a Plataforma:** conferir só em requisição de verdade da pessoa (o middleware já faz
    assim). Polling de fundo, atualização automática de tela ou websocket não podem chamar a
    conferência, senão a sessão do Lara nunca vence com a aba aberta.
  - `SSO_CHECK_RENEWS_SESSION=false` volta ao comportamento antigo. O contrato da API não muda.
- **Sessão do Lara venceu**: com `SESSION_DRIVER=database` (o padrão), a conferência olha a
  tabela `sessions`: a linha precisa existir, ser do mesmo usuário e ter uso dentro de
  `SESSION_LIFETIME`. Com outro driver, só a saída pelo botão derruba a Plataforma.
- **Saiu pela Plataforma**: a Plataforma encerra a sessão dela e manda o navegador para
  `GET /sso/sair?sid=…` (rota `sso.leave`, sem login obrigatório). O Lara só desloga se o `sid`
  for **desta** sessão do navegador e ainda valer, então um link forjado não derruba ninguém.
  Depois vai para `SSO_POST_LOGOUT_URL` (vazio = tela de login do Lara).
- Quem marcou "lembrar de mim" no Lara volta logado pelo cookie de lembrança depois que a sessão
  vence. Nesse caso a Plataforma pede um novo `/sso/entrar`, que passa direto.

## Configuração (`config/sso.php`)

| Chave do .env | Padrão | Para quê |
|---|---|---|
| `SSO_APP_NAME` | `HAL` | Nome no menu do Lara |
| `SSO_CALLBACK_URL` | — | Rota da Plataforma que recebe `?code=&state=`. Vazia = SSO desligado: o item some do menu e `/sso/entrar` responde 404 |
| `SSO_BACKCHANNEL_LOGOUT_URL` | — | Onde o Lara avisa a saída. Vazia = sem aviso |
| `SSO_POST_LOGOUT_URL` | — | Para onde vai depois de `/sso/sair`. Vazia = login do Lara |
| `SSO_CODE_TTL_SECONDS` | `60` | Validade do código (mínimo 10) |
| `SSO_CHECK_RENEWS_SESSION` | `true` | A conferência viva renova a sessão do Lara |

Depois de mudar: `php artisan config:cache`.

## Para ligar

1. Em Administração › Integrações, cadastre a integração "Plataforma" (sistema "Plataforma"), gere
   um token com o escopo **Plataforma HAL (login integrado)** e entregue o token a quem cuida do
   servidor da Plataforma.
2. No `.env` do Lara, preencha `SSO_CALLBACK_URL` (e, se houver, `SSO_BACKCHANNEL_LOGOUT_URL` e
   `SSO_POST_LOGOUT_URL`), depois rode `php artisan config:cache`.
3. Do lado da Plataforma, siga o prompt `docs/prompts/Django/sso-plataforma-prompt.md`. As respostas
   ao primeiro retorno da Plataforma (setores, contrato, contas de teste) estão em
   `docs/prompts/Django/sso-plataforma-retorno-prompt.md`.

**Ambientes (28/12/2026):**
- Lara: `LARA_URL=https://lara.clubedosfuncionarios.com.br`, servidor `192.168.10.10`. É desse IP que
  sai o aviso de saída.
- Plataforma HAL em homologação: `http://192.168.10.18`. A TI libera `192.168.10.10` → `192.168.10.18:80`.
  O endereço de produção da Plataforma ainda não foi informado.
- `.env` do Lara para a homologação da Plataforma:
  `SSO_CALLBACK_URL=http://192.168.10.18/sso/callback/`,
  `SSO_BACKCHANNEL_LOGOUT_URL=http://192.168.10.18/sso/backchannel-logout/`,
  `SSO_POST_LOGOUT_URL=http://192.168.10.18/`, `SSO_APP_NAME=HAL`.

## Banco

`sso_sessions`: `sid` (único), `user_id`, `session_id` (a sessão do Lara; nunca sai na API),
`code_hash` (some na troca), `code_expires_at`, `exchanged_at`, `last_checked_at`, `revoked_at`,
`revoked_reason`, `ip`. Gravar e revogar só pelo `SsoBroker`. Todo dia às 03:40 o `model:prune`
apaga as entradas encerradas e os códigos nunca trocados com mais de 30 dias.

## Peças

| Peça | Papel |
|---|---|
| `app/Services/Sso/SsoBroker.php` | Emite, troca, confere, revoga, avisa a saída e monta os dados da pessoa |
| `app/Http/Controllers/Sso/SsoController.php` | `/sso/entrar` e `/sso/sair` (navegador) |
| `app/Http/Controllers/Api/SsoApiController.php` | `/api/sso/exchange` e `/api/sso/sessions/{sid}` |
| `app/Models/Sso/SsoSession.php` | Model (prunable) |
| `App\View\Navigation` | Item do menu (`config` => `sso.callback_url`) |
| `AppServiceProvider` | Listener do `Logout` |
| `tests/Feature/Sso/SsoPlatformTest.php` | Fluxo completo |

## Segurança

- Nada registra em log o código, o `sid` ou o id da sessão. A falha do aviso de saída registra só
  o tipo do erro.
- O código passa pela URL, mas vence em 60 s, vale uma vez e só se troca com o token.
- A Plataforma **precisa** conferir o `state` no callback, para não aceitar um código injetado por
  outra pessoa (login CSRF).
- Mudou a API, o formato de `user` ou o fluxo de saída: atualize este documento e o prompt em
  `docs/prompts/Django/`.

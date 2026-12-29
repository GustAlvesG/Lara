# Prompt — Plataforma HAL (Django): login com as credenciais do Lara

> Sistema externo: **Plataforma (Python/Django)**. Gerado em 28/12/2026 a partir do Lara.
> Contrato completo do lado do Lara: `docs/funcionalidades/sso-plataforma.md` (no repositório do Lara).

---

Você vai implementar na Plataforma (Django) o **login pelo Lara**. O Lara é o sistema interno do
clube (Laravel) e é o dono dos usuários: a Plataforma **não tem senha própria**, não mostra
formulário de senha e não guarda senha. O Lara chega já pronto, então implemente só o lado do
Django.

## O que o Lara oferece

Base: `LARA_URL` (`https://lara.clubedosfuncionarios.com.br`). Token: `LARA_SSO_TOKEN`, gerado no Lara em
Administração › Integrações com o escopo "Plataforma HAL (login integrado)". É **segredo**: só no
servidor, em variável de ambiente, nunca em log, nunca no navegador, nunca no repositório.

1. **Entrar** (navegador): `GET {LARA_URL}/sso/entrar?state=<state>`
   - `state`: até 255 caracteres, só `A–Z a–z 0–9 . _ ~ -`.
   - Se a pessoa não estiver logada no Lara, ela vê a tela de login do Lara e volta. O Lara manda o
     navegador para `SSO_CALLBACK_URL?code=<64 chars>&state=<o mesmo state>`.
   - O código vale **60 segundos** e **uma vez**.
2. **Troca** (servidor → Lara): `POST {LARA_URL}/api/sso/exchange`
   - Headers: `Authorization: Bearer <LARA_SSO_TOKEN>`, `Accept: application/json`.
   - Corpo JSON: `{"code": "..."}`.
   - `200`: `{"sid": "<48 chars>", "user": {...}}`.
   - `422`: código inválido, vencido ou já usado. Mostre "Não foi possível entrar, tente de novo"
     com um link para entrar outra vez.
3. **Conferência** (servidor → Lara): `GET {LARA_URL}/api/sso/sessions/<sid>`, mesmo header.
   - Sempre `200`: `{"active": true, "user": {...}}` ou `{"active": false, "reason": "..."}`.
4. **Aviso de saída** (Lara → Plataforma): quando a pessoa sai do Lara, ele faz
   `POST SSO_BACKCHANNEL_LOGOUT_URL` com `{"sid": "..."}`, **sem autenticação**. Trate como
   simples aviso: confira o `sid` no item 3 e só derrube a sessão se vier `active: false`.
5. **Sair junto** (navegador): para sair também do Lara, mande o navegador para
   `GET {LARA_URL}/sso/sair?sid=<sid>`. O Lara desloga e manda para `SSO_POST_LOGOUT_URL` (ou para
   a tela de login do Lara).

Formato de `user`:

```json
{
  "id": 42,
  "matricula": "12345",
  "name": "Ana Souza",
  "email": "ana@exemplo",
  "full_access": false,
  "sectors": [{ "id": 3, "name": "Atendimento", "role": "coordinator", "full_access": false }],
  "permissions": ["siv.busca", "reservas.agendamentos"]
}
```

- `id` é a chave estável da pessoa no Lara. Use como identificador, **não** o e-mail nem a
  matrícula, que podem mudar.
- `permissions` já vem pronta: as negadas saem, e quem tem `full_access` recebe todas.
- `role`: `coordinator` ou `collaborator`.

## Permissões do HAL (atualizado em 28/12/2026)

Os nomes finais das permissões são `hal.atendimento`, `hal.editor` e `hal.admin`, e não `clubix.*`.
Vale a mais alta: `hal.admin` > `hal.editor` > `hal.atendimento`. Sem nenhuma delas e sem cadastro
prévio, a pessoa não entra. **Decisão:** quem tem `full_access` recebe todas e entra como Admin,
e o contrato não muda. Para dar nível menor a alguém de acesso total, o Lara nega `hal.admin` a essa
pessoa, e ela some de `permissions`.

## O que implementar no Django

1. **Configuração** (variáveis de ambiente): `LARA_URL`, `LARA_SSO_TOKEN`, `LARA_SSO_CHECK_SECONDS`
   (padrão 60). Cliente HTTP com timeout de 5 s.
2. **Modelo de usuário**: use o `User` do Django, ligado ao Lara por um `lara_user_id` único (em um
   perfil `OneToOne` ou num usuário customizado). A cada troca e conferência, atualize nome,
   e-mail, matrícula, `is_active` e um campo JSON com `sectors`, `permissions` e `full_access`.
   **Não** defina senha utilizável (`set_unusable_password()`).
3. **Views**:
   - `GET /sso/login/`: gera um `state` aleatório (`secrets.token_urlsafe(32)`), guarda na sessão
     junto com o `next` (só caminhos internos, use `url_has_allowed_host_and_scheme`) e redireciona
     para `{LARA_URL}/sso/entrar?state=...`. Faça desta view o `LOGIN_URL`.
   - `GET /sso/callback/` (este é o `SSO_CALLBACK_URL`): confira que o `state` bate com o da sessão
     (comparação em tempo constante; se não bater, recuse com 400). Troque o `code` no item 2, crie
     ou atualize o usuário, faça `login()` e `cycle_key()` na sessão, grave `lara_sid` e o horário
     da última conferência na sessão e redirecione para o `next`.
   - `POST /sso/backchannel-logout/` (este é o `SSO_BACKCHANNEL_LOGOUT_URL`): `csrf_exempt`. Leia
     o `sid`, confira no Lara e, se `active: false`, apague as sessões Django que têm esse
     `lara_sid` (guarde `lara_sid → session_key` numa tabela para achar rápido). Responda sempre
     `204`, sem dizer se o `sid` existia.
   - `POST /sso/logout/`: `logout()` do Django e redireciona para `{LARA_URL}/sso/sair?sid=<sid>`.
     O botão "Sair" usa esta view (POST com CSRF).
4. **Middleware de conferência**: depois do `AuthenticationMiddleware`. Para usuário autenticado
   pelo Lara, se passaram mais de `LARA_SSO_CHECK_SECONDS` desde a última conferência, chame o
   item 3:
   - `active: true`: atualize o usuário e as permissões e grave o horário;
   - `active: false`: `logout()` e redirecione para `/sso/login/?next=<caminho atual>`. Se a
     pessoa ainda estiver logada no Lara, ela volta sem digitar nada;
   - Lara fora do ar ou timeout: mantenha a sessão e tente de novo na próxima requisição, mas
     **no máximo 5 minutos** sem conferência bem-sucedida; depois disso, deslogue.
   - A conferência com `active: true` **renova a sessão do Lara** (desde 28/12/2026): usar a
     Plataforma conta como usar o Lara. Por isso, só confira em requisição de verdade da pessoa.
     Polling de fundo, atualização automática de tela, websocket e health check pulam a
     conferência, senão a sessão do Lara nunca vence.
5. **Permissões**: escreva um helper (`user_has_lara_permission(user, "siv.busca")`), um decorator
   ou mixin (`@lara_permission_required(...)`) e um acesso no template. Considere `full_access`.
   Setor por nome (`"Atendimento"`) e papel (`coordinator`) também ficam disponíveis.
6. **Tela de login**: um único botão "Entrar com o Lara" que leva a `/sso/login/`. Nada de campo de
   senha. Em produção, desligue o `ModelBackend` para os usuários do Lara. Se houver admin do
   Django, deixe um superusuário local só para emergência.

## Segurança

- Nunca registre em log o `code`, o `sid` nem o token.
- HTTPS em produção; `SESSION_COOKIE_SECURE`, `CSRF_COOKIE_SECURE` e `SESSION_COOKIE_HTTPONLY`.
- O `state` é obrigatório: sem ele, alguém consegue logar você na conta dele (login CSRF).
- Não confie no aviso de saída sem conferir no Lara.

## Testes

Cubra com testes (mock do Lara via `responses` ou `requests-mock`, nunca o Lara real):
callback com `state` errado → 400; troca `422` → tela de erro; troca `200` → usuário criado e
logado; conferência `active: false` → deslogado e redirecionado; backchannel com `sid` ativo → não
derruba; backchannel com `sid` morto → derruba; logout → redireciona para `/sso/sair?sid=`;
permissão ausente → 403.

## Para entregar ao Lara

Informe à TI os três endereços para o `.env` do Lara:

- `SSO_CALLBACK_URL` = `https://<plataforma>/sso/callback/`
- `SSO_BACKCHANNEL_LOGOUT_URL` = `https://<plataforma>/sso/backchannel-logout/`
- `SSO_POST_LOGOUT_URL` = a página inicial da Plataforma (ou vazio, para cair no login do Lara)
